<?php

namespace Genie\Auth\Http;

use Closure;
use Genie\Auth\Identity;
use Genie\Auth\Sessions\SsoSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out an SSO session that Keycloak has logged out (back-channel logout) or that outlived the SSO lifetime.
 * The request then continues as a guest, so the app's own auth middleware sends the user to sign in again.
 */
final class EndRevokedSsoSessions
{
    public function __construct(private readonly SsoSessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Identity::current($request) !== null && ! $this->sessions->isActive($request->session())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $next($request);
    }
}
