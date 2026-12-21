# Slice 6 — Loyalty

**Status: built 2026-10-27, with follow-ups (see Result).** Resumed 2026-10-27, ahead of slice 8 ("focus on the Customer API first"). It was deferred on 2026-10-21 ("skip loyalty points for now"). The decisions below were made before the deferral and still hold. The rest of the design (pieces, tables, verification) is written now.

## Decisions (with the user, 2026-10-21)

| # | Question | Decision |
|---|---|---|
| D1 | Earning rate | **A per-Tenant base rate times a tier multiplier.** The Tenant sets points per RM1 of `totals.collected` (contract Q4). Each tier multiplies it, as in the HH programme (Bronze 1×, Silver 1.25×, Gold 1.5×, Platinum 2×). Each order's points are rounded down. |
| D2 | Tiers (L3) | **Amount collected over the trailing 12 months.** A Member moves up as soon as an order crosses the next threshold. A tier is kept for 12 months from reaching it, then re-checked, and the Member may drop. This matches the HH programme in the Dashboard (`dim_hh_loyalty_tiers`). |
| D3 | Expiry (L6) | **Each earning expires N months after it is earned.** The Tenant sets N (default 12) or chooses no expiry. Spending uses the oldest points first, and a Member can see what expires when. |
| D4 | How points are spent (L2, L4, K4) | *Amended 2026-10-27 ([slice 13b](./13a-mini-program-ordering.md) D3, D8): points are spent only as points-to-cash in the mini program, with an OTP, and no longer at the POS; contract §3.6 and §3.7 are withdrawn (v0.4).* Was: **Every Tenant: as a discount at the POS.** The Tenant sets a rate (default 100 points = RM1).<ul><li>**With the mobile app entitlement (a rewards module),** the business owner can also set up a **reward shop**, where Members spend points in the app. Points still work as a POS discount for these Tenants too.</li><li>This replaces spending points against a Reward at checkout. Contract §3.6 changes shape when the slice is built: it reserves an amount of points for a discount, not a `reward_id`.</li><li>The reward shop needs the app (slice 13). Whether a shop item is issued as a Voucher (slice 7) is still open.</li></ul> |
| D5 | Spending rule at the POS | *Amended 2026-10-27 (slice 13b): the same rule now applies to points-to-cash on a mini program Checkout, where the amount due is the Checkout before tax.* **Whole units, with a per-Tenant minimum.** Points are spent in whole units of the rate (default 100 points = RM1), at least the Tenant's minimum (default 1 unit), up to the amount due. The discount is applied before tax is worked out, like any discount, so it reduces `collected` and no points are earned on it. Spending is blocked offline (L2, N1). |
| D6 | Scope (2026-10-27) | **Points at the POS only.** The Points Ledger, earning on `OrderCompleted`, tiers, expiry, spending as a POS discount (reserve, confirm, release), reversal on void and refund, the Member's points in the CDP, staff adjustments, and each Tenant's programme settings. **The reward shop comes with the app (slice 13)**, with its open questions (is a shop item a Voucher, and how is it redeemed). The mobile app entitlement waits for it too. |
| D7 | A refund of points already spent (2026-10-27) | **The balance may go negative.** The ledger records the full reversal. While the balance is negative, nothing can be spent, and later earnings pay it back first. Nobody keeps points for a refunded order. Points the order itself spent come back since [slice 06b](./06b-refunds-give-back.md). |
| D8 | Tier benefits (L3, 2026-10-27) | **The earning multiplier only.** Other benefits (birthday rewards, tier Vouchers) come with Automations and Vouchers, which can target a tier later. |
| D9 | Who sets the programme (2026-10-27) | **A new permission, `loyalty.configure`, for the CDP Admin and Marketer roles.** It covers the base rate, tiers, expiry, and the redemption rate and minimum. Every change is audited with who made it. |
| D10 | Release (§3.7) | **Built here,** since slice 6 now comes before slice 7 (slice 5, D3). Reservations are one table with a kind, so slice 7's Voucher reservations use the same confirm, release and expiry. |

