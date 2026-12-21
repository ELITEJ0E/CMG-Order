<?php

namespace App\Http\Admin;

use App\Tenancy\CurrentTenant;
use App\Tenancy\PosTenants;

final class TenantController
{
    /**
     * The Tenant the request acts for.
     *
     * The Tenant named in `Genie-Tenant-Id`, as Keycloak describes it. A Back Office can call it to check its token,
     * the header and the Tenant's `pos` entitlement before anything else.
     */
    public function __invoke(PosTenants $tenants, CurrentTenant $current): array
    {
        $tenant = $tenants->entitled($current->id());

        return [
            /** @example 3 */
            'tenant_id' => $tenant->id,
            /** @example Hungry House */
            'name' => $tenant->name,
            /**
             * What the Tenant's Plan gives it, from its Keycloak Organization: `pos` always, and any of `dashboard`,
             * `cdp` and `mobile_app`.
             *
             * @example ["dashboard", "cdp", "mobile_app", "pos"]
             */
            'entitlements' => $tenant->entitlements,
        ];
    }
}
