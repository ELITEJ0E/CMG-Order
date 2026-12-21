# Slices 13a and 13b — Mini program ordering, and points-to-cash with an OTP

**Status: 13a and 13b built 2026-10-27 (see the Results).** P3, P4, P6 and P7 were settled by the user. These are the first pieces of [slice 13](../04-slices.md), the Consumer API, and answer "add APIs for mini program". The design was revised the same day: the mini program takes orders, and points-to-cash is spent only on them.

- **13a:** mini program ordering (menu, pickup, dine-in sessions with takeaway), payments, and earning.
- **13b:** points-to-cash with an OTP, which replaces spending points at the POS.

13b comes after 13a, because points-to-cash is spent on a mini program order.

> **Superseded in part on 2026-10-28 by [ADR-029](../../../../../adr/029-mini-program-backend-owns-its-orders.md) (D15).** The Mini Program Backend owns mini program orders: the menu, Dine-in Sessions, Pickups, pricing and payment left the CDP. 13a's ordering (D10–D13, P1–P5) is withdrawn and its code removed. What stays: points-to-cash with an OTP (13b), now held on the mini program's order ID. **Amended again the same day by [ADR-030](../../../../../adr/030-cdp-issues-member-tokens.md) (D16):** the customer signs in with a code sent to their phone, which signs a new phone up, and the CDP returns a Member Token; D14's lookup and sign-up without a code are withdrawn. **Then by [ADR-031](../../../../../adr/031-points-to-cash-needs-no-code-of-its-own.md) (D17):** a signed-in Member spends points with no code of their own, in one call. The current contract is [v0.6](../../../contracts/genie-mini-program-cdp.md). The flow, pieces and results below describe what was built on 2026-10-27; see the results for [D15](#result--d15-the-mini-program-backend-owns-its-orders-2026-10-28), [D16](#result--d16-sign-in-with-a-code-and-a-member-token-2026-10-28) and [D17](#result--d17-points-to-cash-in-one-call-with-no-code-2026-10-28).

## Decisions (the user, 2026-10-27)

