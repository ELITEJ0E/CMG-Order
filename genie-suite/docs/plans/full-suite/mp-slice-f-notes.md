# Slice F notes (builder's working notes)

Worktree: genie-backoffice `/Users/bx.chiew/dev/work/genie-backoffice-mp-cdp`, branch `feature/mp-cdp-integration`, base `abce4fd`. Don't commit.

## F1 (built 2026-12-02, not committed, awaiting review)

Decisions:
- `membership`, `app_download`, `voucher`, anything else → `button: null` (open question 1 deferred).
- No `CDP_PUBLIC_URL` in F1.
- Mini primary button: `background: var(--c-action-primary); color: var(--c-surface-white)`, as the menu's own primary buttons (not checkout's computed `$onPrimary`).

Files:
- api `app/Cdp/CdpClient.php`: `get(string $tenantId, string $path, ?int $timeout = null)`, through `call()` → `send()`.
- api `app/Cdp/Popups.php` (new): `TIMEOUT = 2`, `TTL = 60`, `current(Business): ?array`, cache key `cdp:popup:{tenant}` holds `['popup' => ?array]`.
- api `app/Http/Controllers/Api/V1/PopupController.php` (new), route `api.v1.popup.show` `GET businesses/{business}/popup`.
- mini `GenieApi::popup($businessId, $version)`, `POPUP_TIMEOUT = 2`.
- mini `StorefrontController::menu()` passes `popup`; private `popup(Request)`; session key `popup_asked.{business_id}`.
- mini `resources/views/partials/cdp-popup.blade.php` (new), included at the end of `menu.blade.php`.
- Tests: api `tests/Feature/CdpPopupTest.php`, mini `tests/Feature/CdpPopupTest.php`.
- Docs: genie-backoffice `docs/CHANGELOG.md`, `docs/changelog/0020-cdp-popup.md`.

Decisions made while building:
- The card is a native `<dialog>` opened with `showModal()` (guarded by `typeof showModal === 'function'`); buttons are `<form method="dialog">` submits; `autofocus` on the primary (or "Not now"); a click whose target is the `<dialog>` itself is the dim. Visually checked with playwright-cli on a rendered partial (colour, image, no button): Escape, ✕, Menu, Not now, dim all close; card clicks don't.
- A 200 from the CDP without `data.popup` (non-JSON, unwrapped) counts as a failure: none, cached, logged.
- Mini's `GenieApi::popup()` returns null (ask again) for any non-200 or a body without `data.popup`.
- Partial re-checks colour (isValidHex) and image URL (http(s)) and sizes.

Test counts at F1: api 92/92; mini 20/21 (`ExampleTest` fails as on main).
Gotcha: after restoring a Blade file with `cp`, run `php artisan view:clear` in apps/mini, or the compiled view is stale.

## F2 (built 2026-12-02, not committed, awaiting review)

Files:
- api `config/cdp.php`: `public_url` = `rtrim(env('CDP_PUBLIC_URL') ?: env('CDP_URL', ''), '/')`. `?:`, not env()'s default: `CDP_PUBLIC_URL=` (empty, as in `.env.example`) makes env() return '' and the default would never apply.
- api `.env.example`: `CDP_PUBLIC_URL=` after `CDP_TIMEOUT`.
- api `CustomerController::optOut()`, route `api.v1.customer.opt-out` `GET businesses/{business}/customer/opt-out`. Order: business (404) → tenantFor (409) → token (401) → `{ action: public_url.'/o', field: 'member_token' }`.
- mini `GenieApi::customerOptOut($businessId, $token, $version)`: `[status, body]`, 0 on ConnectionException.
- mini `App\Http\Controllers\MarketingOptOutController` (invokable), route `mini.marketing.opt-out` `POST marketing/opt-out`, `->withoutMiddleware(ResolveCustomer::class)`.
- mini `resources/views/marketing-opt-out.blade.php`: states `handoff` / `signed_out` (401) / `unavailable` (503); `.au-*` styles from `partials.auth-styles`.
- mini `order-confirmed.blade.php`: `.oc-optout` form at the end of the order section, `@if ($customer !== null && ($business['customers']['cdp'] ?? false))`.
- Tests: api `tests/Feature/CustomerOptOutTest.php` (6), mini `tests/Feature/MarketingOptOutTest.php` (13 with the data provider).
- Docs: genie-backoffice `docs/CHANGELOG.md`, `docs/changelog/0021-stop-marketing-messages.md`.

Decisions:
- Expired session: not forgotten by the controller (forget() regenerates the CSRF token the order tab holds); ResolveCustomer forgets it on the next page.
- Every answer, fallbacks too: `Cache-Control: no-store, private`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex`.
- Unavailable answers are logged (`Marketing opt-out unavailable`, business, status, problem).
- Mini test: the order page's form `action` is absolute from APP_URL (localhost:8012 in the worktree's .env), so the test builds it with `route()`.

Test counts at F2: api 98/98; mini 33/34 (`ExampleTest` fails as on main).
