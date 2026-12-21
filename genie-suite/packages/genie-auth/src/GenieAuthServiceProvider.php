<?php

namespace Genie\Auth;

use Genie\Auth\Http\EndRevokedSsoSessions;
use Genie\Auth\Sessions\SsoSessions;
use Genie\Auth\Tenants\TenantDirectory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Client\Factory;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\ServiceProvider;
use LogicException;

final class GenieAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/genie-auth.php', 'genie-auth');

        $this->app->bind(SsoSessions::class, fn (Application $app): SsoSessions => new SsoSessions(
            $app['db']->connection(),
            (int) config('genie-auth.sso_session_lifetime_minutes'),
        ));

        // Bound in every app, but read from config only when resolved, so an app without `genie-auth.directory`
        // gets a clear error, not the container's.
        $this->app->bind(TenantDirectory::class, function (Application $app): TenantDirectory {
            $issuer = (string) config('genie-auth.issuer');
            $clientId = config('genie-auth.directory.client_id');

            if (! is_string($clientId) || $clientId === '' || $issuer === '') {
                throw new LogicException('The Tenant directory needs genie-auth.issuer and genie-auth.directory.client_id: the Keycloak service account this app reads Organizations as.');
            }

            return new TenantDirectory(
                http: $app->make(Factory::class),
                cache: $app->make('cache.store'),
                events: $app->make(Dispatcher::class),
                issuer: $issuer,
                adminUrl: (string) (config('genie-auth.directory.admin_url') ?: str_replace('/realms/', '/admin/realms/', $issuer)),
                clientId: $clientId,
                clientSecret: (string) config('genie-auth.directory.client_secret'),
                cachePrefix: (string) (config('genie-auth.directory.cache_prefix') ?: $clientId),
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/genie-auth.php' => config_path('genie-auth.php')], 'genie-auth-config');

        // The views and the sessions table serve staff sign-in. The Dashboard keeps them in local mode too, as an
        // environment variable switches it to SSO; an API-only app never signs staff in here.
        if (config('genie-auth.mode') !== 'api') {
            $this->loadViewsFrom(__DIR__.'/../resources/views', 'genie-auth');
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }

        if (self::sso()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/sso.php');
            $this->endRevokedSessionsInWebGroup();
        }
    }

    /**
     * Added through the HTTP kernel, not the router: the kernel copies its own groups over the router's.
     * It runs right after StartSession, before anything (Inertia's shared props, auth) reads the signed-in user.
     */
    private function endRevokedSessionsInWebGroup(): void
    {
        $append = function (HttpKernel $kernel): void {
            if ($kernel instanceof Kernel) {
                $kernel->appendMiddlewareToGroup('web', EndRevokedSsoSessions::class)
                    ->addToMiddlewarePriorityAfter(StartSession::class, EndRevokedSsoSessions::class);
            }
        };

        if ($this->app->resolved(HttpKernel::class)) {
            $append($this->app->make(HttpKernel::class));
        } else {
            $this->app->afterResolving(HttpKernel::class, $append);
        }
    }

    public static function sso(): bool
    {
        return config('genie-auth.mode') === 'sso';
    }
}