| # | Question | Decision |
|---|---|---|
| D1 | When | **After slice 6 (Loyalty), which is committed.** |
| D2 | What the OTP is for | **It authorises one points-to-cash spend, not a sign-in.** There is no Member session or token. *Amended by D16: a code also signs the customer in, and returns a Member Token; a points-to-cash spend still needs its own code. Amended again by D17: a code only signs in.* |
| D3 | Where points are spent | **Only in the mini program (later the mobile app), as points-to-cash.** |
| D4 | Which spends need an OTP | **Every one.** No per-Tenant threshold. A Member orders and earns with their phone and no OTP, as at the POS. *Withdrawn by D17: a signed-in Member spends with no code of their own.* |
| D5 | OTP delivery | **An `OtpSender` interface, with a driver that writes the code to the log** in dev and tests. The SMS or WhatsApp provider comes later. |
| D6 | Points-to-cash | **A cash discount at the programme's spend rate** (by default 100 points = RM1, in whole units of 100), **only if the Tenant turned it on.** |
| D7 | How the mini program calls the CDP | **Its backend, as a service client** (`genie-mini-program`, Keycloak client credentials, `Genie-Tenant-Id`). The phone never holds CDP credentials. |
| D8 | Spending at the POS | **Removed from the POS API.** `POST /points/reservations` (contract §3.6) is withdrawn. The reservations behind it (hold, confirm, release, expire) stay and serve points-to-cash. Slice 6's D4 and D5 are amended. |
| D9 | What POS keeps | **Member lookup by phone, with no OTP, and its order events.** The cashier asks for the Member's mobile number, and the Member earns points on what they paid (slice 6). POS is another team's: the CDP builds no ordering with it now. |
| D10 | Who owns a mini program order | **The CDP**, in the Customer API. It is pushed to POS later, when that team is ready. **This amends ADR-018** (POS owns every order): POS owns its own orders, and the CDP owns the mini program's until they are pushed. |
| D11 | Payment | **Payment methods come from each Tenant's config,** and the mini program shows them. Payments go through a `PaymentGateway` interface; in dev a fake gateway approves or declines. The real gateway comes later. |
| D12 | Order types | **Dine-in at a table, with Takeaway added to the session, and Pickup.** (See the glossary: *Pickup*, *Takeaway*.) |
| D13 | Dine-in | **One session per table, paid at the end.** Scanning the table's QR opens it or joins it. Rounds and Takeaway are added, and the session is paid once when it closes. Points are earned and spent on the session's total. |
| D14 | Members in the consumer API (the user, 2026-10-28) | **The consumer API gains Member lookup by phone and sign-up, and a checkout is bound by `member_id`.** The mini program shows the customer's first name and points before they order. Ordering and points-to-cash stay. Only the mini program's backend calls the API, with its service token: the customer never signs in, and a Member's name and points never reach a public endpoint. **This amends P5:** the phone and sign-up are no longer sent with the checkout. The consumer contract is v0.3. |
| D15 | Who owns a mini program order (the user, 2026-10-28) | **The Mini Program Backend** ([ADR-029](../../../../../adr/029-mini-program-backend-owns-its-orders.md), superseding ADR-027). It handles the menu, Dine-in Sessions, payment and the bill; the CDP records an order only once it is completed, as a POS Event (`producer: genie-mini-program`, channel `mini_program`). The CDP trusts the `amount_due` it is given for points-to-cash. **This withdraws D10–D13 and P1–P5, and D14's checkout binding.** The consumer contract is v0.4. |
| D16 | How the customer signs in (the user, 2026-10-28) | **With a code sent to their phone; the CDP returns a Member Token** ([ADR-030](../../../../../adr/030-cdp-issues-member-tokens.md)). `POST /members/otp` sends a code to any phone, and `POST /members/verify` checks it: `200` for a Member, or `201` signing a new phone up with the outlet and consent sent alongside (ignored for a Member, so default ticks never undo an Opt-out). Either answers a JWT the CDP signs (ES256, 30 days; `sub` is the `member_id`, never the phone), checked with the keys at `/.well-known/jwks.json`. The Mini Program Backend keeps it as its session. Any right code records when the phone was verified. Test Phones with fixed codes ease integration, never in production. **This withdraws D14's lookup and sign-up without a code, and amends D2.** The consumer contract is v0.5. |
| D17 | Whether a spend needs its own code (the user, 2026-10-28) | **No: the customer signed in with one** ([ADR-031](../../../../../adr/031-points-to-cash-needs-no-code-of-its-own.md)). `POST /points/otp` goes; `POST /points/reservations` takes `{ member_id, order_id, outlet_id, amount_due, points, hold_until? }` and holds the points in one call. The Mini Program Backend vouches for the `member_id`, its Member Token's `sub`. Codes only sign in. **This withdraws D4, and amends D2 and D16.** The consumer contract is v0.6. |

## Proposals (for the user to confirm)

| # | Question | Proposal |
|---|---|---|
| P1 | Where the menu comes from | **A `MenuSource` interface.** The first driver reads a per-Tenant menu file in the CDP: Hungry House's, from the POC's `menu.json`, with prices in sen. POS's menu API (contract §5) becomes a second driver later. The CDP always prices the order from the menu, never from the mini program. |
| P2 | Service charge, tax and rounding | **Per-Tenant ordering config:** service charge and SST in basis points (HH: 10% and 6%), and the total rounded to 5 sen, as Malaysian POS systems do. Points-to-cash comes off before tax (slice 6 D5). |
| P3 | Pickup payment | **Settled (the user): by the payment methods the Tenant enabled, and paying at the counter is one of them.** It is the same for a dine-in session. An online method is paid in the mini program. With pay at the counter, the order is placed unpaid, and it is paid when POS reports the payment (P4). Until the push, it stays unpaid in the CDP. |
| P4 | Orders, tiers and Visits | **Settled (the user): yes. POS will be where every channel's orders are processed.** A paid mini program order (or a closed, paid session) writes a POS Order record with `channel: mini_program`. Earning, tiers, Visits and the Member's history then work as they do for the POS. The glossary's *POS Order* becomes "the CDP's slim record of a completed order, from the POS or the mini program". When the push comes, POS must carry the CDP's order ID, so the order never earns twice. |
| P5 | Who the Member is | *Amended by D14 (2026-10-28): looked up or signed up first, then bound by `member_id`.* **Optional, by phone.** At checkout the Member may give their phone. If it is a Member, the order is theirs and earns (D4). If it is not, the mini program may sign them up with consent, as POS does (§3.2, ADR-023). With no phone the order is a Walk-in. |
| P6 | The kitchen and staff | **Settled (the user): skipped for now,** to focus on the mini program and the CDP. There is no outbox, no push and no staff orders page. |
| P7 | The mini program POC | **Settled (the user): left as it is.** It was for the Wallet pass demo only. A fake mini program script plays the mini program's backend. |

