<?php

/*
 * The pipeline API's OpenAPI document (ADR-026, B13): what differs from config/scramble.php, the terminal API's. The
 * provider registers it as Scramble's `pipeline` API, at /docs/api/pipeline: `php artisan scramble:export --api=pipeline`.
 */
return [
    'api_path' => 'api/pipeline/v1',

    'export_path' => 'resources/contracts/pipeline/openapi.json',

    'info' => [
        'version' => '0.1.0',

        'description' => <<<'MD'
            The POS backend's API for the data pipeline: each Tenant's outlets and menu, and each outlet's sold and
            voided orders and refunds, read only, for the warehouse.

            Every request carries the data pipeline's service token from Keycloak (client credentials as
            `data-pipeline`, audience `pos-api`), one client for every Tenant, and names its Tenant in
            `Genie-Tenant-Id`. The Tenant must be active with the `pos` entitlement. Every request may carry a
            `Genie-Request-Id` (a UUID), which is echoed on the response. Errors are `application/problem+json`
            (RFC 9457) with a stable `code`.

            Orders and refunds are read per outlet after a cursor over the outlet's change numbers: exact, with no
            order missed or read twice, an order written again served again at a higher `order_version`. Store each
            answer's `cursor` and send it next time. `cursor_ahead` (409) means the POS was restored behind it: read
            that outlet again without a cursor. Nothing is ever deleted.

            No personal data is served: no member, phone, name or email, no staff, notes, tables or receipt addresses.
            The documents are the same mapping the POS sends the CDP; their JSON Schemas and example pages are beside
            this file (`resources/contracts/pipeline`, its README).

            The plan is `docs/plans/pos/plan.md`; this document is generated from the code
            (`php artisan scramble:export --api=pipeline`).
            MD,
    ],

    'ui' => [
        'title' => 'POS pipeline API',
    ],

    'servers' => [
        'Local' => 'http://localhost:8004/api/pipeline/v1',
    ],
];
