<?php

use App\Console\AttachItemImages;
use App\Console\ConsolidateEinvoices;
use App\Console\IssuePairingCode;
use App\Console\PosDemo;
use App\Console\RetryCdpOutbox;
use App\Console\RetryEinvoiceOutbox;
use App\Console\SweepCdpOutbox;
use App\Console\SweepEinvoiceOutbox;
use App\Database\PrepareSchemas;
use App\Domain\RuleViolation;
use App\Http\Api\ApiProblem;
use App\Http\Api\Problems;
use App\Http\Api\RequireIdempotencyKey;
use App\Http\Api\SetServiceTenant;
use App\Http\Middleware\AssignRequestId;
use App\Http\Terminal\AuthenticateDevice;
use App\Http\Terminal\RequireMinimumVersion;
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
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Three APIs, each versioned by its path (plan C7): the terminal API for POS devices, the admin API for the back
        // office, the pipeline API for the data pipeline (B13). Each has its own middleware group and OpenAPI document.
        // Beside them, the e-receipt page.
        then: function (): void {
            Route::middleware('terminal')->prefix('api/terminal/v1')->group(base_path('routes/terminal.php'));
            Route::middleware('admin')->prefix('api/admin/v1')->group(base_path('routes/admin.php'));
            Route::middleware('pipeline')->prefix('api/pipeline/v1')->group(base_path('routes/pipeline.php'));
            Route::middleware('throttle:receipts')->group(base_path('routes/receipts.php'));
        },
    )
    ->withCommands([PrepareSchemas::class, PosDemo::class, AttachItemImages::class, IssuePairingCode::class, SweepCdpOutbox::class, RetryCdpOutbox::class, SweepEinvoiceOutbox::class, RetryEinvoiceOutbox::class, ConsolidateEinvoices::class])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AssignRequestId::class);

        // Each API's own group, limited per caller (the rate limiters are in AppServiceProvider). The terminal API's
        // routes sign the device in with the group `device`, but for the time and pairing. The admin API takes only
        // the Back Office's service tokens, acting for the Tenant it names, which must have the POS (ADR-047); the
        // pipeline API only the data pipeline's, on the same terms, and only reads (no Idempotency-Key). Each service
        // API takes its own client alone. Route models are bound once the Tenant is set, so they are the Tenant's only;
        // a POST is idempotent per Tenant.
        $middleware->group('terminal', ['throttle:terminal', SubstituteBindings::class]);
        $middleware->group('device', [AuthenticateDevice::class, RequireMinimumVersion::class, RequireIdempotencyKey::class]);
        $middleware->group('admin', [
            AuthenticateServiceClient::class.':backoffice',
            SetServiceTenant::class,
            'throttle:admin',
            SubstituteBindings::class,
            RequireIdempotencyKey::class,
        ]);
        $middleware->group('pipeline', [
            AuthenticateServiceClient::class.':data-pipeline',
            SetServiceTenant::class,
            'throttle:pipeline',
            SubstituteBindings::class,
        ]);
        // The rate limits count per Tenant and per device, so the caller is signed in first: a refused request is not
        // counted. Bindings and idempotency come after both.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: SetServiceTenant::class);
        $middleware->prependToPriorityList(before: SetServiceTenant::class, prepend: AuthenticateServiceClient::class);
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: AuthenticateDevice::class);
        $middleware->appendToPriorityList(after: SubstituteBindings::class, append: RequireIdempotencyKey::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Answers to the caller, not faults of the POS.
        $exceptions->dontReport([ApiProblem::class, InvalidServiceToken::class, RuleViolation::class]);
        $exceptions->render(fn (Throwable $exception, Request $request) => Problems::handles($request) ? Problems::render($exception) : null);
    })->create();
