<?php

declare(strict_types=1);

namespace App\Cdp;

use App\Models\Business;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Calls Genie CDP's consumer API (/api/v1/consumer) for one Tenant, as the
 * Keycloak client `genie-mini-program`. The service token is cached until just
 * before it expires; a 401 gets one retry with a fresh token.
 *
 * Returns the CDP's response as is, or null when the CDP or Keycloak can't be
 * reached, so callers decide what the customer sees.
 */
final class CdpClient
{
    private const TOKEN_CACHE_KEY = 'cdp:service-token';

    /**
     * The CDP's outlet for a store of the business: the store's own ID, when it is
     * the business's; else the business's first store; else the business's slug.
     */
    public function outletFor(Business $business, ?string $store): string
    {
        $stores = $business->stores()->orderBy('id');
        $outlet = $store !== null ? (clone $stores)->where('store_id', $store)->value('store_id') : null;

        return (string) ($outlet ?? $stores->value('store_id') ?? $business->slug);
    }

    /**
     * The business's CDP Tenant ID (`businesses.tenant_id`, set by
     * `php artisan business:link-tenant`), or null when it is not on the CDP: not
     * linked, or the CDP is off (no CDP_URL).
     */
    public function tenantFor(Business $business): ?string
    {
        if ((string) config('cdp.url') === '' || $business->tenant_id === null) {
            return null;
        }

        return (string) $business->tenant_id;
    }

    /**
     * POST to the consumer API. Every POST carries an Idempotency-Key: a fresh one,
     * as the customer retrying (e.g. "Resend") is a new operation, not a replay;
     * or $idempotencyKey, for a caller asking again what may have been done (the
     * CDP answers a key it kept, with the same body, as it did the first time).
     * (An order's report is made once by its event ID instead.) Sign-in calls carry
     * the customer's device; an order's report has none.
     *
     * @param  array<string, mixed>  $body
     */
    public function post(string $tenantId, string $path, array $body, ?string $deviceId = null, ?string $idempotencyKey = null): ?Response
    {
        $headers = array_filter([
            'Genie-Tenant-Id' => $tenantId,
            'Genie-Device-Id' => $deviceId,
            'Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid(),
        ], static fn (?string $value) => $value !== null);

        return $this->call('post', $path, $body, $headers);
    }

    /**
     * GET from the consumer API: a read, so no Idempotency-Key. $timeout (seconds)
     * replaces CDP_TIMEOUT for a read a page waits on (the pop-up).
     */
    public function get(string $tenantId, string $path, ?int $timeout = null): ?Response
    {
        return $this->call('get', $path, [], ['Genie-Tenant-Id' => $tenantId], $timeout);
    }

    /**
     * DELETE on the consumer API: safe to repeat, so no Idempotency-Key.
     */
    public function delete(string $tenantId, string $path, ?int $timeout = null): ?Response
    {
        return $this->call('delete', $path, [], ['Genie-Tenant-Id' => $tenantId], $timeout);
    }

    /**
     * @param  'get'|'post'|'delete'  $method
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private function call(string $method, string $path, array $body, array $headers, ?int $timeout = null): ?Response
    {
        try {
            $response = $this->send($method, $path, $body, $headers, $this->token(), $timeout);
            if ($response?->status() === 401) {
                $response = $this->send($method, $path, $body, $headers, $this->token(fresh: true), $timeout);
            }

            return $response;
        } catch (ConnectionException) {
            return null;
        }
    }

    /**
     * @param  'get'|'post'|'delete'  $method
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private function send(string $method, string $path, array $body, array $headers, ?string $token, ?int $timeout): ?Response
    {
        if ($token === null) {
            return null;
        }

        $request = Http::baseUrl(config('cdp.url').'/api/v1/consumer')
            ->acceptJson()
            ->timeout($timeout ?? (int) config('cdp.timeout'))
            ->withToken($token)
            ->withHeaders($headers);

        return match ($method) {
            'get' => $request->get(ltrim($path, '/')),
            'post' => $request->post(ltrim($path, '/'), $body),
            'delete' => $request->delete(ltrim($path, '/')),
        };
    }

    private function token(bool $fresh = false): ?string
    {
        if (! $fresh && is_string($cached = Cache::get(self::TOKEN_CACHE_KEY))) {
            return $cached;
        }

        $response = Http::asForm()->timeout((int) config('cdp.timeout'))->post((string) config('cdp.token_url'), [
            'grant_type' => 'client_credentials',
            'client_id' => config('cdp.client_id'),
            'client_secret' => config('cdp.client_secret'),
        ]);

        $token = $response->successful() ? $response->json('access_token') : null;
        if (! is_string($token)) {
            return null;
        }

        Cache::put(self::TOKEN_CACHE_KEY, $token, max(30, (int) $response->json('expires_in', 300) - 30));

        return $token;
    }
}
