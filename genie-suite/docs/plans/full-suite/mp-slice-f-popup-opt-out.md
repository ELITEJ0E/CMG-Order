# Slice F: the pop-up on open, and "Stop marketing messages"

**Status:** done 2026-12-02 (F1 `00b22f3`, F2 `bd02205`); the local and staging checks with the CDP running are not done. Slice F of [`mp-user-flows.md`](./mp-user-flows.md#order-of-work) (flows 2 and 14). Built in genie-backoffice, worktree `/Users/bx.chiew/dev/work/genie-backoffice-mp-cdp`, branch `feature/mp-cdp-integration` (after `abce4fd`). The builder starts from the slice map, [`mp-slice-f-map.md`](./mp-slice-f-map.md).

## Why

The [consumer contract](../customer-data-platform/contracts/genie-mini-program-cdp.md) gives the Mini Program two things it doesn't use yet:

- **§3.11, `GET /content`:** the Tenant's staff make a pop-up on the CDP's Banners and Pop-ups page, for the mini program. It should show when a customer opens the mini program. Today nothing asks for it (flow 2).
- **§3.8, the opt-out page:** a signed-in customer can stop the Tenant's marketing on every channel. The mini program has no consent screen of its own (the account is the app's, R1), so this page is its only consent route (flows 14 and 17). Today there is no way in.

Neither waits on slices C to E.

## Rules for every sub-slice

- **The mini program's design will change (the user, 2026-12-01):** put the work in `apps/api`. Change `apps/mini` only where the UI must, reusing its existing patterns and styles, and say so. F1's mini change is one partial on the menu. F2's mini change is one button on the order-confirmed page, plus the page that posts the token, which only the mini can serve.
- `apps/api` owns every migration (genie-backoffice `docs/changelog/0005-single-migration-owner.md`). Slice F needs none.
- **Follow `docs/CONVENTIONS.md`:**
  - read `docs/CHANGELOG.md` first;
  - add an entry and a `docs/changelog/NNNN-slug.md` detail file;
  - match the existing style (Pint flags rules this code doesn't follow; don't reformat untouched code).
- **Cross-app calls are timeout-bounded and fail soft** (CONVENTIONS, fault isolation). Neither feature may break the page it sits on: no pop-up and no button are the fallbacks, never an error page on the menu or the order screen.
- Tests in `apps/api/tests/Feature` and `apps/mini/tests/Feature`. Fake the CDP with `Http::fake`; `tests/Feature/Concerns/SignsMemberTokens.php` signs Member Tokens. Run `php artisan test` in `apps/api` and `apps/mini`. `apps/mini`'s `ExampleTest` fails on `main` too; leave it.
- Contract: genie-suite `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md` §3.8 and §3.11. The CDP's code is the truth where the two differ: `apps/cdp/app/Customer/Consumer/Http/ContentController.php`, `apps/cdp/app/Customer/Members/Http/OptOutController.php`.
- Don't commit: the coordinator reviews the diff and commits. No AI attribution anywhere.

## F1. The pop-up when the mini program opens

### Behaviour

