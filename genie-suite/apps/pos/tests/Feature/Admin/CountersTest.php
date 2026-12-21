<?php

use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's counters: each in its outlet, numbered once there.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
});

test('the Back Office adds counters, numbered after the highest unless it gives a number', function () {
    admin('POST', "outlets/{$this->outlet->id}/counters", ['name' => 'Counter 1'])
        ->assertCreated()
        ->assertJson(['outlet_id' => $this->outlet->id, 'name' => 'Counter 1', 'number' => 1, 'active' => true]);
    admin('POST', "outlets/{$this->outlet->id}/counters", ['name' => 'Drive-through', 'number' => 7])
        ->assertCreated()
        ->assertJsonPath('number', 7);
    admin('POST', "outlets/{$this->outlet->id}/counters", ['name' => 'Counter 8'])
        ->assertCreated()
        ->assertJsonPath('number', 8);

    admin('GET', "outlets/{$this->outlet->id}/counters")->assertOk()->assertJsonPath('data.*.number', [1, 7, 8]);
});

test('a counter number is used once in an outlet, and may be used again in another', function () {
    counter($this->outlet);

    assertProblem(admin('POST', "outlets/{$this->outlet->id}/counters", ['name' => 'Again', 'number' => 1]), 422, 'validation_failed')
        ->assertJsonValidationErrors('number');

    $other = outlet(3, ['code' => 'KLCC']);
    admin('POST', "outlets/{$other->id}/counters", ['name' => 'Counter 1', 'number' => 1])->assertCreated();
});

test('a counter is refused without a name, or with a number out of range', function (array $body, string $field) {
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/counters", $body), 422, 'validation_failed')
        ->assertJsonValidationErrors($field);
})->with([
    'no name' => [['number' => 2], 'name'],
    'number 0' => [['name' => 'Zero', 'number' => 0], 'number'],
    'number 1000' => [['name' => 'Big', 'number' => 1000], 'number'],
    'not a number' => [['name' => 'One', 'number' => 'one'], 'number'],
]);

test('the Back Office renames, renumbers and deactivates a counter; deactivating revokes its devices', function () {
    $counter = counter($this->outlet);
    $other = counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]);
    [, $token] = pairedDevice($counter);
    [, $otherToken] = pairedDevice($other);

    admin('PATCH', "outlets/{$this->outlet->id}/counters/{$counter->id}", ['name' => 'Front', 'number' => 3])
        ->assertOk()
        ->assertJson(['name' => 'Front', 'number' => 3]);
    assertProblem(admin('PATCH', "outlets/{$this->outlet->id}/counters/{$counter->id}", ['number' => 2]), 422, 'validation_failed');

    admin('DELETE', "outlets/{$this->outlet->id}/counters/{$counter->id}")->assertOk()->assertJsonPath('active', false);

    assertProblem(terminal('GET', 'device', $token), 401, 'invalid_device_token');
    terminal('GET', 'device', $otherToken)->assertOk();

    admin('PATCH', "outlets/{$this->outlet->id}/counters/{$counter->id}", ['active' => true])->assertOk()->assertJsonPath('active', true);
    assertProblem(terminal('GET', 'device', $token), 401, 'invalid_device_token');
});

test('a counter is reached only through its own outlet', function () {
    $counter = counter(outlet(3, ['code' => 'KLCC']));

    assertProblem(admin('PATCH', "outlets/{$this->outlet->id}/counters/{$counter->id}", ['name' => 'Moved']), 404, 'not_found');
    assertProblem(admin('DELETE', "outlets/{$this->outlet->id}/counters/{$counter->id}"), 404, 'not_found');
});

test('a Tenant never sees or changes another Tenant\'s counters', function () {
    $outlet = outlet(4);
    $counter = counter($outlet);

    assertProblem(admin('GET', "outlets/{$outlet->id}/counters"), 404, 'not_found');
    assertProblem(admin('POST', "outlets/{$outlet->id}/counters", ['name' => 'Mine']), 404, 'not_found');
    assertProblem(admin('PATCH', "outlets/{$outlet->id}/counters/{$counter->id}", ['name' => 'Mine']), 404, 'not_found');

    expect(CurrentTenant::run(4, fn () => $counter->refresh()->name))->toBe('Counter 1');
});
