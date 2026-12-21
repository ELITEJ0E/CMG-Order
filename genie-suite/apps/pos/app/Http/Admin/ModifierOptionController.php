<?php

namespace App\Http\Admin;

use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class ModifierOptionController
{
    /**
     * A group's options.
     *
     * Every option, deactivated ones too, in order.
     */
    public function index(ModifierGroup $modifierGroup): AnonymousResourceCollection
    {
        return ModifierOptionResource::collection($modifierGroup->options);
    }

    /**
     * Add an option to a group.
     *
     * At the end of the group unless `sort` says where.
     */
    public function store(Request $request, ModifierGroup $modifierGroup): JsonResponse
    {
        $data = $request->validate([
            /**
             * Unique in the group: capital letters, digits and hyphens.
             *
             * @example MOD-003-02
             */
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode($modifierGroup)],
            /** @example Upgrade to Large Fries */
            'name' => ['required', 'string', 'max:100'],
            /**
             * Sen, on top of the item's.
             *
             * @example 350
             */
            'price' => ['required', 'integer', 'min:0', 'max:10000000'],
            /** Chosen when the popup opens; false when left out. */
            'is_default' => ['sometimes', 'boolean'],
            /** Can be chosen more than once; false when left out. */
            'takes_quantity' => ['sometimes', 'boolean'],
            /** Lower first; after the group's last when left out. */
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ]);

        $data['sort'] ??= (int) ModifierOption::query()->where('modifier_group_id', $modifierGroup->id)->max('sort') + 1;
        $option = $modifierGroup->options()->create($data);

        return (new ModifierOptionResource($option->refresh()))->response()->setStatusCode(201);
    }

    /**
     * Change an option.
     *
     * Only the fields sent change. A sold line keeps the price it was sold at. `active: false` deactivates it as
     * DELETE does.
     */
    public function update(Request $request, ModifierGroup $modifierGroup, ModifierOption $option): ModifierOptionResource
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode($modifierGroup)->ignore($option)],
            'name' => ['sometimes', 'string', 'max:100'],
            'price' => ['sometimes', 'integer', 'min:0', 'max:10000000'],
            'is_default' => ['sometimes', 'boolean'],
            'takes_quantity' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $option->fill($data)->save();

        return new ModifierOptionResource($option);
    }

    /**
     * Deactivate an option.
     *
     * It stays on record, but is offered no more, nor chosen by default, from the devices' next sync.
     */
    public function destroy(ModifierGroup $modifierGroup, ModifierOption $option): ModifierOptionResource
    {
        $option->fill(['active' => false])->save();

        return new ModifierOptionResource($option);
    }

    private function uniqueCode(ModifierGroup $group): Unique
    {
        return Rule::unique('modifier_options', 'code')->where('modifier_group_id', $group->id);
    }
}