From 13a's first version, P4 (the same answer for a phone that is not a Member) and the hold of a reservation still apply. Redemption codes and claims are withdrawn.

## The flow

```
                       ┌───────────────────── mini program backend (D7) ──────────────────────────┐
phone ─► mini program ─┤ GET  /consumer/menu?outlet_id                                              │
                       │ POST /consumer/sessions        { outlet_id, table }      dine-in (D13)     │
                       │ POST /consumer/orders          { session_id | pickup_at, lines, phone? }    │
                       │ POST /consumer/points/otp      { checkout_id, points }   13b               │
                       │ POST /consumer/checkouts/{id}/points { challenge_id, otp } 13b             │
                       │ POST /consumer/checkouts/{id}/pay    { method }  → gateway or counter (D11, P3) │
                       └────────────────────────────────────────────────────────────────────────────┘
paid ─► POS Order record (P4) ─► earn, tiers, Visits (slice 6)          push to POS: later (D10, P6)
```

- **A checkout** is what is paid: a Pickup order, or a dine-in session when it closes. Its total is priced by the CDP (P1, P2).
- **Points-to-cash (13b):**
  1. The Member chooses the points to spend.
  2. The CDP sends an OTP to the Member's phone (D4).
  3. With the OTP, the CDP holds the points as a reservation on the checkout, and the discount comes off.
  4. When the payment succeeds, the reservation is confirmed and the points are spent.
  5. If the payment fails or the checkout is abandoned, the reservation is released, or it expires.
  6. **With pay at the counter** (P3), the points stay held until the counter payment. The hold lasts until the end of the order's business day (pickup), or while the session is open (dine-in), and then the points are free again.
- **Earning:** a successful payment writes the POS Order record (P4), and the Member earns on what they paid, after the discount.

## Pieces — 13a

| Piece | What |
|---|---|
| Consumer API | <ul><li>Routes under `/api/v1/consumer/…`, in a `consumer-api` group: `AuthenticateServiceClient` for `genie-mini-program` only, the Tenant from `Genie-Tenant-Id` (with the CDP entitlement checked, as for POS), `throttle:consumer-api` and `RequireIdempotencyKey`.</li><li>`genie/auth`'s `AuthenticateServiceClient` takes the allowed clients as a middleware parameter, so each API takes only its own client.</li><li>A `genie-mini-program` client in `realm-genie.json`, with a dev secret.</li></ul> |
| Menu (P1) | `MenuSource` and `FileMenuSource` (`resources/menus/{tenant}.json`); `GET /consumer/menu?outlet_id` with an `ETag`. Items have a code, a name, a category and a price in sen, and can be marked unavailable. |
| Ordering config (P2, D11) | Per Tenant, in the CDP's config for now: outlets and their tables and hours, service charge, SST, rounding, and the payment methods on offer (e.g. `counter`, `card`, `fpx`, `ewallet`), for each order type. Staff edit it later. |
| Orders (`app/Customer/Ordering`) | <ul><li>`dine_in_sessions`: `outlet_id`, `table`, `status` (`open`, `closing`, `paid`, `abandoned`), `opened_at` and `closed_at`. There is one open session per table.</li><li>`app_orders`: `kind` (`dine_in`, `takeaway` or `pickup`), `session_id` (dine-in and takeaway), `outlet_id`, `pickup_at` (pickup), `member_id` (null for a Walk-in), `status`, the totals in sen, and `placed_at`.</li><li>`app_order_lines`: the item code, name, quantity, unit price and line total, copied from the menu when the order is placed.</li><li>`checkouts`: what is paid, either one pickup order or one session. It holds the totals, the points discount (13b) and `status`.</li><li>`PlaceOrder`, `OpenSession`, `CloseSession`, `PriceCheckout`.</li></ul> |
| Payments (D11, P3) | <ul><li>`payments`: `checkout_id`, `method`, `amount`, `status` (`pending`, `succeeded`, `failed`), the gateway's reference, and the times.</li><li>`PaymentGateway` interface: start a payment, and take its result.</li><li>`FakePaymentGateway` approves, except for an amount ending in 13 sen, which it declines, so the tests and the fake mini program can try both.</li><li>**`counter`** starts no gateway payment: the checkout is placed unpaid, and is paid when POS reports it, which comes with the push (P6).</li><li>A successful payment marks the checkout paid, writes the POS Order record (P4) and earns.</li></ul> |
| Members (P5) | An order or session may carry a phone. A Member's order is linked to them. A new customer can sign up with consent, as at the POS (§3.2). |
| Fake mini program | `infra/fake-pos/fake_mini_program.py`, which plays the mini program's backend against the consumer API (P7). Its steps: open a table session, order a round and a Takeaway, close it and pay; then a Pickup paid online and one paid at the counter; then a declined payment; and, in 13b, points-to-cash with the code from `otp.log`. |