## Confirmed proposals (the user, 2026-10-27)

| # | Question | Decision |
|---|---|---|
| P1 | When a Tenant earns | **Loyalty is off until someone with `loyalty.configure` turns it on.** The settings start from the HH programme: 1 point per RM1; Bronze from RM0 (1×), Silver from RM500 (1.25×), Gold from RM1,500 (1.5×), Platinum from RM3,500 (2×); expiry after 12 months; 100 points = RM1, at least 1 unit. Orders before it is turned on earn nothing, and are never earned on later. Turning it off stops earning and spending, and keeps balances. |
| P2 | An order whose amount changes | **An order's points follow its latest version at the rate it first earned at.** Each order's earned points are the sum of its ledger entries. When a newer version, a void or a refund changes what the order should have earned, one entry posts the difference. The rate (base × tier multiplier) is stored on the first earning, so a later tier or rate change never re-prices old orders. |
| P3 | A reservation confirmed after it expired | **Confirmed anyway.** The discount was given at the POS (contract §8), so the redemption is recorded even if the balance goes negative (D7). The confirmation is marked late, and the Member's points history shows it. |

## Refinements while building (2026-10-27)

[The loyalty contract draft](../../../contracts/genie-pos-cdp-loyalty-draft.md) of 2026-10-23 is folded into the contract as v0.3 here. The draft's L-Q1 to L-Q5 are the user's and hold. Where the draft's own proposals and the decisions above differ, the decisions above win. The rest is settled as follows:

| # | Point | Settled |
|---|---|---|
| R1 | Programme versions (draft §L1) | **The programme is versioned, and an order earns under the version in force at its `completed_at`.** `loyalty_programme_versions` holds every version, and is never updated. Saving the settings adds a version with who saved it. The current settings are the latest version, and the change history compares each version with the one before. This replaces `loyalty_programmes` and `loyalty_programme_changes`. P1 then follows: an order completed before loyalty was turned on, or while it was off, falls under a version that is off, so it never earns. |
| R2 | `GET /loyalty/programme` (draft §L1) | **Built.** The POS needs the spending rules (whole units, the minimum, what a unit is worth) to show the spend picker, and the tier names. It answers with an `ETag`, and `304` to `If-None-Match`. There is no `programme_changed`: a reservation made with stale rules fails with the rule it broke, and POS then refreshes. |
| R3 | No floats | **Tier multipliers are in basis points** (`multiplier_bp`, 12500 = 1.25×) and thresholds are in sen, as the draft has them. The base rate is points per RM1, with up to 2 decimals. Points are worked out in integers. `earn_rate` on an entry is points per RM1 in millionths: the base rate in hundredths times the multiplier in basis points. |
| R4 | Lookup fields (draft §L2) | `tier` is `{ code, name, multiplier_bp }`. `points_balance` is the ledger's balance, and may be negative (D7). `points_available` is what can be spent now (the decision above). Then `points_held`, `points_expiring` (`{ points, on }`, the next lots to expire) and `next_tier` (`{ code, name, collected_to_go }`) come from the draft. With loyalty off, `tier`, `points_expiring` and `next_tier` are null and the counts are 0. |
| R5 | Error codes | **One code per rule, as above,** not the draft's `points_invalid` with a `reason`. `loyalty_not_enabled` and `insufficient_points` are `409`. `points_not_whole_units`, `points_below_minimum` and `discount_exceeds_amount_due` are `422`. Two more cases are added. **An unknown `member_id`** is `404 member_not_found`. **An order that already has a held or confirmed points reservation** is `409 points_already_reserved`: to change the amount, POS releases the reservation and reserves again with a new key (draft §L6). |
| R6 | When a lot expires (draft §L3) | **N months after the order's `business_date`**, or after the day of an adjustment. A lot is gone on its `expires_on` date. Days are Malaysian (MYT), like `business_date`. |
| R7 | Another Member on a newer version (draft §L4) | **The first Member loses the order's points, and the second earns them** at their own rate. Each Member's points for an order are the sum of their entries for it, as P2 has it. |
| R8 | A reversal's lots | **A reversal takes from the order's own lot first,** then from the oldest. Spending and expiry take from the oldest. |
| R9 | `OrderRefunded` versions | **`refund_total` is that refund's amount, and each refund counts once**, whatever order the refunds arrive in. A refund is never discarded for being older than the order's latest version, as a completion or void is, and it leaves the order's version as it was: a completion or void that arrives after it is not made to look stale. The intake already drops a repeated `event_id`. `refunded` never exceeds `collected`. |
| R10 | A reservation confirmed after it was released | **Confirmed, and marked late,** like an expired one (P3). The completed order says the discount was given. |
| R11 | The tier an order earns at | **The Member's tier when the event is processed,** before the order counts. A delivery is never more than 7 days late (§4.1), so the tier on the order's own day is not looked up. A tier the current programme no longer has counts as the tier the Member's amount gives. The daily review replaces it with that tier. |
| R12 | What counts toward a tier | **Every order in the trailing 12 months, by `business_date`,** including orders from before loyalty was turned on. They are real spending (D2); they earned no points (P1). |
| R13 | Not built from the draft | `GET /members/{id}/points` (§L7, proposed), and `totals.points_discount` with its reconciliation flag (§L6). Both wait for the POS team's review. |

