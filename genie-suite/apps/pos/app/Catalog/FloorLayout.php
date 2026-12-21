<?php

namespace App\Catalog;

use App\Domain\Order\OrderStatus;
use App\Domain\Table\FloorBoard;
use App\Domain\Table\TableShape;
use App\Http\Api\ApiProblem;
use App\Models\Area;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The till's floor editor (§4.6) saving an outlet's whole floor plan at once: its areas in order, each with its
 * tables in order. An area or table with an ID is the outlet's; one with none is new, or takes back the outlet's
 * area or table of that name when the floor does not name that one by ID (a table removed and added again keeps its
 * record and its orders' history). One the outlet has but the floor leaves out is deactivated, as the admin API's
 * DELETE does: never while an open order is at the table.
 *
 * The save is against the floor the editor started from (`floor_version`): a floor changed since is refused, so one
 * device never overwrites another's edit unseen. Every write is one transaction that raises the catalogue revision
 * once, and names may move between tables within it (their uniqueness is checked as it commits).
 */
final readonly class FloorLayout
{
    public function __construct(
        private CatalogRevision $revision,
        private TerminalCatalog $catalog,
    ) {}

    /**
     * @param  list<array{id: string|null, name: string, tables: list<array{id: string|null, name: string, seats: int, shape: string, x: int, y: int, rotation: int}>}>  $areas
     * @return array{floor_version: string, catalog_version: string, areas: list<array<string, mixed>>}
     *
     * @throws ApiProblem 409 `floor_changed`, 409 `table_in_use`
     * @throws ValidationException
     */
    public function save(Outlet $outlet, string $floorVersion, array $areas): array
    {
        DB::transaction(function () use ($outlet, $floorVersion, $areas): void {
            // One save at a time per outlet, each against the floor the one before it left.
            Outlet::query()->whereKey($outlet->id)->lockForUpdate()->first();
            if ($this->catalog->floor($outlet)['floor_version'] !== $floorVersion) {
                throw new ApiProblem(409, 'floor_changed', 'The floor plan changed since the editor read it: read the catalogue again and redo the edit.');
            }

            $outletAreas = Area::query()->where('outlet_id', $outlet->id)->get()->keyBy('id');
            $outletTables = Table::query()->where('outlet_id', $outlet->id)->get()->keyBy('id');
            $areaRecords = $this->records($outletAreas, $areas, 'areas.%d', 'area');
            $tables = array_merge(...array_map(
                fn (array $area, int $index) => array_map(fn (array $table, int $position) => [...$table, 'path' => "areas.{$index}.tables.{$position}"], $area['tables'], array_keys($area['tables'])),
                $areas,
                array_keys($areas),
            ) ?: [[]]);
            $tableRecords = $this->records($outletTables, $tables, '%s', 'table');
            $this->checkPlaces($tables);
            $this->checkLeftOut($outletTables, $tableRecords);

            DB::statement('SET CONSTRAINTS areas_outlet_id_name_unique, tables_outlet_id_name_unique DEFERRED');
            $this->revision->batch(function () use ($outlet, $areas, $areaRecords, $tables, $tableRecords, $outletAreas, $outletTables): void {
                $tableIndex = 0;
                foreach ($areas as $index => $area) {
                    $record = $areaRecords[$index] ?? (new Area)->forceFill(['outlet_id' => $outlet->id]);
                    $record->fill(['name' => $area['name'], 'sort' => $index, 'active' => true])->save();

                    foreach (array_keys($area['tables']) as $position) {
                        $table = $tables[$tableIndex];
                        $tableRecord = $tableRecords[$tableIndex++] ?? (new Table)->forceFill(['outlet_id' => $outlet->id]);
                        $tableRecord->fill([
                            'area_id' => $record->id,
                            'name' => $table['name'],
                            'seats' => $table['seats'],
                            'shape' => $table['shape'],
                            'x' => $table['x'],
                            'y' => $table['y'],
                            'rotation' => $table['rotation'],
                            'sort' => $position,
                            'active' => true,
                        ])->save();
                    }
                }

                $this->deactivate($outletTables, $tableRecords);
                $this->deactivate($outletAreas, $areaRecords);
            });
        });

        $outlet->refresh();

        return [...$this->catalog->floor($outlet), 'catalog_version' => $this->catalog->of($outlet)['version']];
    }

    /**
     * The outlet's record each entry of the floor is, by its ID, or by its name when it has none and the floor names
     * that record by no ID; null for a new one. Refuses an ID not the outlet's or named twice, a name used twice, and
     * a name of a record the floor leaves out (an area or table taken off the floor keeps its name).
     *
     * @template T of Area|Table
     *
     * @param  Collection<string, T>  $outletRecords
     * @param  list<array<string, mixed>>  $entries  each with `id` and `name` (and, for tables, `path`)
     * @return array<int, T|null>
     *
     * @throws ValidationException
     */
    private function records(Collection $outletRecords, array $entries, string $path, string $what): array
    {
        $at = fn (int $index, string $field) => sprintf($path, $entries[$index]['path'] ?? $index).".{$field}";
        $problems = [];
        $named = [];

        foreach ($entries as $index => $entry) {
            if ($entry['id'] === null) {
                continue;
            }
            $id = strtolower($entry['id']);
            if (! $outletRecords->has($id)) {
                $problems[$at($index, 'id')] = "The outlet has no {$what} with this ID.";
            } elseif (isset($named[$id])) {
                $problems[$at($index, 'id')] = "The {$what} is on the floor twice.";
            }
            $named[$id] = true;
        }

        $byName = $outletRecords->reject(fn (Area|Table $record) => isset($named[$record->id]))->keyBy('name');
        $records = [];
        $names = [];
        foreach ($entries as $index => $entry) {
            $records[$index] = $entry['id'] === null ? $byName->pull($entry['name']) : $outletRecords->get(strtolower($entry['id']));

            if (isset($names[$entry['name']])) {
                $problems[$at($index, 'name')] = "Another {$what} of the floor is named {$entry['name']}.";
            }
            $names[$entry['name']] = true;
        }

        // A record the floor leaves out keeps its name.
        foreach ($entries as $index => $entry) {
            $holder = $byName->get($entry['name']);
            if ($holder !== null && $entry['id'] !== null) {
                $problems[$at($index, 'name')] ??= "{$entry['name']} is the name of a {$what} taken off the floor.";
            }
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        return $records;
    }

    /**
     * @param  list<array{shape: string, x: int, y: int, rotation: int, path: string}>  $tables
     *
     * @throws ValidationException
     */
    private function checkPlaces(array $tables): void
    {
        $problems = [];
        foreach ($tables as $table) {
            foreach (FloorBoard::problems(TableShape::from($table['shape']), $table['x'], $table['y'], $table['rotation']) as $field => $problem) {
                $problems["{$table['path']}.{$field}"] = $problem;
            }
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * A table the floor leaves out is not taken off it while an open order is at it: move the order first.
     *
     * @param  Collection<string, Table>  $outletTables
     * @param  array<int, Table|null>  $kept
     *
     * @throws ApiProblem 409 `table_in_use`
     */
    private function checkLeftOut(Collection $outletTables, array $kept): void
    {
        $leftOut = $this->leftOut($outletTables, $kept)->filter(fn (Table $table) => $table->active);
        $inUse = Order::query()
            ->whereIn('table_id', $leftOut->modelKeys())
            ->where('status', OrderStatus::Open)
            ->distinct()
            ->pluck('table_id');

        if ($inUse->isNotEmpty()) {
            $names = $leftOut->only($inUse->all())->pluck('name')->sort()->values()->all();

            throw new ApiProblem(409, 'table_in_use', 'An open order is at '.implode(', ', $names).': move it to another table first.', ['tables' => $names]);
        }
    }

    /**
     * @template T of Area|Table
     *
     * @param  Collection<string, T>  $outletRecords
     * @param  array<int, T|null>  $kept
     */
    private function deactivate(Collection $outletRecords, array $kept): void
    {
        foreach ($this->leftOut($outletRecords, $kept) as $record) {
            if ($record->active) {
                $record->fill(['active' => false])->save();
            }
        }
    }

    /**
     * @template T of Area|Table
     *
     * @param  Collection<string, T>  $outletRecords
     * @param  array<int, T|null>  $kept
     * @return Collection<string, T>
     */
    private function leftOut(Collection $outletRecords, array $kept): Collection
    {
        $keptIds = array_map(fn (Area|Table $record) => $record->id, array_filter($kept));

        return $outletRecords->except($keptIds);
    }
}
