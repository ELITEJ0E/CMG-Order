<?php

namespace App\Http\Terminal;

use App\Catalog\FloorLayout;
use App\Devices\CurrentDevice;
use App\Domain\Staff\Permission;
use App\Domain\Sync\Approval;
use App\Domain\Table\TableShape;
use App\Http\Api\RespondsWithProblem;
use App\Models\Table;
use App\Staff\ManagerApproval;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class FloorController
{
    /**
     * Save the floor plan.
     *
     * The till's floor editor saves the outlet's whole floor at once (§4.6): its areas in order, each with its tables
     * in order. An area or table with an `id` is the outlet's; one with none is new (or takes back the outlet's one
     * of that name the floor does not name by ID). One the outlet has but the floor leaves out is taken off it; a
     * table only once no open order is at it. Send the catalogue's `floor_version` the editor started from: a floor
     * changed since is `floor_changed`. A manager saves it: `staff_id` holds `edit_floor_plan`, or `approval` is a
     * manager's PIN for it. The answer is the floor as the catalogue now has it, with the new `floor_version` and
     * `catalog_version`; the outlet's devices are nudged to read the catalogue again.
     *
     * @response array{floor_version: string, catalog_version: string, areas: list<array{id: string, name: string, tables: list<array{id: string, name: string, seats: int, shape: string, x: int, y: int, rotation: int}>}>}
     */
    #[RespondsWithProblem(403, 'manager_approval_required', 'Neither `staff_id` nor the approver is an active manager of the outlet who may edit the floor plan.')]
    #[RespondsWithProblem(409, 'floor_changed', 'The floor plan changed since `floor_version`: read the catalogue again and redo the edit.')]
    #[RespondsWithProblem(409, 'table_in_use', 'A table the floor leaves out has an open order (`tables` names them): move it first.')]
    #[RespondsWithProblem(409, 'training_mode', 'The counter is in training mode: end training first.')]
    public function update(Request $request, CurrentDevice $device, FloorLayout $floor): JsonResponse
    {
        $data = $request->validate([
            /**
             * The staff member signed in on the device, who saves the floor.
             *
             * @format uuid
             */
            'staff_id' => ['required', 'uuid'],
            /** A manager's PIN on the device, when `staff_id` may not edit the floor plan. */
            'approval' => ['nullable', 'array:staff_id,permission'],
            /** @format uuid */
            'approval.staff_id' => ['required_with:approval', 'uuid'],
            /** @var 'edit_floor_plan' */
            'approval.permission' => ['required_with:approval', Rule::in([Permission::EditFloorPlan->value])],
            /** The catalogue's `floor_version` the editor started from. */
            'floor_version' => ['required', 'string', 'size:64'],
            /** The areas in order: each a board of 1600 × 1100 px. */
            'areas' => ['present', 'array', 'max:50'],
            /**
             * The outlet's area, or null for a new one.
             *
             * @format uuid
             */
            'areas.*.id' => ['present', 'nullable', 'uuid'],
            /**
             * Unique in the outlet.
             *
             * @example Main Hall
             */
            'areas.*.name' => ['required', 'string', 'min:1', 'max:50'],
            /** Its tables in order. */
            'areas.*.tables' => ['present', 'array', 'max:200'],
            /**
             * The outlet's table, or null for a new one.
             *
             * @format uuid
             */
            'areas.*.tables.*.id' => ['present', 'nullable', 'uuid'],
            /**
             * Unique in the outlet.
             *
             * @example T3
             */
            'areas.*.tables.*.name' => ['required', 'string', 'min:1', 'max:20'],
            /** @example 4 */
            'areas.*.tables.*.seats' => ['required', 'integer', 'min:1', 'max:'.Table::MAX_SEATS],
            'areas.*.tables.*.shape' => ['required', Rule::enum(TableShape::class)],
            /**
             * Its top left corner from the board's left, in px, on the 24 px grid.
             *
             * @example 336
             */
            'areas.*.tables.*.x' => ['required', 'integer'],
            /** @example 48 */
            'areas.*.tables.*.y' => ['required', 'integer'],
            /** 0, or 90 for a long table stood up. */
            'areas.*.tables.*.rotation' => ['required', 'integer'],
        ]);

        $outlet = $device->get()->outlet;
        $approval = isset($data['approval']) ? new Approval($data['approval']['staff_id'], Permission::from($data['approval']['permission'])) : null;
        ManagerApproval::assert($outlet->id, $data['staff_id'], $approval, Permission::EditFloorPlan, 'Saving the floor plan needs a manager: their PIN, as the approval for edit_floor_plan.');

        $areas = array_map(fn (array $area) => [
            'id' => $area['id'],
            'name' => $area['name'],
            'tables' => array_map(fn (array $table) => [
                'id' => $table['id'],
                'name' => $table['name'],
                'seats' => (int) $table['seats'],
                'shape' => $table['shape'],
                'x' => (int) $table['x'],
                'y' => (int) $table['y'],
                'rotation' => (int) $table['rotation'],
            ], array_values($area['tables'])),
        ], array_values($data['areas']));

        return new JsonResponse($floor->save($outlet, $data['floor_version'], $areas));
    }
}
