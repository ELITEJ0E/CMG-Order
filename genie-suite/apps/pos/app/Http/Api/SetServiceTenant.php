<?php

namespace App\Http\Api;

use App\Tenancy\CurrentTenant;
use App\Tenancy\PosTenants;
use Closure;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes the Tenant that a service client names in `Genie-Tenant-Id` current for the request, once its Keycloak
 * Organization shows it is active with the `pos` entitlement. Each service client (the Back Office on the admin API,
 * the data pipeline on the pipeline API) is one client for every Tenant (ADR-044), so its token cannot say which
 * Tenant it acts for. The POS's version of the CDP's SetApiTenant.
 */
final class SetServiceTenant
{
    public const HEADER = 'Genie-Tenant-Id';

    public function __construct(private readonly PosTenants $tenants, private readonly CurrentTenant $tenant) {}

    /**
     * @throws ApiProblem
     * @throws TenantDirectoryUnavailable
     */
    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->headers->get(self::HEADER);

        if (! is_string($header) || preg_match('/^[1-9]\d{0,17}$/', $header) !== 1) {
            throw new ApiProblem(400, 'invalid_request', 'Send the Tenant\'s ID in the Genie-Tenant-Id header.');
        }

        $tenantId = (int) $header;
        $this->tenants->entitled($tenantId);

        $this->tenant->set($tenantId);
        Context::add('tenant_id', $tenantId);

        return $next($request);
    }
}
