<?php

namespace Genie\Auth\Tokens;

use Genie\Auth\Exceptions\InvalidServiceToken;
use Genie\Auth\Exceptions\IssuerUnavailable;
use Genie\Auth\Socialite\OidcProvider;
use Illuminate\Http\Request;

/**
 * A verified access token that Keycloak issued to another service by the client credentials grant: a trusted
 * backend calling this app's API, such as the Genie POS backend calling the CDP. It names the calling client, never
 * a user or a Tenant.
 */
final readonly class ServiceToken
{
    private function __construct(public string $clientId) {}

    /**
     * The token AuthenticateServiceClient verified for this request, or null outside it.
     */
    public static function current(Request $request): ?self
    {
        $token = $request->attributes->get(self::class);

        return $token instanceof self ? $token : null;
    }

    /**
     * @param  string  $audience  the audience this app's API answers to, e.g. `cdp-api`
     * @param  list<string>  $clients  the Keycloak clients allowed to call it
     *
     * @throws InvalidServiceToken
     * @throws IssuerUnavailable when Keycloak's keys cannot be fetched to check the token
     */
    public static function verify(string $jwt, OidcProvider $provider, string $audience, array $clients): self
    {
        if ($jwt === '') {
            throw new InvalidServiceToken('The access token is missing.');
        }

        try {
            $claims = SignedJwt::claims($jwt, $provider);
        } catch (UnverifiedJwt $exception) {
            throw new InvalidServiceToken('The access token could not be verified: '.$exception->getMessage(), previous: $exception);
        }

        $client = $claims['azp'] ?? null;

        match (true) {
            ($claims['iss'] ?? null) !== $provider->issuer() => throw new InvalidServiceToken('The access token is from another issuer.'),
            ($claims['typ'] ?? null) !== 'Bearer' => throw new InvalidServiceToken('The token is not an access token.'),
            ! is_int($claims['exp'] ?? null) => throw new InvalidServiceToken('The access token has no expiry.'),
            ! in_array($audience, (array) ($claims['aud'] ?? []), true) => throw new InvalidServiceToken('The access token is for another audience.'),
            ! is_string($client) || ! in_array($client, $clients, true) => throw new InvalidServiceToken('The access token is for a client that may not call this API.'),
            default => null,
        };

        return new self($client);
    }
}
