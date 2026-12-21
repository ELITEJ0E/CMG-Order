<?php

use App\Devices\DeviceToken;
use App\Devices\Pairing;
use App\Models\Counter;
use App\Models\Device;
use App\Models\DevicePairing;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Context;

/*
 * Pairing a device: a one-time code from the Back Office for a device token.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(2, 'Space Burger', ['cdp']),
    ]);
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
});

function issueCode(?Counter $counter = null): string
{
    $counter ??= test()->counter;

    return CurrentTenant::run($counter->tenant_id, fn () => app(Pairing::class)->issue($counter)->code);
}

test('a device trades a code for its token, and learns where it is paired', function () {
    $response = pair(issueCode(), about: ['name' => 'Front tablet', 'platform' => 'android', 'app_version' => '1.2.0'])
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed')
        ->assertJson([
            'device' => ['name' => 'Front tablet'],
            'outlet' => ['id' => $this->outlet->id, 'name' => 'Mid Valley Megamall', 'timezone' => 'Asia/Kuala_Lumpur'],
            'counter' => ['id' => $this->counter->id, 'name' => 'Counter 1', 'number' => 1, 'last_order_number' => 0],
            'tenant_id' => 3,
            'receipt_base_url' => url('r').'/',
        ]);

    $token = $response->json('device_token');
    $device = CurrentTenant::run(3, fn () => Device::query()->sole());

    expect($token)->toMatch('/^posd_[A-Za-z0-9_-]{54}$/')
        ->and($device->id)->toBe($response->json('device.id'))
        ->and($device->token_hash)->toBe(DeviceToken::hash($token))
        ->and($device->only('platform', 'app_version', 'outlet_id', 'counter_id'))
        ->toBe(['platform' => 'android', 'app_version' => '1.2.0', 'outlet_id' => $this->outlet->id, 'counter_id' => $this->counter->id])
        ->and(Context::get('tenant_id'))->toBe(3);

    terminal('GET', 'device', $token)->assertOk()->assertJsonPath('device.id', $device->id);
});

test('a code is typed in any case, with spaces or a hyphen', function () {
    $code = issueCode();

    pair(strtolower(substr($code, 0, 4)).'-'.substr($code, 4, 2).' '.substr($code, 6))->assertCreated();
});

test('a code works once', function () {
    $code = issueCode();
    pair($code)->assertCreated();

    assertProblem(pair($code), 422, 'pairing_code_invalid');
    expect(CurrentTenant::run(3, fn () => Device::query()->count()))->toBe(1);
});

test('a code expires after 10 minutes', function () {
    $code = issueCode();

    $this->travel(10)->minutes();
    $this->travel(1)->seconds();

    assertProblem(pair($code), 422, 'pairing_code_invalid');
});

test('an unknown or malformed code is pairing_code_invalid', function (string $code) {
    issueCode();

    assertProblem(pair($code), 422, 'pairing_code_invalid');
})->with(['unknown' => ['ABCDEFGH'], 'with a 0' => ['ABCDEFG0'], 'too short' => ['ABCDEFG']]);

test('a code for a counter or outlet deactivated since is pairing_code_invalid', function (string $what) {
    $code = issueCode();
    CurrentTenant::run(3, fn () => $what === 'counter' ? $this->counter->deactivate() : $this->outlet->deactivate());

    assertProblem(pair($code), 422, 'pairing_code_invalid');
})->with(['counter', 'outlet']);

test('a retry of the pairing gets the same device with a new token, and the first token stops working', function () {
    $code = issueCode();
    $first = pair($code, 'pairing-1')->assertCreated();

    $again = pair($code, 'pairing-1')
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('device.id', $first->json('device.id'));

    expect($again->json('device_token'))->not->toBe($first->json('device_token'))
        ->and(CurrentTenant::run(3, fn () => Device::query()->count()))->toBe(1);
    assertProblem(terminal('GET', 'device', $first->json('device_token')), 401, 'invalid_device_token');
    terminal('GET', 'device', $again->json('device_token'))->assertOk();
});

test('a used code with another key or body, after it expires, or once its device is revoked, is pairing_code_invalid', function (Closure $retry) {
    $code = issueCode();
    pair($code, 'pairing-1')->assertCreated();

    assertProblem($retry($code), 422, 'pairing_code_invalid');
})->with([
    'another key' => [fn (string $code) => pair($code, 'pairing-2')],
    'another body' => [fn (string $code) => pair($code, 'pairing-1', ['name' => 'Another tablet'])],
    'expired' => [function (string $code) {
        test()->travel(11)->minutes();

        return pair($code, 'pairing-1');
    }],
    'revoked' => [function (string $code) {
        CurrentTenant::run(3, fn () => Device::query()->sole()->revoke());

        return pair($code, 'pairing-1');
    }],
]);

test('a counter takes one active device: a second code is refused until the first device is revoked', function () {
    $first = issueCode();
    $second = issueCode();
    pair($first)->assertCreated();

    assertProblem(pair($second), 422, 'counter_has_device');
    expect(CurrentTenant::run(3, fn () => DevicePairing::query()->whereNull('used_at')->count()))->toBe(1);

    CurrentTenant::run(3, fn () => Device::query()->sole()->revoke());
    pair($second)->assertCreated()->assertJsonPath('counter.last_order_number', 0);
});

test('a code of a Tenant without the POS is pos_not_entitled', function () {
    $code = issueCode(counter(outlet(2)));

    assertProblem(pair($code), 403, 'pos_not_entitled');
    expect(CurrentTenant::run(2, fn () => DevicePairing::query()->sole()->used_at))->toBeNull();
});

test('pairing needs an Idempotency-Key and the device\'s name, platform and version', function () {
    $code = issueCode();

    assertProblem($this->postJson('/api/terminal/v1/devices/pair', ['code' => $code, 'name' => 'Tablet', 'platform' => 'android', 'app_version' => '1.0.0']), 400, 'invalid_request');
    assertProblem(pair($code, about: ['name' => '', 'platform' => null]), 422, 'validation_failed')
        ->assertJsonValidationErrors(['name', 'platform']);

    pair($code)->assertCreated();
});

test('pairing takes 5 tries a minute from one address', function () {
    foreach (range(1, 5) as $try) {
        assertProblem(pair('ABCDEFGH'), 422, 'pairing_code_invalid');
    }

    assertProblem(pair(issueCode()), 429, 'too_many_requests')->assertHeader('Retry-After');

    $this->travel(61)->seconds();
    pair(issueCode())->assertCreated();
});