## Pieces

| Piece | What |
|---|---|
| Programme settings (`app/Customer/Loyalty`) | <ul><li>`loyalty_programme_versions` (R1), one row per saved version: `version` (1, 2, … per Tenant), `enabled`, `points_per_ringgit` (base rate, decimal, up to 2 places), `tiers` (jsonb list of `code`, `name`, `from_collected` in sen, `multiplier_bp`; the first starts at 0), `expiry_months` (null for never), `redemption_points` (points per unit, default 100), `redemption_unit` (sen per unit, default 100), `minimum_units` (default 1), `user_id` (who saved it) and `created_at` (when it took effect). It is never updated. A Tenant with no version has loyalty off, with the P1 defaults.</li><li>Validation: 1 to 6 tiers; thresholds and multipliers ascend; codes and names are unique; rates are positive.</li></ul> |
| Points Ledger | <ul><li>`point_entries`: `tenant_id`, `member_id`, `kind` (`earn`, `redeem`, `order_change`, `expire`, `adjust`), `points` (signed), `balance_after`, `pos_order_id` and `reservation_id` when they apply, `earn_rate` (on earnings), `user_id` and `note` (on adjustments), `occurred_at`. Never updated or deleted (L5).</li><li>`point_lots`: each earning and positive adjustment, with `points`, `remaining` and `expires_at`. Spending, reversals and expiry take from the oldest lots first (D3).</li><li>`member_points`: one row per Member with `balance` (may be negative, D7), `tier`, `tier_reached_on` and `tier_review_on`. Every change to a Member's points locks this row first, so two terminals cannot spend the same points.</li><li>**One class writes them all,** `PointsLedger`, inside the Customer API's transactions. A new earning while the balance is negative first pays back the debt (D7).</li></ul> |
| Earning (`ApplyPosEvent`) | <ul><li>`OrderCompleted` for a Member, with loyalty on: the order should have earned `floor(collected / 100 × points_per_ringgit × multiplier)`. The first version posts `earn` at the Member's tier then; a newer version posts the difference as `order_change`, at the stored rate (P2).</li><li>`OrderVoided`: the order should have earned 0, so its earned points are reversed (`order_change`). A newer `OrderCompleted` earns them again.</li><li>`OrderRefunded` (processed now, no longer a no-op): `pos_orders` gets `refunded` (the sum of `refund_total`), and the order should have earned what `collected − refunded` gives.</li><li>Then the tier is checked (below), and the listed `reservations` are confirmed.</li><li>All inside the event's transaction, which serialises on the order's row and then the Member's `member_points` row.</li></ul> |
| Tiers (D2) | <ul><li>A Member's qualifying amount is `collected − refunded` over the trailing 12 months, from `pos_orders` (not voided).</li><li>**Moving up** happens on the order that crosses a threshold: `tier_reached_on` is that day, `tier_review_on` 12 months later.</li><li>**Review:** `loyalty:review-tiers` runs daily and re-checks Members whose review date has come. They may drop to the tier their qualifying amount gives, and that tier is kept for another 12 months.</li><li>Tier changes go in `member_tier_changes` (from, to, reason, when).</li></ul> |
| Expiry (D3) | `loyalty:expire-points` runs daily. Lots past `expires_at` with points remaining post an `expire` entry. With `expiry_months` null, lots never expire. The Member's next expiry (date and points) is worked out from the lots. |
| Spending at the POS (D4, D5, §3.6) | <ul><li>`POST /api/v1/points/reservations` `{ member_id, points, pos_order_id, outlet_id, amount_due }`, with `amount_due` in sen before the discount. `points` must be a whole number of units and at least the minimum, and the discount cannot exceed `amount_due`. Response `201`: `{ reservation_id, points, discount: { amount, currency }, expires_at }`.</li><li>Errors (`problem+json`): `loyalty_not_enabled`, `points_not_whole_units`, `points_below_minimum`, `insufficient_points` (available = balance − points held by open reservations), `discount_exceeds_amount_due`.</li><li>Idempotency-Key `{pos_order_id}:points`, so one points reservation per order.</li></ul> |
| Reservations (D10, §3.7) | <ul><li>`reservations`: `tenant_id`, `kind` (`points`; slice 7 adds `voucher`), `member_id`, `pos_order_id`, `points`, `discount`, `status` (`held`, `confirmed`, `released`, `expired`), `expires_at` (24 h), `confirmed_at`, `confirmed_late`, `released_at`.</li><li>`POST /api/v1/reservations/{id}/release`: `200` for held, released or expired; `409 reservation_confirmed` once confirmed.</li><li>`OrderCompleted.reservations` confirms each: `redeem` entry, lots taken oldest first. An expired one is confirmed late (P3). An unknown ID fails the event as `reservation_not_found` (retryable, in case the reservation's commit lags).</li><li>`reservations:expire` runs every 5 minutes.</li></ul> |
| POS lookup and sign-up | `PosMemberResource`: `tier` (key and name) and `points_balance` replace the placeholders; `points_available` is added (balance minus held, never below 0). `available_vouchers` stays 0 until slice 7. |
| Staff UI | <ul><li>**Member profile, Points panel** (with `cdp.view`): balance, available, tier and its review date, the next expiry, and the history (entries with reason, order and who, newest first).</li><li>**Adjust points** (`points.adjust`): plus or minus, with a required note. Audited as a `point_entries` row with the user.</li><li>**Loyalty settings** (`loyalty.configure`), a new sidebar item: on/off, rates, tiers, expiry, redemption, and the change history.</li><li>`CdpLayout`, `data-test` on controls, MS and ZH strings.</li></ul> |
| `genie-auth` | `Permission::ConfigureLoyalty = 'loyalty.configure'`, given to `CdpAdmin` and `CdpMarketer`. The Marketer's description in the role catalogue gains the loyalty programme. |
| Contract v0.3 | §3.1 and §3.2's loyalty fields; §3.6 replaced by the points reservation above; §3.7 as built; §4.2 `reservations` confirm points; §4.3 refunds processed; §6 the new error codes. Re-export `openapi.json` (Scramble), and `ContractTest` covers it. |
| Fake POS | Spends points on an order (reserve, then `OrderCompleted` listing the reservation), releases one on an abandoned order, and refunds part of an order. |
| Dev data | `MemberSeeder` turns loyalty on for Hungry House with the defaults (P1), and runs its 300 orders through `PointsLedger`, so Members have balances, tiers and some expired lots. |
| Docs | `apps/cdp/CONTEXT.md`: *Points Ledger*, *Points Lot*, *Tier*, *Reservation*, *Loyalty Programme*. `01-product.md`: L1–L6 notes. `02-architecture.md`: the Customer API's Loyalty module. ADR-018: none needed (the ledger is the Customer API's, as ADR-025 planned). |

