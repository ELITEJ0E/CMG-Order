<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Consumer\ConsumerClient;
use App\Http\Api\ApiProblem;
use App\Tenancy\CurrentTenant;
use Closure;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Tenants\TenantDirectory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses the mobile app's backend for a Tenant that does not have the mobile app (R9). The mini program is part of
 * the CDP, so it needs only the CDP entitlement, which SetApiTenant checked first.
 */
final class RequireMobileAppEntitlement
{
    public function __construct(private readonly TenantDirectory $directory, private readonly CurrentTenant $tenant) {}

    /**
     * @throws ApiProblem
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (ConsumerClient::of($request) === ConsumerClient::MobileApp && ! ($this->directory->find($this->tenant->id())?->isEntitledTo(Entitlement::MobileApp) ?? false)) {
            throw new ApiProblem(403, 'mobile_app_not_entitled', 'This Tenant does not have the mobile app.');
        }

        return $next($request);
    }
}
