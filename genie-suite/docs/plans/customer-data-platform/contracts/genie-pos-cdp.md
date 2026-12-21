# Contract: POS ↔ CDP — draft v0.9

**Status:** Draft for review by the POS team. Not frozen.
**Date:** 2026-10-20. **Changed 2026-10-21** (CDP slice 4): consent is recorded at the POS at sign-up, with no confirmation on the customer's phone. **Then** (ADR-023): every channel defaults to yes under a privacy notice, and the terminal always sends `consent` (§3.2, §4.2, §8, Q8).
**v0.2, 2026-10-21** (CDP slice 5, which builds §3.1, §3.2 and §4 on v0.1 before review):
- the loyalty fields until points and Vouchers exist (§3.1);
- `422 invalid_phone` (§3.1, §3.2, §6) and `409 request_in_progress` (§2, §6);
- the batch limit and the result per event of `POST /events` (§4.1);
- Walk-in orders are stored too, and an offline capture may carry an `email` (§4.2);
- the OpenAPI spec and the event JSON Schemas (below).
**v0.3, 2026-10-27** (CDP slice 6, Loyalty), which folds in [the loyalty draft](./genie-pos-cdp-loyalty-draft.md) as [slice 6's refinements](../archive/midfi-build/slices/06-loyalty.md#refinements-while-building-2026-10-27) settle it:
- the lookup's loyalty fields (§3.1);
- spending points at the POS replaces reserving points for a Reward (§3.6), and releasing a reservation is built (§3.7);
- `GET /loyalty/programme`, the POS's rules (§3.8);
- how `OrderCompleted` earns points and confirms reservations (§4.2), and how voids and refunds take points back (§4.3);
- the loyalty error codes (§6).
**Changed 2026-10-27** (CDP slice 13a, [ADR-027](../../../adr/027-cdp-owns-mini-program-orders-for-now.md)): the CDP owns mini program orders until POS takes them, through [its own consumer API](./genie-mini-program-cdp.md) (§1.3, §5). Nothing in this API changes.
**v0.4, 2026-10-27** (CDP slice 13b, [its design](../archive/midfi-build/slices/13a-mini-program-ordering.md) D8 and D9): **points are no longer spent at the POS.** Members spend them as points-to-cash in the mini program, with a one-time code ([the consumer contract's §3.2](./genie-mini-program-cdp.md#32-points-to-cash)). POS keeps the Member lookup with no code, sign-up and its order events, on which Members earn.
- §3.6 (spend points at the POS) and §3.7 (release a reservation) are withdrawn, and `spend` leaves the programme (§3.8);
- the lookup's `points_held` is what the Member's mini program checkouts hold (§3.1);
- `OrderCompleted` fails with `reservation_not_for_order` when it lists a reservation held for another order (§4.2);
- §6 and §8 lose the POS's spending.
**Changed 2026-10-28** ([ADR-029](../../../adr/029-mini-program-backend-owns-its-orders.md), superseding ADR-027): **the Mini Program Backend owns mini program orders**, and reports each, once completed, as the same POS Events through [the consumer API](./genie-mini-program-cdp.md#34-orders-completed-refunded-or-voided-post-events). For POS:
- the envelope's `producer` may also be `genie-mini-program`, which this API rejects with `producer_mismatch` (§4.1);
- an `OrderCompleted` with the channel `mini_program` is `schema_invalid`, and an event about the Mini Program Backend's order fails with `order_not_for_producer` (§4.2, §6);
- there is no push of mini program orders to POS (§5).
**v0.5, 2026-10-28** (CDP slice 7, [its design](../archive/midfi-build/slices/07-vouchers.md) D1 and D10): **Vouchers are not used at the POS.** Only mobile app users use them: the app's backend holds one on its order through [the consumer API](./genie-mini-program-cdp.md#35-vouchers-mobile-app-only).
- §3.3 (the Wallet), §3.4 (validate) and §3.5 (reserve a Voucher) are withdrawn, and the lookup loses `available_vouchers` (§3.1);
- an app order's `OrderCompleted` (channel `app`) lists the Voucher reservation held on it, which uses the Voucher (§4.2);
- §1, §6 and §8 lose the POS's Vouchers.
**v0.6, 2026-10-29** (the user's answers to [the review log](../archive/midfi-build/decisions-for-review.md)):
- **email consent no longer needs an `email`** (R4, §3.2, §4.2): it covers the details the customer gives, and nothing is emailed until there is an address.
- **an order naming a Member deleted since is kept as theirs**, earning nothing (R15, §8's PDPA row).
**v0.7, 2026-10-30** (CDP slice 06b, [its design](../archive/midfi-build/slices/06b-refunds-give-back.md)): **a void or refund gives back what the order spent** (§4.3), as well as taking back what it earned: the points held on it, in the refund's share, and the Voucher copy it used, on a void or a full refund. No request or event changes; the lookup's `points_balance` shows the points.
**v0.8, 2026-11-10** (the user): **`OrderCompleted` may say how the order was paid** (§4.2): an optional `payments` list, each with its `method`, `provider` and `amount`. The CDP keeps them as Order Payments. Optional, so nothing changes for POS until it sends them (§9).
**v0.9, 2026-11-11** ([ADR-041](../../../adr/041-discount-and-cash-vouchers.md)): **a `cash_voucher` payment is a CDP cash voucher** (§4.2), paying after tax, not a discount: it is not in `voucher_discount`. It names its `reservation_id`, which `reservations` lists too, and no other payment names one. Cash vouchers are held only in the mobile app, so POS sends none of its own; a paper or gift voucher is `other`, named in `provider`.
**v0.9, changed 2026-11-26** (CDP HITL 39, When Changes Start): staff can save a programme change to start on a later day. `GET /loyalty/programme` (§3.8) shows it from 00:00 that day, Malaysian time, not when it is saved, and `version` may skip a number (a change cancelled before it started). No request, response or event changes shape.
**v0.9, changed 2026-11-26** (CDP HITL 35, How Tiers Are Counted): **tiers are reached on qualifying points**, not RM spent: an order's points at the base rate (before the tier's multiplier) of the version in force when it was completed, after refunds and voids. Each Tenant chooses the period counted, how often tiers are reviewed and how Members move down. In §3.8 the tiers' `collected_12m_from` (sen) becomes `qualifying_points_from` (points) and the programme gains `tier_counting`; in §3.1 `next_tier.collected_to_go` (sen) becomes `points_to_go` (points). **Breaking** for a client that reads them: both fields are renamed, and counted in points, not sen. Made under v0.9 while the contract is a draft, as no client reads them yet; a client built on v0.9 before 2026-11-26 reads the new names.
**v0.9, changed 2026-11-26** (CDP HITL 36, a name for points): the Tenant names its points (for one and for many, "point" and "points" until it does). `GET /loyalty/programme` (§3.8) and the Member lookup and sign-up (§3.1) gain `points_name: { one, many }`, for every label a Member reads beside a number of points. A field added: nothing else changes shape.
**v0.9, changed 2026-11-26** (CDP HITL 37, Ways to Earn): the Tenant chooses where Members earn. `GET /loyalty/programme` (§3.8) gains `earn.channels`, the order channels whose orders earn: of `pos` (the till's orders, whatever other channel the till names them), `app` and `mini_program`, and empty while the Tenant has turned earning on spend off. An order in another earns nothing, but still counts toward tiers (§4.2). A field added.
**v0.9, changed 2026-11-26** (CDP HITL 40, tier rewards and perks): each tier may have a **perk**, a few words of what it gives ("Free upsize on drinks"). The tiers of `GET /loyalty/programme` (§3.8) and the Member's `tier` in the lookup and sign-up (§3.1) gain `perk`, a string or `null`. A tier's Vouchers (on reaching it, in the birthday month, each month) go to the Member's Wallet, which only the mobile app shows, so POS gets none of them. A field added.
**v0.9, changed 2026-12-03** ([ADR-047](../../../adr/047-the-back-office-is-the-staffs-home.md)): wording only. There is no Tenant Portal: POS reads the CDP entitlement from the Tenant's Keycloak Organization (§5, §7). Nothing in this API changes.
**v0.9, changed 2026-12-14** (the user, voucher builder plan): **the menu and its prices reach the CDP from the Back Office**, not the POS backend (§5, Q3): items, categories, combos, outlets and each item's price, for building Vouchers and pricing their deals (a Member Price on the item's base price, never its add-ons). POS need not expose a menu API or a `MenuPublished` webhook. Nothing in this API changes.
**Basis:** [ADR-018](../../../adr/018-cdp-data-ownership-and-flow.md), [ADR-021](../../../adr/021-tenant-portal-and-staff-identity.md), [`01-product.md`](../archive/midfi-build/01-product.md)

This document is the human-readable contract. Its machine-readable parts are in [`apps/cdp/resources/contracts/genie-pos-cdp/`](../../../../apps/cdp/resources/contracts/genie-pos-cdp/):
- [`openapi.json`](../../../../apps/cdp/resources/contracts/genie-pos-cdp/openapi.json), the OpenAPI spec for the HTTP API that is built so far (§3.1, §3.2, §3.8, §4.1). Scramble generates it from `apps/cdp` (`php artisan scramble:export`), and a test fails when the committed file is out of date. Outside production, the CDP serves it at `/docs/api`, where Authorize gets a service token from Keycloak with your client ID and secret. Its `POST /events` has complete examples (orders paid by e-wallet and cash, and with a discount voucher before tax; then a void and a refund), which Try it sends as they are: the page fills the IDs and times that must be new each time.
- [`events/`](../../../../apps/cdp/resources/contracts/genie-pos-cdp/events/), a JSON Schema for the event envelope and for each event's `data`. `POST /events` validates every event against them, so they are exactly what the CDP accepts.

Both are language-neutral, so the POS backend can be .NET or Laravel. Where they and this document disagree, the artifacts describe what the CDP does.

## 1. Principles

1. **POS must work fully without the CDP.**
   - Every CDP call is optional.
   - A CDP failure never stops a sale.
   - Tenants without the CDP entitlement make no calls and send no events (§7).
2. **POS backend talks to CDP; terminals do not.**
   - Terminals call the POS backend, which calls the CDP.
   - The CDP sees only one trusted client, and terminals never hold CDP credentials.
   - *Proposal — POS team to confirm.*
3. **Orders are owned by POS.**
   - The CDP never creates or changes the POS's orders.
   - The Mini Program Backend owns mini program orders (ADR-029), and reports each one completed to the CDP through the consumer API. It becomes a POS Order with `channel: mini_program`.
   - It confirms the reservations an order lists, and earns points from order events. Points are spent only in the mini program (v0.4), and Vouchers are used only in the mobile app (v0.5).
4. **The CDP owns Vouchers' terms.**
   - The mobile app's backend asks the CDP for a Voucher's discount when it holds one on its order (v0.5).
   - The order reaches POS with the discount already on it, so POS never reimplements Voucher rules.
5. **Every write is safe to retry.**
   - HTTP writes carry an `Idempotency-Key`.
   - Events carry an `event_id`.
   - Repeating either has no further effect.

## 2. Transport and conventions

| Topic | Rule |
|---|---|
| Base URL | `https://{cdp-host}/api/v1` |
| Auth | OAuth 2.0 client credentials from Keycloak. The POS backend is a service client; the token audience is `cdp-api`. |
| Tenant | `Genie-Tenant-Id` header on every request. The CDP checks that the Tenant has the CDP entitlement. |
| Request ID | `Genie-Request-Id` (UUID). Echoed in responses and logs. |
| Idempotency | `Idempotency-Key` (1–255 visible ASCII characters) is required on every `POST`, per Tenant. The same key with the same body returns the original response, with `Idempotent-Replayed: true`; the same key with a different body returns `409 idempotency_conflict`. While the first request with a key is still running, the same key returns `409 request_in_progress`. Keys are kept for 72 h. |
| Money | Integer minor units (sen) plus `currency: "MYR"`. No floats. |
| Time | RFC 3339 UTC (`2026-10-20T04:15:00Z`). `business_date` is a local date (`2026-10-20`). |
| Phone | E.164 (`+60123456789`). The CDP normalises again using the ADR-013 rule. |
| IDs | CDP IDs are UUIDs. POS IDs (`pos_order_id`, `outlet_id`, `item_id`, …) are opaque strings, stable for the life of the record. |
| Errors | `application/problem+json` (RFC 9457), with a stable machine `code` (§6). |
| Timeouts | **POS client timeout: 3 s (proposed).** A timeout, 5xx or connection error means "CDP unreachable" and triggers offline behaviour (§8). |

## 3. Synchronous API (checkout)

### 3.1 Member lookup
`GET /members/lookup?phone=+60123456789&outlet_id=OUT-12`

`200`:
```json
{
  "member_id": "6f1c…",
  "first_name": "Aina",
  "tier": { "code": "GOLD", "name": "Gold", "multiplier_bp": 15000, "perk": "Free upsize on drinks" },
  "points_balance": 1240,
  "points_held": 300,
  "points_available": 940,
  "points_expiring": { "points": 180, "on": "2026-11-30" },
  "points_name": { "one": "point", "many": "points" },
  "next_tier": { "code": "PLATINUM", "name": "Platinum", "points_to_go": 810 }
}
```
`404 member_not_found` → POS may offer sign-up (§3.2).
`422 invalid_phone` → the phone is not a Malaysian mobile; the cashier retypes it.
`phone` and `outlet_id` are both required.
Only the first name is returned. POS never receives email, birthday or other profile fields.
Loyalty (v0.3):
- **`points_balance`** is the Member's balance. It can be negative after a void or refund took back points already spent; later earnings pay it back first. POS shows it as it is.
- **`points_held`** is what the Member's open reservations hold: points-to-cash on mini program orders not yet completed (v0.4). **`points_available`** is the balance less what is held, never below `0`. Both are for display: points are not spent at the POS.
- **`points_expiring`** is the next points to expire and the day they are gone, or `null`.
- **`points_name`** is what the Tenant's Members call points (HITL 36): `one` for 1, `many` for any other number. POS puts it beside every number of points a Member reads ("1,240 beans"). There with the programme off too.
- **`next_tier`** is the next tier and the qualifying points (§3.8) still to go to reach it, or `null` at the top tier. Over the calendar year, only this year's points can still grow, so they count from this year's.
- `multiplier_bp` is in basis points (`15000` is 1.5×). **`perk`** is what the tier gives in a few words, to show the Member, or `null` (HITL 40).
- **While the Tenant's loyalty programme is off** (§3.8), `tier`, `points_expiring` and `next_tier` are `null`, and the three point counts are `0`.
- **No Vouchers** (v0.5): they are used only in the mobile app, so the lookup has no `available_vouchers`.

### 3.2 Member sign-up at POS
`POST /members`
```json
{
  "phone": "+60123456789",
  "first_name": "Aina",
  "email": null,
  "outlet_id": "OUT-12",
  "consent": { "sms": true, "email": false, "whatsapp": true },
  "asked_by": { "pos_staff_id": "STF-4" }
}
```
- **The terminal shows a privacy notice under the phone field:** the phone number is used for marketing, and the Member can opt out later (ADR-023). Every channel is ticked by default; the customer can ask for one to be unticked. Email is ticked too, with or without an email (since v0.6). There is no confirmation on the customer's phone.
- The phone is optional for the customer: it earns loyalty points. Without one, the order is a Walk-in.
- `consent` carries every channel, ticked or not. The CDP records each with source `pos`, the outlet and `asked_by` (the staff member at the POS). Email consent stands without an `email` (since v0.6).
- `email` is optional.
- A phone that is not a Malaysian mobile is `422 invalid_phone`.
- `201` returns the Member, shaped like §3.1.
- If the phone already belongs to a Member: `200` with the existing Member. Its consent is not changed.

### 3.3 Member's Voucher wallet — withdrawn (v0.5)
Vouchers are used only in the mobile app ([slice 7](../archive/midfi-build/slices/07-vouchers.md) D1). Its backend lists the Member's Wallet through [the consumer API](./genie-mini-program-cdp.md#35-vouchers-mobile-app-only). `GET /members/{member_id}/vouchers` is `404` here.

### 3.4 Validate a Voucher — withdrawn (v0.5)
The mobile app's Wallet says whether each Voucher applies to the order, and why not. `POST /vouchers/validate` is `404`.

### 3.5 Reserve a Voucher — withdrawn (v0.5)
The mobile app's backend holds a Voucher on its order, and releases it, through the consumer API. `POST /vouchers/reservations` is `404` here. The order's `OrderCompleted` still uses it (§4.2).

### 3.6 Spend points at the POS — withdrawn (v0.4)
Points are spent only in the mini program, as points-to-cash with a one-time code ([consumer contract §3.2](./genie-mini-program-cdp.md#32-points-to-cash)). `POST /points/reservations` is `404`.

### 3.7 Release a reservation — withdrawn (v0.4)
Nothing at the POS holds a reservation now. `POST /reservations/{reservation_id}/release` is `404`. The mobile app's backend releases its Voucher holds through the consumer API (v0.5).

### 3.8 The loyalty programme
`GET /loyalty/programme`

`200`:
```json
{
  "status": "active",
  "version": 4,
  "earn": { "points_per_ringgit": 1, "channels": ["pos", "mini_program", "app"] },
  "tiers": [
    { "code": "BRONZE",   "name": "Bronze",   "rank": 1, "multiplier_bp": 10000, "qualifying_points_from": 0, "perk": null },
    { "code": "SILVER",   "name": "Silver",   "rank": 2, "multiplier_bp": 12500, "qualifying_points_from": 500, "perk": null },
    { "code": "GOLD",     "name": "Gold",     "rank": 3, "multiplier_bp": 15000, "qualifying_points_from": 1500, "perk": "Free upsize on drinks" },
    { "code": "PLATINUM", "name": "Platinum", "rank": 4, "multiplier_bp": 20000, "qualifying_points_from": 3500, "perk": null }
  ],
  "tier_counting": { "period": "rolling_12", "review": "monthly", "move_down": "qualified" },
  "points_name": { "one": "point", "many": "points" },
  "expiry": { "months": 12 }
}
```
- **Each Tenant sets its programme** on a CDP screen. Until it is first turned on, `status` is `inactive`, `version` is `0`, and the values are the defaults above (the Hungry House programme).
- **`status`** is `active` or `inactive`. While it is `inactive`, POS hides points: nothing is earned (§4.2).
- `version` goes up with every change that starts. A change can be saved to start on a later day: it shows here from 00:00 that day (Malaysian time), so the response can change with no save that day, and a change cancelled before it started takes a number that never shows. `multiplier_bp` is in basis points, and `expiry` is `null` when points never expire.
- **Tiers are reached on qualifying points** (since HITL 35): each order's points at the base rate of the version in force at its `completed_at`, before the tier's multiplier, rounded down per order, on what it collected less refunds (and less what cash vouchers paid, unless the Tenant lets those earn); a voided order none. Orders count while the programme is off too. `qualifying_points_from` is the tier's threshold.
- **`tier_counting`** says how: `period` is `rolling_12` (the 12 months up to the day) or `calendar_year` (the more of last year and this year so far); `review` is `monthly`, `quarterly` or `yearly`, on the 1st; `move_down` is `one_tier` (one tier each review) or `qualified` (straight to the tier the points reach). A Member moves up on the order that crosses a threshold, keeps the tier 12 months, and is then reviewed on the next review day.
- **`earn.channels`** are the order channels whose orders earn (HITL 37): `pos` (the till's orders, under whatever other channel the till names them), `app` and `mini_program`. It is empty while the Tenant has turned earning on spend off; the programme stays `active`, as points are still spent and tiers still counted. Show no points to earn on an order in a channel not listed.
- **`points_name`** is what the Tenant's Members call points, for one and for many (HITL 36); it changes with a version, like the rest.
- **`perk`** is what a tier gives in a few words (HITL 40), up to 120 characters, or `null`. POS may show it beside the tier's name.
- **What POS uses it for:** its labels (the tier names, "1 pt per RM1", the name for points). Never to work out what an order earns: the CDP does that, and POS does not print points on the receipt.
- **Caching:** POS reads it at config sync and keeps it with its `ETag`. It refreshes with `If-None-Match` (`304` while unchanged) at the next sync.

## 4. Events (POS → CDP)

### 4.1 Delivery
- **Outbox:** the POS backend writes each event in the same transaction as the order change (transactional outbox).
- **Endpoint:** it delivers batches to `POST /events`, with the same auth as §2.
- **Batch:** `{ "events": [ … ] }`, 1 to 100 events, all for the Tenant in `Genie-Tenant-Id`. An empty or larger batch is `400 invalid_request`, and nothing in it is stored.
- **Response:** `202` once the batch is stored durably, with a result for each event, in the order sent:
  ```json
  { "results": [
    { "index": 0, "event_id": "0b5c8e2a-…", "status": "accepted" },
    { "index": 1, "event_id": "0b5c8e2a-…", "status": "duplicate" },
    { "index": 2, "event_id": "5e0f…", "status": "rejected", "code": "schema_invalid", "errors": { "/data/totals": ["The required properties (collected) are missing"] } }
  ] }
  ```
  - `accepted`: stored, and it will be processed.
  - `duplicate`: its `event_id` was stored before (or earlier in the same batch), so sending a batch again is safe.
  - `rejected`, with a `code`: `schema_invalid` (the envelope or `data` fails its JSON Schema, or `data` reports a mini program order; `errors` lists the failing paths), `producer_mismatch` (its `producer` is not `genie-pos`), `tenant_mismatch` (its `tenant_id` is not the header's Tenant) or `unsupported_event` (a type or version the CDP does not take). A rejected event is a bug in the producer: sending it again gives the same answer, so do not retry it. The rest of the batch is unaffected.
- **At least once:** the CDP ignores repeated `event_id`s.
- **Retries:** exponential backoff for up to 7 days, then an alert to POS operations.
- **Ordering:** not guaranteed across orders. Within one order, `order_version` increases, and the CDP ignores events older than the latest version it has applied.
- *Proposal: HTTPS batch push for v1. Move to a broker only if more consumers appear.*

**Envelope:**
```json
{
  "event_id": "0b5c8e2a-4f7d-4c1e-9a3b-6d2f1e8c7a90",
  "event_type": "OrderCompleted",
  "event_version": 1,
  "tenant_id": "3",
  "occurred_at": "2026-10-20T04:16:02Z",
  "producer": "genie-pos",
  "data": { }
}
```

### 4.2 `OrderCompleted` v1
```json
{
  "pos_order_id": "ORD-20261020-0042",
  "order_version": 3,
  "outlet_id": "OUT-12",
  "business_date": "2026-10-20",
  "completed_at": "2026-10-20T04:16:00Z",
  "captured_offline": false,
  "channel": "pos",
  "order_type": "dine_in",
  "member": { "member_id": "9d4e2c1a-7b3f-4e8d-a6c5-1f2e3d4c5b6a" },
  "lines": [
    { "line_id": "1", "item_id": "ITM-88", "category_id": "CAT-3", "combo_id": null, "qty": 2,
      "unit_price": 1590, "promotion_discount": 0, "voucher_discount": 500, "net": 2680 }
  ],
  "totals": { "gross": 3180, "promotion_discount": 0, "voucher_discount": 500, "service_charge": 268, "tax": 0, "collected": 2948, "currency": "MYR" },
  "payments": [
    { "method": "ewallet", "provider": "TNG eWallet", "amount": 2000 },
    { "method": "cash", "provider": null, "amount": 948 }
  ],
  "reservations": ["5b0e…"]
}
```

`member` takes one of three forms:
- `{ "member_id" }` — the Member was looked up online;
- `{ "phone", "first_name"?, "email"?, "consent"?, "asked_by"? }` — captured offline, so the CDP resolves the Member, or creates one with the consent recorded at the POS (§3.2). The terminal always sends `consent`, defaulted to yes as online. If it is missing, the CDP records none and the Member cannot be messaged; it never assumes consent. Email consent stands without a usable `email`, which is not kept (since v0.6). A phone that is not a Malaysian mobile makes the order a Walk-in, so a typo never loses the order;
- `null` — a Walk-in.

`payments` (since v0.8) is how the order was paid, one entry per payment, in the order taken. It is optional: an order sent without it keeps no payments.
- **`method`** is one of:

  | `method` | For |
  |---|---|
  | `cash` | Cash |
  | `ewallet` | An e-wallet (TNG eWallet, GrabPay, ShopeePay, Boost) |
  | `card` | A credit or debit card |
  | `cash_voucher` | A CDP cash voucher, held in the mobile app, paying after tax (v0.9). Name its `reservation_id`. A paper or gift voucher is `other`, named in `provider` |
  | `duitnow` | DuitNow QR or transfer |
  | `loyalty` | Loyalty points |
  | `other` | A method not listed yet: name it in `provider`, and ask the CDP to add it |

  Any other `method` rejects the event with `schema_invalid`.
- **`provider`** (optional) is who carried the payment, as POS names it: the e-wallet, card scheme or bank (`TNG eWallet`, `VISA`, `Maybank`). `null` or left out when there is none, as for cash.
- **`amount`** is what the payment paid towards the order, in sen, after any change given.
- **`reservation_id`** (since v0.9) is required on a `cash_voucher` payment, and on no other: the cash voucher's reservation, which `reservations` lists too. Otherwise the event fails with `payment_not_a_cash_voucher`, and is not retried.
- **Recorded as sent.** The CDP does not check that the payments add up to `totals.collected`, and a `loyalty` payment spends no points: points are spent only through the reservations the order lists. Whether loyalty is paid as a discount or as cashback is not decided yet.
- A newer `order_version` replaces the payments, as it does the lines; the earlier ones stay in its event (ADR-036).

What the CDP does with it:
1. Resolves the Member and stores a slim record of the order: its IDs, outlet, dates, channel, order type, `gross`, `promotion_discount`, `voucher_discount` (CDP slice 11, for Campaign ROI) and `collected`, and its Member when it has one. **Walk-in orders are stored too**, with no Member and no phone (v0.2). The record holds no lines and no personal data; POS still owns the order (ADR-018).
2. **Confirms the listed reservations,** which uses them. The POS holds none (v0.4, v0.5). An order from the mobile app lists the Voucher reservation its backend held on it (v0.5):
   - *Assumed for now* (slice 7, D10): the app's orders reach POS through the Mini Program Backend, which queues each order to the POS backend. POS reports it with the channel `app`, and with the app's order ID as its `pos_order_id`, as the reservation is held on that ID. It reports it only once the payment gateway confirms the payment: until then the Voucher stays held, and a failed payment releases it through the consumer API;
   - confirming a Voucher reservation uses the Member's copy of the Voucher, and releases any other hold of that copy;
   - one that expired or was released is confirmed anyway, and marked late: the discount was already on the bill (§8). A points balance may then go below zero, and a Voucher is used even after it ended.
   - A `reservation_id` the CDP has not stored yet fails the event, which is retried (§4.1).
   - One held for another order (a mini program order's, say) fails the event with `reservation_not_for_order`, and is not retried (v0.4).
3. **Earns points** (v0.3), when the order has a Member and the programme was active at `completed_at`:
   - points = round down (`collected` in RM × `points_per_ringgit` × the tier's multiplier), under the programme version in force at `completed_at`, so a change during the day never alters an order already completed;
   - at the Member's tier when the CDP processes the event, before this order counts. The order's qualifying points then count toward tiers (§3.8), and if they cross a threshold the Member moves up straight after;
   - each order earns once: a newer `order_version` posts only the difference, at the rate the order first earned at. Re-sending an event earns nothing;
   - points expire `expiry.months` after the order's `business_date` (§3.8);
   - orders completed before the programme was turned on, or while it was off, never earn, even when they arrive later. They still count toward tiers.
   - nor does an order in a channel not in the version's `earn.channels`, or completed while earning on spend was off (HITL 37, §3.8). It still counts toward tiers.
4. Evaluates Automations (e.g. first visit).

**Attaching a Member after payment:** POS sets the Member on its own order, raises `order_version` and sends `OrderCompleted` again, until the end of the order's business day (POS enforces the window). The order then earns. If the Member changes from one to another, the first loses the order's points and the second earns them.

### 4.3 `OrderVoided` v1 / `OrderRefunded` v1
- Both carry `pos_order_id` and `order_version`.
- `OrderRefunded` also carries `lines: [{ line_id, qty, amount }]` and `refund_total`, **that refund's amount** in sen. Send one event per refund.
- **A void** takes back everything the order earned. A newer `OrderCompleted` that un-voids it earns again.
- **A refund** takes back the points on the refunded amount: the order then earns what `collected` less its refunds gives, at the rate it first earned at. Each refund counts once, in whatever order the events arrive. A refund is never discarded as older than the order's latest version, and it does not change the version the CDP holds, so a completion or void that arrives after it still applies. The order's refunds together never count for more than it collected.
- Refunds and voids also count against the Member's qualifying points for tiers (§3.8).
- **Points taken back after they were spent** take the balance below zero. Later earnings pay it back first, and nothing can be spent until it is above zero.
- **What the order spent comes back** (since v0.7, CDP slice 06b). Points held on it (a mini program order's points-to-cash) come back in the share of `collected` that was refunded, rounded down, and all of them on a void, with the expiry dates they had; any already past their date expire at once. The Voucher copy an app order used is back in the Member's Wallet on a void or once its refunds reach `collected`, and its Campaign is no longer credited with the order. A newer `OrderCompleted` that un-voids the order spends them again; a copy another order has used since stays with that order. Points spent on a Reward stay spent.

## 5. CDP → POS

| Need | Mechanism |
|---|---|
| Menu reference for building Voucher rules (items, categories, combos, outlets, order types) and each item's price | **Not from POS (since 2026-12-14):** the CDP gets the menu and its prices from the Back Office (ADR-047). The mechanism is the Back Office's to agree. |
| PDPA erasure | `MemberErased` webhook to the POS backend, carrying `member_id`. POS removes any phone or name stored on that Member's orders. *Not sent yet (2026-10-28): CDP slice 14's deletion is a soft delete, and the lookup and sign-up treat a deleted Member as unknown (`member_not_found`), and `POST /events` keeps an order naming one as that Member's, as their earlier orders are, and it earns nothing (since v0.6, R15; it was `member_not_found`).* |
| Entitlement changes | Not from the CDP. The Tenant's Keycloak Organization is the source (§7). |

## 6. Error codes

| HTTP | `code` | POS behaviour |
|---|---|---|
| 400 | `invalid_request` | Bug: log it and treat as unreachable |
| 422 | `invalid_phone` | The phone is not a Malaysian mobile: show the message so the cashier can retype it |
| 401 / 403 | `unauthenticated`, `cdp_not_entitled` | Hide CDP features for this Tenant and refresh its entitlement |
| 404 | `member_not_found` | Show the message; offer sign-up |
| 409 | `idempotency_conflict` | Bug: the `Idempotency-Key` was reused for a different request. Log it |
| 409 | `request_in_progress` | The first request with this `Idempotency-Key` is still running: retry with the same key shortly |
| 429 | `rate_limited` | Retry once after `Retry-After`, then treat as unreachable |
| 503 | `service_unavailable` | The CDP cannot check the request right now (e.g. Keycloak is unreachable): treat as unreachable |
| 5xx / timeout | — | Treat as unreachable (§8) |

Per event in a `POST /events` result (§4.1), not as HTTP statuses: `schema_invalid`, `producer_mismatch`, `tenant_mismatch` and `unsupported_event`; and, once processed, `reservation_not_found` (an ID that cannot exist), `reservation_not_for_order` (§4.2), `payment_not_a_cash_voucher` (§4.2, v0.9) and `order_not_for_producer` (the order is the Mini Program Backend's, ADR-029). Each is a producer bug: alert POS operations, and do not retry the event.

An accepted event whose processing fails for a reason that can pass, such as `OrderCompleted` listing a reservation the CDP has not stored yet (§4.2), is retried by the CDP itself.

## 7. Tenants without the CDP

- **How POS knows:** it reads the CDP entitlement from the Tenant's Keycloak Organization (its `entitlements`) during config sync (ADR-021, ADR-047).
- **When the Tenant has no CDP, POS:**
  - makes no CDP calls and sends no events;
  - shows no member, points or Voucher UI;
  - does not record customer phones (M8).
- **If the entitlement ends mid-day:**
  - the CDP answers `403 cdp_not_entitled`;
  - POS hides the features and stops emitting events;
  - events already in the outbox are still delivered, so points earned stay correct.

## 8. Offline and CDP unreachable

| Function | Online | Offline / CDP unreachable |
|---|---|---|
| Member lookup | §3.1 | Unavailable. The cashier can still capture the phone on the order. |
| Sign-up | §3.2 | Phone and consent captured on the order. The Member is created from `OrderCompleted`. |
| Earn points | From `OrderCompleted` | Same, delivered when the outlet reconnects (`captured_offline: true`) |
| Voucher use | Not at the POS (v0.5): only in the mobile app | — |
| Points use | Not at the POS (v0.4): only in the mini program | — |
| Balance and tier | §3.1 | Unavailable |
| An app order with a Voucher, completed while the outlet is offline | — | Complete the sale. The event confirms the reservation late, and the Voucher is used even if its hold lapsed (§4.2). |

## 9. Versioning

- The URL carries the major version (`/api/v1`). Adding optional fields is not a breaking change, and clients must ignore fields they do not know.
- Each event type has its own `event_version`. The CDP accepts version N and N−1 during a deprecation window. Proposed: 90 days.

## Open questions for the POS team and product

1. **Terminals vs backend:** do terminals call the CDP only through the POS backend (§1.2)?
   - *Partly answered 2026-10-21 (product):* customer data lives in one module, the CDP. Not decided yet: whether the CDP is its only store, or POS and the Back Office may also keep some (e.g. a phone on an order, a delivery address). §5's `MemberErased` already allows for POS keeping a phone or name on orders. Either way, the CDP is the system of record for Members.
2. **Event transport:** is HTTPS batch push from the outbox acceptable, or does the POS platform already run a broker?
   - *Partly answered 2026-10-21 (product):* most likely a transactional outbox. If the POS backend is combined into the Back Office backend, it delivers from there; otherwise through a broker. The CDP keeps event intake independent of the transport: `POST /events` is one way in, and a broker consumer would feed the same intake (CDP slice 5, D8).
3. ~~Menu reference~~ — **moved to the Back Office (2026-12-14, the user):** the menu and its prices come from there (§5). Still open, for the Back Office: are menu IDs stable across menu versions, and the same IDs POS sends on order lines (`item_id`, `category_id`)?
4. ~~Points base~~ — **decided:** points are earned on the amount collected, after everything (`totals.collected`).
5. ~~Refund policy~~ — **deferred.** v1 only reverses points earned on refunded amounts (§4.3); points spent on a refunded order stay spent.
6. ~~Stacking~~ — **moot since v0.5:** Vouchers are used only in the mobile app, and are bill-level only for now ([slice 7](../archive/midfi-build/slices/07-vouchers.md) D3). The app's backend works out the amount due after its own discounts.
7. **Latency:** is the CDP p95 target for §3 under 300 ms (proposed), with the 3 s client timeout?
8. ~~Sign-up at POS~~ — **decided 2026-10-21 (product, ADR-023):** the terminal shows the privacy notice under the phone field and sends `consent` for every channel, defaulted to yes, online and offline (§3.2, §4.2). This replaces confirmation on the customer's phone. The mini program does the same.
9. **Loyalty (v0.3), for the POS team's review:**
   - `GET /members/{member_id}/points`, a points history for staff at the POS, is proposed in [the loyalty draft](./genie-pos-cdp-loyalty-draft.md) (§L7) and not built.
   - ~~`totals.points_discount` on `OrderCompleted`~~ (draft §L6): moot since v0.4, as points are not spent at the POS.