## Verification

- **Pest:**
  - **Earning:** one order earns `floor` of the formula at the Member's tier; a Walk-in earns nothing; loyalty off earns nothing; an event delivered twice earns once; a newer version with a higher and with a lower amount posts the difference at the first rate; a void reverses; a newer completion after a void earns again; partial refunds reverse in proportion, twice in a row.
  - **D7:** spend, then refund: the balance goes negative, spending is refused, and the next earning pays the debt first.
  - **Expiry:** lots expire on their day; spending takes the oldest first; no expiry when `expiry_months` is null.
  - **Tiers:** moving up on the crossing order; kept 12 months; a review drops a Member whose amount fell; refunds count against the amount.
  - **Reservations:** whole units, minimum, amount due and available points are enforced; two reservations racing for the same points, one wins; release is idempotent; a confirmed reservation cannot be released; expiry releases; a late confirmation still redeems (P3); one reservation per order (idempotency).
  - **Ledger:** `balance_after` always equals the sum of entries; no entry is ever updated (an architecture test, like the boundary tests).
  - **HTTP:** the settings page needs `loyalty.configure`; adjustments need `points.adjust` and a note; the Points panel shows no personal data beyond what the profile already does.
  - **Contract:** `ContractTest` with the re-exported `openapi.json`; the new error codes render as `problem+json`.
