<?php

/*
| The CDP is SaaS only, so it signs in only through Keycloak (ADR-021). Defaults live in
| packages/genie-auth/config/genie-auth.php.
*/

return [

    'mode' => 'sso',

    'issuer' => env('GENIE_AUTH_ISSUER'),
    'client_id' => env('GENIE_AUTH_CLIENT_ID', 'cdp'),
    'client_secret' => env('GENIE_AUTH_CLIENT_SECRET'),
    'redirect' => env('GENIE_AUTH_REDIRECT_URI', '/auth/sso/callback'),

    // Sign-in needs the Tenant's cdp entitlement and at least one CDP role.
    'product' => 'cdp',

    'home' => '/',
    'post_logout_redirect' => '/',

    'logout_route' => true,

    'discovery_cache_seconds' => 3600,

    // Genie POS (slice 5) and the mini program's backend (slice 13a) call /api/v1 with client credentials tokens for
    // the cdp-api audience. Each API's middleware group names the one client it takes (bootstrap/app.php).
    'service_tokens' => [
        'audience' => 'cdp-api',
        'clients' => ['genie-pos'],
    ],

    // The CDP's read-only service account for Keycloak's Admin API (`view-organizations` only). Genie POS and the
    // consumer API's callers name a Tenant in `Genie-Tenant-Id`, and the CDP reads that Tenant's Organization for its
    // entitlements and name (slice 5, D2), through genie-auth's TenantDirectory. The Admin API URL defaults to the
    // issuer's. The cache prefix keeps the keys the CDP used before the directory moved to genie-auth.
    'directory' => [
        'client_id' => env('KEYCLOAK_ADMIN_CLIENT_ID', 'cdp-admin'),
        'client_secret' => env('KEYCLOAK_ADMIN_CLIENT_SECRET'),
        'admin_url' => env('KEYCLOAK_ADMIN_URL'),
        'cache_prefix' => 'cdp',
    ],

];
