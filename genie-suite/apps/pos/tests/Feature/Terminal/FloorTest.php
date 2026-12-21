<?php

use App\Domain\Staff\Role;
use App\Models\Area;
use App\Models\Item;
use App\Models\Table;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * The till's floor editor (B9): PUT /floor saves the outlet's whole floor plan against the catalogue's
 * `floor_version`. The admin API's own floor plan routes are tests/Feature/Admin/FloorTest.php.
 */

beforeEach(function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    $this->t1 = floorTable($this->outlet, 'T1', 2);
    $this->t2 = floorTable($this->outlet, 'T2', 4);
});

/** The floor as the catalogue gives it now: its version and areas. */
function catalogFloor(string $token): array
{
    $catalog = terminal('GET', 'catalog', $token)->assertOk()->json();

    return ['floor_version' => $catalog['floor_version'], 'areas' => $catalog['areas'], 'version' => $catalog['version']];
}

/** PUT /floor of the areas, against the version, by the staff member. */
function saveFloor(string $token, string $staffId, string $floorVersion, array $areas, ?array $approval = null): TestResponse
{
    return terminal('PUT', 'floor', $token, ['staff_id' => $staffId, 'approval' => $approval, 'floor_version' => $floorVersion, 'areas' => $areas]);
}

function revision(string $outletId): int
{
    return (int) DB::table('outlets')->where('id', $outletId)->value('catalog_revision');
}

test('a manager saves the floor: tables moved, renamed, added and taken off, an area added, the revision raised once', function () {
    $floor = catalogFloor($this->token);
    $before = revision($this->outlet->id);
    [$t1, $t2] = $floor['areas'][0]['tables'];

    $response = saveFloor($this->token, $this->farid->id, $floor['floor_version'], [
        [...$floor['areas'][0], 'tables' => [
            [...$t2, 'name' => 'T2A', 'x' => 480],
            ['id' => null, 'name' => 'T5', 'seats' => 6, 'shape' => 'long', 'x' => 48, 'y' => 480, 'rotation' => 90],
        ]],
        ['id' => null, 'name' => 'Outdoor', 'tables' => [
            ['id' => null, 'name' => 'O1', 'seats' => 2, 'shape' => 'square', 'x' => 48, 'y' => 48, 'rotation' => 0],
        ]],
    ])->assertOk();

    $after = catalogFloor($this->token);
    expect($response->json())->toBe(['floor_version' => $after['floor_version'], 'areas' => $after['areas'], 'catalog_version' => $after['version']])
        ->and($after['floor_version'])->not->toBe($floor['floor_version'])
        ->and(revision($this->outlet->id))->toBe($before + 1)
        ->and(array_column($after['areas'], 'name'))->toBe(['Main Hall', 'Outdoor'])
        ->and(array_column($after['areas'][0]['tables'], 'name'))->toBe(['T2A', 'T5'])
        ->and($after['areas'][0]['tables'][0])->toMatchArray(['id' => $t2['id'], 'x' => 480])
        ->and(CurrentTenant::run(3, fn () => Table::query()->findOrFail($t1['id'])->active))->toBeFalse();
});

test('a cashier saves with a manager\'s approval, not without', function () {
    $floor = catalogFloor($this->token);

    assertProblem(saveFloor($this->token, $this->aisyah->id, $floor['floor_version'], $floor['areas']), 403, 'manager_approval_required');
    saveFloor($this->token, $this->aisyah->id, $floor['floor_version'], $floor['areas'], ['staff_id' => $this->farid->id, 'permission' => 'edit_floor_plan'])
        ->assertOk()
        ->assertJsonPath('floor_version', $floor['floor_version']);
});

test('a save against a floor changed since is floor_changed', function () {
    $floor = catalogFloor($this->token);
    floorTable($this->outlet, 'T9');

    assertProblem(saveFloor($this->token, $this->farid->id, $floor['floor_version'], $floor['areas']), 409, 'floor_changed');
});

