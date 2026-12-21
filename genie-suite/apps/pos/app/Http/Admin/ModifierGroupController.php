<?php

namespace App\Http\Admin;

use App\Models\ModifierGroup;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

final class ModifierGroupController
{
    /**
     * The modifier groups.
     *
     * Every group, deactivated ones too, by code, each with its options.
     */
    public function index(): AnonymousResourceCollection
    {
        return ModifierGroupResource::collection(ModifierGroup::query()->with('options')->orderBy('code')->get());
    }

    /**
     * Create a modifier group.
     *
     * With no options: add them at `/modifier-groups/{group}/options`.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /**
             * Unique in the Tenant: capital letters, digits and hyphens.
             *
             * @example MOD-003
             */
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()],
            /** @example Side */
            'name' => ['required', 'string', 'max:50'],
            /** @example Side Upgrade */
            'full_name' => ['required', 'string', 'max:100'],
            /** The fewest choices, counting quantities. */
            'min' => ['required', 'integer', 'min:0', 'max:'.ModifierGroup::MAX_CHOICES],
            /** The most choices, counting quantities; at least `min` and at least 1. */
            'max' => ['required', 'integer', 'min:1', 'max:'.ModifierGroup::MAX_CHOICES, 'gte:min'],
            /** The popup's column, 1 to 4, left to right. */
            'slot' => ['required', 'integer', 'min:1', 'max:'.ModifierGroup::SLOTS],
            /** Offered on takeaway only; false when left out. */
            'takeaway_only' => ['sometimes', 'boolean'],
        ]);

        $group = ModifierGroup::query()->create($data);

        return (new ModifierGroupResource($group->refresh()->load('options')))->response()->setStatusCode(201);
    }

    /**
     * A modifier group.
     */
    public function show(ModifierGroup $modifierGroup): ModifierGroupResource
    {
        return new ModifierGroupResource($modifierGroup->load('options'));
    }

    /**
     * Change a modifier group.
     *
     * Only the fields sent change; `min` and `max` are checked together, with the stored one when only one is sent.
     * `active: false` deactivates it as DELETE does.
     */
    public function update(Request $request, ModifierGroup $modifierGroup): ModifierGroupResource
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()->ignore($modifierGroup)],
            'name' => ['sometimes', 'string', 'max:50'],
            'full_name' => ['sometimes', 'string', 'max:100'],
            'min' => ['sometimes', 'integer', 'min:0', 'max:'.ModifierGroup::MAX_CHOICES],
            'max' => ['sometimes', 'integer', 'min:1', 'max:'.ModifierGroup::MAX_CHOICES],
            'slot' => ['sometimes', 'integer', 'min:1', 'max:'.ModifierGroup::SLOTS],
            'takeaway_only' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ]);

        if (($data['max'] ?? $modifierGroup->max) < ($data['min'] ?? $modifierGroup->min)) {
            throw ValidationException::withMessages([array_key_exists('max', $data) ? 'max' : 'min' => 'The max must be at least the min.']);
        }

        $modifierGroup->fill($data)->save();

        return new ModifierGroupResource($modifierGroup->load('options'));
    }

    /**
     * Deactivate a modifier group.
     *
     * It stays on record, but no item offers it on the devices from their next sync.
     */
    public function destroy(ModifierGroup $modifierGroup): ModifierGroupResource
    {
        $modifierGroup->fill(['active' => false])->save();

        return new ModifierGroupResource($modifierGroup->load('options'));
    }

    private function uniqueCode(): Unique
    {
        return Rule::unique('modifier_groups', 'code')->where('tenant_id', app(CurrentTenant::class)->id());
    }
}
