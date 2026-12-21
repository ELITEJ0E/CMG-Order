<?php

use App\Automations\CheckRhythms;
use App\Automations\RunAutomations;
use App\Broadcasting\Whatsapp\ProvideStarterTemplates;
use App\Campaigns\AdvanceCampaigns;
use App\Campaigns\DispatchBroadcasts;
use App\Customer\Api\RequireIdempotencyKey;
use App\Customer\Api\SetApiTenant;
use App\Customer\Consumer\Http\RequireMobileAppEntitlement;
use App\Customer\Loyalty\ExpirePoints;
use App\Customer\Loyalty\GiveTierRewards;
use App\Customer\Loyalty\ReviewTiers;
use App\Customer\Members\Http\OptOutController;
use App\Customer\Members\Imports\PruneMemberImports;
use App\Customer\Members\Imports\ResumeMemberImports;
use App\Customer\Messaging\FailStuckSms;
use App\Customer\Messaging\ReleaseHeldSms;
use App\Customer\Moments\RebuildRhythms;
use App\Customer\Moments\RecordMoments;
use App\Customer\Pos\RetryPosEvents;
use App\Customer\Push\FailStuckPush;
use App\Customer\Push\InactivateStaleDevices;
use App\Customer\Push\ReleaseHeldPush;
use App\Customer\Referrals\GiveReferralRewards;
use App\Customer\Reservations\ExpireReservations;
use App\Customer\SignIn\JwksController;
use App\Customer\SignIn\MakeMemberTokenKey;
use App\Customer\Whatsapp\FailStuckWhatsapp;
use App\Customer\Whatsapp\ReleaseHeldWhatsapp;
use App\Database\PrepareSchemas;
use App\DemoTenants\CheckDemoTenant;
use App\DemoTenants\ResetDemoTenant;
use App\DemoTenants\SeedDemoTenant;
use App\Http\Api\ApiProblem;
use App\Http\Api\Problems;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LocaleCookie;
use App\Http\Middleware\SetCurrentTenant;
use App\Segments\EvaluateSegments;
use App\Segments\SyncPrebuiltSegments;
use Genie\Auth\Exceptions\InvalidServiceToken;
use Genie\Auth\Http\AuthenticateServiceClient;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
        health: '/up',
        // The consumer API (slice 13a, ADR-029), for the Mini Program Backend: contracts/genie-mini-program-cdp.md.
        then: function (): void {
            Route::middleware('consumer-api')->prefix('api/v1/consumer')->group(base_path('routes/consumer.php'));
            // The public keys that check Member Tokens (ADR-030), for anyone.
            Route::get('.well-known/jwks.json', JwksController::class)->name('jwks');
            // The opt-out page (slices 9b and 9d), for a Member's browser: no session and no CSRF check, as the Member
            // Token posted to it, or the code in the SMS link, is the proof. A code cut short gets the page's "no longer
            // works", not a bare 404, so it is checked by the page, not the route.
            Route::middleware('throttle:opt-out')->prefix('o')->group(function (): void {
                Route::match(['get', 'post'], '/', [OptOutController::class, 'token'])->name('opt-out');
                Route::get('{code}', [OptOutController::class, 'show'])->name('opt-out.link');
                Route::post('{code}', [OptOutController::class, 'optOut'])->name('opt-out.link.opt-out');
                Route::post('{code}/opt-in', [OptOutController::class, 'optIn'])->name('opt-out.link.opt-in');
            });
            // SMS gateways' delivery reports (slice 9).
            Route::middleware('throttle:sms-webhooks')->prefix('webhooks')->group(base_path('routes/webhooks.php'));
        },
    )
    ->withCommands([PrepareSchemas::class, RetryPosEvents::class, ExpirePoints::class, ReviewTiers::class, GiveTierRewards::class, GiveReferralRewards::class, ExpireReservations::class, MakeMemberTokenKey::class, SyncPrebuiltSegments::class, ProvideStarterTemplates::class, EvaluateSegments::class, ReleaseHeldSms::class, FailStuckSms::class, ReleaseHeldPush::class, FailStuckPush::class, ReleaseHeldWhatsapp::class, FailStuckWhatsapp::class, InactivateStaleDevices::class, RecordMoments::class, RebuildRhythms::class, DispatchBroadcasts::class, AdvanceCampaigns::class, RunAutomations::class, CheckRhythms::class, ResumeMemberImports::class, PruneMemberImports::class, SeedDemoTenant::class, ResetDemoTenant::class, CheckDemoTenant::class])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AssignRequestId::class);
        $middleware->web(append: [
            SetCurrentTenant::class,
            LocaleCookie::class,
            HandleInertiaRequests::class,
        ]);
        // Route model binding looks Members up within the current Tenant, so the Tenant is set first.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetCurrentTenant::class);
        $middleware->redirectGuestsTo(fn () => route('genie-auth.redirect'));

        // The Genie POS API (slice 5) and the consumer API (slice 13a): each takes only its own service clients,
        // acting for the Tenant it names, limited per Tenant, with every POST idempotent. No route model binding:
        // endpoints look their rows up themselves, within the Tenant.
        $middleware->group('api', [
            AuthenticateServiceClient::class.':genie-pos',
            SetApiTenant::class,
            'throttle:pos-api',
            RequireIdempotencyKey::class,
        ]);
        $middleware->group('consumer-api', [
            AuthenticateServiceClient::class.':genie-mini-program,genie-mobile-app',
            SetApiTenant::class,
            RequireMobileAppEntitlement::class,
            'throttle:consumer-api',
            RequireIdempotencyKey::class,
        ]);
        // The rate limit counts per Tenant, so the Tenant is set first.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: SetApiTenant::class);
        $middleware->prependToPriorityList(before: SetApiTenant::class, prepend: AuthenticateServiceClient::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Answers to the caller, not faults of the CDP.
        $exceptions->dontReport([ApiProblem::class, InvalidServiceToken::class]);
        $exceptions->render(fn (Throwable $exception, Request $request) => Problems::handles($request) ? Problems::render($exception) : null);
    })->create();
