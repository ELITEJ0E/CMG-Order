<?php

use App\Models\IdempotencyKey;
use App\Models\Outlet;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Console\Scheduling\Schedule;

/*
 * Every POST to the admin API takes an Idempotency-Key (plan C7): a retry replays the first answer and does nothing
 * more.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
});

test('a POST without a valid Idempotency-Key is invalid_request', function (?string $key) {
    assertProblem(admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley'], headers: ['Idempotency-Key' => $key]), 400, 'invalid_request');

    expect(CurrentTenant::run(3, fn () => Outlet::query()->count()))->toBe(0);
})->with(['none' => [null], 'empty' => [''], 'with a space' => ['a key'], 'too long' => [str_repeat('k', 256)]]);

test('a retry with the same key and body gets the first answer again, and creates nothing more', function () {
    $headers = ['Idempotency-Key' => 'outlet-mvm-1'];
    $first = admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley'], headers: $headers)->assertCreated();

    admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley'], headers: $headers)
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertExactJson($first->json());

    expect(CurrentTenant::run(3, fn () => Outlet::query()->count()))->toBe(1);
});

test('the same key with another body is idempotency_conflict', function () {
    admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley'], headers: ['Idempotency-Key' => 'k1'])->assertCreated();

    assertProblem(admin('POST', 'outlets', ['code' => 'KLCC', 'name' => 'Suria KLCC'], headers: ['Idempotency-Key' => 'k1']), 409, 'idempotency_conflict');
});

test('the same key while the first request runs is request_in_progress, until the first is taken to have died', function () {
    CurrentTenant::run(3, fn () => IdempotencyKey::query()->create([
        'key' => 'k1',
        'request_hash' => hash('sha256', "POST\napi/admin/v1/outlets\n".json_encode(['code' => 'MVM', 'name' => 'Mid Valley'])),
        'created_at' => now(),
    ]));

    assertProblem(admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley'], headers: ['Idempotency-Key' => 'k1']), 409, 'request_in_progress');

    $this->travel(61)->seconds();
    admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley'], headers: ['Idempotency-Key' => 'k1'])->assertCreated();
});

test('a refused request keeps its answer under its key; keys are per Tenant', function () {
    admin('POST', 'outlets', ['name' => 'No code'], headers: ['Idempotency-Key' => 'k1'])->assertUnprocessable();
    admin('POST', 'outlets', ['name' => 'No code'], headers: ['Idempotency-Key' => 'k1'])
        ->assertUnprocessable()
        ->assertHeader('Idempotent-Replayed', 'true');

    admin('POST', 'outlets', ['name' => 'No code'], tenantId: 4, headers: ['Idempotency-Key' => 'k1'])
        ->assertUnprocessable()
        ->assertHeaderMissing('Idempotent-Replayed');
});

test('other methods need no key', function () {
    $outlet = outlet();

    admin('PATCH', "outlets/{$outlet->id}", ['name' => 'Mid Valley'])->assertOk();
    admin('DELETE', "outlets/{$outlet->id}")->assertOk();
});

test('kept answers are pruned after 72 hours, every day', function () {
    admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley'])->assertCreated();
    $kept = fn () => IdempotencyKey::query()->withoutGlobalScope('tenant')->count();

    $this->travel(71)->hours();
    $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();
    expect($kept())->toBe(1);

    $this->travel(61)->minutes();
    $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();
    expect($kept())->toBe(0);

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, 'model:prune') && str_contains($event->command, 'IdempotencyKey'));
    expect($event?->expression)->toBe('0 0 * * *');
});