- **Fake POS:** every step passes, including spending, releasing and refunding.
- **Browser (Playwright, Tenant 3):** turn loyalty on, change a tier threshold, see the change history; open a Member, adjust points, see the entry. English and one other language.
- **Baseline:** every count in the handoff's table is unchanged or better (`apps/cdp` 161, `genie-auth` 73, portal 51).

## Not in this slice

- The reward shop and the mobile app entitlement (slice 13, D6).
- Vouchers and their reservations (slice 7); the `reservations` table is ready for them.
- Restoring Vouchers or points a refunded order spent (contract Q5, deferred): built in [slice 06b](./06b-refunds-give-back.md).
- Points in the warehouse and loyalty analytics (with slices 8 and 12).
- Per-Tenant tier review windows other than 12 months.

## Result (2026-10-27)

Committed at the user's request ("commit before move on with the next task"), before slice 13a. Not every step of the verification above was run.

**Built:** every piece above except Dev data. Also contract v0.3, with the loyalty draft folded in; the re-exported `openapi.json` (0.3.0); the event schemas' descriptions; and the Loyalty settings page and the Points panel, in English, Malay and Chinese.

**Verified:**
- Pest: `tests/Feature/Loyalty` (Earning 15, ExpiryAndTiers 12, Staff 28) and `tests/Feature/Api` (71, with `ContractTest`) pass, and so does the translation test.
- `genie-auth` has 74 tests, up from 73, and all pass.
- `vue-tsc` and ESLint are clean, and Pint was run.

**Not run yet:** the full `apps/cdp` and portal suites against the baseline, the fake POS, and the Playwright check.

**Follow-ups:**
- **Fake POS:** only its lookup field check is updated. The reserve, confirm, release and partial refund steps are still to write.
- **`MemberSeeder`:** it does not turn loyalty on or run orders through the ledger yet.
- **Docs:** the `CONTEXT.md` terms, the `01-product.md` L1–L6 notes, the `02-architecture.md` Loyalty module, the `04-slices.md` row and `handoff.md`.
- **OTP when spending at the POS** (raised 2026-10-27): no longer needed, as points are no longer spent at the POS: [slices 13a and 13b](./13a-mini-program-ordering.md) move spending to points-to-cash in the mini program.
- **Pages share a `nav` prop:** the sidebar's flags are shared as `nav`, not `can`, because Inertia merges shared props shallowly and a page's own `can` would replace them.
