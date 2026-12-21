<?php

namespace Genie\Auth\Http;

use Genie\Auth\Exceptions\InvalidLogoutToken;
use Genie\Auth\Sessions\LogoutToken;
use Genie\Auth\Sessions\SsoSessions;
use Genie\Auth\Socialite\OidcProviderFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Keycloak posts here when a user's Keycloak session ends: sign-out in another app, deactivation by an admin,
 * or a suspended Tenant. Every app session started from that Keycloak session is ended.
 */
final class BackchannelLogoutController
{
    public function __invoke(Request $request, OidcProviderFactory $providers, SsoSessions $sessions): Response|JsonResponse
    {
        try {
            $token = LogoutToken::verify($request->string('logout_token')->toString(), $providers->make($request));
        } catch (InvalidLogoutToken $exception) {
            Log::warning('Refused a back-channel logout', ['reason' => $exception->getMessage()]);

            return new JsonResponse(['error' => 'invalid_request', 'error_description' => $exception->getMessage()], 400, ['Cache-Control' => 'no-store']);
        }

        $ended = $sessions->revoke($token->sid, $token->subject);
        Log::info('Back-channel logout', ['sid' => $token->sid, 'subject' => $token->subject, 'sessions' => $ended]);

        return new Response('', 200, ['Cache-Control' => 'no-store']);
    }
}
