<?php

namespace App\Http\Admin;

use App\Domain\Staff\Role;
use App\Http\Api\PinInput;
use App\Http\Api\RespondsWithProblem;
use App\Models\Staff;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

final class StaffController
{
    /**
     * The Tenant's POS staff.
     *
     * Every staff member, deactivated ones too, by code.
     */
    public function index(): AnonymousResourceCollection
    {
        return StaffResource::collection(Staff::query()->with('outlets')->orderBy('code')->get());
    }

    /**
     * Create a staff member.
     *
     * With the outlets they work at and their first PIN, which they can change on a device.
     */
    #[RespondsWithProblem(422, 'pin_not_six_digits', 'The PIN is not exactly 6 digits.')]
    #[RespondsWithProblem(422, 'pin_all_same_digit', 'The PIN is one digit six times.')]
    #[RespondsWithProblem(422, 'pin_sequential', 'The PIN is a straight run of digits, up or down.')]
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /**
             * Unique in the Tenant: capital letters, digits and hyphens.
             *
             * @example HH-0142
             */
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()],
            /** @example Aisyah Rahman */
            'name' => ['required', 'string', 'max:100'],
            /** @example Aisyah R. */
            'short_name' => ['required', 'string', 'max:30'],
            'role' => ['required', Rule::enum(Role::class)],
            /**
             * The outlets they work at: at least one of the Tenant's.
             *
             * @var list<string>
             */
            'outlet_ids' => ['required', 'array', 'min:1'],
            'outlet_ids.*' => ['bail', 'uuid', 'distinct', $this->outlet()],
            /**
             * 6 digits, not one digit six times, not a straight run (resources/contracts/rules/pins.json).
             *
             * @example 142142
             */
            'pin' => ['required', 'string'],
        ]);
        $pin = PinInput::from('pin', $data['pin']);

        $staff = DB::transaction(function () use ($data, $pin): Staff {
            $staff = new Staff(Arr::only($data, ['code', 'name', 'short_name', 'role']));
            $staff->setPin($pin);
            $staff->save();
            $staff->assignOutlets($data['outlet_ids']);

            return $staff;
        });

        return (new StaffResource($staff->refresh()->load('outlets')))->response()->setStatusCode(201);
    }

    /**
     * A staff member.
     */
    public function show(Staff $staff): StaffResource
    {
        return new StaffResource($staff->load('outlets'));
    }

    /**
     * Change a staff member.
     *
     * Only the fields sent change; `outlet_ids` replaces the list. `active: false` deactivates them as DELETE does.
     * Their PIN has its own endpoint.
     */
    public function update(Request $request, Staff $staff): StaffResource
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()->ignore($staff)],
            'name' => ['sometimes', 'string', 'max:100'],
            'short_name' => ['sometimes', 'string', 'max:30'],
            'role' => ['sometimes', Rule::enum(Role::class)],
            /** @var list<string> */
            'outlet_ids' => ['sometimes', 'array', 'min:1'],
            'outlet_ids.*' => ['bail', 'uuid', 'distinct', $this->outlet()],
            'active' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($staff, $data): void {
            $staff->fill(Arr::only($data, ['code', 'name', 'short_name', 'role']));

            if (array_key_exists('active', $data)) {
                $staff->active = (bool) $data['active'];
            }

            $staff->save();

            if (array_key_exists('outlet_ids', $data)) {
                $staff->assignOutlets($data['outlet_ids']);
            }
        });

        return new StaffResource($staff->load('outlets'));
    }

    /**
     * Deactivate a staff member.
     *
     * They stay on record, but devices drop them at their next sync, so they can no longer sign in.
     */
    public function destroy(Staff $staff): StaffResource
    {
        $staff->forceFill(['active' => false])->save();

        return new StaffResource($staff->load('outlets'));
    }

    private function uniqueCode(): Unique
    {
        return Rule::unique('staff', 'code')->where('tenant_id', app(CurrentTenant::class)->id());
    }

    private function outlet(): Exists
    {
        return Rule::exists('outlets', 'id')->where('tenant_id', app(CurrentTenant::class)->id());
    }
}
