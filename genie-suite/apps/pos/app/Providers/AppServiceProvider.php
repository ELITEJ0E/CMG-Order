<?php

namespace App\Providers;

use App\Catalog\CatalogRevision;
use App\Catalog\TerminalCatalog;
use App\Database\PosPostgresConnection;
use App\Devices\CurrentDevice;
use App\Einvoice\LocalMyInvois;
use App\Einvoice\MyInvois;
use App\Einvoice\MyInvoisClient;
use App\Http\Api\Docs\DocumentAdminApi;
use App\Http\Api\Docs\DocumentPipelineApi;
use App\Http\Api\Docs\DocumentProblems;
use App\Http\Api\Docs\DocumentTerminalApi;
use App\Http\Api\Docs\ValidationProblem;
use App\Sync\ChangeFeed;
use App\Sync\FeedNotifier;
use App\Tenancy\CurrentTenant;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\SecuritySchemes\Oauth2SecurityScheme;
use Dedoc\Scramble\Support\Generator\SecuritySchemes\OAuthFlow;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** The dev realm (infra/keycloak), whose token URL the committed admin and pipeline documents name. */
    private const LOCAL_ISSUER = 'http://localhost:8180/realms/genie';

    public function register(): void
    {
        // Every time is written as its instant, to the millisecond (PosPostgresGrammar), on every pgsql connection.
        Connection::resolverFor('pgsql', fn ($pdo, string $database, string $prefix, array $config) => new PosPostgresConnection($pdo, $database, $prefix, $config));
        // timestampTz() keeps milliseconds, as the documents (Time) and the APIs (Timestamp) do.
        Builder::defaultTimePrecision(3);

        $this->app->scoped(CurrentTenant::class);
        $this->app->scoped(CurrentDevice::class);
        $this->app->scoped(CatalogRevision::class);
        $this->app->scoped(FeedNotifier::class);
        // LHDN's MyInvois over HTTP; the dev stack's own before B14b (MYINVOIS_FAKE): never in production.
        $this->app->bind(MyInvois::class, fn ($app) => config('myinvois.fake') && ! $app->isProduction()
            ? $app->make(LocalMyInvois::class)
            : $app->make(MyInvoisClient::class));
    }

    public function boot(): void
    {
        // Devices hear of their outlet's changes once the response is sent, every transaction committed.
        $this->app->terminating(fn (FeedNotifier $notifier, ChangeFeed $feed, TerminalCatalog $catalog) => $notifier->flush($feed, $catalog));

        // The terminal API per device once it has signed in (AuthenticateDevice), else by address. Pairing, its one
        // unauthenticated write, by address and tightly. The admin API and the pipeline API per Tenant, across the
        // service client's calls for it (SetServiceTenant has set it).
        RateLimiter::for('terminal', function (Request $request): Limit {
            $device = app(CurrentDevice::class);

            return Limit::perMinute((int) config('pos.terminal_api.requests_per_minute'))
                ->by($device->has() ? 'terminal:device:'.$device->get()->id : 'terminal:'.$request->ip());
        });
        RateLimiter::for('pairing', fn (Request $request): Limit => Limit::perMinute((int) config('pos.pairing.attempts_per_minute'))
            ->by('pairing:'.$request->ip()));
        RateLimiter::for('admin', fn (): Limit => Limit::perMinute((int) config('pos.admin_api.requests_per_minute'))
            ->by('admin:tenant:'.app(CurrentTenant::class)->id()));
        RateLimiter::for('pipeline', fn (): Limit => Limit::perMinute((int) config('pos.pipeline_api.requests_per_minute'))
            ->by('pipeline:tenant:'.app(CurrentTenant::class)->id()));
        RateLimiter::for('receipts', fn (Request $request): Limit => Limit::perMinute((int) config('pos.receipts.requests_per_minute'))
            ->by('receipts:'.$request->ip()));

        // Route models are UUIDs: anything else is not found, rather than a query Postgres refuses.
        Route::patterns(array_fill_keys(['outlet', 'counter', 'device', 'staff', 'category', 'item', 'modifierGroup', 'option', 'discount', 'reason', 'area', 'table'], '[\da-fA-F]{8}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{12}'));

        // The OpenAPI documents of the terminal, admin and pipeline APIs (ADR-026): /docs/api, /docs/api/admin and
        // /docs/api/pipeline in the local environment only, shown in Scalar, and exported to
        // resources/contracts/{terminal,admin,pipeline}/openapi.json. The service APIs are registered first: each
        // starts as a copy of the default API's config.
        Scramble::registerExtension(ValidationProblem::class);
        Scramble::registerApi('admin', (array) config('scramble-admin'))
            ->expose(ui: 'docs/api/admin', document: 'docs/api/admin.json')
            ->withOperationTransformers(DocumentAdminApi::class)
            ->withOperationTransformers(DocumentProblems::class)
            ->withDocumentTransformers(fn (OpenApi $openApi) => $openApi->secure($this->serviceToken('backoffice', 'The Back Office\'s')));
        Scramble::registerApi('pipeline', (array) config('scramble-pipeline'))
            ->expose(ui: 'docs/api/pipeline', document: 'docs/api/pipeline.json')
            ->withOperationTransformers(DocumentPipelineApi::class)
            ->withOperationTransformers(DocumentProblems::class)
            ->withDocumentTransformers(fn (OpenApi $openApi) => $openApi->secure($this->serviceToken('data-pipeline', 'The data pipeline\'s')));
        Scramble::configure()
            ->withOperationTransformers(DocumentTerminalApi::class)
            ->withOperationTransformers(DocumentProblems::class);
    }

    /**
     * A service client's token (the Back Office's, the data pipeline's), as an OAuth 2 client credentials flow, so the
     * docs page gets one from Keycloak itself: the caller types the client and its secret, and Authorize fetches the
     * token (the client lets the POS's origin in). The docs are local only, so the document names the dev realm's
     * token URL.
     *
     * @param  string  $whose  "The Back Office's"
     */
    private function serviceToken(string $client, string $whose): SecurityScheme
    {
        return (new Oauth2SecurityScheme)
            ->flow('clientCredentials', fn (OAuthFlow $flow) => $flow->tokenUrl(self::LOCAL_ISSUER.'/protocol/openid-connect/token'))
            ->setDescription("{$whose} service token from Keycloak, by the client credentials grant as `{$client}`. Keycloak adds the audience `pos-api`.")
            ->as('serviceToken');
    }
}
