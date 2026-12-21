<?php

/*
| The consumer API's OpenAPI document (slice 13a, ADR-029): what differs from config/scramble.php, the Genie POS API's. The
| provider registers it as Scramble's `consumer` API: `php artisan scramble:export --api=consumer`.
*/

return [
    'api_path' => 'api/v1/consumer',

    'export_path' => 'resources/contracts/genie-mini-program-cdp/openapi.json',

    'info' => [
        'version' => '0.29.0',

        'description' => <<<'MD'
            The CDP's API for the Mini Program Backend and the mobile app's backend: the customer, not the order.
            Each backend owns its orders, their menu, bills and payments (ADR-029); the CDP records each order only
            once it is completed.

            - **Members:** the customer signs in with a code sent to their phone, which signs a new phone up (ADR-030).
              The answer carries a Member Token, a JWT the CDP signs for the calling backend: keep it as the
              customer's session, and check it with the keys at `/.well-known/jwks.json`. Its `sub` is the
              `member_id` that goes on the order they earn on; with none, the order is a Walk-in's.
            - **Account:** a signed-in Member's own profile, consent and loyalty standing, which they edit (the phone
              excepted), and their points history and Visits (slice 13c). Changes are recorded in the caller's
              channel.
            - **Points-to-cash:** a signed-in Member spends points as a discount on an order's bill, with no code of
              its own (ADR-031). The points are held on the order's ID.
            - **Vouchers:** the mobile app's backend only (slice 7). A signed-in Member's Wallet lists their Vouchers,
              each once with a count of their copies. The app holds a Voucher on an order's ID for its discount, the
              CDP picks which copy (slice 13f), and the order uses it when it completes.
            - **Rewards:** the mobile app's backend only (slice 13d, ADR-032). A Reward is one of the Tenant's Vouchers
              offered for points, to every Member or to some Tiers (slice 13e): exchanging spends the points at once
              and puts a copy of the Voucher in the Wallet, beside any copies of it the Member holds already.
            - **Events:** the Mini Program Backend only. Each mini program order, once completed, as an
              `OrderCompleted` POS Event, which earns its Member points and spends the points held on it; then
              `OrderVoided` or `OrderRefunded`, which take back what it earned and give back what it spent (slice
              06b): the points pro rata, and a Voucher on a void or full refund. The mobile app's orders reach the CDP through Genie POS, which reports
              them, and their `OrderCompleted` lists the reservations they used.

            The backends call this API with a service token from Keycloak (client credentials as
            `genie-mini-program` or `genie-mobile-app`, audience `cdp-api`), naming the Tenant in `Genie-Tenant-Id`.
            Every `POST` takes an `Idempotency-Key`. Errors are `application/problem+json` with a stable `code`.
            Amounts are in sen.

            The prose contract is `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md`; this spec is
            generated from the code (`php artisan scramble:export --api=consumer`).
            MD,
    ],

    'ui' => [
        'title' => 'Mini program and mobile app ↔ CDP',
    ],

    /*
     * Locally only, the service client Authorize comes filled with: the mini program's, which may deliver events.
     */
    'try_it' => [
        'dev_client' => ['id' => 'genie-mini-program', 'secret' => 'dev-genie-mini-program-secret'],
    ],

    'servers' => [
        'Local' => 'http://localhost:8002/api/v1/consumer',
    ],
];
