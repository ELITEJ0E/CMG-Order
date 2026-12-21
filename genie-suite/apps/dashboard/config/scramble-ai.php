<?php

/*
| The AI data API's OpenAPI document (ADR-042, plan stage 3, 6): what differs from the Dashboard's API, whose Scramble
| config the AppServiceProvider sets. The provider registers it as Scramble's `ai` API, with the cards documented from
| the card registry (DocumentAiCards): `php artisan scramble:export --api=ai`.
*/

return [
    'api_path' => 'api/ai/v1',

    // At the repo root, beside the AI Engine's contract.
    'export_path' => dirname(base_path(), 2).'/docs/ai-engine/data-openapi.json',

    'info' => [
        'version' => '1',

        'description' => <<<'MD'
            What the AI Engine reads of one Tenant's data while it answers a Question or writes a Daily Brief: the Dashboard's own cards, figure for figure (ADR-042).

            - **Grant.** Every request carries the data grant Laravel issued for the call as its bearer. The grant names the Tenant; no request does.
            - **Mask Tokens.** Outlets and products appear only as Mask Tokens (`outlet_…`, `product_…`), never by id or name. `masking/map` holds the names, for the AI Engine's mask store.
            - **Filters.** Every card takes the same filters. A filter a card can't apply isn't an error: the card answers without it and lists it in `filters.not_applied`.
            - **Envelope.** Each card answers with `card`, `params`, `filters`, `data_through` and `data`.
            - **Tables.** A table's rows come with `omitted`, the rows `limit` left out.
            - **Errors.** An unknown card is a 404; a bad parameter is a 422 naming its allowed values; a 429 comes only when a rate limit is set, and it counts cards a minute per Tenant.

            Generated from the code: `php artisan scramble:export --api=ai`. A grant reads its Tenant's copy at `openapi.json`, with the Tenant's channels and order types as enums.
            MD,
    ],

    'ui' => [
        'title' => 'Genie AI data API',
    ],
];
