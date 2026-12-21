<?php

return [
    /*
     * Requests a minute each API takes before it answers 429: the terminal API from one device (from one address for
     * the routes without a device token); the admin API and the pipeline API for one Tenant.
     */
    'terminal_api' => [
        'requests_per_minute' => (int) env('POS_TERMINAL_API_REQUESTS_PER_MINUTE', 600),
    ],

    /*
     * Pairing tries a minute from one address: the terminal API's one write without a device token, against codes
     * of 8 characters.
     */
    'pairing' => [
        'attempts_per_minute' => (int) env('POS_PAIRING_ATTEMPTS_PER_MINUTE', 5),
    ],

    'admin_api' => [
        'requests_per_minute' => (int) env('POS_ADMIN_API_REQUESTS_PER_MINUTE', 300),
    ],

    'pipeline_api' => [
        'requests_per_minute' => (int) env('POS_PIPELINE_API_REQUESTS_PER_MINUTE', 600),
    ],

    /*
     * E-receipt pages (GET /r/{token}) a minute from one address: enough for a customer, too few to guess tokens.
     */
    'receipts' => [
        'requests_per_minute' => (int) env('POS_RECEIPTS_REQUESTS_PER_MINUTE', 30),
    ],

    /*
     * How long a device's table lease lasts (App\Tables\TableLeases), in seconds: the device renews it every 30 s
     * while the ticket is open, so a renewal lost on wifi does not drop it, and a crashed tablet frees its table
     * within two minutes.
     */
    'table_lease_seconds' => (int) env('POS_TABLE_LEASE_SECONDS', 120),

    /*
     * The oldest terminal app (its `Genie-App-Version`, the part before the `+`) the terminal API still serves: a build
     * below it is answered 426 `app_update_required`, but on sync/commands, time and pairing. Empty: no minimum.
     */
    'min_terminal_version' => env('POS_MIN_TERMINAL_VERSION') ?: null,
];
