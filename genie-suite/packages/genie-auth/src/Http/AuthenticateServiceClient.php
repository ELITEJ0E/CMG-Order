<?php

namespace Genie\Auth\Http;

use Closure;
use Genie\Auth\Exceptions\InvalidServiceToken;
use Genie\Auth\Exceptions\IssuerUnavailable;
use Genie\Auth\Socialite\OidcProviderFactory;
use Genie\Auth\Tokens\ServiceToken;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only with a bearer token Keycloak issued to an allowed service client, for this app's API
 * audience (config `genie-auth.service_tokens`). The verified token is on the request: ServiceToken::current().
 * The app renders the exceptions: InvalidServiceToken as 401, IssuerUnavailable as 503.
 *
 * The allowed clients are the middleware's parameters, so an app with several APIs lets each take only its own
 * client (`AuthenticateServiceClient::class.':genie-pos'`). Without parameters, they are the config's `clients`.
 */
final class AuthenticateServiceClient
{
    public function __construct(private readonly OidcProviderFactory $providers) {}

    /**
     * @throws InvalidServiceToken
     * @throws IssuerUnavailable
     */
    public function handle(Request $request, Closure $next, string ...$clients): Response
    {
        $audience = config('genie-auth.service_tokens.audience');

        if (! is_string($audience) || $audience === '') {
            throw new InvalidServiceToken('This app takes no service tokens.');
        }

        $token = ServiceToken::verify(
            (string) $request->bearerToken(),
            $this->providers->make($request),
            $audience,
            $clients !== [] ? $clients : array_values((array) config('genie-auth.service_tokens.clients', [])),
        );
        $request->attributes->set(ServiceToken::class, $token);

        return $next($request);
    }
}
