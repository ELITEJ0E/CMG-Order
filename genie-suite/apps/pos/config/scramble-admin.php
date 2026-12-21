<?php

/*
 * The admin API's OpenAPI document (ADR-026): what differs from config/scramble.php, the terminal API's. The provider
 * registers it as Scramble's `admin` API, at /docs/api/admin: `php artisan scramble:export --api=admin`.
 */
return [
    'api_path' => 'api/admin/v1',

    'export_path' => 'resources/contracts/admin/openapi.json',

    'info' => [
        'version' => '0.1.0',

        'description' => <<<'MD'
            The POS backend's API for its back office: outlets, the menu and POS staff, until the Back Office publishes
            them (plan C2).

            Every request carries the Back Office's service token from Keycloak (client credentials as
            `backoffice`, audience `pos-api`) and names its Tenant in `Genie-Tenant-Id`. The Tenant must be
            active with the `pos` entitlement. Every request may carry a `Genie-Request-Id` (a UUID, the same on each
            retry), which is echoed on the response. Errors are `application/problem+json` (RFC 9457) with a stable
            `code`.

            The plan is `docs/plans/pos/plan.md`; this document is generated from the code
            (`php artisan scramble:export --api=admin`).
            MD,
    ],

    'ui' => [
        'title' => 'POS admin API',
    ],

    'servers' => [
        'Local' => 'http://localhost:8004/api/admin/v1',
    ],
];
