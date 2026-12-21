<?php

/*
 * The CDP (B11): the POS finds and signs up members through its POS API, and sends it each sale and refund. The POS
 * calls it as the Keycloak client `genie-pos` (client credentials, audience `cdp-api`; dev realm:
 * infra/keycloak/realm-genie.json). The contract: apps/cdp/resources/contracts/genie-pos-cdp.
 */
return [
    // The CDP's POS API, e.g. http://localhost:8002/api/v1. Unset, every call answers 503 cdp_unavailable.
    'url' => env('CDP_URL'),

    'client_id' => env('CDP_CLIENT_ID', 'genie-pos'),
    'client_secret' => env('CDP_CLIENT_SECRET'),

    // The realm's token endpoint, from the issuer the POS already trusts.
    'token_url' => env('CDP_TOKEN_URL') ?: rtrim((string) env('GENIE_AUTH_ISSUER'), '/').'/protocol/openid-connect/token',

    // Seconds: a till's call (the contract's §3: the till falls back to a capture), and a batch of events from the queue.
    'timeout' => (int) env('CDP_TIMEOUT', 3),
    'events_timeout' => (int) env('CDP_EVENTS_TIMEOUT', 10),
];
