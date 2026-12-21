<?php

namespace App\Providers;

use App\Auth\ProvisionCdpUser;
use App\Billing\NoBilling;
use App\Billing\PaymentCheck;
use App\Customer\Consumer\Http\DocumentConsumerApi;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\IsmsGateway;
use App\Customer\Messaging\SmsGateway;
use App\Customer\Messaging\SmsGateways;
use App\Customer\Messaging\SmsOtpSender;
use App\Customer\Otp\LogOtpSender;
use App\Customer\Otp\OtpSender;
use App\Customer\Otp\TestPhones;
use App\Customer\Pos\Http\DocumentPosApi;
use App\Customer\Pos\Http\DocumentPosEvents;
use App\Customer\Pos\PosEventSchemas;
use App\Customer\Pos\Producer;
use App\Customer\PublicHolidays;
use App\Customer\Push\ApnsGateway;
use App\Customer\Push\DeviceProvider;
use App\Customer\Push\FakePushGateway;
use App\Customer\Push\FcmGateway;
use App\Customer\Push\PushGateways;
use App\Http\Api\Docs\ValidationProblem;
use App\Messaging\Whatsapp\FakeWhatsappGateway;
use App\Messaging\Whatsapp\WhatsappGateway;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use App\Tenancy\RecordDirectoryTenant;
use App\Warehouse\WarehouseDatabase;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\SecuritySchemes\Oauth2SecurityScheme;
use Dedoc\Scramble\Support\Generator\SecuritySchemes\OAuthFlow;
use Dedoc\Scramble\Support\Generator\Server;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Genie\Auth\Contracts\ProvisionsUsers;
use Genie\Auth\Identity;
use Genie\Auth\Tenants\TenantFetched;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    /** The dev realm (infra/keycloak), whose token URL the committed specs name. */
    private const LOCAL_ISSUER = 'http://localhost:8180/realms/genie';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ProvisionsUsers::class, ProvisionCdpUser::class);
        $this->app->scoped(CurrentTenant::class);
        $this->app->singleton(PosEventSchemas::class);
        // The public holiday files are read once a year asked for (Vouchers "Not on Public Holidays", Home).
        $this->app->singleton(PublicHolidays::class);
        // Genie's SMS gateways (slice 9), in the order SMS_GATEWAYS names them. The fake one never runs in production.
        $this->app->singleton(SmsGateways::class, fn (Application $app): SmsGateways => new SmsGateways(
            array_map(fn (string $name): SmsGateway => match ($name) {
                'isms' => new IsmsGateway(
                    http: $app->make(Factory::class),
                    url: (string) config('cdp.sms.isms.url'),
                    username: (string) config('cdp.sms.isms.username'),
                    password: (string) config('cdp.sms.isms.password'),
                    senderId: config('cdp.sms.isms.sender_id') ?: null,
                    rate: (string) config('cdp.sms.isms.rate'),
                ),
                'fake' => $app->make(FakeSmsGateway::class),
                default => throw new LogicException("Unknown SMS gateway {$name} in SMS_GATEWAYS."),
            }, (array) config('cdp.sms.gateways')),
            $app->make('cache.store'),
        ));
        $this->app->bind(FakeSmsGateway::class, fn (Application $app): FakeSmsGateway => $app->isProduction()
            ? throw new LogicException('The fake SMS gateway only keeps messages for the Fake phone: set SMS_GATEWAYS to real gateways in production.')
            : new FakeSmsGateway($app->make('cache.store'), (string) config('cdp.sms.fake.rate')));
        // No billing yet: every send is paid for (K2e).
        $this->app->bind(PaymentCheck::class, NoBilling::class);
        // The WhatsApp Business provider (K2b). The fake one never runs in production.
        $this->app->bind(WhatsappGateway::class, fn (Application $app): WhatsappGateway => match ((string) config('cdp.whatsapp.gateway')) {
            'fake' => $app->make(FakeWhatsappGateway::class),
            default => throw new LogicException('Unknown WhatsApp gateway '.config('cdp.whatsapp.gateway').' in WHATSAPP_GATEWAY.'),
        });
        $this->app->bind(FakeWhatsappGateway::class, fn (Application $app): FakeWhatsappGateway => $app->isProduction()
            ? throw new LogicException('The fake WhatsApp gateway only stands in for a provider: set WHATSAPP_GATEWAY to a real one in production.')
            : new FakeWhatsappGateway(
                cache: $app->make('cache.store'),
                rate: (string) config('cdp.whatsapp.fake.rate'),
                dailyLimit: (int) config('cdp.whatsapp.fake.daily_limit'),
                reviewSeconds: (int) config('cdp.whatsapp.fake.review_seconds'),
                reportSeconds: (int) config('cdp.whatsapp.fake.report_seconds'),
            ));
        // Genie's push providers (slice 9c, D21): each phone's token says which. `fake` stands in for both, never in
        // production.
        $this->app->singleton(PushGateways::class, function (Application $app): PushGateways {
            $gateways = [];

            foreach ((array) config('cdp.push.gateways') as $name) {
                match ($name) {
                    'fcm' => $gateways[DeviceProvider::Fcm->value] = new FcmGateway(
                        http: $app->make(Factory::class),
                        cache: $app->make('cache.store'),
                        projectId: (string) config('cdp.push.fcm.project_id'),
                        serviceAccount: (array) json_decode((string) @file_get_contents((string) config('cdp.push.fcm.service_account')), true),
                    ),
                    'apns' => $gateways[DeviceProvider::Apns->value] = new ApnsGateway(
                        http: $app->make(Factory::class),
                        cache: $app->make('cache.store'),
                        keyId: (string) config('cdp.push.apns.key_id'),
                        teamId: (string) config('cdp.push.apns.team_id'),
                        privateKey: (string) @file_get_contents((string) config('cdp.push.apns.key')),
                        bundleId: (string) config('cdp.push.apns.bundle_id'),
                    ),
                    'fake' => $gateways = [
                        DeviceProvider::Fcm->value => $app->make(FakePushGateway::class),
                        DeviceProvider::Apns->value => $app->make(FakePushGateway::class),
                    ],
                    default => throw new LogicException("Unknown push gateway {$name} in PUSH_GATEWAYS."),
                };
            }

            return new PushGateways($gateways);
        });
        $this->app->bind(FakePushGateway::class, fn (Application $app): FakePushGateway => $app->isProduction()
            ? throw new LogicException('The fake push gateway only keeps pushes for the Fake phone: set PUSH_GATEWAYS to fcm,apns in production.')
            : new FakePushGateway($app->make('cache.store')));
        // Codes go to storage/logs/otp.log in tests; in dev to the log and through the SMS gateways too, so the fake
        // gateway shows them on the Fake phone (ADR-030); and through the SMS gateways everywhere else (slice 9).
        $this->app->bind(OtpSender::class, fn (Application $app): OtpSender => match (true) {
            $app->environment('testing') => new LogOtpSender,
            $app->environment('local') => new LogOtpSender(then: $app->make(SmsOtpSender::class)),
            default => $app->make(SmsOtpSender::class),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // One ability per catalogue permission (`can:cdp.view`), granted by the roles in the signed-in identity.
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (): bool => Identity::current(request())?->can($permission) ?? false);
        }

        // Vouchers and Rewards are spent in the mobile app's Wallet, so staff issue them only for a Tenant with the
        // mobile app (R9). SMS Campaigns and Automations need only the CDP.
        Gate::define(Entitlement::MobileApp->value, fn (): bool => Identity::current(request())?->isEntitledTo(Entitlement::MobileApp) ?? false);

        // Import Members (HITL 60) reads and writes Members' personal data, so it needs both: its routes, the sidebar,
        // Home's shortcut, the Setup Guide's step and the Change Log's link all ask this one ability.
        Gate::define('importMembers', fn (): bool => Gate::allows(Permission::ViewMemberPersonalData->value) && Gate::allows(Permission::ImportMembers->value));

        TestPhones::ensureAllowed($this->app);

        // The CDP never writes to the warehouse (slice 8a).
        Event::listen(ConnectionEstablished::class, [WarehouseDatabase::class, 'guardSession']);
        // A Tenant that Genie POS or a consumer app names gets its row, named as in Keycloak.
        Event::listen(TenantFetched::class, RecordDirectoryTenant::class);

        // The Genie POS API, per Tenant across all its outlets, and the consumer API, per Tenant across all its
        // customers (SetApiTenant has set it).
        RateLimiter::for('pos-api', fn (): Limit => Limit::perMinute((int) config('cdp.pos_api.requests_per_minute'))
            ->by('pos-api:tenant:'.app(CurrentTenant::class)->id()));
        RateLimiter::for('consumer-api', fn (): Limit => Limit::perMinute((int) config('cdp.consumer_api.requests_per_minute'))
            ->by('consumer-api:tenant:'.app(CurrentTenant::class)->id()));
        // Delivery reports come in bursts after a Broadcast, by the gateway's address.
        RateLimiter::for('sms-webhooks', fn (Request $request): Limit => Limit::perMinute(1200)->by('sms-webhooks:'.$request->ip()));
        // The opt-out page (slice 9b), by the Member's address.
        RateLimiter::for('opt-out', fn (Request $request): Limit => Limit::perMinute(30)->by('opt-out:'.$request->ip()));

        // The OpenAPI specs of the Genie POS API (slice 5, D5) and the consumer API (slice 13a): /docs/api and
        // /docs/api/consumer in the local environment and on staging, shown in Scalar (ADR-026), and exported to
        // resources/contracts/{genie-pos-cdp,genie-mini-program-cdp}/openapi.json. The consumer API is registered
        // first: it starts as a copy of the default API's config.
        Scramble::registerExtension(ValidationProblem::class);
        Scramble::registerApi('consumer', (array) config('scramble-consumer'))
            ->expose(ui: 'docs/api/consumer', document: 'docs/api/consumer.json')
            ->withOperationTransformers(DocumentConsumerApi::class)
            ->withDocumentTransformers(new DocumentPosEvents(Producer::MiniProgram))
            ->withDocumentTransformers(fn (OpenApi $openApi) => $openApi->secure(
                $this->serviceToken('The backend\'s service token from Keycloak, by the client credentials grant as `genie-mini-program` or `genie-mobile-app`. Keycloak adds the audience `cdp-api`.'),
            ))
            ->withDocumentTransformers($this->servedFromStaging(...));
        Scramble::configure()
            ->withOperationTransformers(DocumentPosApi::class)
            ->withDocumentTransformers(new DocumentPosEvents(Producer::GeniePos))
            ->withDocumentTransformers(fn (OpenApi $openApi) => $openApi->secure(
                $this->serviceToken('The Genie POS backend\'s service token from Keycloak, by the client credentials grant as `genie-pos`. Keycloak adds the audience `cdp-api`.'),
            ))
            ->withDocumentTransformers($this->servedFromStaging(...));
        // Scramble opens the docs pages in the local environment itself. Staging opens them too, signed in or not, to
        // the teams building against these APIs; calling an API still takes a service token.
        Gate::define('viewApiDocs', fn (?User $user = null): bool => $this->app->environment('staging'));
    }

    /**
     * A backend's service token, as an OAuth 2 client credentials flow, so the docs page gets one from Keycloak itself:
     * the caller types its client ID and secret, and Authorize fetches the token (the client lets the CDP's origin in).
     * The committed specs name the dev realm's token URL, beside their local server; staging names its own Keycloak.
     */
    private function serviceToken(string $description): SecurityScheme
    {
        $issuer = $this->app->environment('staging') ? (string) config('genie-auth.issuer') : self::LOCAL_ISSUER;

        return (new Oauth2SecurityScheme)
            ->flow('clientCredentials', fn (OAuthFlow $flow) => $flow->tokenUrl(rtrim($issuer, '/').'/protocol/openid-connect/token'))
            ->setDescription($description)
            ->as('serviceToken');
    }

    /**
     * On staging, the docs page sends its requests to staging, not to the committed spec's local server. The specs are
     * exported elsewhere, so they keep their fixed server.
     */
    private function servedFromStaging(OpenApi $openApi, OpenApiContext $context): void
    {
        if ($this->app->environment('staging')) {
            $openApi->servers = [Server::make(url($context->config->apiPath()->serverPath()))->setDescription('Staging')];
        }
    }
}
