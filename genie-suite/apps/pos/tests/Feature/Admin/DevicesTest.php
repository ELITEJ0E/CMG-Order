<?php

use App\Devices\PairingCode;
use App\Models\DevicePairing;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's side of devices: issuing pairing codes, listing an outlet's devices, revoking one.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
});

test('the Back Office gets a one-time code for a counter, good for 10 minutes, of which only the hash is kept', function () {
    $this->freezeSecond();

    $response = admin('POST', "outlets/{$this->outlet->id}/device-pairings", ['counter_id' => $this->counter->id])
        ->assertCreated()
        ->assertExactJsonStructure(['code', 'expires_at'])
        ->assertJsonPath('expires_at', now()->addMinutes(10)->utc()->format('Y-m-d\TH:i:s.v\Z'));

    $code = $response->json('code');
    $pairing = CurrentTenant::run(3, fn () => DevicePairing::query()->sole());

    expect($code)->toMatch('/^[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{8}$/')
        ->and($pairing->code_hash)->toBe(PairingCode::hash($code))
        ->and($pairing->counter_id)->toBe($this->counter->id)
        ->and($pairing->used_at)->toBeNull()
        ->and(json_encode($pairing->getAttributes()))->not->toContain($code);
});

test('a code is only for an active counter of the outlet', function (Closure $counterId) {
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/device-pairings", ['counter_id' => $counterId()]), 422, 'validation_failed')
        ->assertJsonValidationErrors('counter_id');
})->with([
    'none' => [fn () => null],
    'not a UUID' => [fn () => 'counter-1'],
    'unknown' => [fn () => '0193b1f2-4c1e-7d2a-9f00-5b6c7d8e9f01'],
    'deactivated' => [function () {
        $counter = test()->counter;
        CurrentTenant::run(3, fn () => $counter->deactivate());

        return $counter->id;
    }],
    'of another outlet' => [fn () => counter(outlet(3, ['code' => 'KLCC']))->id],
    'of another Tenant' => [fn () => counter(outlet(4))->id],
]);

test('no code is issued for a deactivated outlet', function () {
    CurrentTenant::run(3, fn () => $this->outlet->deactivate());

    assertProblem(admin('POST', "outlets/{$this->outlet->id}/device-pairings", ['counter_id' => $this->counter->id]), 422, 'outlet_inactive');
});

test('a counter with an active device gets no code until the Back Office revokes the device', function () {
    [$device] = pairedDevice($this->counter);

    assertProblem(admin('POST', "outlets/{$this->outlet->id}/device-pairings", ['counter_id' => $this->counter->id]), 422, 'counter_has_device');

    CurrentTenant::run(3, fn () => $device->revoke());
    admin('POST', "outlets/{$this->outlet->id}/device-pairings", ['counter_id' => $this->counter->id])->assertCreated();
});

test('the Back Office lists an outlet\'s devices, the latest paired first, revoked ones too', function () {
    [$old] = pairedDevice($this->counter, ['name' => 'Old tablet', 'paired_at' => now()->subDay(), 'revoked_at' => now()]);
    [$new] = pairedDevice($this->counter, ['name' => 'New tablet']);
    pairedDevice(counter(outlet(3, ['code' => 'KLCC'])));

    admin('GET', "outlets/{$this->outlet->id}/devices")
        ->assertOk()
        ->assertJsonPath('data.*.id', [$new->id, $old->id])
        ->assertJsonPath('data.0.revoked_at', null)
        ->assertJsonPath('data.0.counter_id', $this->counter->id)
        ->assertJsonPath('data.0.platform', 'android')
        ->assertJsonMissingPath('data.0.token_hash');
});

test('revoking a device stops its token at once', function () {
    [$device, $token] = pairedDevice($this->counter);
    terminal('GET', 'device', $token)->assertOk();

    admin('DELETE', "devices/{$device->id}")->assertOk()->assertJsonPath('id', $device->id);

    expect(admin('GET', "outlets/{$this->outlet->id}/devices")->json('data.0.revoked_at'))->not->toBeNull();
    assertProblem(terminal('GET', 'device', $token), 401, 'invalid_device_token');
    admin('DELETE', "devices/{$device->id}")->assertOk();
});

test('a Tenant never sees, revokes or pairs to another Tenant\'s devices', function () {
    $outlet = outlet(4);
    $counter = counter($outlet);
    [$device, $token] = pairedDevice($counter);

    assertProblem(admin('GET', "outlets/{$outlet->id}/devices"), 404, 'not_found');
    assertProblem(admin('DELETE', "devices/{$device->id}"), 404, 'not_found');
    assertProblem(admin('POST', "outlets/{$outlet->id}/device-pairings", ['counter_id' => $counter->id]), 404, 'not_found');

    terminal('GET', 'device', $token)->assertOk();
});

test('pairing codes are pruned a week after they expire', function () {
    admin('POST', "outlets/{$this->outlet->id}/device-pairings", ['counter_id' => $this->counter->id])->assertCreated();
    $kept = fn () => DevicePairing::query()->withoutGlobalScope('tenant')->count();

    $this->travel(7)->days();
    $this->artisan('model:prune', ['--model' => [DevicePairing::class]])->assertSuccessful();
    expect($kept())->toBe(1);

    $this->travel(11)->minutes();
    $this->artisan('model:prune', ['--model' => [DevicePairing::class]])->assertSuccessful();
    expect($kept())->toBe(0);
});
