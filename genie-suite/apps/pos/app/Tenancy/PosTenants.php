<?php

namespace App\Tenancy;

use App\Http\Api\ApiProblem;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Tenants\DirectoryTenant;
use Genie\Auth\Tenants\TenantDirectory;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;

/**
 * The Tenants the POS serves: only one that is active with the `pos` entitlement, as its Keycloak Organization says
 * (genie-auth's TenantDirectory, cached for 5 minutes). The admin API checks the Tenant the Back Office names; a
 * device's sign-in checks the device's Tenant, so a Tenant that loses the POS stops being served within 5 minutes.
 */
final class PosTenants
{
    public function __construct(private readonly TenantDirectory $directory) {}

    /**
     * The Tenant, when the POS serves it. A Tenant Keycloak does not know is refused the same way, so the answer says
     * nothing of which Tenants exist.
     *
     * @throws ApiProblem 403 `pos_not_entitled`
     * @throws TenantDirectoryUnavailable
     */
    public function entitled(int $tenantId): DirectoryTenant
    {
        $tenant = $this->directory->find($tenantId);

        if ($tenant === null || ! $tenant->isEntitledTo(Entitlement::Pos)) {
            throw new ApiProblem(403, 'pos_not_entitled', 'This Tenant does not have the POS.');
        }

        return $tenant;
    }

    /**
     * Whether the Tenant has the CDP (`cdp`): its devices find and sign up members, its orders take one, and its
     * sales go to the CDP (B11). Read from the same cached answer.
     *
     * @throws TenantDirectoryUnavailable
     */
    public function hasCdp(int $tenantId): bool
    {
        return $this->directory->find($tenantId)?->isEntitledTo(Entitlement::Cdp) ?? false;
    }
}
