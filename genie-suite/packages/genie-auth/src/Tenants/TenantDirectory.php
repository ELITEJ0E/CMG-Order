<?php

namespace Genie\Auth\Tenants;

use Genie\Auth\Tokens\ClientCredentialsToken;
use Genie\Auth\Tokens\TokenUnavailable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

/**
 * A Tenant as Genie's Keycloak describes it, for callers that name a Tenant rather than sign in as one: a backend
 * calling with a service token and `Genie-Tenant-Id`, a POS device, a queued job. The answer is the Tenant's Keycloak
 * Organization, found by its `tenant_id` attribute and read as the app's own service account (`genie-auth.directory`:
 * the CDP's `cdp-admin`, the POS's `pos-admin`), which may only view Organizations.
 *
 * An answer is fresh for 5 minutes. When it is due for a refresh and Keycloak cannot be reached, it is used for up
 * to 5 minutes more: by then the caller's own access token has expired too. Every answer read from Keycloak for a
 * Tenant that exists fires TenantFetched, so an app can keep its own copy of the Tenant (the CDP's `tenants` row).
 *
 * Each app keeps its answers and its service account's token under its own cache prefix, so apps that share a cache
 * store never read each other's token.
 */
final class TenantDirectory
{
    public const FRESH_SECONDS = 300;

    public const STALE_SECONDS = 300;

    private readonly ClientCredentialsToken $token;

    public function __construct(
        private readonly Factory $http,
        private readonly Repository $cache,
        private readonly Dispatcher $events,
        string $issuer,
        private readonly string $adminUrl,
        string $clientId,
        string $clientSecret,
        private readonly string $cachePrefix,
    ) {
        $this->token = new ClientCredentialsToken($http, $cache, ClientCredentialsToken::tokenUrl($issuer), $clientId, $clientSecret, $this->cacheKey('keycloak-admin-token'));
    }

    /**
     * The Tenant, or null when no Organization carries its ID.
     *
     * @throws TenantDirectoryUnavailable
     */
    public function find(int $tenantId): ?DirectoryTenant
    {
        $key = $this->cacheKey("tenant-directory:{$tenantId}");
        /** @var array{tenant: array{id: int, name: string, enabled: bool, entitlements: list<string>}|null, fetched_at: int}|null $cached */
        $cached = $this->cache->get($key);

        if ($cached !== null && $cached['fetched_at'] > now()->getTimestamp() - self::FRESH_SECONDS) {
            return self::tenant($cached);
        }

        try {
            $tenant = $this->fetch($tenantId);
        } catch (TenantDirectoryUnavailable $exception) {
            if ($cached === null) {
                throw $exception;
            }

            Log::warning('Using a stale Tenant entitlement: Keycloak is unavailable', ['tenant_id' => $tenantId, 'reason' => $exception->getMessage()]);

            return self::tenant($cached);
        }

        $this->cache->put($key, ['tenant' => $tenant?->toArray(), 'fetched_at' => now()->getTimestamp()], self::FRESH_SECONDS + self::STALE_SECONDS);

        if ($tenant !== null) {
            $this->events->dispatch(new TenantFetched($tenant));
        }

        return $tenant;
    }

    /**
     * The cache key of one of this app's entries: `cdp:tenant-directory:3`, `pos:keycloak-admin-token`.
     */
    private function cacheKey(string $name): string
    {
        return "{$this->cachePrefix}:{$name}";
    }

    /**
     * @param  array{tenant: array{id: int, name: string, enabled: bool, entitlements: list<string>}|null, fetched_at: int}  $cached
     */
    private static function tenant(array $cached): ?DirectoryTenant
    {
        return $cached['tenant'] === null ? null : DirectoryTenant::fromArray($cached['tenant']);
    }

    /**
     * @throws TenantDirectoryUnavailable
     */
    private function fetch(int $tenantId): ?DirectoryTenant
    {
        $response = $this->organizations($tenantId);

        // An access token revoked or expired early: fetch a new one once.
        if ($response->status() === 401) {
            $this->token->forget();
            $response = $this->organizations($tenantId);
        }

        if (! $response->successful() || ! is_array($response->json())) {
            throw new TenantDirectoryUnavailable("Keycloak refused GET organizations ({$response->status()}).");
        }

        // The search matches attribute values loosely, so only an exact tenant_id counts.
        foreach ($response->json() as $organization) {
            if (is_array($organization) && ($organization['attributes']['tenant_id'][0] ?? null) === (string) $tenantId) {
                return DirectoryTenant::fromOrganization($tenantId, $organization);
            }
        }

        return null;
    }

    /**
     * @throws TenantDirectoryUnavailable
     */
    private function organizations(int $tenantId): Response
    {
        try {
            return $this->http->baseUrl(rtrim($this->adminUrl, '/'))->acceptJson()->timeout(5)
                ->withToken($this->token())
                ->get('organizations', ['q' => "tenant_id:{$tenantId}", 'briefRepresentation' => 'false']);
        } catch (ConnectionException $exception) {
            throw new TenantDirectoryUnavailable('Keycloak is unreachable: '.$exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @throws TenantDirectoryUnavailable
     */
    private function token(): string
    {
        try {
            return $this->token->get();
        } catch (TokenUnavailable $exception) {
            throw new TenantDirectoryUnavailable($exception->getMessage(), previous: $exception);
        }
    }
}
