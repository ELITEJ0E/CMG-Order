# Slice F map: where the code goes

For the builder of [`mp-slice-f-popup-opt-out.md`](./mp-slice-f-popup-opt-out.md). Start here, not from exploring. Paths are under genie-backoffice `/Users/bx.chiew/dev/work/genie-backoffice-mp-cdp` unless they start with `genie-suite`. Line numbers are at `abce4fd`.

## The CDP, as built (genie-suite `apps/cdp`)

### `GET /api/v1/consumer/content` (§3.11)

- Route: `routes/consumer.php:56`, in the `consumer-api` group (service token, `Genie-Tenant-Id`, per-Tenant rate limit). Open to both clients; no Member Token, no device.
- Controller: `app/Customer/Consumer/Http/ContentController.php:30-55`. The answer is **wrapped in `data`**:

  ```json
  { "data": {
      "banners": [],
      "popup": { "id": 12, "message": "≤ 60 chars", "colour": "#4f46e5",
                 "image_url": "https://…/storage/…" , "image_width": 1200, "image_height": 600,
                 "button": "menu", "voucher": null } } }
  ```

  - `popup` is `null` when none is shown on the Mini Program. `banners` is always `[]` for `genie-mini-program`.
  - `image_url`, `image_width` and `image_height` are all `null` with no image. `image_url` is `Storage::disk(config('cdp.content.disk'))->url($path)` (`app/Customer/Content/Content.php:46-49`), public, absolute (from the CDP's `APP_URL`; `http://localhost:8002/storage/…` locally).
  - `button`: `menu`, `membership`, `app_download`, or `voucher` (`app/Customer/Content/ContentButton.php`). The editor refuses `voucher` unless the item shows on the Mobile App alone (`Http/SaveContentRequest.php:115`), so a mini pop-up is never `voucher`.
  - `voucher` is `{ id, name }` or `null`: the mini ignores it.
- Errors: as every consumer call, problem+json with `code`: `401 unauthenticated`, `403 cdp_not_entitled`, `429 rate_limited`, `503 service_unavailable`.
- The button's words on the phone: `resources/js/content.ts:20-31`: `menu` → "Menu", `membership` → "Membership", `app_download` → "App download", `voucher` → "View voucher".
- The staff's phone preview of a mini pop-up: `resources/js/components/content/PhonePreview.vue:147-158`. ✕ top right, an image (or colour) panel on top, then the message (bold), the button, and "Not now" (mini only). Card radius 12 px on the mini.

### The opt-out page, `POST {CDP}/o` (§3.8)

- Route: `bootstrap/app.php:64-69`. `Route::match(['get','post'], '/o', OptOutController::token)`, `throttle:opt-out` (30 a minute per IP, `app/Providers/AppServiceProvider.php:190`). No session, no CSRF, not under `/api/v1/consumer`.
- Controller: `app/Customer/Members/Http/OptOutController.php:34-44`. It reads `member_token` from the POST body only. A GET or a bad token gets `403` with the page "This link no longer works" and the hint "Open it again from the mini program."
- Token check: `app/Customer/SignIn/MemberTokens.php:67-92`. Its signature, `iss`, `aud` (either consumer client), `sub`, and `tenant_id` (int).
- Success: `200` HTML, "{Tenant name} will no longer send you marketing messages.", with *Opt in again*. Headers `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex`. Posting again is the same.
- End-to-end example: genie-suite `infra/fake-pos/fake_mini_program.py:245-267` (`opt_out()`).

## F1. The pop-up

### apps/api

| File | Lines | Change |
|---|---|---|
| `app/Cdp/CdpClient.php` | 71-75 `get()`, 82-94 `call()`, 101-114 `send()` | `get(string $tenantId, string $path, ?int $timeout = null): ?Response`; pass the timeout through `call()` to `send()`, which uses `$timeout ?? (int) config('cdp.timeout')` at line 109. The Keycloak token call (`token()`, 116-136) keeps `cdp.timeout`. |
| `app/Cdp/Popups.php` | new | `final class Popups`, constructed with `CdpClient`. `TIMEOUT = 2`, `TTL = 60`. `current(Business $business): ?array`: `tenantFor()` null → null, no call. Else it reads `Cache::get("cdp:popup:{$tenant}")` (stored as `['popup' => ?array]` so a "none" is a hit); on a miss it calls `$this->cdp->get($tenant, 'content', self::TIMEOUT)`, shapes `json('data.popup')` (or null for a non-200 or no answer, logged `logger()->warning('CDP popup unavailable', ['tenant' => …, 'status' => $r?->status(), 'problem' => $r?->json('code')])`), and puts it for `TTL` seconds. The plan's F1 API section gives the shaping rules. |
| `app/Http/Controllers/Api/V1/PopupController.php` | new | `show(string $business): JsonResponse`: `Business::query()->where('slug', $business)->firstOrFail()`, then `response()->json(['data' => ['popup' => $this->popups->current($model)]])`. Constructor-inject `Popups`, as `BusinessController:28-30` injects `CdpClient`. |
| `routes/api.php` | 40-57 (the `businesses/{business}` group); after line 47 | `Route::get('popup', [PopupController::class, 'show'])->name('popup.show');` and its `use` at lines 5-13. |

Signatures it calls:

- `CdpClient::tenantFor(Business $business): ?string` (`CdpClient.php:43-50`): null when `cdp.url` is empty or `businesses.tenant_id` is null.
- `CdpClient::get(string $tenantId, string $path): ?Response` (71-75): `null` when the CDP or Keycloak can't be reached; else the response as is (any status). Base URL `config('cdp.url').'/api/v1/consumer'`. Headers: `Genie-Tenant-Id`, `Accept: application/json`, Bearer service token. A 401 gets one retry with a fresh token.
- `Genie\Shared\Mini\MiniThemeTokens::isValidHex(string): bool` (`packages/genie-shared/src/Mini/MiniThemeTokens.php:93-96`), for `colour`.

Cache: `CACHE_STORE=database` in deploy (`.env.example:40`), `array` in tests (`phpunit.xml:25`), so tests start empty.

### apps/mini

| File | Lines | Change |
|---|---|---|
| `app/Services/GenieApi.php` | 29-36 `client()`; model: `customerStanding()` 145-156 | `public function popup(string $businessId, string $version = 'v1'): ?array`. It calls `$this->client()->timeout(self::POPUP_TIMEOUT)->get("{$version}/businesses/{$businessId}/popup")` with `POPUP_TIMEOUT = 2`, catches `ConnectionException` → null, and returns `$response->status() === 200 && is_array($response->json('data')) ? $response->json('data') : null`. |
| `app/Http/Controllers/StorefrontController.php` | 24 (constructor: `GenieApi $api`, `CustomerSessionStore $sessions`); 153-196 `menu()`; 185-189 the `view('menu', …)` | A private `popup(Request $request): ?array`: `$request->attributes->get('business')['customers']['cdp'] ?? false` false → null. Key `'popup_asked.'.$businessId` in `$request->session()`: if present → null. Else `$this->api->popup($businessId, $version)`; when not null, `session()->put(key, true)` and return its `['popup']`; null → return null (asked again next time). Pass `'popup' => $this->popup($request)` at line 185. `preview()` (lines 80-86 render `menu`) is unchanged. |
| `resources/views/partials/cdp-popup.blade.php` | new | The card. Pattern: checkout's OTP sheet. Styles `checkout.blade.php:203-215` (`.co-otp`, `.co-otp-dim`, `.co-otp-sheet`, `.co-otp-x`), keyframes 235-236 (`co-up`, `co-fade`), markup 397-404 (`role="dialog" aria-modal="true"`, dim and ✕ with a `data-…-close`), Escape 981. Copy into `.pp-*` (and `@keyframes pp-…`) inside the partial; centre the card instead of a bottom sheet. Popup fields: `id`, `message`, `colour` (`?string`), `image` (`?{url,width,height}`), `button` (`?{opens,label}`). |
| `resources/views/menu.blade.php` | 17-26 and 208-210 (`@section('content')` … `@if ($menu === null)` … `@endif` / `@endsection`) | `@include('partials.cdp-popup', ['popup' => $popup ?? null])` between line 209 `@endif` and line 210 `@endsection`; the partial renders nothing for null. |

Theme variables available on every page (`layouts/app.blade.php:15-19`): `--c-action-primary`, `--c-surface-white`, `--c-text-primary`, `--c-text-secondary`, `--c-surface-soft`, `--c-accent`, `--c-bg-page`. The menu extends `layouts.app`; the page shell is `max-w-md` (28rem).

Business payload as the mini has it: `$request->attributes->get('business')` / `$business` in views, set by `app/Http/Middleware/ResolveBusinessContext.php:40-46`; `customers` is `{ cdp: bool, redeem: bool }` (API `BusinessController.php:89-92`).

## F2. "Stop marketing messages"

### apps/api

| File | Lines | Change |
|---|---|---|
| `config/cdp.php` | 16-22 | `'public_url' => rtrim((string) env('CDP_PUBLIC_URL', env('CDP_URL', '')), '/'),` and a line in the header comment (3-14). |
| `.env.example` | 73-80 | `CDP_PUBLIC_URL=` with a comment: the CDP as a phone's browser reaches it, for its opt-out page; empty = `CDP_URL`. |
| `app/Http/Controllers/Api/V1/CustomerController.php` | docblock 15-37; model: `standing()` 111-137; `refuse()` 197-200 | `public function optOut(Request $request, string $business): JsonResponse`. It runs `business()` (162-165) and `tenantFor()` (null → `refuse(409, 'customers_unavailable', 'Sign-in is not available for this store.')`), then `$this->tokens->member($request->bearerToken(), $tenant)` (null → `refuse(401, 'signed_out', 'Please sign in again.')`), then `response()->json(['action' => config('cdp.public_url').'/o', 'field' => 'member_token'])`. Add it to the docblock's route list. |
| `routes/api.php` | after line 53 | `Route::get('customer/opt-out', [CustomerController::class, 'optOut'])->name('customer.opt-out');` with a comment, as line 52. |

Signatures:

- `MemberTokens::member(string $token, string $tenantId): ?string` (`app/Cdp/MemberTokens.php:31-44`): the `sub`, or null (bad signature, expired, `aud` ≠ `cdp.client_id`, `tenant_id` ≠ the Tenant, keys unavailable). It fetches `{cdp.url}/.well-known/jwks.json`, cached an hour.

### apps/mini

| File | Lines | Change |
|---|---|---|
| `app/Services/GenieApi.php` | model: `customerStanding()` 145-156 and `postJson()` 174-183 | `public function customerOptOut(string $businessId, string $token, string $version = 'v1'): array`, which returns `[status, body]`, status 0 on `ConnectionException`. It is `$this->client($token)->get("{$version}/businesses/{$businessId}/customer/opt-out")`. |
| `app/Http/Controllers/MarketingOptOutController.php` | new | Invokable: `__invoke(Request $request, string $business_id, string $version): Response`. Constructor: `GenieApi`, `CustomerSessionStore`. `$session = $this->sessions->get($request, $business_id)`; null or `isExpired()` → view state `signed_out`, 401. Else `customerOptOut()`: 200 with `action` matching `#^https?://#i` and a non-empty string `field` → `handoff` (200, with `action`, `field`, `token`); 401 → `signed_out` (401); anything else → `unavailable` (503). Every answer gets `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex`. |
| `resources/views/marketing-opt-out.blade.php` | new | `@extends('layouts.plain')` (`layouts/plain.blade.php`, full-screen, themed). `handoff`: "Opening your marketing settings…", `<form id="mo-form" method="post" action="{{ $action }}"><input type="hidden" name="{{ $field }}" value="{{ $token }}"><noscript><button type="submit">Continue</button></noscript></form><script>document.getElementById('mo-form').submit()</script>`. `signed_out` and `unavailable`: the plan's wording, and "You can close this tab." No sign-in link. |
| `routes/web.php` | after line 93 (`sign-out`); `use` lines 5-10 | `Route::post('marketing/opt-out', MarketingOptOutController::class)->withoutMiddleware(ResolveCustomer::class)->name('mini.marketing.opt-out');` with a comment saying why the middleware is skipped. `ResolveCustomer::expired()` (`app/Http/Middleware/ResolveCustomer.php:87-98`) answers a non-GET with JSON 401, which the new tab would show raw. |
| `resources/views/order-confirmed.blade.php` | `<style>` 26-120 (add `.oc-optout` after 119); `$ctx` line 15; the order section ends at 184, `</main>` at 185 | After line 183 (the `oc-earned` block's end, inside the section): `@if ($customer !== null && ($business['customers']['cdp'] ?? false))` `<form class="oc-optout" method="post" action="{{ route('mini.marketing.opt-out', $ctx) }}" target="_blank" rel="noopener">@csrf<button type="submit">Stop marketing messages</button></form>` `@endif`. `$customer` is shared by `ResolveCustomer.php:74-75` (null for a guest). The page's script (188-337) is untouched. `main` stays hidden when there is no order in sessionStorage, and the button with it. |

Signatures:

- `CustomerSessionStore::get(Request $request, string $businessId): ?CustomerSession` (`app/Services/CustomerAuth/CustomerSessionStore.php:23-28`). The session key is `customer_auth.{businessId}`.
- `CustomerSession::$token` (the Member Token), `isExpired(): bool` (`CustomerSession.php:15-30`). `toArray()` (37-44) is the stored shape: `{ token, expires_at, customer: { id, phone, name, points, points_name } }`. The store adds `validated_at`.

## Tests

### apps/api

- **Helpers:** `tests/Feature/Concerns/SignsMemberTokens.php`. Use it as `CustomerStandingTest` does (`use SignsMemberTokens;`, `const CDP`, `const MEMBER`): `memberToken(array $claims = [], string $kid = 'cdp-1')` (31-37; defaults `aud` `genie-mini-program`, `tenant_id` 3, `exp` +1 day) and `jwks()` (25-28) for `self::CDP.'/.well-known/jwks.json'`.
- **The model setUp:** `tests/Feature/CustomerStandingTest.php:31-56`. It sets the `cdp.*` config, `Business::query()->forceCreate([... 'slug' => 'hungry-house', 'tenant_id' => 3])` and `Http::fake([TOKEN_URL => …access_token…, CDP.'/.well-known/jwks.json' => fn () => $this->jwks(), CDP.'/api/v1/consumer/…' => fn () => …])`, with a property the test changes for the CDP's status.
- **A connection failure:** `fn () => throw new \Illuminate\Http\Client\ConnectionException('down')` (`tests/Feature/CustomerSignInTest.php:151`), or `Http::failedConnection()` (`CdpEventDeliveryTest.php:80`).
- **Counting CDP calls** (cache): `Http::assertSentCount(n)` counts Keycloak and JWKS calls too, so filter: `Http::recorded(fn ($r) => str_ends_with($r->url(), '/consumer/content'))->count()`.
- **An assertion that breaks:** none. The Business payload's `customers` is unchanged (`CustomerStandingTest.php:95-102` asserts it exactly).
- New: `tests/Feature/CdpPopupTest.php` (F1), `tests/Feature/CustomerOptOutTest.php` (F2). The plan lists the cases.

### apps/mini

- **The model:** `tests/Feature/CustomerSignInTest.php:19-43`. `API = 'http://api.test/api'`, `BASE = '/hungry-house/v1'`; setUp sets `services.genie_api.base_url`, `customer_auth.driver = external`, forgets `GenieApi` and `CustomerAuthProvider`, and turns off `ValidateCsrfToken`. `fakeApi(array $routes)` does `Http::preventStrayRequests()` and fakes the business (with `customers.cdp`), `menu*` and `customer/standing`. Copy it. A stray request throws, so fake `…/popup` in every test that GETs the menu.
- **Signing in without the OTP steps:** `$this->withSession(['customer_auth.hungry-house' => (new CustomerSession('member-jwt', CarbonImmutable::now()->addHours(12), 'm-1', '+60123456789'))->toArray() + ['validated_at' => time()]])`. That avoids `ResolveCustomer`'s revalidation (`customer_auth.revalidate_seconds`, 60). Or sign in through the routes, as lines 92-93.
- **The popup's "asked" mark:** assert with `assertSessionHas('popup_asked.hungry-house', true)`; count the API calls with `Http::recorded(fn ($r) => str_ends_with($r->url(), '/popup'))->count()`.
- New: `tests/Feature/CdpPopupTest.php` (F1), `tests/Feature/MarketingOptOutTest.php` (F2). No mini test GETs the menu or the order-confirmed page today, so nothing existing breaks.

## Docs to touch

- genie-backoffice `docs/CHANGELOG.md` (newest on top, under `[Unreleased]`, line 12) and `docs/changelog/0020-cdp-popup.md` (F1), `0021-stop-marketing-messages.md` (F2). The latest detail file to copy the shape of is `0019-business-tenant-link.md`.
- genie-suite `docs/plans/full-suite/mp-user-flows.md` rows 2 and 14, the Order of work's F; `mp-cdp-deployment.md` step 4 (`CDP_PUBLIC_URL`) and its checks.
- The plan's Log: one line per sub-slice, with what was left for later.

## Local run

- The CDP from genie-suite (`composer run dev` in `apps/cdp`, on :8002) and Keycloak (:8180). `apps/api/.env` has `CDP_URL=http://localhost:8002`. Note that genie-backoffice `scripts/dev.sh` also starts the portal on :8002, so run one or the other there, or move one.
- A pop-up: the CDP's Banners and Pop-ups page (staff, Hungry House, Tenant 3), shown on the Mini Program.
- After the opt-out: the CDP's Member page shows the consent off. `fake_mini_program.py` does the same post.
