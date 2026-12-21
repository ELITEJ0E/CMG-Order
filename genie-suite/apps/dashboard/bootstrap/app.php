<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LocaleCookie;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // The AI Engine's data API (ADR-042): bearer data grants, no session.
        api: __DIR__.'/../routes/ai.php',
        apiPrefix: 'api/ai/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            LocaleCookie::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The API, and the Dashboard's own JSON endpoints (the Ask Genie panel, Sync), which ask
        // for JSON: a validation error there is a 422 the caller reads, not a redirect back.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->wantsJson(),
        );
    })->create();
