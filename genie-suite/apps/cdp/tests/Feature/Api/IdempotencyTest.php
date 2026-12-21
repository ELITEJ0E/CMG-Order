<?php

use App\Customer\Api\IdempotencyKey;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

beforeEach(function () {
    fakeGeniePos([organization(3, 'Hungry House'), organization(4, 'Kopi Corner')]);
    $this->signUp = ['phone' => '012-345 6789', 'first_name' => 'Aina', 'outlet_id' => 'OUT-12', 'consent' => ['sms' => true, 'email' => false, 'whatsapp' => false], 'asked_by' => ['pos_staff_id' => 'STF-4']];
});

function membersOf(int $tenantId): int
{
    return CurrentTenant::run($tenantId, fn () => Member::query()->count());
}

test('a POST without a valid Idempotency-Key is 400', function (?string $key) {
    test()->postJson('/api/v1/members', test()->signUp, array_filter([...posHeaders(), 'Idempotency-Key' => $key]))
        ->assertStatus(400)
        ->assertJson(['code' => 'invalid_request']);

    expect(membersOf(3))->toBe(0);
})->with(['missing' => [null], 'too long' => [str_repeat('k', 256)], 'not visible ASCII' => ['key with spaces']]);

test('the same key and request returns the first response again, and does nothing more', function () {
    $first = posPost('members', $this->signUp, 'key-1')->assertCreated();

    posPost('members', $this->signUp, 'key-1')
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertExactJson($first->json());

    expect(membersOf(3))->toBe(1);
});

test('the same key with another request is 409 idempotency_conflict', function () {
    posPost('members', $this->signUp, 'key-1')->assertCreated();

    posPost('members', [...$this->signUp, 'first_name' => 'Other'], 'key-1')
        ->assertStatus(409)
        ->assertJson(['code' => 'idempotency_conflict']);
});

test('the same key while the first request is still running is 409 request_in_progress, until it is abandoned', function () {
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $body = json_encode($this->signUp);
    IdempotencyKey::query()->create([
        'tenant_id' => 3,
        'key' => 'key-1',
        'request_hash' => hash('sha256', "POST\napi/v1/members\n{$body}"),
        'created_at' => now(),
    ]);

    posPost('members', $this->signUp, 'key-1')->assertStatus(409)->assertJson(['code' => 'request_in_progress']);

    $this->travel(61)->seconds();

    posPost('members', $this->signUp, 'key-1')->assertCreated();
});

test('keys are per Tenant', function () {
    posPost('members', $this->signUp, 'key-1')->assertCreated();
    posPost('members', $this->signUp, 'key-1', tenantId: 4)->assertCreated()->assertHeaderMissing('Idempotent-Replayed');

    expect(membersOf(3))->toBe(1)->and(membersOf(4))->toBe(1);
});

test('a 4xx is an answer, so it is kept like any other', function () {
    posPost('members', [...$this->signUp, 'phone' => '0312345678'], 'key-1')->assertStatus(422);

    posPost('members', [...$this->signUp, 'phone' => '0312345678'], 'key-1')->assertStatus(422)->assertHeader('Idempotent-Replayed', 'true');
});

test('keys are pruned after 72 hours', function () {
    posPost('members', $this->signUp, 'key-1')->assertCreated();
    posPost('members', [...$this->signUp, 'phone' => '0129999999'], 'key-2')->assertCreated();
    IdempotencyKey::query()->withoutGlobalScope('tenant')->where('key', 'key-1')->update(['created_at' => now()->subHours(73)]);

    $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();

    expect(IdempotencyKey::query()->withoutGlobalScope('tenant')->pluck('key')->all())->toBe(['key-2']);
});

test('a GET needs no key', function () {
    posGet('members/lookup', ['phone' => '0123456789', 'outlet_id' => 'OUT-12'])->assertNotFound();

    expect(IdempotencyKey::query()->withoutGlobalScope('tenant')->count())->toBe(0);
});
