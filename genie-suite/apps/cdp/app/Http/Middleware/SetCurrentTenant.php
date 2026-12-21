<?php

namespace App\Http\Middleware;

use App\Tenancy\CurrentTenant;
use Closure;
use Genie\Auth\Identity;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes the signed-in user's Tenant current for the request. It runs before route model binding, so a Member in the
 * URL is looked up within that Tenant only.
 */
final class SetCurrentTenant
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenant->set(Identity::current($request)?->tenantId);

        return $next($request);
    }
}
