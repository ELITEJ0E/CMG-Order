<?php

namespace Genie\Auth\Testing;

use Firebase\JWT\JWT;
use Genie\Auth\Sessions\LogoutToken;
use Genie\Auth\Socialite\OidcProviderFactory;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Container\Container;
use OpenSSLAsymmetricKey;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * Answers the provider's HTTP calls the way Keycloak does, in the order they happen. For tests.
 */
final class FakeKeycloak
{
    public const ISSUER = 'https://idp.test/realms/genie';

    public const KEY_ID = 'fake-signing-key';

    private static ?OpenSSLAsymmetricKey $signingKey = null;

    /** @var list<array{request: RequestInterface}> */
    public array $history = [];

    private MockHandler $handler;

    public function __construct(public readonly string $issuer = self::ISSUER)
    {
        $this->handler = new MockHandler;
    }

    /**
     * Point genie-auth at this fake and return it.
     */
    public static function install(Container $container, string $issuer = self::ISSUER): self
    {
        $fake = new self($issuer);
        $container->instance(OidcProviderFactory::HTTP_CLIENT, $fake->client());
        config(['genie-auth.issuer' => $issuer]);

        return $fake;
    }

    public function client(): Client
    {
        $stack = HandlerStack::create($this->handler);
        $stack->push(Middleware::history($this->history));

        return new Client(['handler' => $stack]);
    }

    public function discovery(?string $issuer = null): self
    {
        $base = $this->issuer.'/protocol/openid-connect';

        return $this->json([
            'issuer' => $issuer ?? $this->issuer,
            'authorization_endpoint' => "{$base}/auth",
            'token_endpoint' => "{$base}/token",
            'userinfo_endpoint' => "{$base}/userinfo",
            'end_session_endpoint' => "{$base}/logout",
            'jwks_uri' => "{$base}/certs",
        ]);
    }

    /**
     * The realm's public keys, as Keycloak publishes them: a signature key and an encryption key.
     */
    public function jwks(string $keyId = self::KEY_ID): self
    {
        $details = openssl_pkey_get_details(self::signingKey());
        $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

        return $this->json(['keys' => [
            ['kid' => $keyId, 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'n' => $encode($details['rsa']['n']), 'e' => $encode($details['rsa']['e'])],
            ['kid' => 'fake-encryption-key', 'kty' => 'RSA', 'alg' => 'RSA-OAEP', 'use' => 'enc', 'n' => $encode($details['rsa']['n']), 'e' => $encode($details['rsa']['e'])],
        ]]);
    }

    /**
     * A back-channel logout token signed with the key jwks() publishes.
     *
     * @param  array<string, mixed>  $overrides  claims to replace; a null value removes the claim
     */
    public static function logoutToken(string $audience, array $overrides = [], string $issuer = self::ISSUER, string $keyId = self::KEY_ID): string
    {
        $claims = array_filter([
            'iss' => $issuer,
            'aud' => $audience,
            'iat' => time(),
            'exp' => time() + 120,
            'jti' => bin2hex(random_bytes(8)),
            'sub' => 'kc-user-1',
            'sid' => 'kc-session-1',
            'events' => [LogoutToken::EVENT => (object) []],
            ...$overrides,
        ], fn (mixed $value): bool => $value !== null);

        openssl_pkey_export(self::signingKey(), $privateKey);

        return JWT::encode($claims, $privateKey, 'RS256', $keyId);
    }

    /**
     * An access token for a service client, as Keycloak issues it by the client credentials grant, signed with the
     * key jwks() publishes.
     *
     * @param  array<string, mixed>  $overrides  claims to replace; a null value removes the claim
     */
    public static function serviceToken(string $audience = 'cdp-api', string $client = 'genie-pos', array $overrides = [], string $issuer = self::ISSUER, string $keyId = self::KEY_ID): string
    {
        $claims = array_filter([
            'iss' => $issuer,
            'aud' => [$audience, 'account'],
            'azp' => $client,
            'typ' => 'Bearer',
            'iat' => time(),
            'exp' => time() + 300,
            'jti' => bin2hex(random_bytes(8)),
            'sub' => 'kc-service-account-'.$client,
            ...$overrides,
        ], fn (mixed $value): bool => $value !== null);

        openssl_pkey_export(self::signingKey(), $privateKey);

        return JWT::encode($claims, $privateKey, 'RS256', $keyId);
    }

    /**
     * @param  array<string, mixed>  $accessTokenClaims
     */
    public function token(array $accessTokenClaims = []): self
    {
        return $this->json([
            'access_token' => self::jwt($accessTokenClaims),
            'id_token' => 'id-token-123',
            'refresh_token' => 'refresh-123',
            'expires_in' => 300,
            'scope' => 'openid profile email',
        ]);
    }

    /**
     * Access token claims giving the user client roles on one client, for token().
     *
     * @param  list<string>  $roles
     * @return array<string, mixed>
     */
    public static function clientRoles(string $clientId, array $roles, string $sid = 'kc-session-1'): array
    {
        return ['sid' => $sid, 'resource_access' => [$clientId => ['roles' => $roles]]];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function userinfo(array $overrides = []): self
    {
        return $this->json([...self::claims(), ...$overrides]);
    }

    /**
     * @param  list<string>  $entitlements
     * @return array<string, mixed>
     */
    public static function claims(array $entitlements = ['dashboard', 'cdp'], int $tenantId = 3, string $tenantName = 'Hungry House'): array
    {
        return [
            'sub' => 'kc-user-1',
            'email' => 'Owner@genie.test',
            'email_verified' => true,
            'name' => 'Aina Owner',
            'genie_organization' => [
                'tenant-'.$tenantId => [
                    'id' => 'org-'.$tenantId,
                    'tenant_id' => [(string) $tenantId],
                    'tenant_name' => [$tenantName],
                    'entitlements' => $entitlements,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public static function jwt(array $claims): string
    {
        $encode = fn (array $part): string => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');

        return $encode(['alg' => 'RS256']).'.'.$encode($claims).'.signature';
    }

    private static function signingKey(): OpenSSLAsymmetricKey
    {
        return self::$signingKey ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA])
            ?: throw new RuntimeException('OpenSSL could not generate a test signing key.');
    }

    /**
     * The next request to Keycloak fails to connect.
     */
    public function unreachable(): self
    {
        $this->handler->append(new ConnectException('Connection refused', new Request('GET', $this->issuer)));

        return $this;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function json(array $body): self
    {
        $this->handler->append(new Response(200, ['Content-Type' => 'application/json'], json_encode($body)));

        return $this;
    }
}
