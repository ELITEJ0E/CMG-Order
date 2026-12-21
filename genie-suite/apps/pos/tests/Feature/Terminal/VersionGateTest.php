<?php

use App\Devices\Pairing;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * The version gate (D5a): a build below `pos.min_terminal_version` is told to update on every device route but the one
 * that carries its sales; the build each device last called with is kept.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
    config(['pos.min_terminal_version' => '0.2.0']);
});

function aCommand(): array
{
    return ['command_id' => (string) Str::uuid7(), 'sequence' => 1, 'type' => 'unknown', 'payload' => []];
}

function build(string $version): array
{
    return ['Genie-App-Version' => $version];
}

test('a build below the minimum is told to update on the device routes', function (string $uri) {
    $response = assertProblem(terminal('GET', $uri, test()->token, headers: build('0.1.0+9')), 426, 'app_update_required');

    expect($response->json('minimum_version'))->toBe('0.2.0');
})->with(['device', 'catalog', 'staff', 'sync/changes', 'orders', 'tables/leases', 'reports/summary']);

test('a write below the minimum is told to update too', function () {
    assertProblem(terminal('PUT', 'floor', test()->token, [], build('0.1.0')), 426, 'app_update_required');
});

test('a build at or above the minimum passes', function (string $version) {
    terminal('GET', 'device', $this->token, headers: build($version))->assertOk();
})->with(['0.2.0', '0.2.0+1', '0.10.0', '1.0.0+3']);

test('only the part before the plus is compared', function () {
    terminal('GET', 'device', $this->token, headers: build('0.2.0+0'))->assertOk();
    assertProblem(terminal('GET', 'device', $this->token, headers: build('0.1.9+999')), 426, 'app_update_required');
});

test('no minimum passes any build', function () {
    config(['pos.min_terminal_version' => null]);

    terminal('GET', 'device', $this->token, headers: build('0.0.1'))->assertOk();
});

test('a call without the header passes and keeps the paired version', function () {
    terminal('GET', 'device', $this->token)->assertOk();

    expect($this->device->fresh()->app_version)->toBe('1.0.0');
});

test('the sales, the time and pairing are accepted below the minimum', function () {
    terminal('POST', 'sync/commands', $this->token, ['commands' => [aCommand()]], build('0.0.1'))->assertOk();
    terminal('GET', 'time', null, headers: build('0.0.1'))->assertOk();

    $code = CurrentTenant::run($this->counter->tenant_id, fn () => app(Pairing::class)->issue(counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]))->code);
    pair($code, null, ['app_version' => '0.0.1+1'])->assertStatus(201);
});

test('the build a device calls with is recorded as its last seen, on every route', function () {
    terminal('GET', 'device', $this->token, headers: build('0.3.0+4'))->assertOk();
    expect($this->device->fresh()->app_version)->toBe('0.3.0+4');

    terminal('POST', 'sync/commands', $this->token, ['commands' => [aCommand()]], build('0.4.0+5'))->assertOk();
    expect($this->device->fresh()->app_version)->toBe('0.4.0+5');
});

test('a build refused for being old is recorded too', function () {
    assertProblem(terminal('GET', 'catalog', $this->token, headers: build('0.1.0+2')), 426, 'app_update_required');

    expect($this->device->fresh()->app_version)->toBe('0.1.0+2');
});

test('the Back Office sees the last seen build', function () {
    terminal('GET', 'device', $this->token, headers: build('0.3.0+4'))->assertOk();

    expect(admin('GET', "outlets/{$this->outlet->id}/devices")->json('data.0.app_version'))->toBe('0.3.0+4');
});
