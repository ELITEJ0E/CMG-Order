<?php

namespace Genie\Auth\Socialite;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

/**
 * Builds a provider for the current request. Socialite's manager caches drivers with the request
 * they were built for, which goes stale under Octane, so the provider is never cached.
 */
final class OidcProviderFactory
{
    /** Bind a GuzzleHttp\Client under this key to replace the provider's HTTP client (tests). */
    public const HTTP_CLIENT = 'genie-auth.http-client';

    public function __construct(private readonly Container $container) {}

    public function make(Request $request): OidcProvider
    {
        $provider = new OidcProvider(
            request: $request,
            clientId: (string) config('genie-auth.client_id'),
            clientSecret: (string) config('genie-auth.client_secret'),
            redirectUrl: url((string) config('genie-auth.redirect')),
            issuer: (string) config('genie-auth.issuer'),
            cache: $this->container->make('cache.store'),
            discoveryCacheSeconds: (int) config('genie-auth.discovery_cache_seconds'),
        );

        if ($this->container->bound(self::HTTP_CLIENT)) {
            $provider->setHttpClient($this->container->make(self::HTTP_CLIENT));
        }

        return $provider;
    }
}
