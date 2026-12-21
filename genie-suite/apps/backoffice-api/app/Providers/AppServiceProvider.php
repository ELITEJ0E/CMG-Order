<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fail closed: the dummy payment page marks an order paid with no payment
        // seen, so any client could have an order completed and its points spent.
        if ($this->app->isProduction() && config('orders.dummy_payment')) {
            throw new RuntimeException('ORDERS_DUMMY_PAYMENT=true is not allowed in production.');
        }

        $this->configureRateLimiting();

        // The API docs (Scramble, /docs/api) outside APP_ENV=local: open to anyone when
        // API_DOCS_PUBLIC is true (staging), closed otherwise. Guests too, hence ?User.
        Gate::define('viewApiDocs', static fn (?User $user = null): bool => (bool) config('scramble.public'));
    }

    /**
     * Rate limiters for the public API security layer.
     * Public (unauthenticated) traffic is limited by IP; authenticated traffic
     * by user id, allowing a higher ceiling.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        RateLimiter::for('authenticated', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip()));
    }
}
