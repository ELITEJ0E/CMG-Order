<?php

namespace App\Customer\Api;

use App\Http\Api\ApiProblem;
use App\Tenancy\CurrentTenant;
use Closure;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Tenants\TenantDirectory;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes the Tenant that the caller names in `Genie-Tenant-Id` current for the request, once its Keycloak
 * Organization shows it is active with the CDP entitlement (slice 5, D2). Genie POS and the mini program backend are
 * each one service client for every Tenant, so their tokens cannot say which Tenant they act for.
 */
final class SetApiTenant
{
    public const HEADER = 'Genie-Tenant-Id';

    public function __construct(private readonly TenantDirectory $directory, private readonly CurrentTenant $tenant) {}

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

        if (! ($this->directory->find($tenantId)?->isEntitledTo(Entitlement::Cdp) ?? false)) {
            throw new ApiProblem(403, 'cdp_not_entitled', 'This Tenant does not have the CDP.');
        }

        $this->tenant->set($tenantId);
        Context::add('tenant_id', $tenantId);

        return $next($request);
    }
}
