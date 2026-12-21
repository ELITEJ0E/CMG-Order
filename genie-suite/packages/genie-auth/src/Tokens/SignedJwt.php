<?php

namespace Genie\Auth\Tokens;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Genie\Auth\Exceptions\IssuerUnavailable;
use Genie\Auth\Socialite\OidcProvider;
use stdClass;
use Throwable;

/**
 * Checks a JWT's signature against the issuer's published keys and returns its claims. Used for every token the
 * app receives from somewhere other than Keycloak's token endpoint: back-channel logout and service tokens.
 */
final class SignedJwt
{
    /** Seconds of clock difference tolerated between Keycloak and this app when checking iat, nbf and exp. */
    public const CLOCK_SKEW_SECONDS = 60;

    /**
     * Fetches the keys again once if the token names a key the cached set lacks (Keycloak has rotated its key).
     *
     * @return array<string, mixed>
     *
     * @throws UnverifiedJwt
     * @throws IssuerUnavailable when the keys cannot be fetched, which says nothing about the token
     */
    public static function claims(string $jwt, OidcProvider $provider): array
    {
        try {
            $header = json_decode(JWT::urlsafeB64Decode(explode('.', $jwt)[0]), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new UnverifiedJwt($exception->getMessage(), previous: $exception);
        }

        $kid = is_array($header) ? ($header['kid'] ?? null) : null;
        $keys = self::signingKeys($provider);

        if (is_string($kid) && ! array_key_exists($kid, $keys)) {
            $keys = self::signingKeys($provider, refresh: true);
        }

        try {
            $claims = json_decode(json_encode(self::decodeWithLeeway($jwt, $keys), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new UnverifiedJwt($exception->getMessage(), previous: $exception);
        }

        return is_array($claims) ? $claims : throw new UnverifiedJwt('The token has no claims.');
    }

    /**
     * @return array<string, Key>
     *
     * @throws IssuerUnavailable
     */
    private static function signingKeys(OidcProvider $provider, bool $refresh = false): array
    {
        try {
            return $provider->signingKeys($refresh);
        } catch (Throwable $exception) {
            throw new IssuerUnavailable("The issuer's signing keys could not be fetched: ".$exception->getMessage(), previous: $exception);
        }
    }

    /**
     * php-jwt allows no clock skew by default, so a token Keycloak issued a moment "later" than this app's clock
     * would be refused. Its leeway is a static setting, restored afterwards.
     *
     * @param  array<string, Key>  $keys
     */
    private static function decodeWithLeeway(string $jwt, array $keys): stdClass
    {
        $leeway = JWT::$leeway;
        JWT::$leeway = max($leeway, self::CLOCK_SKEW_SECONDS);

        try {
            return JWT::decode($jwt, $keys);
        } finally {
            JWT::$leeway = $leeway;
        }
    }
}
