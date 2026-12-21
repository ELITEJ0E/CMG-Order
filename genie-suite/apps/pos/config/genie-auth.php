<?php

/*
| The POS signs nobody in through Keycloak: its staff sign in on its devices with a PIN. It uses genie-auth for two
| things only: the admin and pipeline APIs take service tokens (the Back Office's, the data pipeline's), and the Tenant
| directory says whether a Tenant has the `pos` entitlement. Defaults live in packages/genie-auth/config/genie-auth.php.
*/

return [

    // No SSO routes, views or sessions table.
    'mode' => 'api',

    // The Keycloak realm the service tokens and Organizations come from.
    'issuer' => env('GENIE_AUTH_ISSUER'),

    'discovery_cache_seconds' => 3600,

    // The Back Office calls /api/admin/v1, and the data pipeline /api/pipeline/v1 (B13), with client credentials
    // tokens for the pos-api audience (ADR-047). Each API's middleware group names its one client (bootstrap/app.php),
    // so neither token opens the other's API.
    'service_tokens' => [
        'audience' => 'pos-api',
        'clients' => ['backoffice', 'data-pipeline'],
    ],

    // The POS's read-only service account for Keycloak's Admin API (`view-organizations` only): a Tenant the Back
    // Office or a device acts for must be active with the `pos` entitlement. The Admin API URL defaults to the
    // issuer's.
    'directory' => [
        'client_id' => env('KEYCLOAK_ADMIN_CLIENT_ID', 'pos-admin'),
        'client_secret' => env('KEYCLOAK_ADMIN_CLIENT_SECRET'),
        'admin_url' => env('KEYCLOAK_ADMIN_URL'),
        'cache_prefix' => 'pos',
    ],

];
