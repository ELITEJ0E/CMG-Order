<?php

use App\Devices\DevBypass;
use App\Devices\Pairing;
use App\Http\Api\ApiProblem;
use App\Models\Counter;
use App\Models\Device;
use App\Models\DevicePairing;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * QWERASDF stands in for the Back Office's pairing code in `local`: typed on a device, it pairs it to the demo counter.
 * Nowhere else does it mean anything.
 */

function pairWithBypass(string $hash = 'request-hash'): Device
{
    return app(Pairing::class)->pair(DevBypass::CODE, $hash, ['name' => 'Emulator', 'platform' => 'android', 'app_version' => '1.0.0'])->device;
}

beforeEach(function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    $this->artisan('pos:demo')->assertSuccessful();
});

test('in local, QWERASDF pairs a device to the demo counter, with no code made for it', function () {
    app()->detectEnvironment(fn () => 'local');

    $device = pairWithBypass();

    expect($device->counter->number)->toBe(1)
        ->and($device->outlet->code)->toBe('MVM')
        ->and($device->isRevoked())->toBeFalse()
        ->and(CurrentTenant::run(3, fn () => DevicePairing::query()->whereNotNull('used_at')->count()))->toBe(1);
});

test('in local, QWERASDF pairs again after the app is wiped, and the earlier device is revoked', function () {
    app()->detectEnvironment(fn () => 'local');

    $first = pairWithBypass('first-hash');
    $second = pairWithBypass('second-hash');

    expect($second->id)->not->toBe($first->id)
        ->and($second->isRevoked())->toBeFalse()
        ->and($first->fresh()->isRevoked())->toBeTrue()
        ->and(CurrentTenant::run(3, fn () => Device::query()->whereNull('revoked_at')->count()))->toBe(1)
        ->and(CurrentTenant::run(3, fn () => DevicePairing::query()->count()))->toBe(1);
});

test('QWERASDF is an ordinary wrong code outside local', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);

    expect(fn () => pairWithBypass())->toThrow(ApiProblem::class)
        ->and(CurrentTenant::run(3, fn () => [Device::query()->count(), DevicePairing::query()->count()]))->toBe([0, 0]);
})->with(['testing', 'staging', 'production']);

test('in local, QWERASDF is a wrong code when the demo is not there', function () {
    app()->detectEnvironment(fn () => 'local');
    CurrentTenant::run(3, fn () => Counter::query()->get()->each->deactivate());

    expect(fn () => pairWithBypass())->toThrow(ApiProblem::class);
});

test('in local, any other code is still decided by the real flow', function () {
    app()->detectEnvironment(fn () => 'local');

    expect(fn () => app(Pairing::class)->pair('ZZZZZZZZ', 'request-hash', ['name' => 'Emulator', 'platform' => 'android', 'app_version' => '1.0.0']))
        ->toThrow(ApiProblem::class);
});