## Pieces — 13b

| Piece | What |
|---|---|
| POS spending removed (D8) | `POST /points/reservations` and its tests go; contract v0.4 withdraws §3.6. Slice 6's D4 and D5 are amended. Releasing a reservation (§3.7) goes from the POS API too, as nothing there holds one. The lookup's `points_held` stays: a Member's points can be held by a mini program checkout. |
| OTP (`app/Customer/Otp`) | <ul><li>`otp_challenges`: `member_id` (null for a phone that is not a Member, which is then refused as any wrong code is), `purpose`, `payload` (the checkout and the points), `code_hash` (HMAC-SHA256 under the app key), `attempts`, `expires_at`, `used_at`. No phone is stored.</li><li>The code is 6 digits. It lasts 5 minutes, works once and allows 5 tries. A new challenge ends the open one.</li><li>`OtpSender` with `LogOtpSender` (an `otp` log channel). The app refuses to boot in production with the log driver.</li><li>`otp:prune` runs daily.</li></ul> |
| Rate limits | Codes per phone: 3 per 10 minutes and 10 per day. Codes per device: 10 per hour, with the device from `Genie-Device-Id`. Verifying: 20 per device per hour. The consumer API is also limited per Tenant. A limit answers `429 rate_limited`. |
| Points-to-cash | <ul><li>A reservation on a checkout: `reservations` gains `checkout_id`, and `pos_order_id` and `outlet_id` become nullable. Its hold lasts while the checkout is open, up to 2 hours.</li><li>A successful payment confirms it, and a failed or abandoned checkout releases it.</li><li>The checkout's discount is recalculated after the points come off, and the discount cannot exceed what is due.</li></ul> |
| Programme setting (D6) | `loyalty_programme_versions.points_to_cash` (boolean, default false), on the Loyalty settings page and in its history. `GET /loyalty/programme` shows it. |

## Errors (consumer API)

| HTTP | `code` | When |
|---|---|---|
| 404 | `outlet_not_found`, `table_not_found`, `item_not_found`, `checkout_not_found` | As named |
| 409 | `item_unavailable` | The item is not on sale now |
| 409 | `session_closed` | The table's session was paid or abandoned: scan again for a new one |
| 422 | `pickup_time_invalid` | Pickup is in the past, or outside the outlet's hours |
| 422 | `payment_method_not_offered` | The method is not in the Tenant's config |
| 402 | `payment_declined` | The gateway declined it: try again or choose another method |
| 409 | `checkout_paid` | It was paid already |
| 409 | `loyalty_not_enabled`, `points_to_cash_off` | 13b: loyalty, or points-to-cash, is off |
| 422 | `points_not_whole_units`, `points_below_minimum`, `discount_exceeds_amount_due` | 13b: as in slice 6 |
| 422 | `otp_invalid` | 13b: a wrong code, or a phone that is not a Member. The problem carries `attempts_left`. |
| 409 | `otp_expired` | 13b: expired, used, out of tries or replaced: ask for a new code |
| 409 | `insufficient_points` | 13b: with `points_available` |
| 429 | `rate_limited` | With `Retry-After` |

## Contracts and docs

- **A new contract, `contracts/genie-mini-program-cdp.md` (v0.1),** with its own `openapi.json` (a second Scramble document, covered by `ContractTest`).
- **The POS contract becomes v0.4:** §3.6 and §3.7 are withdrawn, so POS keeps the lookup, sign-up and events. §8's spending row changes, and §5 notes the push of mini program orders to come.
- **ADR-027**, "The CDP owns mini program orders until POS takes them" (D10), amends ADR-018.
- **Other docs:**
  - `apps/cdp/CONTEXT.md`: *Points-to-cash*, *Pickup* and *Takeaway* are already in; *Dine-in Session*, *Checkout* and *OTP Challenge* are added, and *POS Order* is widened (P4).
  - `01-product.md`: K1, K4 and K5.
  - `02-architecture.md`: the consumer API.
  - `04-slices.md`: rows 13a and 13b.
  - Slice 6: D4, D5 and the POS spending.

