<?php

namespace App\Support;

use Genie\Auth\Access\Entitlement;
use Genie\Auth\GenieAuthServiceProvider;
use Genie\Auth\Identity;
use Illuminate\Http\Request;

/**
 * What the signed-in merchant's Tenant pays for (ADR-021): its Keycloak Organization's entitlements in SSO, and
 * outside it the Dashboard, with the CDP when dashboard.local_cdp is on.
 */
final class TenantPlan
{
    /**
     * @return list<string>
     */
    public static function entitlements(Request $request): array
    {
        if (! GenieAuthServiceProvider::sso()) {
            return config('dashboard.local_cdp')
                ? [Entitlement::Dashboard->value, Entitlement::Cdp->value]
                : [Entitlement::Dashboard->value];
        }

        return Identity::current($request)?->entitlements ?? [];
    }
}
