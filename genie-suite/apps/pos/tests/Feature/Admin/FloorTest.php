<?php

use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's floor plan: an outlet's areas, and its tables placed on each area's 1600 × 1100 board.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
    $this->area = admin('POST', "outlets/{$this->outlet->id}/areas", ['name' => 'Main Hall'])->assertCreated()->json();
});

test('the Back Office adds areas in order, renames and deactivates them', function () {
    expect($this->area)->toMatchArray(['outlet_id' => $this->outlet->id, 'name' => 'Main Hall', 'sort' => 1, 'active' => true]);
    $outdoor = admin('POST', "outlets/{$this->outlet->id}/areas", ['name' => 'Outdoor'])->assertCreated()->assertJsonPath('sort', 2)->json();

    assertProblem(admin('POST', "outlets/{$this->outlet->id}/areas", ['name' => 'Outdoor']), 422, 'validation_failed')->assertJsonValidationErrors('name');
    admin('PATCH', "outlets/{$this->outlet->id}/areas/{$outdoor['id']}", ['name' => 'Terrace', 'sort' => 0])->assertOk()->assertJson(['name' => 'Terrace', 'sort' => 0]);
    admin('GET', "outlets/{$this->outlet->id}/areas")->assertOk()->assertJsonPath('data.*.name', ['Terrace', 'Main Hall']);
    admin('DELETE', "outlets/{$this->outlet->id}/areas/{$outdoor['id']}")->assertOk()->assertJsonPath('active', false);
});

test('the Back Office places tables, each shaped for its seats unless given a shape', function () {
    admin('POST', "outlets/{$this->outlet->id}/tables", ['area_id' => $this->area['id'], 'name' => 'T1', 'seats' => 2, 'x' => 48, 'y' => 48])
        ->assertCreated()
        ->assertJson(['area_id' => $this->area['id'], 'name' => 'T1', 'seats' => 2, 'shape' => 'square', 'x' => 48, 'y' => 48, 'rotation' => 0, 'active' => true]);
    admin('POST', "outlets/{$this->outlet->id}/tables", ['area_id' => $this->area['id'], 'name' => 'T3', 'seats' => 4, 'x' => 336, 'y' => 48])
        ->assertCreated()
        ->assertJsonPath('shape', 'circle');
    $long = admin('POST', "outlets/{$this->outlet->id}/tables", ['area_id' => $this->area['id'], 'name' => 'T10', 'seats' => 6, 'x' => 840, 'y' => 48, 'rotation' => 90])
        ->assertCreated()
        ->assertJson(['shape' => 'long', 'rotation' => 90])
        ->json();
    admin('POST', "outlets/{$this->outlet->id}/tables", ['area_id' => $this->area['id'], 'name' => 'B1', 'seats' => 8, 'shape' => 'circle', 'x' => 1440, 'y' => 960])
        ->assertCreated();

    admin('PATCH', "outlets/{$this->outlet->id}/tables/{$long['id']}", ['x' => 1416, 'rotation' => 0])->assertOk()->assertJson(['x' => 1416, 'rotation' => 0]);
    admin('GET', "outlets/{$this->outlet->id}/tables")->assertOk()->assertJsonPath('data.*.name', ['T1', 'T3', 'T10', 'B1']);
    admin('DELETE', "outlets/{$this->outlet->id}/tables/{$long['id']}")->assertOk()->assertJsonPath('active', false);
});

test('a table is refused off the grid, off the board, turned when it cannot turn, or named twice', function (array $body, string $field) {
    admin('POST', "outlets/{$this->outlet->id}/tables", ['area_id' => $this->area['id'], 'name' => 'T1', 'seats' => 2, 'x' => 48, 'y' => 48])->assertCreated();

    assertProblem(admin('POST', "outlets/{$this->outlet->id}/tables", ['area_id' => $this->area['id'], 'name' => 'T2', 'seats' => 4, 'x' => 192, 'y' => 48, ...$body]), 422, 'validation_failed')
        ->assertJsonValidationErrors($field);
})->with([
    'off the grid' => [['x' => 50], 'x'],
    'off the board\'s right' => [['x' => 1488], 'x'],
    'off the board\'s bottom' => [['y' => 984], 'y'],
    'negative' => [['y' => -24], 'y'],
    'a circle turned' => [['rotation' => 90], 'rotation'],
    'turned 45 degrees' => [['shape' => 'long', 'rotation' => 45], 'rotation'],
    'a name twice' => [['name' => 'T1'], 'name'],
    'no seats' => [['seats' => 0], 'seats'],
    'an unknown shape' => [['shape' => 'oval'], 'shape'],
]);

test('a moved table must still fit the board', function () {
    $table = admin('POST', "outlets/{$this->outlet->id}/tables", ['area_id' => $this->area['id'], 'name' => 'T10', 'seats' => 6, 'x' => 1416, 'y' => 48])->json();

    assertProblem(admin('PATCH', "outlets/{$this->outlet->id}/tables/{$table['id']}", ['rotation' => 90, 'y' => 936]), 422, 'validation_failed')->assertJsonValidationErrors('y');
});

test('a table goes in its own outlet\'s areas only, and is reached only through its outlet', function () {
    $klcc = outlet(3, ['code' => 'KLCC']);
    $theirArea = admin('POST', "outlets/{$klcc->id}/areas", ['name' => 'Main Hall'])->assertCreated()->json();
    $table = admin('POST', "outlets/{$this->outlet->id}/tables", ['area_id' => $this->area['id'], 'name' => 'T1', 'seats' => 2, 'x' => 48, 'y' => 48])->json();

    assertProblem(admin('POST', "outlets/{$this->outlet->id}/tables", ['area_id' => $theirArea['id'], 'name' => 'T2', 'seats' => 2, 'x' => 48, 'y' => 48]), 422, 'validation_failed')
        ->assertJsonValidationErrors('area_id');
    admin('POST', "outlets/{$klcc->id}/tables", ['area_id' => $theirArea['id'], 'name' => 'T1', 'seats' => 2, 'x' => 48, 'y' => 48])->assertCreated();
    assertProblem(admin('PATCH', "outlets/{$klcc->id}/tables/{$table['id']}", ['seats' => 4]), 404, 'not_found');
    assertProblem(admin('DELETE', "outlets/{$klcc->id}/areas/{$this->area['id']}"), 404, 'not_found');
});

test('a Tenant never sees or changes another Tenant\'s floor', function () {
    $theirs = outlet(4);

    assertProblem(admin('GET', "outlets/{$theirs->id}/areas"), 404, 'not_found');
    assertProblem(admin('GET', "outlets/{$this->outlet->id}/tables", tenantId: 4), 404, 'not_found');
    assertProblem(admin('POST', "outlets/{$this->outlet->id}/areas", ['name' => 'Mine'], 4), 404, 'not_found');
});
