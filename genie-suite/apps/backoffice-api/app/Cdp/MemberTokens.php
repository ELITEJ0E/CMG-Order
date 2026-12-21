<?php

declare(strict_types=1);

namespace App\Cdp;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Who a Member Token names. The CDP issues a Member Token at sign-in
 * (/customer/verify), a JWT signed with a key it publishes at
 * /.well-known/jwks.json. An order names its Member by that token, never by a
 * member ID the caller sends, so only a customer who signed in is credited.
 *
 * The token is checked here, without calling the CDP (its contract, §3.1): the
 * signature, `exp`, `aud` (this API's client) and `tenant_id`; its `sub` is the
 * Member. The keys are kept for an hour, and fetched again early when a token
 * names a key not seen yet (the CDP rotated its key), at most once a minute.
 */
final class MemberTokens
{
    private const KEYS = 'cdp:jwks';

    private const REFRESHED = 'cdp:jwks:refreshed';

    /** The Member the token names at this Tenant, or null when it is not a valid Member Token for it. */
    public function member(string $token, string $tenantId): ?string
    {
        $claims = $this->decode($token, $this->keys())
            ?? (Cache::add(self::REFRESHED, true, 60) ? $this->decode($token, $this->keys(fresh: true)) : null);

        if ($claims === null
            || ($claims->aud ?? null) !== config('cdp.client_id')
            || (string) ($claims->tenant_id ?? '') !== $tenantId
            || ! is_string($claims->sub ?? null) || $claims->sub === '') {
            return null;
        }

        return $claims->sub;
    }

    /** @param  array<string, mixed>|null  $keys  the JWKS */
    private function decode(string $token, ?array $keys): ?object
    {
        if ($keys === null) {
            return null;
        }

        try {
            return JWT::decode($token, JWK::parseKeySet($keys, 'ES256'));
        } catch (\Throwable) {
            // Malformed, forged, expired, or signed with a key not in this set.
            return null;
        }
    }

    /** @return array<string, mixed>|null the CDP's JWKS, or null when it can't be had */
    private function keys(bool $fresh = false): ?array
    {
        if (! $fresh && is_array($cached = Cache::get(self::KEYS))) {
            return $cached;
        }

        try {
            $response = Http::acceptJson()->timeout((int) config('cdp.timeout'))->get(config('cdp.url').'/.well-known/jwks.json');
        } catch (ConnectionException) {
            return null;
        }

        $keys = $response->successful() ? $response->json() : null;
        if (! is_array($keys) || ! is_array($keys['keys'] ?? null)) {
            return null;
        }

        Cache::put(self::KEYS, $keys, 3600);

        return $keys;
    }
}
