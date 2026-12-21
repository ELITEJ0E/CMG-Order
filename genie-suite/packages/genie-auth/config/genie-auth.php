<?php

return [

    /*
    | local: the app's own login (self-hosted Dashboard). sso: sign in through Genie's Keycloak. api: nobody signs in
    | through genie-auth; the app only takes service tokens and reads the Tenant directory (the POS, whose staff sign in
    | with a PIN on its devices), so it gets no SSO routes, views or tables.
    */
    'mode' => env('GENIE_AUTH_MODE', 'local'),

    /*
    | OIDC client for this app. The issuer is the Keycloak realm URL, e.g. http://localhost:8180/realms/genie.
    */
    'issuer' => env('GENIE_AUTH_ISSUER'),
    'client_id' => env('GENIE_AUTH_CLIENT_ID'),
    'client_secret' => env('GENIE_AUTH_CLIENT_SECRET'),
    'redirect' => env('GENIE_AUTH_REDIRECT_URI', '/auth/sso/callback'),

    /*
    | Which Genie product this app is: dashboard or cdp (Genie\Auth\Access\Product).
    | Signing in to the Dashboard or the CDP needs the Tenant's entitlement and at least one of the product's roles.
    */
    'product' => env('GENIE_AUTH_PRODUCT'),

    /*
    | Where users land after sign-in and after sign-out.
    */
    'home' => '/',
    'post_logout_redirect' => env('GENIE_AUTH_POST_LOGOUT_REDIRECT_URI', '/'),

    /*
    | Register POST /logout. Off for apps whose own auth stack (Fortify) already owns that route.
    */
    'logout_route' => true,

    'discovery_cache_seconds' => 3600,

    /*
    | Service tokens: other backends calling this app's API with a client credentials token from Keycloak
    | (Genie\Auth\Tokens\ServiceToken). The token's audience must include `audience`, and the calling client must be
    | one of `clients`. Off when the audience is null.
    */
    'service_tokens' => [
        'audience' => null,
        'clients' => [],
    ],

    /*
    | The Tenant directory (Genie\Auth\Tenants\TenantDirectory): Tenants' Keycloak Organizations, read through the
    | Admin API as this app's own service account, whose only role is view-organizations. Needed only by an app that
    | serves Tenants it does not sign in as. The admin URL defaults to the issuer's (/realms/ becomes /admin/realms/).
    | Each app's answers and token are cached under its cache prefix, by default its client ID.
    */
    'directory' => [
        'client_id' => env('KEYCLOAK_ADMIN_CLIENT_ID'),
        'client_secret' => env('KEYCLOAK_ADMIN_CLIENT_SECRET'),
        'admin_url' => env('KEYCLOAK_ADMIN_URL'),
        'cache_prefix' => null,
    ],

    /*
    | Back-channel logout. An app session started through SSO ends when Keycloak reports a logout for it,
    | and at the latest this long after sign-in (the realm's SSO Session Max).
    */
    'sso_session_lifetime_minutes' => 600,

];
