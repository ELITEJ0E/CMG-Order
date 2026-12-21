<?php

namespace App\Providers;

use App\Auth\ProvisionSsoUser;
use App\Services\AiData\MaskToken;
use App\Services\AiData\OpenApi\DocumentAiCards;
use App\Services\Dashboard\LiveHour;
use App\Services\Members\MemberKpis;
use App\Services\Menu\MenuKpis;
use App\Services\Menu\MenuLedgerQuery;
use App\Services\Menu\TopItemsShare;
use App\Services\Operations\OperationsKpis;
use App\Services\Operations\OutletOperationsQuery;
use App\Services\Outlets\OutletGrowth;
use App\Services\Rewards\RewardKpis;
use App\Services\Sales\LiveTradingQuery;
use App\Services\Sales\SalesKpis;
use App\Services\Sales\SalesMetricsQuery;
use App\Services\Sales\SalesMixPage;
use App\Services\Warehouse\Placements;
use App\Services\Warehouse\TenantFilePlacements;
use App\Services\Warehouse\Warehouses;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Genie\Auth\Access\Permission;
use Genie\Auth\Contracts\ProvisionsUsers;
use Genie\Auth\GenieAuthServiceProvider;
use Genie\Auth\Identity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ProvisionsUsers::class, ProvisionSsoUser::class);
        $this->app->scoped(LiveHour::class);

        // A Tenant's warehouse, from its file in data-pipeline/tenants/: read once per process, as only a deploy changes it.
        $this->app->singleton(Placements::class, fn (): Placements => new TenantFilePlacements(
            (string) config('database.tenant_files'),
        ));
        $this->app->scoped(Warehouses::class);

        // Mask Tokens are keyed from the app key, under a purpose of their
        // own: rotating APP_KEY changes every token (ADR-042).
        $this->app->singleton(MaskToken::class, fn (): MaskToken => new MaskToken(
            hash_hkdf('sha256', self::appKeyBytes(), 32, 'genie ai-data mask token'),
        ));

        // The services several cards share memoize with once(), which caches
        // per object: one instance per request lets two cards read one
        // result (card-registry.md, Loading it).
        foreach ([
            SalesKpis::class,
            OperationsKpis::class,
            MenuKpis::class,
            MemberKpis::class,
            RewardKpis::class,
            SalesMetricsQuery::class,
            MenuLedgerQuery::class,
            TopItemsShare::class,
            OutletOperationsQuery::class,
            OutletGrowth::class,
            SalesMixPage::class,
            LiveTradingQuery::class,
        ] as $shared) {
            $this->app->scoped($shared);
        }

        // The Dashboard has no default API since the CSV import was archived (ADR-024): its only documented API is
        // the AI data API (ADR-042), registered in boot(). So no empty /docs/api page.
        Scramble::ignoreDefaultRoutes();

        config([
            // Every Laravel API's reference page is Scalar, pinned and set up the same way (ADR-026): the CDP's is
            // in its config/scramble.php. No proxy, so Try it requests stay on this origin. The view is our copy of
            // Scramble's, with the AI data API's "Get a grant" button.
            'scramble.renderer' => 'scalar',
            'scramble.renderers.scalar' => [
                'view' => 'api-docs',
                'cdn' => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.74.0',
                'theme' => 'default',
                'showDeveloperTools' => 'never',
                'telemetry' => false,
                'agent' => ['disabled' => true],
                'credentials' => 'include',
            ],
        ]);
    }

    /** APP_KEY as raw bytes: its `base64:` form decoded. */
    private static function appKeyBytes(): string
    {
        $key = (string) config('app.key');

        return str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->definePermissions();

        // The AI data API's OpenAPI document (ADR-042): /docs/api/ai, shown in Scalar like the Dashboard's (ADR-026),
        // and exported to docs/ai-engine/data-openapi.json. It starts as a copy of the Dashboard API's config.
        Scramble::registerApi('ai', (array) config('scramble-ai'))
            ->expose(ui: 'docs/api/ai', document: 'docs/api/ai.json')
            ->withDocumentTransformers(DocumentAiCards::class);

        // Scramble shows docs in the local environment only. Staging shows them to anyone too, so the AI Engine team
        // can read them without a grant, as the CDP does; the document names no Tenant. Production keeps them closed.
        Gate::define('viewApiDocs', fn (mixed $user = null): bool => $this->app->environment('staging'));
    }

    /**
     * The catalogue permissions the Dashboard checks, as abilities
     * (`can:dashboard.export`). Under SSO the roles of the signed-in identity
     * grant them; local sign-in has no role model, so every user holds them.
     */
    protected function definePermissions(): void
    {
        foreach ([Permission::ExportDashboard] as $permission) {
            Gate::define($permission->value, fn (): bool => ! GenieAuthServiceProvider::sso()
                || (Identity::current(request())?->can($permission) ?? false));
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
