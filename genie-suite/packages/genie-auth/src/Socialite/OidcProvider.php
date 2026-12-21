<?php

namespace Genie\Auth\Socialite;

use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use GuzzleHttp\RequestOptions;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Laravel\Socialite\Two\AbstractProvider;
use RuntimeException;

/**
 * Authorization code flow with PKCE against any OIDC issuer, configured from its discovery document.
 *
 * Tokens come straight from the token endpoint over TLS, so their claims are read without
 * checking signatures (OIDC Core 3.1.3.7). Never decode a token received any other way with this class;
 * tokens pushed to the app (back-channel logout) are verified against signingKeys().
 */
final class OidcProvider extends AbstractProvider
{
    protected $scopes = ['openid', 'profile', 'email'];

    protected $scopeSeparator = ' ';

    protected $usesPKCE = true;

    /** @var array<string, mixed>|null */
    private ?array $discovery = null;

    public function __construct(
        Request $request,
        string $clientId,
        string $clientSecret,
        string $redirectUrl,
        private readonly string $issuer,
        private readonly Repository $cache,
        private readonly int $discoveryCacheSeconds,
    ) {
        parent::__construct($request, $clientId, $clientSecret, $redirectUrl);
    }

    public function endSessionUrl(?string $idToken, string $postLogoutRedirectUri): string
    {
        $query = array_filter([
            'client_id' => $this->clientId,
            'id_token_hint' => $idToken,
            'post_logout_redirect_uri' => $postLogoutRedirectUri,
        ]);

        return $this->endpoint('end_session_endpoint').'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function issuer(): string
    {
        return rtrim($this->issuer, '/');
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    /**
     * The issuer's signing keys by key ID. Pass $refresh after Keycloak has rotated its keys (an unknown kid).
     *
     * @return array<string, Key>
     */
    public function signingKeys(bool $refresh = false): array
    {
        $cacheKey = 'genie-auth:jwks:'.sha1($this->issuer);

        if ($refresh) {
            $this->cache->forget($cacheKey);
        }

        $jwks = $this->cache->remember($cacheKey, $this->discoveryCacheSeconds, function (): array {
            $response = $this->getHttpClient()->get($this->endpoint('jwks_uri'), [
                RequestOptions::HEADERS => ['Accept' => 'application/json'],
            ]);
            $document = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

            // Keycloak also publishes encryption keys; only signature keys verify tokens.
            return array_values(array_filter(
                is_array($document['keys'] ?? null) ? $document['keys'] : [],
                fn (mixed $key): bool => is_array($key) && ($key['use'] ?? 'sig') === 'sig',
            ));
        });

        return JWK::parseKeySet(['keys' => $jwks], 'RS256');
    }

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->endpoint('authorization_endpoint'), $state);
    }

    protected function getTokenUrl(): string
    {
        return $this->endpoint('token_endpoint');
    }

    /**
     * @param  string  $token
     * @return array<string, mixed>
     */
    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->get($this->endpoint('userinfo_endpoint'), [
            RequestOptions::HEADERS => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token],
        ]);

        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $user
     */
    protected function mapUserToObject(array $user): OidcUser
    {
        return (new OidcUser)->setRaw($user)->map([
            'id' => $user['sub'] ?? null,
            'email' => $user['email'] ?? null,
            'name' => $user['name'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<string, mixed>  $user
     */
    protected function userInstance(array $response, array $user): OidcUser
    {
        /** @var OidcUser $instance */
        $instance = parent::userInstance($response, $user);
        $instance->idToken = Arr::get($response, 'id_token');
        $instance->accessTokenClaims = self::claims((string) Arr::get($response, 'access_token', ''));

        return $instance;
    }

    private function endpoint(string $key): string
    {
        $value = $this->discovery()[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw new RuntimeException("The issuer's discovery document has no {$key}.");
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function discovery(): array
    {
        return $this->discovery ??= $this->cache->remember(
            'genie-auth:discovery:'.sha1($this->issuer),
            $this->discoveryCacheSeconds,
            function (): array {
                $response = $this->getHttpClient()->get(rtrim($this->issuer, '/').'/.well-known/openid-configuration', [
                    RequestOptions::HEADERS => ['Accept' => 'application/json'],
                ]);
                $document = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

                if (($document['issuer'] ?? null) !== rtrim($this->issuer, '/')) {
                    throw new RuntimeException('The discovery document is for a different issuer.');
                }

                return $document;
            },
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function claims(string $jwt): array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            return [];
        }

        $payload = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $claims = $payload === false ? null : json_decode($payload, true);

        return is_array($claims) ? $claims : [];
    }
}
