<?php

use App\Devices\DeviceToken;
use App\Models\Device;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Tenants\TenantDirectory;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Context;

/*
 * The device sign-in every terminal route but the time and pairing goes through: the device token, then the device's
 * Tenant, which must still have the POS.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
});

test('a device learns who it is, without its token', function () {
    terminal('GET', 'device', $this->token)
        ->assertOk()
        ->assertExactJson([
            'device' => ['id' => $this->device->id, 'name' => 'Counter 1 tablet', 'last_sequence' => 0],
            'outlet' => ['id' => $this->outlet->id, 'name' => 'Mid Valley Megamall', 'timezone' => 'Asia/Kuala_Lumpur'],
            'business_day' => null,
            'counter' => ['id' => $this->counter->id, 'name' => 'Counter 1', 'number' => 1, 'last_order_number' => 0],
            'tenant_id' => 3,
            'receipt_base_url' => url('r').'/',
            'members' => false,
            'tax_invoices' => false,
        ]);

    expect(Context::get('tenant_id'))->toBe(3)
        ->and(Context::get('device_id'))->toBe($this->device->id);
});

test('a request without a good device token is invalid_device_token', function (Closure $token) {
    assertProblem(terminal('GET', 'device', $token()), 401, 'invalid_device_token')
        ->assertHeader('WWW-Authenticate', 'Bearer');
})->with([
    'none' => [fn () => null],
    'empty' => [fn () => ''],
    'unknown' => [fn () => DeviceToken::generate()],
    'another device\'s hash' => [fn () => test()->device->token_hash],
    'revoked' => [function () {
        CurrentTenant::run(3, fn () => test()->device->revoke());

        return test()->token;
    }],
]);

test('a device whose Tenant lost the POS is pos_not_entitled once its answer is due again', function () {
    terminal('GET', 'device', $this->token)->assertOk();

    FakeOrganizations::install([FakeOrganizations::organization(3, 'Hungry House', ['cdp'])]);
    $this->travel(TenantDirectory::FRESH_SECONDS + 1)->seconds();

    assertProblem(terminal('GET', 'device', $this->token), 403, 'pos_not_entitled');
});

test('a device is seen at most once a minute', function () {
    $this->freezeSecond();
    $seen = fn () => CurrentTenant::run(3, fn () => Device::query()->sole()->last_seen_at?->toIso8601String());

    expect($seen())->toBeNull();
    terminal('GET', 'device', $this->token)->assertOk();
    $first = $seen();
    expect($first)->toBe(now()->toIso8601String());

    $this->travel(59)->seconds();
    terminal('GET', 'device', $this->token)->assertOk();
    expect($seen())->toBe($first);

    $this->travel(2)->seconds();
    terminal('GET', 'device', $this->token)->assertOk();
    expect($seen())->toBe(now()->toIso8601String());
});

test('the rate limit counts per device', function () {
    config(['pos.terminal_api.requests_per_minute' => 2]);
    [, $other] = pairedDevice(counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]), ['name' => 'Second tablet']);

    terminal('GET', 'device', $this->token)->assertOk();
    terminal('GET', 'device', $this->token)->assertOk();
    assertProblem(terminal('GET', 'device', $this->token), 429, 'too_many_requests');

    terminal('GET', 'device', $other)->assertOk();
});

test('the time needs no device', function () {
    terminal('GET', 'time', null)->assertOk();
});
