<?php

namespace App\Http\Middleware;

use Closure;
use Genie\Auth\Http\SsoController;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In SSO mode the Fortify routes stay registered (Wayfinder output stays the same in both modes),
 * but Keycloak owns sign-in, passwords and 2FA: login goes to the SSO redirect, logout ends
 * the Keycloak session, and the rest are not found.
 */
final class RouteFortifyThroughSso
{
    public function handle(Request $request, Closure $next): Response
    {
        return match ($request->route()?->getName()) {
            'login' => $request->isMethod('GET') ? redirect()->route('genie-auth.redirect') : abort(404),
            'logout' => app(SsoController::class)->logout($request),
            default => abort(404),
        };
    }
}
