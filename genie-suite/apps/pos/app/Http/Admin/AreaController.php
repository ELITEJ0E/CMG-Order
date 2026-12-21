<?php

namespace App\Http\Admin;

use App\Models\Area;
use App\Models\Outlet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class AreaController
{
    /**
     * An outlet's floor areas.
     *
     * Every area, deactivated ones too, in the order the floor plan's tabs show them.
     */
    public function index(Outlet $outlet): AnonymousResourceCollection
    {
        return AreaResource::collection($outlet->areas()->orderBy('sort')->orderBy('name')->get());
    }

    /**
     * Create an area.
     *
     * After the outlet's last unless `sort` says where.
     */
    public function store(Request $request, Outlet $outlet): JsonResponse
    {
        $data = $request->validate([
            /**
             * Unique in the outlet.
             *
             * @example Main Hall
             */
            'name' => ['required', 'string', 'max:50', $this->uniqueName($outlet)],
            /** Lower first; after the outlet's last when left out. */
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);

        $data['sort'] ??= (int) $outlet->areas()->max('sort') + 1;
        $area = $outlet->areas()->create($data);

        return (new AreaResource($area->refresh()))->response()->setStatusCode(201);
    }

    /**
     * Change an area.
     *
     * Only the fields sent change. `active: false` deactivates it as DELETE does.
     */
    public function update(Request $request, Outlet $outlet, Area $area): AreaResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:50', $this->uniqueName($outlet)->ignore($area)],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $area->fill($data)->save();

        return new AreaResource($area);
    }

    /**
     * Deactivate an area.
     *
     * It stays on record with its tables, but they are off the devices from their next sync.
     */
    public function destroy(Outlet $outlet, Area $area): AreaResource
    {
        $area->fill(['active' => false])->save();

        return new AreaResource($area);
    }

    private function uniqueName(Outlet $outlet): Unique
    {
        return Rule::unique('areas', 'name')->where('outlet_id', $outlet->id);
    }
}
