<?php

namespace App\Support;

use Genie\Auth\Access\Entitlement;
use Illuminate\Http\Request;

/**
 * Whether the signed-in merchant has the CDP, which unlocks the Members and Loyalty pages.
 */
final class CdpAccess
{
    public static function granted(Request $request): bool
    {
        return in_array(Entitlement::Cdp->value, TenantPlan::entitlements($request), true);
    }
}
