<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use Firebase\JWT\JWT;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;

/**
 * Member Tokens as the CDP signs them (ES256), and its published keys
 * (`jwks()`, the answer to /.well-known/jwks.json). The using test names the
 * CDP's URL and the Member as `self::CDP` and `self::MEMBER`.
 */
trait SignsMemberTokens
{
    /** The CDP's signing keys, as kid => private key PEM. */
    private static array $keys = [];

    /** The kids the fake CDP publishes; a test may change it. */
    private array $published = ['cdp-1'];

    /** The fake CDP's answer to /.well-known/jwks.json. */
    private function jwks(): PromiseInterface
    {
        return Http::response(['keys' => array_map(fn (string $kid) => self::jwk($kid), $this->published)]);
    }

    /** A Member Token as the CDP signs one (its MemberTokens::issue). */
    private function memberToken(array $claims = [], string $kid = 'cdp-1'): string
    {
        return JWT::encode($claims + [
            'iss' => self::CDP, 'aud' => 'genie-mini-program', 'sub' => self::MEMBER, 'tenant_id' => 3,
            'iat' => time(), 'exp' => time() + 86400,
        ], self::key($kid), 'ES256', $kid);
    }

    private static function key(string $kid): string
    {
        if (! isset(self::$keys[$kid])) {
            openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $pem);
            self::$keys[$kid] = $pem;
        }

        return self::$keys[$kid];
    }

    /** @return array<string, string> the public key, as the CDP publishes it */
    private static function jwk(string $kid): array
    {
        $ec = openssl_pkey_get_details(openssl_pkey_get_private(self::key($kid)))['ec'];
        // OpenSSL drops a coordinate's leading zero bytes; a JWK's are always 32 (as the CDP pads them).
        $b64 = static fn (string $bytes) => rtrim(strtr(base64_encode(str_pad($bytes, 32, "\0", STR_PAD_LEFT)), '+/', '-_'), '=');

        return ['kty' => 'EC', 'crv' => 'P-256', 'kid' => $kid, 'alg' => 'ES256', 'use' => 'sig', 'x' => $b64($ec['x']), 'y' => $b64($ec['y'])];
    }
}
