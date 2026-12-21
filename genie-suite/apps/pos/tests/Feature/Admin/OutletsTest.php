<?php

use App\Models\Device;
use App\Models\Outlet;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's outlets: a Tenant's own, never another's.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
});

test('the Back Office creates an outlet, in Kuala Lumpur\'s time zone unless it says otherwise', function () {
    $response = admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley Megamall'])
        ->assertCreated()
        ->assertJson(['code' => 'MVM', 'name' => 'Mid Valley Megamall', 'timezone' => 'Asia/Kuala_Lumpur', 'active' => true]);

    expect($response->json('id'))->toBeUuid()
        ->and($response->json('created_at'))->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/')
        ->and(CurrentTenant::run(3, fn () => Outlet::query()->sole()->tenant_id))->toBe(3);

    admin('POST', 'outlets', ['code' => 'KLCC', 'name' => 'Suria KLCC', 'timezone' => 'Asia/Singapore'])
        ->assertCreated()
        ->assertJsonPath('timezone', 'Asia/Singapore');
});

test('an outlet is refused without a code and a name, with a code already used, or in a zone that does not exist', function (array $body, string $field) {
    outlet();

    assertProblem(admin('POST', 'outlets', $body), 422, 'validation_failed')
        ->assertJsonValidationErrors($field);
})->with([
    'no code' => [['name' => 'Mid Valley'], 'code'],
    'no name' => [['code' => 'NEW'], 'name'],
    'a code used' => [['code' => 'MVM', 'name' => 'Again'], 'code'],
    'a code in lower case' => [['code' => 'mvm2', 'name' => 'Mid Valley'], 'code'],
    'a code with a space' => [['code' => 'MV M', 'name' => 'Mid Valley'], 'code'],
    'a code too long' => [['code' => str_repeat('A', 21), 'name' => 'Mid Valley'], 'code'],
    'an unknown zone' => [['code' => 'NEW', 'name' => 'Mid Valley', 'timezone' => 'Asia/Petaling_Jaya'], 'timezone'],
]);

test('another Tenant may use the same outlet code, in the same process', function () {
    // Both through the API: the route keeps its controller between requests, so the Tenant is read per request.
    admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley Megamall'], tenantId: 4)->assertCreated();
    admin('POST', 'outlets', ['code' => 'MVM', 'name' => 'Mid Valley Megamall'])->assertCreated();
});

test('the Back Office lists, shows and changes its outlets', function () {
    $mvm = outlet();
    outlet(3, ['code' => 'KLCC', 'name' => 'Suria KLCC']);

    admin('GET', 'outlets')->assertOk()->assertJsonPath('data.*.code', ['KLCC', 'MVM']);
    admin('GET', "outlets/{$mvm->id}")->assertOk()->assertJsonPath('name', 'Mid Valley Megamall');

    admin('PATCH', "outlets/{$mvm->id}", ['name' => 'Mid Valley', 'timezone' => 'Asia/Kuching'])
        ->assertOk()
        ->assertJson(['code' => 'MVM', 'name' => 'Mid Valley', 'timezone' => 'Asia/Kuching']);

    assertProblem(admin('PATCH', "outlets/{$mvm->id}", ['code' => 'KLCC']), 422, 'validation_failed')->assertJsonValidationErrors('code');
    admin('PATCH', "outlets/{$mvm->id}", ['code' => 'MVM'])->assertOk();
});

test('deactivating an outlet revokes its devices at once, and activating it again does not bring them back', function () {
    $outlet = outlet();
    [$device, $token] = pairedDevice(counter($outlet));

    admin('DELETE', "outlets/{$outlet->id}")->assertOk()->assertJsonPath('active', false);

    expect(CurrentTenant::run(3, fn () => Device::query()->sole()->revoked_at))->not->toBeNull();
    assertProblem(terminal('GET', 'device', $token), 401, 'invalid_device_token');

    admin('PATCH', "outlets/{$outlet->id}", ['active' => true])->assertOk()->assertJsonPath('active', true);
    assertProblem(terminal('GET', 'device', $token), 401, 'invalid_device_token');

    admin('PATCH', "outlets/{$outlet->id}", ['active' => false])->assertOk()->assertJsonPath('active', false);
    admin('DELETE', "outlets/{$outlet->id}")->assertOk()->assertJsonPath('active', false);
});

test('a Tenant never sees or changes another Tenant\'s outlets', function () {
    $theirs = outlet(4);

    admin('GET', 'outlets')->assertOk()->assertExactJson(['data' => []]);

    foreach (['GET', 'PATCH', 'DELETE'] as $method) {
        assertProblem(admin($method, "outlets/{$theirs->id}", ['name' => 'Mine now']), 404, 'not_found');
    }

    expect(CurrentTenant::run(4, fn () => $theirs->refresh()->only('name', 'active')))->toBe(['name' => 'Mid Valley Megamall', 'active' => true]);
});

test('an outlet ID that is not a UUID is not found', function () {
    assertProblem(admin('GET', 'outlets/42'), 404, 'not_found');
});
