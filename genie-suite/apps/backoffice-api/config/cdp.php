<?php

/*
|--------------------------------------------------------------------------
| Genie CDP (customer sign-in for the mini program)
|--------------------------------------------------------------------------
| Customers sign in by phone + code as Members of the business's Tenant in
| Genie's CDP. The API calls the CDP's consumer API as the Keycloak client
| `genie-mini-program` (client credentials).
|
| Which Tenant a business is: `businesses.tenant_id`, set with
| `php artisan business:link-tenant`. A business not linked has no customer
| sign-in. An empty CDP_URL turns the CDP off for every business.
|
| CDP_PUBLIC_URL is the CDP as a phone's browser reaches it, for its opt-out
| page (`{public_url}/o`); empty means the same as CDP_URL. Set it when the API
| reaches the CDP on an internal address.
*/

return [
    'url' => rtrim((string) env('CDP_URL', ''), '/'),
    'public_url' => rtrim((string) (env('CDP_PUBLIC_URL') ?: env('CDP_URL', '')), '/'),
    'token_url' => env('CDP_TOKEN_URL'),
    'client_id' => env('CDP_CLIENT_ID', 'genie-mini-program'),
    'client_secret' => env('CDP_CLIENT_SECRET'),
    'timeout' => (int) env('CDP_TIMEOUT', 5),
];
