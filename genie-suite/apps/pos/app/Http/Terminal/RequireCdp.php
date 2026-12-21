<?php

namespace App\Http\Terminal;

use App\Http\Api\ApiProblem;
use App\Tenancy\CurrentTenant;
use App\Tenancy\PosTenants;
use Closure;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The member routes (B11) only for a Tenant with the CDP (`cdp`): one without it calls no CDP. After AuthenticateDevice,
 * which set the Tenant.
 */
final class RequireCdp
{
    public function __construct(private readonly PosTenants $tenants, private readonly CurrentTenant $tenant) {}

    /**
     * @throws ApiProblem 403 `cdp_not_entitled`
     * @throws TenantDirectoryUnavailable
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->tenants->hasCdp($this->tenant->id())) {
            throw new ApiProblem(403, 'cdp_not_entitled', 'This Tenant does not have the CDP: its devices find and link no members.');
        }

        return $next($request);
    }
}
