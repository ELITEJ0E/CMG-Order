<?php

namespace App\Http\Admin;

use App\Models\Outlet;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class OutletController
{
    /**
     * The Tenant's outlets.
     *
     * Every outlet, deactivated ones too, by code.
     */
    public function index(): AnonymousResourceCollection
    {
        return OutletResource::collection(Outlet::query()->orderBy('code')->get());
    }

    /**
     * Create an outlet.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /**
             * Unique in the Tenant: capital letters, digits and hyphens.
             *
             * @example MVM
             */
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()],
            /** @example Mid Valley Megamall */
            'name' => ['required', 'string', 'max:100'],
            /**
             * An IANA zone. `Asia/Kuala_Lumpur` when left out.
             *
             * @example Asia/Kuala_Lumpur
             */
            'timezone' => ['sometimes', 'string', 'timezone:all'],
        ]);

        $outlet = Outlet::query()->create($data);

        return (new OutletResource($outlet->refresh()))->response()->setStatusCode(201);
    }

    /**
     * An outlet.
     */
    public function show(Outlet $outlet): OutletResource
    {
        return new OutletResource($outlet);
    }

    /**
     * Change an outlet.
     *
     * Only the fields sent change. `active: false` deactivates it as DELETE does; `active: true` brings it back,
     * though its devices must be paired again.
     */
    public function update(Request $request, Outlet $outlet): OutletResource
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/D', $this->uniqueCode()->ignore($outlet)],
            'name' => ['sometimes', 'string', 'max:100'],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
            'active' => ['sometimes', 'boolean'],
            /**
             * The supplier it sells as (B14a): it offers full tax invoices while that supplier has `einvoicing` on.
             * Null to stop.
             *
             * @format uuid
             */
            'supplier_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('suppliers', 'id')->where('tenant_id', app(CurrentTenant::class)->id())],
        ]);

        $outlet->fill(Arr::except($data, ['active']))->save();

        if (array_key_exists('active', $data) && (bool) $data['active'] !== $outlet->active) {
            $data['active'] ? $outlet->activate() : $outlet->deactivate();
        }

        return new OutletResource($outlet);
    }

    /**
     * Deactivate an outlet.
     *
     * The outlet stays, with its counters and staff, but its devices are revoked at once and none can pair to it.
     */
    public function destroy(Outlet $outlet): OutletResource
    {
        if ($outlet->active) {
            $outlet->deactivate();
        }

        return new OutletResource($outlet);
    }

    private function uniqueCode(): Unique
    {
        return Rule::unique('outlets', 'code')->where('tenant_id', app(CurrentTenant::class)->id());
    }
}