test('a menu change leaves the floor version as it is', function () {
    $floor = catalogFloor($this->token);
    importCatalog(['categories' => [['code' => 'SIDES', 'name' => 'Sides']]]);

    expect(catalogFloor($this->token))->floor_version->toBe($floor['floor_version'])->version->not->toBe($floor['version']);
});

test('a table removed and added again by name keeps its record; names may swap', function () {
    $floor = catalogFloor($this->token);
    [$t1, $t2] = $floor['areas'][0]['tables'];

    saveFloor($this->token, $this->farid->id, $floor['floor_version'], [[...$floor['areas'][0], 'tables' => [
        [...$t1, 'name' => 'T2'],
        [...$t2, 'name' => 'T1'],
    ]]])->assertOk();
    $floor = catalogFloor($this->token);
    saveFloor($this->token, $this->farid->id, $floor['floor_version'], [[...$floor['areas'][0], 'tables' => [
        [...$floor['areas'][0]['tables'][0], 'id' => null],
    ]]])->assertOk();

    expect(catalogFloor($this->token)['areas'][0]['tables'])->sequence(fn ($table) => $table->toMatchArray(['id' => $t1['id'], 'name' => 'T2']));
});

test('a duplicate name, an off-board place or another outlet\'s ID is refused', function (Closure $edit, string $field) {
    $floor = catalogFloor($this->token);
    $areas = $edit($floor['areas'], floorTable(outlet(attributes: ['code' => 'KLCC', 'name' => 'Suria KLCC']), 'K1'));

    assertProblem(saveFloor($this->token, $this->farid->id, $floor['floor_version'], $areas), 422, 'validation_failed')->assertJsonValidationErrors($field);
})->with([
    'two tables named T1' => [fn (array $areas) => [[...$areas[0], 'tables' => [$areas[0]['tables'][0], [...$areas[0]['tables'][1], 'name' => 'T1']]]], 'areas.0.tables.1.name'],
    'two areas named alike' => [fn (array $areas) => [$areas[0], ['id' => null, 'name' => 'Main Hall', 'tables' => []]], 'areas.1.name'],
    'a table off the board' => [fn (array $areas) => [[...$areas[0], 'tables' => [[...$areas[0]['tables'][0], 'x' => 1560]]]], 'areas.0.tables.0.x'],
    'a table turned 45 degrees' => [fn (array $areas) => [[...$areas[0], 'tables' => [[...$areas[0]['tables'][0], 'rotation' => 45]]]], 'areas.0.tables.0.rotation'],
    'another outlet\'s table' => [fn (array $areas, Table $elsewhere) => [[...$areas[0], 'tables' => [[...$areas[0]['tables'][0], 'id' => $elsewhere->id]]]], 'areas.0.tables.0.id'],
    'a renamed table taking a removed one\'s name' => [fn (array $areas) => [[...$areas[0], 'tables' => [[...$areas[0]['tables'][0], 'name' => 'T2']]]], 'areas.0.tables.0.name'],
    'seats over the most' => [fn (array $areas) => [[...$areas[0], 'tables' => [[...$areas[0]['tables'][0], 'seats' => 100]]]], 'areas.0.tables.0.seats'],
]);

test('a table with an open order is not taken off the floor: table_in_use', function () {
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    sendCommands($this->token, dineInWith(1, (string) Str::uuid7(), $this->t1->id, [soldLine($wedges)]))->assertOk();
    $floor = catalogFloor($this->token);

    assertProblem(saveFloor($this->token, $this->farid->id, $floor['floor_version'], [[...$floor['areas'][0], 'tables' => [$floor['areas'][0]['tables'][1]]]]), 409, 'table_in_use')
        ->assertJsonPath('tables', ['T1']);
    expect(CurrentTenant::run(3, fn () => [Table::query()->where('active', true)->count(), Area::query()->count()]))->toBe([2, 1]);
});
