<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\OpenApiVersion;

/*
 * The terminal API's OpenAPI document (ADR-026), Scramble's default API: /docs/api in the local environment, exported
 * by `php artisan scramble:export` to resources/contracts/terminal/openapi.json. The admin API's document differs only
 * where config/scramble-admin.php says.
 */
return [
    'api_path' => 'api/terminal/v1',

    'api_domain' => null,

    'export_path' => 'resources/contracts/terminal/openapi.json',

    'cache' => [
        'key' => 'scramble.openapi',
        'store' => 'file',
    ],

    'openapi_version' => OpenApiVersion::V3_1,

    'info' => [
        'version' => '0.1.0',

        'description' => <<<'MD'
            The POS backend's API for POS devices. The client is not chosen yet: this document is its contract, and
            any client generates its types from it.

            Every request may carry a `Genie-Request-Id` (a UUID, the same on each retry), which is echoed on the
            response. Errors are `application/problem+json` (RFC 9457) with a stable `code`.

            The plan is `docs/plans/pos/plan.md`; this document is generated from the code
            (`php artisan scramble:export`).
            MD,
    ],

    'ui' => [
        'title' => 'POS terminal API',
    ],

    'dev_tools' => [
        'enabled' => env('SCRAMBLE_DEV_TOOLS', env('APP_DEBUG', false)),
    ],

    /*
     * Every Laravel API's reference page is Scalar, pinned and set up the same way (ADR-026), as the CDP's and the
     * Dashboard's. No proxy, so Try it requests stay on this origin.
     */
    'renderer' => 'scalar',

    'renderers' => [
        'scalar' => [
            'view' => 'scramble::scalar',
            'cdn' => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.74.0',
            'theme' => 'default',
            // Scramble fills in Scalar's public proxy when this is left out (since 0.13.5x): null keeps it off.
            'proxyUrl' => null,
            'showDeveloperTools' => 'never',
            'telemetry' => false,
            'agent' => ['disabled' => true],
            'credentials' => 'include',
        ],
    ],

    // Fixed, so the committed export does not depend on APP_URL.
    'servers' => [
        'Local' => 'http://localhost:8004/api/terminal/v1',
    ],

    'enum_cases_description_strategy' => 'description',

    'enum_cases_names_strategy' => false,

    'flatten_deep_query_parameters' => true,

    // No `web`: the POS has no sessions or cookies, and the page needs neither.
    'middleware' => [
        RestrictedDocsAccess::class,
    ],

    'extensions' => [],

    'security_strategy' => null,
];