- **Where it shows:** on the menu, the page every way in lands on (`/{business}/{v}`, `home` and the QR entry `q` all redirect to `menu`). Not in the portal's preview (`StorefrontController::preview`), not on any other page.
- **When:** the first menu page of a mini session asks for it, for a Business on the CDP (`customers.cdp` in the Business payload). Once the API has answered, pop-up or none, the session remembers it was asked (`popup_asked.{business_id}` in the mini's server-side session) and the menu asks no more this session. When the API could not be reached, nothing is remembered and the next menu page asks again.
  - The contract says nothing to report back and to ask on each open. A web mini program has no "open" event: one ask per session is our reading of "open". The session lasts until 2 hours idle (`SESSION_LIFETIME`, 120), so a customer coming back later sees it again.
  - So a customer sees the pop-up at most once a visit, never again on each return to the menu from an item or the checkout.
- **What it shows**, as the CDP's own phone preview draws a mini program pop-up (`apps/cdp/resources/js/components/content/PhonePreview.vue`): a centred card over a dimmed page, with
  - a top panel: the image, when there is one (with its width and height, so the card doesn't jump), else the `colour`;
  - the message under it, bold;
  - the button, in the theme's primary colour, labelled as the CDP labels it on the phone (`Menu`), when the mini has somewhere to send it (below);
  - "Not now", and a close ✕. Closing is all the dim, ✕, "Not now" and Escape do.
- **The button:** the CDP lets a mini pop-up open `menu`, `membership` or `app_download` (`voucher` is the app's only).
  - `menu`: the customer is on the menu already, so the button closes the pop-up.
  - `membership` and `app_download`: the mini has no page for either yet (Rewards and Profile stay hidden, flows 16 and 17; no app download address exists anywhere). The API answers `button: null` for them and the card shows "Not now" only. **Open question 1.**
  - Anything else (a new value, `voucher`): `button: null`.
- **The CDP down, slow, refusing, not entitled, or answering something malformed:** no pop-up, and the menu renders as it does today. Never an error.

### API: `GET /v1/businesses/{business}/popup`

In the public, rate-limited group beside `menu` and `policies`. No token: everyone sees the same.

```
200 { "data": { "popup": null } }
200 { "data": { "popup": {
        "id": 12,
        "message": "Free upsize on all drinks this week",
        "colour": "#4f46e5",
        "image": { "url": "https://cdp.example/storage/content/abc.jpg", "width": 1200, "height": 600 } | null,
        "button": { "opens": "menu", "label": "Menu" } | null
    } } }
404 the business doesn't exist (as `menu`)
```

- **`popup: null`** when the Business is not on the CDP (`CdpClient::tenantFor()` null: not linked, or no `CDP_URL`; no HTTP call at all), when the CDP has no pop-up, and on any failure.
- **From the CDP's answer** (`{ data: { banners, popup } }`; banners are always empty for the mini program and are ignored), shaped by a new `App\Cdp\Popups`:
  - `id`: an integer, else no pop-up.
  - `message`: a non-empty string, else no pop-up.
  - `colour`: kept only when it is `#rrggbb`, else `null` (the mini uses the theme's primary colour). It goes into a `style` attribute, so it is checked here and again in the partial.
  - `image`: when `image_url` is an `http(s)` URL; `width` and `height` positive integers or `null`. Else `null`.
  - `button`: `menu` → `{ opens: "menu", label: "Menu" }`, the CDP's own word for it (`apps/cdp/resources/js/content.ts`, `contentButtonText`); anything else → `null`.
- **Cache:** the shaped answer per Tenant (`cdp:popup:{tenant_id}`, wrapped so a "none" is cached too) for **60 seconds**. A failure is cached as "none" for the same 60 seconds, logged once (`logger()->warning('CDP popup unavailable', { tenant, status, problem })`). So a Tenant's customers ask the CDP at most once a minute, whatever the traffic, and a CDP that hangs costs one slow request a minute, not one per customer. The CDP's per-Tenant rate limit (1,200 a minute) is shared with sign-in and standing; this keeps the pop-up out of it. A staff change shows within a minute.
- **Timeout:** the CDP call waits at most **2 seconds** (`Popups::TIMEOUT`), not `CDP_TIMEOUT` (5): it sits in front of the menu. `CdpClient::get()` takes an optional timeout for it.
- Read with `CdpClient::get($tenant, 'content', timeout)`: `Genie-Tenant-Id`, the service token, no Idempotency-Key, no device, no Member Token.

### Mini

- `GenieApi::popup($businessId, $version)`: the `data` (`['popup' => ?array]`) when the API answered 200, `null` when it couldn't be had. A **2-second** timeout of its own (the menu waits on it).
- `StorefrontController::menu()`: a private `popup(Request)` asks when `customers.cdp` is true and the session has no `popup_asked.{business_id}`; marks it when answered; passes `popup` to the view. `preview()` passes none.
- New `partials/cdp-popup.blade.php`, included at the end of `menu.blade.php`'s content (outside its `@if ($menu === null)`, so it shows on an empty menu too), guarded by `$popup ?? null`.
  - Self-contained `.pp-*` CSS on the checkout's OTP sheet pattern (`co-otp`: fixed overlay, `rgba(0,0,0,.45)` dim, z-index 60, `co-fade`/`co-up`-like animations, ✕ button), but a centred card, as the CDP's preview has it. Theme tokens only: `--c-action-primary`, `--c-surface-white`, `--c-text-primary`, `--c-text-secondary`.
  - Text on the colour panel: none (the message is under the panel), so no contrast rule is needed.
  - `role="dialog" aria-modal="true" aria-labelledby`, the button (or "Not now") focused on open, Escape closes. A few lines of inline script; no change to `resources/js/app.js`.
  - Everything through Blade's escaping (`{{ }}`); `colour` only when `MiniThemeTokens::isValidHex()`.

### Tests

- **API, new `tests/Feature/CdpPopupTest.php`** (`RefreshDatabase`; the setUp and `Http::fake` of `CustomerStandingTest`, with `self::CDP.'/api/v1/consumer/content'`):
  - a pop-up comes back shaped; the CDP was asked `GET …/consumer/content` with `Genie-Tenant-Id: 3`, the service token and no `Idempotency-Key`;
  - a second request within 60 s asks the CDP nothing; after `travel(61)->seconds()` it asks again;
  - the CDP's `popup: null` → `popup: null`;
  - the CDP answering 500, 403 `cdp_not_entitled`, or failing to connect (`Http::failedConnection()`), and Keycloak down → 200 `popup: null`; the failure is cached (no second call within 60 s);
  - a Business not linked, or `cdp.url` empty → `popup: null` and `Http::assertNothingSent()`;
  - unknown business → 404;
  - buttons: `menu` → `{ opens, label }`; `membership`, `app_download`, `voucher`, `"other"` → `null`;
  - a bad `colour` → `null`; an `image_url` that is not http(s) → `image: null`; no `message` or no integer `id` → `popup: null`.
- **Mini, new `tests/Feature/CdpPopupTest.php`** (the `fakeApi` pattern of `CustomerSignInTest`, `Http::preventStrayRequests()`):
  - the first menu page shows the message and the "Menu" button; the second asks the API nothing and shows none;
  - the API's `popup: null` → no card, and not asked again;
  - the API down (connection failure, or 500) → the menu is 200 with no card, and the next menu page asks again;
  - `customers.cdp: false` → the API is never asked;
  - an image pop-up renders `<img src width height>`; `button: null` renders "Not now" and no primary button;
  - a message with `<script>` is escaped; a bad `colour` never reaches the `style`;
  - `preview?screen=menu` never asks.

### Changelog

genie-backoffice `docs/CHANGELOG.md`, newest on top, and `docs/changelog/0020-cdp-popup.md`:

> ### 2026-12-0X — The mini program shows the CDP's pop-up when it opens
> - API: `GET /v1/businesses/{business}/popup` answers the Tenant's mini program pop-up from the CDP (`GET /content`, contract §3.11), or `popup: null`: not on the CDP, none, or the CDP failing. `App\Cdp\Popups` shapes it (button `menu` only; `membership` and `app_download` have no mini page yet) and caches it per Tenant for 60 s, failures too; the CDP gets 2 s. `CdpClient::get()` takes an optional timeout. No migration, no new env.
> - Mini: the menu asks once a session (`popup_asked.{business}`) and shows it in `partials/cdp-popup`; the API down means no pop-up.
> - Link: docs/changelog/0020-cdp-popup.md

### Done when

- `php artisan test` passes in `apps/api` and `apps/mini` (but the mini's `ExampleTest`).
- Locally, with the CDP running: a pop-up made for the Mini Program on the CDP's Banners and Pop-ups page shows on the first menu page of a new session (a private window), within a minute of saving; going to an item and back doesn't show it again; with the CDP stopped, the menu loads at once with no pop-up.

## F2. "Stop marketing messages" on the order-confirmed screen

### Behaviour

- **Where:** the order-confirmed page (`order/confirmed`, view `order-confirmed`), the screen a customer sees once they have ordered. It is flow 14's "order complete screen": the mini program has no other. A quiet link-style button, "Stop marketing messages", at the end of the order's section, under the points earned.
- **Shown only while signed in, for a Business on the CDP** (`$customer !== null && $business['customers']['cdp']`), rendered by Blade, so a guest never sees it. It never signs anyone in (contract §3.8.1: a right code signs an unknown phone up).
- **Tapping it opens a new tab** (`<form method="post" target="_blank" rel="noopener">` with the CSRF token) on a new mini route, `POST /{business}/{v}/marketing/opt-out`. That page:
  1. reads the Member Token from the mini's **server-side session** (`CustomerSessionStore`), never from the browser;
  2. asks the API where the opt-out page is, with the token as the Bearer (`GET …/customer/opt-out`); the API checks the token is this Tenant's;
  3. answers a page whose form posts the token to the CDP's opt-out page, `{CDP}/o`, as `member_token`, and submits itself (contract §3.8.2's own example), with a "Continue" button in `<noscript>`. Headers `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex`.

  The CDP's page then withdraws marketing on every channel and says so, and offers *Opt in again* (§3.8.3 to 5). Nothing comes back to us.
- **Why a page of ours, not the order screen's own form:** the contract lets the token reach the browser only in this one post. A hidden field on the order screen would put the token in a page that lives in the tab, the back-forward cache and any script on it, for every signed-in customer, whether or not they tap. The hand-off page holds it only after a tap, uncached, and is gone once it submits. The token is never in a URL.
- **Why a POST with CSRF, not a link:** a GET that answers the token's form could be opened by another site (a link the customer taps) and opt them out without their asking.
- **The route skips `ResolveCustomer`** (`->withoutMiddleware`): for an expired session on a POST it answers JSON 401, which would show raw JSON in the new tab. The controller checks the session itself (`CustomerSession::isExpired()`).
- **Fallbacks, each a plain page in `layouts.plain`, never with the token in it:**
  - no session or an expired one, or the API's 401: "You're no longer signed in, so nothing was changed." (401). No sign-in link (§3.8.1).
  - the API's 409 (not on the CDP now) or unreachable or anything else: "This isn't available right now. Please try again later." (503).
- The CDP's own refusals (an expired token the API still took, a `GET`) are the CDP's "This link no longer works" page (§3.8.4); the API's check makes them rare.

### API: `GET /v1/businesses/{business}/customer/opt-out`

Beside `customer/standing`, with the Member Token as the Bearer, in `CustomerController`.

```
200 { "action": "https://cdp.example/o", "field": "member_token" }
401 { "problem": "signed_out", "message": "Please sign in again." }          no token, or not this Tenant's valid Member Token
409 { "problem": "customers_unavailable", "message": "…" }                   the business is not on the CDP
404 the business doesn't exist
```

- `action` is `cdp.public_url` + `/o`. **New env `CDP_PUBLIC_URL`** (`config/cdp.php` `public_url`), the CDP's address as a phone reaches it, defaulting to `CDP_URL`: the API may reach the CDP on an internal address the phone can't (open question 2). `/o` is outside the consumer API's `/api/v1/consumer` base.
- The token is checked with `MemberTokens::member($token, $tenant)` (signature, `exp`, `aud`, `tenant_id`), as `standing` does. Nothing is sent to the CDP's consumer API.
- `field` is the contract's form field, so the mini hard-codes nothing of the CDP's.

### Mini

- `GenieApi::customerOptOut($businessId, $token, $version)`: `[status, body]`, status 0 when the API can't be reached (as `postJson`, but a GET with the token).
- New `App\Http\Controllers\MarketingOptOutController` (invokable), route `mini.marketing.opt-out`.
  - Renders `marketing-opt-out.blade.php` (extends `layouts.plain`), state `handoff`, `signed_out` or `unavailable`.
  - Renders `handoff` only when the API answered 200 with an `http(s)` `action` and a non-empty `field`.
- `order-confirmed.blade.php`: the `@if`'d form and its `.oc-optout` style in the page's existing `<style>`, `--oc-muted` text, underlined, 12 to 13 px, as the page's quiet links. Nothing in its script changes.

### Tests

- **API, new `tests/Feature/CustomerOptOutTest.php`** (`RefreshDatabase`, `SignsMemberTokens`; the setUp of `CustomerStandingTest`):
  - a good token → 200 `{ action: CDP.'/o', field: 'member_token' }`, and nothing sent to `/api/v1/consumer/`;
  - `cdp.public_url` set → `action` is it + `/o`;
  - no token, another Tenant's (`tenant_id` 4), another client's (`aud` `genie-mobile-app`), an expired one → 401 `signed_out`;
  - a Business not linked → 409 `customers_unavailable`.
- **Mini, new `tests/Feature/MarketingOptOutTest.php`** (`fakeApi` as `CustomerSignInTest`; sign in with `withSession(['customer_auth.hungry-house' => …])`, a `CustomerSession::toArray()` plus `validated_at => time()`; CSRF middleware off as there):
  - the order-confirmed page shows the form (`action` the route, `target="_blank"`) to a signed-in customer on the CDP; not to a guest; not when `customers.cdp` is false;
  - the POST renders a form to the API's `action` with `name="member_token"` and the session's token, `Cache-Control: no-store` and `Referrer-Policy: no-referrer`; the API got the token as the Bearer;
  - a guest, or an expired session: 401 page, no API call, no token in it;
  - the API's 401 → the signed-out page; its 409, 500, or no connection → the unavailable page; never the token;
  - an `action` that is not http(s) → the unavailable page;
  - `GET` on the route → 405.

### Changelog

`docs/changelog/0021-stop-marketing-messages.md`, and in `docs/CHANGELOG.md`:

> ### 2026-12-0X — A signed-in mini program customer can stop marketing messages
> - API: `GET /v1/businesses/{business}/customer/opt-out` (Member Token as the Bearer) answers where the CDP's opt-out page is (`{ action, field }`, contract §3.8) after checking the token is the Tenant's. New env **`CDP_PUBLIC_URL`**, the CDP as phones reach it (defaults to `CDP_URL`).
> - Mini: "Stop marketing messages" on the order-confirmed page for a signed-in customer on the CDP. It posts (CSRF) to `marketing/opt-out` in a new tab, which posts the session's Member Token to the CDP's page in a form that submits itself; the token is never in a URL and never in the order page.
> - Link: docs/changelog/0021-stop-marketing-messages.md

### Done when

- `php artisan test` passes in `apps/api` and `apps/mini` (but the mini's `ExampleTest`).
- Locally, with the CDP running: a signed-in customer orders, taps "Stop marketing messages", and a new tab at `{CDP}/o` says "Hungry House will no longer send you marketing messages."; the CDP's Member page shows their consent off; *Opt in again* turns it back. A guest sees no button. The new tab's address and history hold no token.

## Done when (the slice)

- F1 and F2 done.
- [`mp-user-flows.md`](./mp-user-flows.md) rows 2 and 14 and the Order of work say what is built, and [`mp-cdp-deployment.md`](./mp-cdp-deployment.md) adds `CDP_PUBLIC_URL` to `apps/api`'s env (step 4) and a check for each feature.
- On staging, after a deploy: the pop-up shows once a session and disappears with the CDP stopped; the opt-out tab reaches the CDP's page.

## Open questions (the user's)

1. **Where do the pop-up's `membership` and `app_download` buttons go in the mini program?** Rewards and Profile are hidden (flows 16, 17), and no app download address exists in the contract, the CDP or the portal. Until decided, they show no button (only "Not now"). The CDP's editor will still let staff pick them for the Mini Program.
2. **Is staging's `CDP_URL` reachable from a phone?** If the API reaches the CDP on an internal address, set `CDP_PUBLIC_URL`. If it is public, nothing to set.

## Log

- 2026-12-02: planned. Slice B is `abce4fd`.
- 2026-12-02: F1 committed as `00b22f3`: API `GET /v1/businesses/{business}/popup` (`App\Cdp\Popups`, `PopupController`, `CdpClient::get()` optional timeout; 60 s per-Tenant cache of answers and failures, 2 s CDP timeout, `menu` the only button); mini `GenieApi::popup()`, `StorefrontController::popup()` (`popup_asked.{business}` once answered), `partials/cdp-popup` on the menu; tests `CdpPopupTest` in both apps (api 92 pass, mini 20 pass + `ExampleTest` failing as on main); genie-backoffice changelog entry and `0020-cdp-popup.md`. Differs from the plan: the card is a native modal `<dialog>` (`showModal()`, `<form method="dialog">` buttons, `autofocus`) instead of a `role="dialog"` div, for an inert page behind, a real focus trap and no pop-up at all without script; same `.pp-*` look on the `co-otp` styles. Also logged: a 200 that is not `{ data: { popup } }` (malformed) is "none" and logged like a failure. Left for later: open question 1 (`membership`/`app_download` buttons); concurrent cache misses each ask the CDP (no lock); the local check with the CDP running (Done when) was not done, as no servers were started; `mp-user-flows.md` row 2 and `mp-cdp-deployment.md` checks wait for the slice's end with F2.
- 2026-12-02: F2 committed as `bd02205`: API `GET /v1/businesses/{business}/customer/opt-out` (`CustomerController::optOut`, token checked with `MemberTokens::member`, nothing sent to the CDP; `{ action: cdp.public_url.'/o', field: 'member_token' }`), new env `CDP_PUBLIC_URL` in `config/cdp.php` and `.env.example`; mini `GenieApi::customerOptOut()`, `MarketingOptOutController` on `POST marketing/opt-out` (skips `ResolveCustomer`), `marketing-opt-out.blade.php` (hand-off form that submits itself, `<noscript>` Continue; signed-out 401 and unavailable 503 pages, never the token; every answer no-store, no-referrer, noindex), the "Stop marketing messages" form on `order-confirmed`; tests `CustomerOptOutTest` (api 98 pass) and `MarketingOptOutTest` (mini 33 pass + `ExampleTest` failing as on main); genie-backoffice changelog entry and `0021-stop-marketing-messages.md`. Differs from the plan: `public_url` is `CDP_PUBLIC_URL ?: CDP_URL` rather than `env('CDP_PUBLIC_URL', env('CDP_URL'))`, since an empty `CDP_PUBLIC_URL=` (as `.env.example` has it) would never fall back (a test covers it); the hand-off and fallback pages reuse `partials.auth-styles`; unavailable answers are logged; the test cases add an empty `field` and a non-JSON answer. Left for later: the CDP's keys unreachable reads as `signed_out` (as `standing`), not unavailable; the expired session isn't forgotten by the new tab (the order tab's next page does it); the local check with the CDP running (Done when) and a visual check of the button were not done, as no servers were started; `mp-user-flows.md` row 14 and `mp-cdp-deployment.md` (`CDP_PUBLIC_URL`, checks) are the coordinator's.
- 2026-12-02: slice F built. `mp-user-flows.md` (rows 2, 14) and `mp-cdp-deployment.md` (`CDP_PUBLIC_URL`, checks 9 and 10) updated. Open: where the pop-up's `membership`/`app_download` buttons go; whether staging needs `CDP_PUBLIC_URL`.