## Verification

- **Pest, 13a:**
  - **Pricing:** from the menu, with the service charge, SST and 5-sen rounding.
  - **Sessions:** one open session per table; takeaway in a session; a closed session refuses orders.
  - **Pickup:** times inside the outlet's hours only.
  - **Payments:** an approved payment marks the checkout paid, writes the POS Order record and earns once; a declined one changes nothing.
  - **Retries:** a repeated request replays (idempotency).
  - **Walk-ins and sign-ups:** a Walk-in earns nothing; a sign-up at checkout records consent.
  - **Pay at the counter:** the checkout is placed unpaid and earns nothing yet.
  - **Auth:** each API refuses the other client's token, and another Tenant's checkout is not found.
- **Pest, 13b:**
  - **OTP:** used once, 5 tries, expiry, a new challenge ending the old one, a phone that is not a Member refused like a wrong code, the rate limits, and the production boot check.
  - **Points-to-cash:** whole units, the minimum, the amount due and the points available; two checkouts racing for the same points, one wins; payment confirms; failure, abandonment and expiry release; the switch.
  - **POS spending gone:** `POST /points/reservations` is `404`.
- **Contracts:** both `openapi.json` files are current.
- **Fake POS and fake mini program:** every step passes.
- **Browser (Playwright, Tenant 3):** turn on points-to-cash in Loyalty settings. After the fake mini program's run, the Member's Points panel shows the earning and the spend.
- **Baseline:** the full `apps/cdp`, `genie-auth` and portal suites.

## Not in this slice

- Pushing orders to POS, the kitchen and a staff orders page (D10, P6). So a counter-paid order stays unpaid in the CDP until then (P3).
- A real payment gateway (D11).
- The mini program POC (P7).
- An SMS or WhatsApp provider (D5).
- A Member sign-in, profile or order history in the mini program (K1–K3).
- Vouchers on mini program orders (slice 7).
- Staff editing the menu or the ordering config in the CDP (P1, P2).

## Result — 13a (2026-10-27)

13a was built at the user's "go ahead", then committed.

