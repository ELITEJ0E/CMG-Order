<?php

namespace App\Customer\SignIn;

use App\Customer\Consumer\ConsumerClient;
use App\Customer\Members\Member;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use LogicException;
use OpenSSLAsymmetricKey;
use UnexpectedValueException;

/**
 * Member Tokens (ADR-030): what a Sign-in returns, a JWT the CDP signs with its ES256 key, saying that a phone was
 * verified as this Member. It names the Member (`sub`) and the Tenant, never the phone, for as long as its client keeps
 * a customer signed in: 12 hours for the mini program, 30 days for the app (`cdp.member_tokens`). Anyone checks it with the public keys at /.well-known/jwks.json, each named by its RFC 7638 thumbprint (`kid`). It
 * cannot be ended early. The CDP checks one itself only on the opt-out page (slice 9b), where the Member's browser
 * brings it.
 */
final class MemberTokens
{
    public const ALGORITHM = 'ES256';

    /**
     * @param  string  $audience  the service client the token is for
     * @return array{string, CarbonImmutable} the token and when it expires
     */
    public function issue(Member $member, string $audience): array
    {
        $now = CarbonImmutable::now();
        $expires = $now->add(self::lifetime($audience));
        $key = self::privateKey();

        $token = JWT::encode([
            'iss' => (string) config('app.url'),
            'aud' => $audience,
            'sub' => $member->id,
            'tenant_id' => $member->tenant_id,
            'iat' => $now->getTimestamp(),
            'exp' => $expires->getTimestamp(),
        ], $key, self::ALGORITHM, self::jwk($key)['kid']);

        return [$token, $expires];
    }

    /**
     * The public keys tokens are checked with: the signing key's, and the previous one's while a key is rotated.
     *
     * @return array{keys: list<array<string, string>>}
     */
    public function jwks(): array
    {
        return ['keys' => array_map(self::jwk(...), self::publicKeys())];
    }

    /**
     * Who a token names, if the CDP signed it with a key it still publishes, it has not expired, and it was issued to
     * one of the consumer API's clients. Anything else is null: a caller learns no more than that it is not good.
     *
     * @return array{member_id: string, tenant_id: int}|null
     */
    public function verify(string $token): ?array
    {
        $keys = [];

        foreach (self::publicKeys() as $key) {
            $keys[self::jwk($key)['kid']] = new Key($key, self::ALGORITHM);
        }

        // Expiry by the app's clock. The library's clock is shared, so it is put back.
        JWT::$timestamp = CarbonImmutable::now()->getTimestamp();

        try {
            $claims = JWT::decode($token, $keys);
        } catch (UnexpectedValueException|DomainException|InvalidArgumentException) {
            return null;
        } finally {
            JWT::$timestamp = null;
        }

        $issuedTo = is_string($claims->aud ?? null) ? ConsumerClient::tryFrom($claims->aud) : null;

        if (($claims->iss ?? null) !== (string) config('app.url') || $issuedTo === null
            || ! is_string($claims->sub ?? null) || ! is_int($claims->tenant_id ?? null)) {
            return null;
        }

        return ['member_id' => $claims->sub, 'tenant_id' => $claims->tenant_id];
    }

    /**
     * How long a token lasts. It cannot be ended early, so it lasts no longer than its client's sign-in: the mini
     * program signs a customer out after 12 hours at most, the app keeps them signed in. Any other client gets the
     * shorter. At least one hour or day: an empty or mistyped setting must not issue tokens that are already expired.
     */
    private static function lifetime(string $audience): CarbonInterval
    {
        return $audience === ConsumerClient::MobileApp->value
            ? CarbonInterval::days(max(1, (int) config('cdp.member_tokens.mobile_app_days')))
            : CarbonInterval::hours(max(1, (int) config('cdp.member_tokens.mini_program_hours')));
    }

    /**
     * A new ES256 private key, as PEM.
     */
    public static function newKey(): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])
            ?: throw new LogicException('OpenSSL could not make a P-256 key.');
        openssl_pkey_export($key, $pem);

        return $pem;
    }

    /**
     * @return list<OpenSSLAsymmetricKey> the signing key's public half, then the previous key's while a key is rotated
     */
    private static function publicKeys(): array
    {
        $keys = [openssl_pkey_get_public((string) openssl_pkey_get_details(self::privateKey())['key'])
            ?: throw new LogicException('OpenSSL could not take the public half of the Member Token key.')];
        $previous = config('cdp.member_tokens.previous_public_key');

        if (filled($previous)) {
            $keys[] = openssl_pkey_get_public((string) $previous) ?: throw new LogicException('MEMBER_TOKEN_PREVIOUS_PUBLIC_KEY is not a PEM public key.');
        }

        return $keys;
    }

    private static function privateKey(): OpenSSLAsymmetricKey
    {
        $pem = config('cdp.member_tokens.private_key');
        $path = (string) config('cdp.member_tokens.private_key_path');

        if (blank($pem)) {
            $pem = File::exists($path) ? File::get($path) : throw new LogicException("No key to sign Member Tokens: set MEMBER_TOKEN_PRIVATE_KEY, or run `php artisan member-tokens:key` to write {$path}.");
        }

        $key = openssl_pkey_get_private((string) $pem) ?: throw new LogicException('The Member Token key is not a PEM private key.');

        if ((openssl_pkey_get_details($key)['ec']['curve_name'] ?? null) !== 'prime256v1') {
            throw new LogicException('The Member Token key must be an EC P-256 key, for ES256.');
        }

        return $key;
    }

    /**
     * @return array<string, string> the key's public half as a JWK, with its RFC 7638 thumbprint as `kid`
     */
    private static function jwk(OpenSSLAsymmetricKey $key): array
    {
        $ec = openssl_pkey_get_details($key)['ec'] ?? throw new LogicException('A Member Token key must be an EC key.');
        // The members RFC 7638 hashes, in its order.
        $public = [
            'crv' => 'P-256',
            'kty' => 'EC',
            'x' => self::base64Url(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)),
            'y' => self::base64Url(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
        ];

        return [
            'kid' => self::base64Url(hash('sha256', (string) json_encode($public), true)),
            ...$public,
            'alg' => self::ALGORITHM,
            'use' => 'sig',
        ];
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
