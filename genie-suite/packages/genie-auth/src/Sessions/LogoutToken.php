<?php

namespace Genie\Auth\Sessions;

use Genie\Auth\Exceptions\InvalidLogoutToken;
use Genie\Auth\Exceptions\IssuerUnavailable;
use Genie\Auth\Socialite\OidcProvider;
use Genie\Auth\Tokens\SignedJwt;
use Genie\Auth\Tokens\UnverifiedJwt;

/**
 * A verified OIDC back-channel logout token (OpenID Connect Back-Channel Logout 1.0, §2.4 and §2.6).
 */
final readonly class LogoutToken
{
    public const EVENT = 'http://schemas.openid.net/event/backchannel-logout';

    private function __construct(public ?string $sid, public ?string $subject) {}

    /**
     * @throws InvalidLogoutToken
     */
    public static function verify(string $jwt, OidcProvider $provider): self
    {
        if ($jwt === '') {
            throw new InvalidLogoutToken('The logout_token is missing.');
        }

        $claims = self::decode($jwt, $provider);
        $audience = (array) ($claims['aud'] ?? []);
        $events = $claims['events'] ?? null;
        $sid = self::optionalString($claims, 'sid');
        $subject = self::optionalString($claims, 'sub');

        match (true) {
            ($claims['iss'] ?? null) !== $provider->issuer() => throw new InvalidLogoutToken('The logout_token is from another issuer.'),
            ! in_array($provider->clientId(), $audience, true) => throw new InvalidLogoutToken('The logout_token is for another client.'),
            ! is_int($claims['iat'] ?? null) => throw new InvalidLogoutToken('The logout_token has no iat.'),
            ! is_array($events) || ! is_array($events[self::EVENT] ?? null) => throw new InvalidLogoutToken('The logout_token has no logout event.'),
            array_key_exists('nonce', $claims) => throw new InvalidLogoutToken('A logout_token must not carry a nonce.'),
            $sid === null && $subject === null => throw new InvalidLogoutToken('The logout_token names neither a session nor a user.'),
            default => null,
        };

        return new self($sid, $subject);
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $jwt, OidcProvider $provider): array
    {
        try {
            return SignedJwt::claims($jwt, $provider);
        } catch (UnverifiedJwt|IssuerUnavailable $exception) {
            throw new InvalidLogoutToken('The logout_token could not be verified: '.$exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private static function optionalString(array $claims, string $key): ?string
    {
        $value = $claims[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
