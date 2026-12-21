<?php

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Illuminate\Database\QueryException;

test('a Member query with no current Tenant fails instead of returning every Tenant\'s rows', function () {
    Member::factory()->create();

    expect(fn () => Member::query()->count())->toThrow(TenantNotSet::class);
    expect(fn () => MemberConsent::query()->get())->toThrow(TenantNotSet::class);
});

test('a query returns only the current Tenant\'s Members', function () {
    $mine = Member::factory()->create();
    Member::factory()->create();

    $ids = CurrentTenant::run($mine->tenant_id, fn () => Member::query()->pluck('id')->all());

    expect($ids)->toBe([$mine->id]);
});

test('a Member is created for the current Tenant, and never for another one', function () {
    [$current, $other] = Tenant::factory()->count(2)->create();

    $member = CurrentTenant::run($current->id, fn () => Member::factory()->create(['tenant_id' => null]));
    expect($member->tenant_id)->toBe($current->id);

    expect(fn () => CurrentTenant::run($current->id, fn () => Member::factory()->for($other)->create()))
        ->toThrow(LogicException::class);
});

test('run() restores the Tenant that was current before', function () {
    $tenant = app(CurrentTenant::class);
    $tenant->set(1);

    CurrentTenant::run(2, fn () => expect($tenant->id())->toBe(2));

    expect($tenant->id())->toBe(1);
});

test('the database refuses a consent row that points at another Tenant\'s Member', function () {
    $member = Member::factory()->create();
    $other = Tenant::factory()->create();

    expect(fn () => CustomerDatabase::connection()->table('member_consents')->insert([
        'tenant_id' => $other->id,
        'member_id' => $member->id,
        'channel' => 'sms',
        'granted' => true,
        'source' => 'staff',
        'recorded_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('another Tenant\'s Member is not found on any Member route', function (string $method, string $path) {
    $member = Member::factory()->create();
    signInToTenant(Tenant::factory()->create(), ['admin']);

    $this->call($method, str_replace('{member}', $member->id, $path), ['phone' => '0123456789'])->assertNotFound();
})->with([
    ['GET', '/members/{member}'],
    ['POST', '/members/{member}/export'],
]);

test('a Member URL that is not a UUID is not found', function () {
    signInToTenant(Tenant::factory()->create(), ['admin']);

    $this->get('/members/not-a-uuid')->assertNotFound();
});
