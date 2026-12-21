<?php

namespace App\Http\Admin;

use App\Domain\Table\FloorBoard;
use App\Domain\Table\TableShape;
use App\Models\Outlet;
use App\Models\Table;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

final class TableController
{
    /**
     * An outlet's tables.
     *
     * Every table, deactivated ones too, of every area.
     */
    public function index(Outlet $outlet): AnonymousResourceCollection
    {
        return TableResource::collection($outlet->tables()->orderBy('sort')->orderBy('name')->get());
    }

    /**
     * Place a table.
     *
     * On the area's board: its top left corner on the 24 px grid, and the whole table on the 1600 × 1100 board.
     * Tables may overlap: the floor plan's editor keeps them apart.
     */
    public function store(Request $request, Outlet $outlet): JsonResponse
    {
        $data = $request->validate([
            /** One of the outlet's areas. */
            'area_id' => ['required', 'uuid', $this->area($outlet)],
            /**
             * Unique in the outlet.
             *
             * @example T3
             */
            'name' => ['required', 'string', 'max:20', $this->uniqueName($outlet)],
            /** @example 4 */
            'seats' => ['required', 'integer', 'min:1', 'max:'.Table::MAX_SEATS],
            /** Square for 2 seats, circle for 3 or 4, long for more when left out. */
            'shape' => ['sometimes', Rule::enum(TableShape::class)],
            /**
             * Its top left corner from the board's left, in px.
             *
             * @example 336
             */
            'x' => ['required', 'integer'],
            /** @example 48 */
            'y' => ['required', 'integer'],
            /** 0, or 90 for a long table stood up; 0 when left out. */
            'rotation' => ['sometimes', 'integer'],
            /** Lower first; after the outlet's last when left out. */
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);

        $data['shape'] ??= TableShape::forSeats($data['seats'])->value;
        $data['sort'] ??= (int) $outlet->tables()->max('sort') + 1;
        $table = $outlet->tables()->make($data);
        $this->checkPlace($table);
        $table->save();

        return (new TableResource($table->refresh()))->response()->setStatusCode(201);
    }

    /**
     * Change or move a table.
     *
     * Only the fields sent change; the table must still fit the board. `active: false` deactivates it as DELETE does.
     */
    public function update(Request $request, Outlet $outlet, Table $table): TableResource
    {
        $data = $request->validate([
            'area_id' => ['sometimes', 'uuid', $this->area($outlet)],
            'name' => ['sometimes', 'string', 'max:20', $this->uniqueName($outlet)->ignore($table)],
            'seats' => ['sometimes', 'integer', 'min:1', 'max:'.Table::MAX_SEATS],
            'shape' => ['sometimes', Rule::enum(TableShape::class)],
            'x' => ['sometimes', 'integer'],
            'y' => ['sometimes', 'integer'],
            'rotation' => ['sometimes', 'integer'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $table->fill($data);
        $this->checkPlace($table);
        $table->save();

        return new TableResource($table);
    }

    /**
     * Deactivate a table.
     *
     * It stays on record, but is off the devices' floor plan from their next sync.
     */
    public function destroy(Outlet $outlet, Table $table): TableResource
    {
        $table->fill(['active' => false])->save();

        return new TableResource($table);
    }

    /** @throws ValidationException */
    private function checkPlace(Table $table): void
    {
        $problems = FloorBoard::problems($table->shape, $table->x, $table->y, $table->rotation);

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    private function area(Outlet $outlet): Exists
    {
        return Rule::exists('areas', 'id')->where('outlet_id', $outlet->id);
    }

    private function uniqueName(Outlet $outlet): Unique
    {
        return Rule::unique('tables', 'name')->where('outlet_id', $outlet->id);
    }
}
