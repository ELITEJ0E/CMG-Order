<?php

namespace Genie\Auth\Tokens;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/**
 * An access token for one of the app's Keycloak service accounts (the client-credentials grant): the CDP's and the
 * POS's `*-admin` reading Organizations, the POS's `genie-pos` calling the CDP.
 *
 * The token is cached under the caller's key until 30 seconds before it expires. A caller that gets a 401 with it
 * (revoked, or expired early) forgets it and asks once more.
 */
final class ClientCredentialsToken
{
    public function __construct(
        private readonly Factory $http,
        private readonly Repository $cache,
        private readonly string $tokenUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $cacheKey,
        private readonly int $timeout = 5,
    ) {}

    /**
     * The token endpoint of a Keycloak realm, from its issuer: `{issuer}/protocol/openid-connect/token`.
     */
    public static function tokenUrl(string $issuer): string
    {
        return rtrim($issuer, '/').'/protocol/openid-connect/token';
    }

    /**
     * @throws TokenUnavailable
     */
    public function get(): string
    {
        $cached = $this->cache->get($this->cacheKey);

        if (is_string($cached)) {
            return $cached;
        }

        try {
            $response = $this->http->asForm()->acceptJson()->timeout($this->timeout)->post($this->tokenUrl, [
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ]);
        } catch (ConnectionException $exception) {
            throw new TokenUnavailable('Keycloak is unreachable: '.$exception->getMessage(), previous: $exception);
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token)) {
            throw new TokenUnavailable("Keycloak refused the service account {$this->clientId} ({$response->status()}).");
        }

        $this->cache->put($this->cacheKey, $token, max(1, (int) $response->json('expires_in', 60) - 30));

        return $token;
    }

    public function forget(): void
    {
        $this->cache->forget($this->cacheKey);
    }
}