**Built:** every 13a piece above:
- the consumer API at `/api/v1/consumer`, for the `genie-mini-program` client only;
- the menu, from a file per Tenant (`resources/menus/3.json`, the POC's menu in sen), and the ordering settings in `config/ordering.php` (Hungry House, outlet `OUT-12`);
- Dine-in Sessions, Pickups and Checkouts, priced by the CDP;
- payment through `PaymentGateway`, with a fake gateway for dev and tests, and paying at the counter;
- a paid Checkout becomes a POS Order (`channel: mini_program`), on which its Member earns;
- sign-up with a mini program order: `SignUpOrigin` replaces `PosStaff`, and the join and consent sources gain `mini_program`.

Also:
- `AuthenticateServiceClient` takes the clients a route group names, so each API takes only its own client's token;
- the shared API middleware moved from `Customer/Pos` to `Customer/Api`;
- a second Scramble document, its `openapi.json` and the page at `/docs/api/consumer` (ADR-026 notes it);
- [the contract, v0.1](../../../contracts/genie-mini-program-cdp.md), ADR-027, and the POS contract's note on mini program orders;
- `infra/fake-pos/fake_mini_program.py`.

**Verified:**
- Pest: the full `apps/cdp` suite passes (283), with `tests/Feature/Ordering` (pricing, the menu, sessions, Pickups, payments) and `ConsumerApiAccessTest`. `ContractTest` covers both documents.
- `genie-auth` has 75 tests, up from 74, and all pass. The portal's 51 pass.
- The fake mini program and the fake POS both pass against the dev stack. Loyalty is off for Hungry House in dev, so their Members earn 0 points.
- `vue-tsc` and ESLint are clean, and Pint was run.
- The suite now needs more than PHP's default 128 MB, so `phpunit.xml` sets 512 MB.
- Not run: the Playwright check. It belongs to 13b (the Points panel after a spend).

**Changed from the design:**
- **The Member is held on the Checkout,** not on each order. A session's phone is given when it closes, a Pickup's with the order.
- **The service charge is on `dine_in` only;** Takeaway and Pickup pay none.
- **An idle session is abandoned after 180 minutes** with no order, when the table is scanned again.
- **The fake gateway declines ringgit ending in 13** (RM13.65), not sen ending in 13, which 5-sen rounding never gives.
- **More error codes:** `session_not_found`, `session_empty`, `payment_in_progress` and `invalid_phone`.
- **`POST /orders` always answers with the order.** A Pickup's carries its `checkout_id`.
- **Idempotency keys are shared per Tenant across both APIs.** The stored hash includes the path, so a key reused on the other API is a conflict, never a wrong replay.

**Follow-ups:**
- **The real gateway's redirect and webhook** are not modelled: `PaymentGateway::charge()` answers at once.
- **A counter-paid Checkout stays unpaid** until the push to POS (P3, D10).
- **13b:** OTP challenges with a log driver, their rate limits, the points-to-cash setting and reservation on a Checkout, and removing `POST /points/reservations` and its release from the POS API (contract v0.4).

## Result — 13b (2026-10-27)

13b was built at the user's "go ahead with 13b".

**Built:** every 13b piece above:
- **OTP Challenges** (`app/Customer/Otp`):
  - `otp_challenges`, with the code kept as an HMAC-SHA256 under the app key;
  - `OtpChallenges`, which issues and verifies codes, with the rate limits on the RateLimiter;
  - `OtpSender` with `LogOtpSender`, writing to the `otp` log channel (`storage/logs/otp.log`). The container refuses to make it in production.
  - Challenges are pruned a day after they are made, by the daily `model:prune`.
- **Points-to-cash** (`app/Customer/Ordering/PointsToCash`):
  - `POST /consumer/checkouts/{id}/points/otp`, `POST /consumer/checkouts/{id}/points` and `DELETE /consumer/checkouts/{id}/points`;
  - `points_to_cash` on the checkout;
  - paying spends the points held, and `reservations:expire` lets lapsed holds go and re-prices their checkouts.
- **The programme's switch** (`loyalty_programme_versions.points_to_cash`) is on the Loyalty settings page and in its history.
- **POS spending removed:** `POST /points/reservations` and `POST /reservations/{id}/release` are gone, and so are their controller, request, resource and `ReleaseReservation`. The programme's `spend` block is gone too.
- [The consumer contract, v0.2](../../../contracts/genie-mini-program-cdp.md) (§3.7) and [the POS contract, v0.4](../../../contracts/genie-pos-cdp.md). Both `openapi.json` files are re-exported.
- The fake mini program's points-to-cash step reads the code from `otp.log`.

**Verified:**
- **Pest:** the full `apps/cdp` suite passes (300).
  - `tests/Feature/Ordering/PointsToCashTest.php` has 20 tests, one of them a dataset of rule refusals.
  - `PointsApiTest` was rewritten for the POS side: POS spending is `404`, `reservation_not_for_order`, expiry and late confirmation.
  - `StaffTest` checks the switch's history.
- **Baseline:** `genie-auth` 75 and the portal's 51 pass. `vue-tsc` and ESLint are clean, and Pint was run.
- **Fakes:** the fake mini program and the fake POS both pass against the dev stack.
  - The fake POS's sign-up check assumed loyalty was off. It now expects the lowest tier while the programme is active.
- **Browser (Playwright, Tenant 3):** signed in as `owner@genie.test`, I turned loyalty and points-to-cash on in Loyalty settings. The page saved version 1, and its history shows "On or off, Points-to-cash".
  - After the fake mini program's run, the Member's Points panel shows the earnings and a "Spent as cash" row of −100.
  - Hungry House's dev programme is now on, so later fake runs earn points.

**Changed from the design:**
- **The reservation keys off the Checkout through `pos_order_id`,** which is the Checkout's ID, and the POS Order takes the same ID when it is paid. There is no `checkout_id` column, and `pos_order_id` and `outlet_id` stay required. The partial unique index then gives one points reservation per Checkout.
- **The endpoints are nested under the Checkout:** `POST /checkouts/{id}/points/otp` `{ points }`, not `POST /points/otp` `{ checkout_id, points }`. Taking points off is `DELETE /checkouts/{id}/points`.
- **A challenge is always for the Checkout's Member.** The phone comes from the Checkout, not the request, so there is no challenge for a phone that is not a Member. A Walk-in's Checkout is `409 checkout_has_no_member`.
- **A new spend replaces the points held.** It does not need a release first.
- **The hold** is 2 hours for a dine-in Checkout. A Pickup's lasts until the end of its pickup day (Malaysia time), if that is later, so it can be paid at the counter.
  - A declined payment, or choosing the counter, keeps the hold.
  - A lapsed hold re-prices its Checkout, either through `reservations:expire` or at pay, which answers `409 points_hold_expired` with the new `total`.
- **The POS Order's `collected` is the payment's amount,** so the Member earns on what they paid, after the discount.
- **A code is used once it is right,** even if the hold then fails (for example `insufficient_points`).
- **`Genie-Device-Id` is required** on both code endpoints. Missing or malformed is `400 invalid_request`.
- **`GET /loyalty/programme` does not show `points_to_cash`;** its `spend` block is removed instead, as the POS spends nothing. `points_held` stays on the lookup.
- **`OrderCompleted` listing a reservation held for another order** (for example a Checkout's) fails the event with `reservation_not_for_order`, and it is not retried.
- **`otp:prune` is the daily `model:prune`** (`OtpChallenge` is `MassPrunable`).
- **New error codes:** `checkout_has_no_member`, `points_to_cash_off`, `points_hold_expired`, `otp_invalid`, `otp_expired` and `payment_in_progress` (for points changes).
- **"Two checkouts racing for the same points"** is tested in sequence (points held on one Checkout cannot be spent on another). The race itself is serialised by the Member's points row lock, as in slice 6.
- **Fixed a 13a bug:** `routes/console.php` imported `IdempotencyKey` from its old namespace, so its daily prune was broken.

**Follow-ups:**
- **Privacy, for the user:** a Checkout shows its Member's spendable points to whoever gave their phone with it. The code protects spending, not the balance.
- **A real SMS or WhatsApp `OtpSender`** (D5).
- **Points held on a counter-paid Pickup** stay held until the pickup day ends, and are then freed, because a counter payment is never reported until the push to POS (P3, D10).
- **The handoff** ([`handoff.md`](../handoff.md)) still describes the state after slice 5b.

## Result — D15: the Mini Program Backend owns its orders (2026-10-28)

**Removed:** all of `app/Customer/Ordering/` (the menu, ordering settings, Dine-in Sessions, Checkouts, pricing, payments and the fake gateway), `config/ordering.php`, `resources/menus/`, the ordering migration and its tests. A local `genie_cdp_customer` keeps the orphan tables until `migrate:fresh` (or a reset through `bin/setup`).

**The consumer API (v0.4)**, in `app/Customer/Consumer/Http`:
- `GET /members/lookup` and `POST /members`, as in D14, without the outlet check against the menu.
- **Points-to-cash** (`app/Customer/Loyalty/PointsToCash`): `POST /points/otp` `{ member_id, order_id, outlet_id, amount_due, points }`, `POST /points/reservations` `{ challenge_id, code, hold_until? }` and `DELETE /points/reservations/{id}`. The reservation is keyed by the mini program's order ID (`pos_order_id`). A hold lasts 2 hours, or until `hold_until` (at most 72 hours ahead). A new hold on the order replaces the one held. Once the order is completed, no points can be held on it (`409 order_completed`).
- **`POST /events`:** the mini program's `OrderCompleted`, `OrderVoided` and `OrderRefunded`, through the POS Event inbox. The envelope's `producer` tells the two producers apart (`App\Customer\Pos\Producer`):
  - each API takes only its own (`producer_mismatch`);
  - a mini program order must have the channel `mini_program`, a UUID order ID, and a Member by `member_id` or none (`schema_invalid`), and POS may not send that channel;
  - an event about an order the other producer reported fails with `order_not_for_producer`, and is not retried.
- `reservations:expire` is back to slice 6's bulk update: there is no Checkout to re-price.

**Docs:** ADR-029 (ADR-027 superseded, ADR-018 amended), the glossary, the [consumer contract v0.4](../../../contracts/genie-mini-program-cdp.md) and the [POS contract](../../../contracts/genie-pos-cdp.md) (`producer_mismatch`, `order_not_for_producer`). Both `openapi.json` files are re-exported.

**Verified:**
- **Pest:** the full `apps/cdp` suite passes (402), serially. `tests/Feature/Consumer/` has `MembersTest`, `PointsToCashTest` (rewritten for the order ID, `hold_until`, release and late confirmation) and `OrderEventsTest` (earning, voids and the producer rules).
- **The fake mini program** (`infra/fake-pos/fake_mini_program.py`, rewritten) passes against the dev stack: sign-up, a completed order that earns, points-to-cash held and spent by the order's `OrderCompleted`, a release, and the producer checks.

## Result — D16: Sign-in with a code, and a Member Token (2026-10-28)

**The consumer API (v0.5):** `GET /members/lookup` and `POST /members` are gone.
- `POST /members/otp` `{ phone }` sends a Sign-in code (`OtpPurpose::SignIn`) to any phone: `201` with `challenge_id`, `sent_to` and `expires_at`.
- `POST /members/verify` `{ challenge_id, code, outlet_id, consent, first_name?, email? }` (`app/Customer/SignIn/SignIn`) checks it, signs a new phone up through `SignUpMember`, and answers `{ token, token_type, expires_at, member }`: `201` when signed up, `200` otherwise.
- **Member Tokens** (`app/Customer/SignIn/MemberTokens`): ES256 through `firebase/php-jwt`, with the claims `iss`, `aud` (the calling service client), `sub`, `tenant_id`, `iat` and `exp`, for `MEMBER_TOKEN_DAYS` (30). The key is `MEMBER_TOKEN_PRIVATE_KEY`, or `storage/member-token.key` (git-ignored), written by `php artisan member-tokens:key` (run by `bin/setup`). `GET /.well-known/jwks.json` publishes the public key, with its RFC 7638 thumbprint as `kid`, and `MEMBER_TOKEN_PREVIOUS_PUBLIC_KEY`'s while a key is rotated.

**OTP challenges** are now sent to a phone (a `phone` column; `member_id` may be empty for a phone that is no Member's yet). Sending limits are per phone, shared by Sign-in and points-to-cash, and a new code ends the open one for the same phone and purpose. A right code sets the Member's `phone_verified_at`; changing a Member's phone in the CDP clears it.

**Test Phones** (`OTP_TEST_PHONES=+60100000001=123456`, `App\Customer\Otp\TestPhones`) get their fixed code, are sent nothing and are not limited; the app refuses to boot in production with any. Locally, `LogOtpSender` also hands each code to the Fake SMS gateway, so it shows on the Fake phone.

**Docs:** ADR-030, the glossary (*Mini Program*, *Sign-in*, *Member Token*, *Test Phone*, *OTP Challenge*), and the [consumer contract v0.5](../../../contracts/genie-mini-program-cdp.md). Both `openapi.json` files are re-exported (the POS one only for an `@example`).

**Verified:**
- **Pest:** the full `apps/cdp` suite passes (416), serially. `tests/Feature/Consumer/SignInTest.php` replaces `MembersTest`: signing in and up, consent untouched for a Member, codes used once and kept to their purpose, limits, Test Phones, the production guard, the JWKS and the key command. The token is checked against the published JWKS.
- **The fake mini program** (`infra/fake-pos/fake_mini_program.py`) signs a new phone in with the code from `otp.log`, checks the token's claims and its `kid` against the JWKS, and reads the Member's points through POS's lookup. Against the dev stack it passes with loyalty off for Hungry House, so its earning and points-to-cash steps were skipped.

## Result — D17: points-to-cash in one call, with no code (2026-10-28)

**The consumer API (v0.6):** `POST /points/otp` is gone. `POST /points/reservations` takes `{ member_id, order_id, outlet_id, amount_due, points, hold_until? }` (`HoldPointsRequest`), and `PointsToCash::hold` checks the spend and holds it in one transaction, releasing the points held on the order first; when the new amount cannot be held, those stay held. It needs no `Genie-Device-Id`. `ReservePoints::quote`, `RequestPointsCodeRequest` and `PointsCodeResource` are removed.

**OTP challenges** only sign in: `OtpPurpose::PointsToCash` is removed, and so is the challenge's `payload`. The migration `2026_10_28_000002_drop_points_to_cash_codes` deletes points codes and drops `payload`, and every challenge now has a `phone`.

**Docs:** ADR-031 (ADR-030 marked amended), the glossary (*Points-to-cash*, *OTP Challenge*, *Test Phone*) and the [consumer contract v0.6](../../../contracts/genie-mini-program-cdp.md). The consumer `openapi.json` is re-exported.

**Verified:**
- **Pest:** the full `apps/cdp` suite passes (414), serially. `PointsToCashTest` is rewritten for the one call (a retried hold replays, and a new amount that cannot be held leaves the old one held); the tests of codes themselves (HMAC and pruning, expiry, tries, limits per device, the senders) moved to `SignInTest`.
- **The fake mini program** holds points in one call. Against the dev stack it passes with loyalty off for Hungry House, so its points steps were skipped; its loyalty probe reached `POST /points/reservations`.
