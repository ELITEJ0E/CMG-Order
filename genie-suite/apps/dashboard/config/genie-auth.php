<?php

/*
| Sign-in for the Analytical Dashboard (ADR-021). Defaults live in packages/genie-auth/config/genie-auth.php.
| SaaS: GENIE_AUTH_MODE=sso, signing in through Genie's Keycloak.
| Self-hosted: GENIE_AUTH_MODE=local, Fortify login with users managed by the site admin.
*/

return [

    'mode' => env('GENIE_AUTH_MODE', 'local'),

    'issuer' => env('GENIE_AUTH_ISSUER'),
    'client_id' => env('GENIE_AUTH_CLIENT_ID', 'dashboard'),
    'client_secret' => env('GENIE_AUTH_CLIENT_SECRET'),
    'redirect' => env('GENIE_AUTH_REDIRECT_URI', '/auth/sso/callback'),

    'product' => 'dashboard',

    'home' => '/',
    'post_logout_redirect' => env('GENIE_AUTH_POST_LOGOUT_REDIRECT_URI', '/'),

    // Fortify owns POST /logout; RouteFortifyThroughSso sends it to the SSO sign-out in sso mode.
    'logout_route' => false,

    'discovery_cache_seconds' => 3600,

];
