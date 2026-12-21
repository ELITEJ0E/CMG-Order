# Contract: Mini Program and Mobile App Backends ↔ CDP (the consumer API) — draft v0.29

**Status:** Draft, not frozen. Built in CDP slices 13a and 13b, then cut down to the customer by [ADR-029](../../../adr/029-mini-program-backend-owns-its-orders.md).
- v0.2 added points-to-cash with a one-time code.
- v0.3 added Member lookup and sign-up.
- v0.4: the Mini Program Backend owns mini program orders (ADR-029).
  - The menu, Dine-in Sessions, orders, checkouts and payments left this API.
  - Points-to-cash is held on the mini program's order ID (§3.2).
  - A completed order comes in as a POS Event (§3.4).
- v0.5: the customer signs in with a code sent to their phone (ADR-030).
  - `POST /members/otp` and `POST /members/verify` replace `GET /members/lookup` and `POST /members` (§3.1).
  - The right code signs a new phone up, and returns a Member Token, a JWT the CDP signs.
- v0.6: points-to-cash needs no code of its own (ADR-031). `POST /points/otp` is gone: `POST /points/reservations` takes the spend and holds it in one call (§3.2).
- **v0.7** (2026-10-28, [slice 7](../archive/midfi-build/slices/07-vouchers.md)): **the Mobile App Backend** calls this API too, as its own client, `genie-mobile-app` (§2).
  - It signs Members in, and holds their points, as the Mini Program Backend does.
  - Vouchers: a Member's Wallet, and holding and releasing a Voucher on an app order (§3.5). Only the Mobile App Backend may call them (`403 vouchers_app_only`).
  - `POST /events` is the Mini Program Backend's only (`403 events_mini_program_only`): POS reports the app's orders (§3.4, §3.5).
- **v0.8** (2026-10-29, [slice 13c](../archive/midfi-build/slices/13c-member-account-and-reward-shop.md)): **the Member's own account**, through either backend (§3.6).
  - `GET /members/{member_id}`: the profile, consent per channel and loyalty standing. `PATCH` edits the profile (not the phone), and `PUT /members/{member_id}/consent` the consent.
  - `GET /members/{member_id}/points` and `/visits`: the points history and the Visits, 20 to a page.
  - What the customer changes, and a phone the app signs up, is recorded in the caller's channel: `app` for the Mobile App Backend, `mini_program` for the Mini Program Backend (§3.1).
- **v0.9** (2026-10-29, [slice 13d](../archive/midfi-build/slices/13c-member-account-and-reward-shop.md), [ADR-032](../../../adr/032-a-reward-is-a-voucher-sold-for-points.md)): **the reward shop**, for the Mobile App Backend only (§3.7; `403 rewards_app_only`).
  - `GET /rewards?member_id=`: the Rewards on sale, cheapest first, each with its Voucher's terms, `affordable` and `held`.
  - `POST /rewards/{reward_id}/exchanges`: spends the points at once and puts a copy of the Voucher in the Wallet (§3.5).
  - The points history (§3.6) gives a Reward's `redeem` entry its `member_voucher_id`.
- **v0.13** (2026-10-30, [slice 13e](../archive/midfi-build/slices/13e-reward-copies-and-tiers.md), review-log group C): **several copies of a Reward, and Rewards by Tier** (§3.7).
  - A Member may exchange for a Reward while they hold unused copies of its Voucher, and each exchange adds one. `409 reward_already_held` is gone.
  - The shop's `held` is replaced by `unused_copies`, a count.
- **v0.14** (2026-10-30, [slice 13f](../archive/midfi-build/slices/13f-cdp-picks-the-copy.md), [ADR-034](../../../adr/034-the-cdp-picks-what-an-order-uses.md)): **the app holds a Voucher, and the CDP picks the copy** (§3.5).
  - The Wallet lists each Voucher once, with `copies`; `member_voucher_id` and `issued_at` are gone, and `held` is replaced by `holds`, a list.
  - `POST /vouchers/reservations` takes `voucher_id` instead of `member_voucher_id`, and answers both. `409 voucher_used` is gone: a Voucher with no unused copy is `404 voucher_not_found`.
  - Several Rewards may sell one Voucher. A Reward may be limited to some Tiers: the shop lists only those open to the Member's Tier, and an exchange of another is `409 reward_not_for_tier`.
- **v0.15** (2026-10-30, [slice 13g](../archive/midfi-build/slices/13g-points-offers.md)): **points offers** (§3.6), for the Mobile App Backend only.
  - The points history has a new kind, `profile`: points for completing the profile in the app. It carries `offer_name`, the Campaign's or Automation's name.
- **v0.16** (2026-10-30, [slice 06b](../archive/midfi-build/slices/06b-refunds-give-back.md)): **a void or refund gives back what the order spent** (§3.4, §3.5).
  - The points history has a new kind, `given_back`: points held on an order, back after its refund or void; negative when a newer completion un-voids the order and takes them again.
  - A copy of a Voucher an app order used is back in the Wallet, unused, once the order is voided or fully refunded.
  - `GET /members/{member_id}/offers`: the Member's open points offers, each with its terms and `used`.
  - A `PATCH` that completes the profile earns the points of the open profile offer that reached the Member, once ever.
- **v0.29** (2026-12-14, the CDP's Voucher builder to v1.1, slice V14, [ADR-041 §1](../../../adr/041-discount-and-cash-vouchers.md)): **a `stackable` line-level Voucher may be used more than once on an order** (§3.5). `POST /vouchers/reservations` takes an optional `another_use: true`: the CDP keeps the Voucher's holds on the order and adds one, on another copy, which takes the next whole set of units from what the earlier uses left (four Milos at RM12 on Buy 1 Free 1: RM12, then RM12, then `not_enough_items`). Each use counts toward `uses_per_member`, the outlet's daily cap and, for a Direct to Wallet Voucher's new copy, its total cap; a Free item's each needs `min_spend` again, its free units not counted. Without `another_use`, holding the Voucher again on the order still lets its holds there go and holds it once, as before. `another_use` on any other Voucher (not `stackable`, or off the whole bill, cash or bonus points) is `422 voucher_not_repeatable`; with no copy left, `409 voucher_all_held_on_order` (or `voucher_sold_out` for a Direct to Wallet one). A field and a refusal added.
- **v0.28** (2026-12-12, the CDP's Voucher builder to v1.1, slice V13a, [ADR-041 §1](../../../adr/041-discount-and-cash-vouchers.md)): **Vouchers worked out on the order's lines** (§3.5, §6): five new `kind`s, `buy_1_free_1`, `buy_x_get_y`, `free_item`, `member_price` and `bundle`, in the Wallet, the shop and the reservation, with their deal in six new fields (`deal_item_ids`, `get_item_id`, `buy_qty`, `get_qty`, `get_percent`, `deal_price`; `null` on the other kinds). Each order line now takes `line_id`, and may take `qty` and `unit_price`: `{ line_id, item_id, qty?, unit_price?, net }`. The five need every line's `qty` and `unit_price` (`422 lines_required`). **The reservation answers what comes off each line**: `lines`, a list of `{ line_id, discount }` adding up to `discount`, for these kinds and for a discount on menu items (`null` for one off the whole bill, a cash voucher or bonus points); take each off its line. A stacked discount now takes from what the ones held before left of each line, not of the whole bill only (a second 100% off the same item finds nothing left: `no_eligible_items`; so does a stackable bonus points Voucher on that item, which was held before though it earned nothing). A discount on menu items is spread over its lines by `net`, the odd sen by largest remainder. New reasons `not_enough_items` and `nothing_off`. **Breaking:** `line_id` is required on every line, and two lines may not share one (`400 invalid_request`), since the per-line answers need a key to name the line; no backend sends `lines` yet. **New `kind` values:** a backend that handles only `discount`, `cash` and `bonus_points` must leave such Vouchers out, never take one for a discount off the whole bill.
- **v0.27** (2026-12-12, the CDP's Voucher builder to v1.1, slice V12b, [ADR-050](../../../adr/050-promo-code-vouchers.md)): **the app's code-entry box: a promo code collects a copy of its Voucher into the Wallet** (§3.5, item 5). `POST /members/{member_id}/voucher-codes` with `{ code }`, as the Member typed it (case, spaces and dashes ignored), puts a copy of the code's Voucher in their Wallet and answers `201` with its `member_voucher_id`, `collected_at` and the Voucher as the Wallet lists it (`voucher`); it is then held and used as any copy. A code is one the Tenant shares (one code for everyone) or a single-use code. Each Member collects a Voucher once, by any of its codes. Its refusals: `404 promo_code_unknown` (with `attempts_left`), `429 promo_code_locked` (five unknown codes in a row, within an hour, lock code entry for 15 minutes; `Retry-After`), and `409` `promo_code_expired`, `promo_code_paused`, `promo_code_not_started` (with `starts_on`), `promo_code_used`, `promo_code_already_collected`, `promo_code_not_eligible` (with `reason`: `new_members_only`, `existing_members_only` or `member_not_eligible`) and `promo_code_limit_reached` (with `limit`: `total` or `per_member`). The Mobile App Backend's only (`403 vouchers_app_only`). A new endpoint only.
- **v0.26** (2026-12-12, the CDP's Voucher builder to v1.1, slice V4): **a Voucher may be used in up to three times in the day, and not on public holidays** (§3.5, §3.7). The Wallet's and the shop's terms replace `starts_at` and `ends_at` with `times`, a list of up to three `{starts_at, ends_at}` (`HH:MM`, Malaysian, by start; `ends_at` `24:00` for midnight, not included), each on every one of `days`, or `null` for all day; a Voucher with one time of day has it as its one `times` entry. They add `not_on_public_holidays`: on a public holiday most of Malaysia's states keep (at least 9 of the 16, national ones, Deepavali and New Year's Day among them), the Voucher does not apply, `not_applicable_reason` and a hold's `reason` `public_holiday`, said before `outside_hours`. A field replaced, a field and a reason added; breaking for a backend reading `starts_at` or `ends_at`.
- **v0.25** (2026-12-10, the CDP's Voucher builder to v1.1, slice V11, [ADR-049](../../../adr/049-direct-to-wallet-vouchers.md)): **a Voucher may go Direct to Wallet** (§3.5): every Member it is for has it while the Tenant runs it, with nothing to claim. The Wallet lists it from its first day for each such Member, with `direct: true`, though they may hold no copy (`copies: 0`); its `valid_until` may be `null`, until the Tenant pauses or ends it, and such a one comes after the rest. Holding it holds the Member's free copy, else makes them one within its total cap (`member_voucher_id` in the `201`), else moves the copy held on another order, as for any Voucher; it is held once per order. A paused one leaves the Wallet and a hold is `409 voucher_paused`; once its total cap is used up it leaves the Wallet but for the copies Members hold, and a hold by a Member who holds no copy is `409 voucher_sold_out`. A Member who has left its Segment or tier but holds a copy still has it listed, as `member_not_eligible`, like any Voucher; one who holds none does not see it. It also leaves a Member's Wallet once they have used it as many times in total as its terms allow. A banner's Voucher may be a direct one (§3.11). Existing Vouchers are not direct, as before. A field, a `null` and two refusals added.
- **v0.24** (2026-12-10, the CDP's Voucher builder to v1.1, slice V3): **a Voucher may be for some Members only**: those on some of the programme's tiers, or in some of the Tenant's Segments, now (§3.5, §3.7). A Member outside them is given no copy by a Campaign or an Automation. The Wallet says `not_applicable_reason` `member_not_eligible` for a Voucher the Member holds but can't use now (their tier or Segments changed since), and a hold of it is `422 voucher_not_applicable` with that `reason`, before the order's terms are checked. The shop lists such a Reward with `member_not_eligible: true`, as it does one `sold_out`, and an exchange of it is `409 reward_not_for_member`. Existing Vouchers are for every Member, as before. A reason, a field and a refusal added.
- **v0.23** (2026-12-02, the [full-suite plan](../../full-suite/mp-slice-d-points-to-cash.md)): **either backend reads the loyalty programme** (§3.2). `GET /loyalty/programme` answers what POS's does ([POS contract §3.8](./genie-pos-cdp.md#38-the-loyalty-programme)), plus `points_to_cash`: the rate and limits points are spent at as money off on the caller's own orders, or `null` when a hold would be refused. It is how the Mini Program Backend offers the Member the most points an order takes before it holds any; the rate was in this contract only as prose. A new endpoint only.
- **v0.22** (2026-11-30, the [full-suite plan](../../full-suite/README.md)): **either backend reads a signed-in Member's standing** (§3.1). `GET /members/{member_id}/standing` answers the same `member` Sign-in answers: tier and points now. It is how the Mini Program Backend shows the points an order earned, since the account (§3.6) stays the Mobile App Backend's (R1): no phone, profile or consent is in it. A new endpoint only.
- **v0.22** (2026-11-30): **a Member Token for the mini program lasts 12 hours**, the most the Mini Program Backend keeps a customer signed in; the app's still lasts 30 days (§3.1). A token can't be ended early, so it lasts no longer than the sign-in it belongs to. The answer's `expires_at` says when, as before: a backend that reads it needs nothing else. Tokens issued before keep their 30 days.
- **v0.21, changed 2026-12-03** ([ADR-047](../../../adr/047-the-back-office-is-the-staffs-home.md)): wording only. There is no Tenant Portal: the `mobile_app` entitlement is set on the Tenant's Keycloak Organization (v0.11). Nothing in this API changes.
- **v0.21, changed 2026-11-26** (CDP HITL 27, bonus points vouchers): a third `kind`, **`bonus_points`**, in the Wallet, the shop and the reservation (§3.5, §3.7). It takes nothing off the bill: its reservation's `discount` is 0, and the order, once completed, earns `points_multiplier` (percent, 200 for ×2) times its points at the programme's base rate, on the whole order or on its `menu_item_ids` lines' share, whatever the Member's tier. Hold it and list its `reservation_id` as any other; it needs no `lines`. It is refused (`422 voucher_not_applicable`, reason `no_points_earned`) while loyalty is off or does not earn in the app. The reservation's and the Wallet holds' `kind` is now the Voucher's kind (`discount`, `cash` or `bonus_points`). **A new `kind` value:** a backend that handles only `discount` and `cash` must show `bonus_points` as its own kind, or leave such Vouchers out, never take it for a discount. A field added; the other mechanics are a proposal (§6).
- **v0.21, changed 2026-11-26** (CDP HITL 31, limits on use): a Voucher's terms may limit **its uses per Member**, `uses_per_member` in `uses_period` (`total`, or a Malaysian `day`, `week` from Monday, calendar `month`), counted from the Member's completed orders that kept their copy; a Voucher may have a **daily cap per outlet**, counting every Member's uses there that day and the other Members' holds; and it may be **`stackable`**: two stackable Vouchers stay held on one order, the second's `discount` off what the first leaves (§3.5). A hold over a limit is `409 voucher_use_limit_reached` (with `uses_per_member` and `uses_period`) or `409 voucher_outlet_cap_reached`; the Wallet says `use_limit_reached` or `outlet_cap_reached`. The Member's hold of it on another order is let go, as a cart not paid, when a new one would pass the limit. A completion over a limit (an offline till) is never refused. Existing Vouchers have no limits and are not stackable, as before. Fields and refusals added.
- **v0.21, changed 2026-11-26** (CDP HITL 11, delivery addresses): the Member keeps **delivery addresses** in the app (§3.6, item 6): `GET`, `POST /members/{member_id}/addresses`, `PUT` and `DELETE /members/{member_id}/addresses/{address_id}`. Up to 10 a Member (`409 too_many_addresses`), in Malaysia, one of them their primary, which gives the City and State staff see. Part of the account, so the Mobile App Backend's only (`403 account_app_only`); the mini program's orders keep their own addresses (ADR-029). New endpoints only.
- **v0.21, changed 2026-11-26** (CDP HITL 40, tier rewards and perks): the Member's `tier` (§3.1), in sign-in's and every other answer, gains `perk`, what the tier gives in a few words ("Free upsize on drinks"), or `null`; show it with the tier. A tier's Vouchers, on reaching it, in the birthday month and each month, are put in the Member's Wallet (§3.5) as any other copy, with no message sent: a backend with the Wallet needs nothing else. A field added.
- **v0.21, changed 2026-11-26** (CDP HITL 37, Ways to Earn and Ways to Spend): the Tenant chooses **where points are spent as money off**, the mini program's orders, the app's or both, and **the most of an order they may pay**, 1 to 100% of `amount_due` (100% for every programme until changed). Points-to-cash (§3.2) refuses a backend whose orders are not chosen (`409 points_to_cash_not_here`) and a discount over the share (`422 discount_exceeds_share`, with `max_share`, `max_discount` and `max_points`). The Tenant can also turn off **claiming vouchers with points**: the reward shop (§3.7) is then empty, and an exchange is refused with `409 points_to_voucher_off`. Where Members earn is the POS contract's `earn.channels`: an order in a channel not chosen earns nothing, and still counts toward tiers. New refusals only.
- **v0.21, changed 2026-11-26** (CDP HITL 36, a name for points): the Member's `member` (§3.1), in sign-in's and every other answer, gains `points_name: { one, many }`, what the Tenant's Members call points ("point" and "points" until the Tenant names them). Show it beside every number of points the Member reads. A field added.
- **v0.21, changed 2026-11-26** (CDP HITL 35, How Tiers Are Counted): **tiers are reached on qualifying points**, an order's points at the base rate (POS contract §3.8). The Member's `next_tier.collected_to_go` (sen) becomes `points_to_go` (qualifying points still to go), in sign-in's and every other answer's `member` (§3.1). **Breaking** for a backend that reads it: the field is renamed, and counted in points, not sen. Made under v0.21 while the contract is a draft, as no backend reads it yet.
- **v0.21, changed 2026-11-26** (CDP D5, Refer a Friend): **referrals**, for the Mobile App Backend only (§3.10; others get `403 referrals_app_only`). `GET /members/{member_id}/referral` answers the Member's own code, while they may refer, with the rules and their friends so far; `POST /members/{member_id}/referral-invites` counts an invite they sent (`409 referrals_closed` while they may not refer). A friend signs up in the app with the code as `referral_code` on `POST /members/verify` (§3.1): a code no Member has is `422 referral_code_unknown`, one that can't be used now `422 referral_code_closed`, both before the Sign-in code is checked; the `201` answers `referral`. The points history has a new kind, `referral` (§3.6). New endpoints, a field and a kind added.
- **v0.21, changed 2026-11-26** (CDP D6, Banners and Pop-ups): **`GET /content`** answers what the Tenant shows every customer when they open the app or the mini program (§3.11): the mobile app's homepage `banners`, in the Tenant's order, and the `popup` for the caller's platform, or `null`. No Member Token: everyone sees the same. A new endpoint only.
- **v0.21** (2026-11-26, CDP HITL 60): **imported opening balances** (§3.6). The points history has a new kind, `opening`: the balance the Member had in the system the Tenant used before, imported once by the Tenant's staff. A backend that shows every kind it doesn't know as a points change needs nothing else.
- **v0.20** (2026-11-11, [ADR-041](../../../adr/041-discount-and-cash-vouchers.md)): **discount and cash vouchers** (§3.4, §3.5, §3.7).
  - Each Voucher in the Wallet and the shop has a `kind`: `discount` (off the bill, or its `menu_item_ids`, before tax; one per order) or `cash` (a payment after tax, like cash; several per order; a value larger than what is left is forfeited). A cash voucher has only an `amount`.
  - The Wallet and `POST /vouchers/reservations` take the order's `lines` (`item_id`, `net`) and `promotion_discount`. A discount on menu items needs the `lines` (`422 lines_required`) and is worked out on theirs; new reasons are `no_eligible_items` and `not_with_promotions` (the Tenant's setting).
  - For a cash voucher, `amount_due` is what is left to pay after tax and the other payments, and the reservation's `discount` is what it pays. A cash voucher held on an order does not release the others; `409 voucher_all_held_on_order` when every usable copy is held on this order already. Each reservation and hold says its `kind`.
  - A copy may have its own first and last days, counted from its issue: the Wallet shows them.
  - The shop says `sold_out` when a Reward's Voucher has no copies left; an exchange is then `409 reward_sold_out`, and `409 voucher_limit_reached` when the Member has the Voucher's per-Member limit.
  - A completed order's `cash_voucher` payment is a cash voucher, and names its `reservation_id` (POS contract §4.2, v0.9).
- **v0.19** (2026-11-10, the user): **an order may say how it was paid** (§3.4): `OrderCompleted`'s optional `payments`, each with its `method`, `provider` and `amount`, as POS sends them (POS contract §4.2, v0.8). The CDP records them as sent.
- **v0.18** (2026-11-02, [slice 9d](../archive/midfi-build/slices/09d-opt-out-link.md), [ADR-037](../../../adr/037-an-opt-out-link-in-every-marketing-sms.md)): **the opt-out page offers *Opt in again*** (§3.8), which turns back on exactly the channels it turned off. Every marketing SMS now ends with the Member's own link to the same page, so a Member who uses neither backend can opt out too. Nothing changes in what either backend sends.
- **v0.17** (2026-11-02, [slice 9c](../archive/midfi-build/slices/09c-push.md)): **push notifications**, for the Mobile App Backend only (§3.9).
  - `PUT /members/{member_id}/devices/{device_id}` registers the push token of the phone the Member is signed in on: at each sign-in, on a new token, and about once a month in the background. `DELETE` the same path when they sign out. A phone not heard from for 60 days gets no push until it sends its token again. Others get `403 devices_app_only`.
  - Consent has a fourth channel, `push`: in the account (§3.6), `PUT /members/{member_id}/consent`, and the app's sign-up (§3.1). The Mini Program Backend must not send it (`400 invalid_request`).
  - A push carries data the app reads when it is tapped: `genie_open` (`voucher`, `profile` or `home`), `voucher_id` and `tenant_id`.
- **v0.12** (2026-10-30, [slice 9b](../archive/midfi-build/slices/09b-opt-out-page.md), [ADR-033](../../../adr/033-members-opt-out-on-a-cdp-page.md)): **the opt-out page** (§3.8). The Mini Program Backend opens the CDP's page in a new tab by posting the signed-in Member's token; it stops their marketing on every channel. It is not on the consumer API: the Member's browser calls it.
- **v0.11** (2026-10-29, R9): **the Mobile App Backend needs the Tenant's `mobile_app` entitlement**, set on the Tenant's Keycloak Organization (ADR-047). Without it, every call from `genie-mobile-app` is `403 mobile_app_not_entitled`. The Mini Program Backend needs only `cdp`, as before.
- **v0.10** (2026-10-29, the user's answers to the [review log](../archive/midfi-build/decisions-for-review.md)):
  - **The Member's account is the Mobile App Backend's only** (R1, §3.6): the Mini Program Backend gets `403 account_app_only` on it.
  - **`GET /members/{member_id}/visits` is gone** (R7).
  - **Email consent no longer needs an email** (R4): `422 email_required` is gone, and Sign-in takes `consent.email: true` with no `email`. Nothing is emailed until the Member has an address.

**Date:** 2026-10-30.
**Basis:** [slice 9b](../archive/midfi-build/slices/09b-opt-out-page.md), [ADR-033](../../../adr/033-members-opt-out-on-a-cdp-page.md), [slices 13c and 13d](../archive/midfi-build/slices/13c-member-account-and-reward-shop.md), [slice 7](../archive/midfi-build/slices/07-vouchers.md), [ADR-031](../../../adr/031-points-to-cash-needs-no-code-of-its-own.md), [ADR-030](../../../adr/030-cdp-issues-member-tokens.md), [ADR-029](../../../adr/029-mini-program-backend-owns-its-orders.md), [ADR-025](../../../adr/025-cdp-customer-api.md), [slices 13a and 13b](../archive/midfi-build/slices/13a-mini-program-ordering.md)

This document is the human-readable contract. Its machine-readable part is [`apps/cdp/resources/contracts/genie-mini-program-cdp/openapi.json`](../../../../apps/cdp/resources/contracts/genie-mini-program-cdp/openapi.json).
- Scramble generates it from `apps/cdp` (`php artisan scramble:export --api=consumer`), and a test fails when the committed file is out of date.
- Outside production, the CDP serves it at `/docs/api/consumer`, where Authorize gets a service token from Keycloak with your client ID and secret. Its `POST /events` has complete examples (orders paid by e-wallet and cash, and with a discount voucher before tax; then a void and a refund), which Try it sends as they are: the page fills the IDs and times that must be new each time.
- The events (§3.4) use the POS contract's JSON Schemas, in `apps/cdp/resources/contracts/genie-pos-cdp/events/`.

Where it and this document disagree, the spec describes what the CDP does.

## 1. Principles

1. **The backends call the CDP; the phone does not.**
   - The mini program talks to the Mini Program Backend, and the mobile app to the Mobile App Backend. Each calls the CDP as one service client for every Tenant.
   - The phone never holds CDP credentials, or the Member Token: only the backends may call, so a Member's name, points and Vouchers never reach a public endpoint. The one exception is the opt-out page (§3.8), where the Member's browser posts their token once, and gets back only the Tenant's name.
2. **The customer proves their phone before they see anything of the Member's** (ADR-030). The CDP sends a code to the phone, checks it, and returns a Member Token. The session is the backend's; the CDP keeps none.
3. **The Mini Program Backend owns mini program orders** (ADR-029): their menu, Dine-in Sessions, Takeaway, Pickups, pricing, bills and payments.
   - The CDP keeps no order until it is completed (§3.4).
   - POS still owns its own orders.
4. **The CDP owns the customer:** Members, consent, points, the Vouchers in their Wallet, and what is held on an order.
5. **Every write is safe to retry.** Every `POST` carries an `Idempotency-Key`.
6. **A signed-in Member spends and earns with no further code** (ADR-031). The backend vouches for the `member_id`, the `sub` of the Member Token it checked.

## 2. Transport and conventions

As in the [POS contract's §2](./genie-pos-cdp.md#2-transport-and-conventions), with these differences:

| Topic | Rule |
|---|---|
| Base URL | `https://{cdp-host}/api/v1/consumer` |
| Auth | OAuth 2.0 client credentials from Keycloak, for the audience `cdp-api`: as `genie-mini-program` for the Mini Program Backend, and as `genie-mobile-app` for the Mobile App Backend. The consumer API takes no other client's token, and the POS API takes neither. |
| What each client calls | Both: Sign-in (§3.1), and the loyalty programme and points-to-cash (§3.2). Only `genie-mini-program`: `POST /events` (§3.4). Only `genie-mobile-app`: Vouchers (§3.5). Another client is refused with `403` and the code saying which. |
| Rate limit | Per Tenant, across all its customers (`CDP_CONSUMER_API_REQUESTS_PER_MINUTE`, 1,200 by default), counted apart from the POS API's. |
| Phone | As the customer typed it, or E.164. The CDP normalises it (ADR-013). |
| Order ID | The backend's own ID for an order: a UUID, the same on its points-to-cash and Voucher requests and on the order's `OrderCompleted`. |
| `Genie-Device-Id` | Required on every request that sends or checks a code (§3.1): the mini program's or the app's ID for the customer's phone, the same on every request from it, 1–100 visible ASCII characters. The CDP limits codes per device with it. Missing or malformed is `400 invalid_request`. |

## 3. The flow

```
POST   /members/otp     { phone }                                            send the phone a code
POST   /members/verify  { challenge_id, code, outlet_id, consent, first_name?, email? }
                                                     sign in (and up): a Member Token and the Member

                 … the Mini Program Backend takes the order and works out its bill …

GET    /loyalty/programme                            the terms: the most points the order takes
POST   /points/reservations  { member_id, order_id, outlet_id, amount_due, points, hold_until? }
                                                     hold the points: the discount
DELETE /points/reservations/{reservation_id}         release them again

                 … the Mini Program Backend takes the discount off its bill, and the payment …

POST   /events  { events: [OrderCompleted { member, reservations, … }] }    the order is completed:
                                                                             the Member earns, the points are spent
```

The Mobile App Backend's flow is the same up to the order, plus its Vouchers. POS reports its orders (§3.5):

```
GET    /members/{member_id}/vouchers?outlet_id&order_type&amount_due        the Wallet: what applies, and why not
POST   /members/{member_id}/voucher-codes  { code }  a promo code typed in the app: a copy of its Voucher in the Wallet
POST   /vouchers/reservations  { member_id, member_voucher_id, order_id, outlet_id, order_type, amount_due, hold_until? }
                                                     hold the Voucher: the discount
DELETE /vouchers/reservations/{reservation_id}       release it again

                 … the order reaches POS, which reports it completed with the reservation: the Voucher is used …
```

### 3.1 Members: Sign-in

The backend asks the customer for their phone, and signs them in with a code sent to it. The Mini Program Backend and the Mobile App Backend sign in the same way. A phone that is no Member's yet is signed up by the same code: there is no separate sign-up.

1. **`POST /members/otp`** with `{ phone }` sends a 6-digit code to the phone, whether or not it is a Member's.
   - `201` answers `challenge_id`, `sent_to` (the phone, masked: `••• 7834`) and `expires_at`.
   - It says nothing about whether the phone is a Member's.
2. **`POST /members/verify`** with `{ challenge_id, code, outlet_id, consent, first_name?, email? }` checks the code.
   - **The phone is a Member's:** `200`. Their profile and consent stay as they are; `first_name`, `email` and `consent` are ignored, so the default ticks never undo an Opt-out.
   - **It is no Member's yet:** `201`, and it is signed up with `first_name`, `email` and `consent` on every channel, as the customer left it ticked. The Mini Program has no boxes to untick: entering the number accepts the Business's Terms of Service, which covers the marketing, and it sends every channel as `true` (ADR-023, changed 2026-12-03). Email may be ticked with no `email` given (since v0.10, R4). The Member's join source and the consent's source are the caller's channel, at the `outlet_id`: `mini_program` for the Mini Program Backend, `app` for the Mobile App Backend (since v0.8).
   - **`consent.push`** (since v0.17) is the Mobile App Backend's only: whether the customer allows push notifications, which the phone itself asks. Left out, it is not given. The Mini Program Backend sending it is a `400 invalid_request`.
   - Either way the answer is `{ token, token_type: "Bearer", expires_at, member }`. The `member` is the Member's `member_id` and `first_name`, and their loyalty standing: `tier` (its `code`, `name`, `multiplier_bp` and `perk`, since v0.21), `points_balance`, `points_held`, `points_available` (what they can spend now), `points_expiring`, `points_name` (what the Tenant calls points, for one and for many) and `next_tier`. It is the same Member as the POS contract's §3.1 gives POS: never their phone, email, birthday or other profile fields.
   - **`referral_code`** (since v0.21, CDP D5) is the Mobile App Backend's only: the code of the friend who invited the customer, as they typed it or as the invite link carried it (spaces, dashes and case are ignored). A new Member joins as that friend's referral, and the `201` answers `referral`: `status` `pending` (waiting for their first order of at least `min_order` sen by `expires_on`, `null` for no limit) or `blocked` (a check against referring oneself stopped it: `blocked_reason` `same_phone` or `same_device`, and neither side is rewarded). A phone that is a Member's already signs in as before: the code is ignored and `referral` is `null`. The code is checked before the Sign-in code: `422 referral_code_unknown` when no Member has it, `422 referral_code_closed` when it can't be used now (referrals are off, or its Member's tier may not refer). Neither takes a try of the Sign-in code, so the backend can ask the customer to fix the referral code, or send the same Sign-in code again without it. The phone is the one in `Genie-Device-Id`: one phone brings in one referral. The Mini Program Backend sending it is a `400 invalid_request`.
   - The CDP records that the Member's phone was verified.

**The Member Token** is a JWT the CDP signs with ES256, valid for 12 hours when issued to `genie-mini-program` and 30 days when issued to `genie-mobile-app` (since v0.22; `expires_at` says when):

| Claim | Value |
|---|---|
| `iss` | The CDP's URL |
| `aud` | The service client that asked: `genie-mini-program` or `genie-mobile-app`. A token is for the backend it was issued to. |
| `sub` | The `member_id` |
| `tenant_id` | The Member's Tenant |
| `iat`, `exp` | When it was issued, and when it expires |

- It never holds the phone.
- Its header's `kid` names the key it was signed with. The CDP publishes its public keys, with no auth, at **`GET https://{cdp-host}/.well-known/jwks.json`** (cacheable for an hour). Check the signature, `aud`, `exp` and `tenant_id` with them, without calling the CDP. While a key is rotated, the old one is published too.
- **The session is the backend's.** Keep the token in an HttpOnly cookie, check it on each request, and put its `sub` as the `member_id` on what you send the CDP. The phone's browser never needs to read it.
- It cannot be refreshed or ended early: sign in again once it expires. The CDP refuses a deleted Member's `member_id` anyway.

**The Member's standing, read again** (since v0.22): `GET /members/{member_id}/standing` answers the same `member` as Sign-in, for either backend, with `404 member_not_found` for a `member_id` that is not the Tenant's live Member.
- Read it to show the Member's points, and again after an order: the CDP processes an `OrderCompleted` in the background, usually within seconds, so the points an order earned are in the answer soon after its `202`, not at once.
- It is not the account (§3.6): it never has the phone, the profile or consent.

**The `member_id` goes on the order:**
- on the points-to-cash requests (§3.2);
- as `member: { member_id }` on the order's `OrderCompleted` (§3.4), which earns them points.

No code is needed to earn, as at the POS. An order with no Member is a Walk-in's.

**Codes** are for Sign-in only:
- A code is 6 digits, lasts 5 minutes, is used once, and allows 5 tries.
- A new code for the phone ends the one before.
- A wrong code is `422 otp_invalid` with `attempts_left`.
- A code that expired, was used, ran out of tries or was replaced by a newer one is `409 otp_expired`.
- **Send each try with a new `Idempotency-Key`,** as a refusal is replayed for its key.

**Limits** (`429 rate_limited`, with `Retry-After`):
- codes sent per phone: 3 in 10 minutes, and 10 a day;
- codes sent per device: 10 an hour;
- codes checked per device: 20 an hour.

**Reading codes without a real phone,** for integration:
- Locally, the CDP writes each code to `storage/logs/otp.log`, and shows it on the Fake phone (`/dev/fake-phone`). Elsewhere it sends them through the SMS gateways.
- An environment may list **Test Phones**, each with a fixed code (`OTP_TEST_PHONES=+60100000001=123456`). A Test Phone is sent nothing and is not rate limited. The CDP refuses to start in production with any.

### 3.2 Points-to-cash

When the Tenant turned it on in its loyalty programme, a Member can spend points as a cash discount on a mini program or app order, at the programme's rate (Hungry House: 100 points = RM1.00, in whole units of 100, at least 1 unit). The bill is the backend's: **the CDP takes the `amount_due` as it is given**, and checks only that the Member can spend the points.

**The terms** (since v0.23): `GET /loyalty/programme` answers `points_to_cash`, the programme's rate and limits on the caller's own orders, beside what POS's read answers ([POS contract §3.8](./genie-pos-cdp.md#38-the-loyalty-programme): `status`, `version`, `earn`, `tiers`, `tier_counting`, `points_name`, `expiry`).

```json
"points_to_cash": { "points_per_unit": 100, "unit_value": 100, "min_units": 1, "max_share": 100 }
```

- Each `points_per_unit` points take `unit_value` sen off, in whole units, at least `min_units` of them, and at most `max_share` percent of the `amount_due`.
- It is `null` when the programme is `inactive`, points-to-cash is off, or the Tenant does not let points be spent on this backend's orders: a hold would be refused (`409 loyalty_not_enabled`, `points_to_cash_off`, `points_to_cash_not_here`). Offer no points then.
- Offer the Member the most whole units that fit: `points_available` (their standing, §3.1), `amount_due`, and `max_share` of it. The CDP still checks the hold.
- Keep it with its `ETag`, and read it again with `If-None-Match` (`304` while unchanged): it changes only when the Tenant's programme does.

**Spending** takes no code: the Member signed in with one (§3.1, ADR-031).

1. **`POST /points/reservations`** with `{ member_id, order_id, outlet_id, amount_due, points, hold_until? }` holds the points on the order.
   - `member_id` is the `sub` of the customer's Member Token.
   - `amount_due` is the bill before tax and before any points, in sen. When a Voucher is held on the order too, it is the bill after the Voucher's discount (§3.5).
   - The CDP checks the spend: the programme, whether it lets points be spent on this backend's orders (since v0.21: the mini program's, the app's or both; never at the POS), whole units, the minimum, a discount no more than `amount_due` nor than the share of it the programme lets points pay (since v0.21; 100% until the Tenant changes it), and the points available. It counts points already held on the order towards the new amount.
   - A discount over the share is refused with `422 discount_exceeds_share`, which says `max_share` (percent), `max_discount` (sen) and `max_points`, the most points, in whole units, that fit: offer the Member that many.
   - `201` answers the reservation: `reservation_id`, `member_id`, `order_id`, `points`, `discount` (sen), `currency`, `status` (`held`) and `held_until`.
   - Points held on the order already are released: the new amount replaces them. When the new amount cannot be held, they stay held.
2. **The backend takes the `discount` off its bill before tax,** and lists the `reservation_id` on the order's `OrderCompleted` (§3.4), which spends the points.
3. **`DELETE /points/reservations/{reservation_id}`** releases the points, if the customer changes their mind or the order is abandoned. Take the discount off the bill again.
   - It is safe to repeat.
   - Points already spent cannot be released (`409 reservation_spent`).

**The hold** lasts 2 hours, or until `hold_until`, which may be at most 72 hours ahead (for a Pickup paid at the counter, say).
- When it lapses, the points are free again.
- An `OrderCompleted` that lists the reservation later still spends them, marked late, since the customer paid the discounted bill. The Member's balance may then go below what they could spend.

**Paying through a gateway** (the user, 2026-10-28): the CDP is told only of paid orders.
- While the gateway settles the payment, the points stay held: pending, not spent. The order earns nothing yet either.
- Send `OrderCompleted` only once the gateway confirms the payment. The gateway's notification goes to the Mini Program Backend, never to the CDP; the backend then calls `POST /events` itself (§3.4). It then spends the points, and the order earns.
- If the payment fails or is abandoned, release the hold (`DELETE`): the points go back to the Member, and nothing is earned. Send no event.
- Hold the points for as long as the gateway may take to settle (`hold_until`, at most 72 hours), so that they cannot be spent elsewhere meanwhile.

**Once the order is completed** (its `OrderCompleted` was processed), no points can be held on it (`409 order_completed`).

### 3.3 What the CDP does not do

The menu, Dine-in Sessions, Takeaway, Pickups, pricing (service charge, SST, rounding), bills and payments are the Mini Program Backend's. The CDP never sees an order before it is completed.

### 3.4 Orders completed, refunded or voided: `POST /events`

**The Mini Program Backend calls this itself,** when one of its orders is completed and paid, refunded or voided. It is an API the backend calls, not a webhook: no payment gateway, delivery platform or other third party calls it, and the CDP calls nothing back.

The Mini Program Backend reports each of its orders once completed and paid (§3.2), then any void or refund, as **POS Events**. Only it may: the Mobile App Backend is refused with `403 events_mini_program_only`, as POS reports the app's orders (§3.5). They use the same envelope, event types and JSON Schemas as POS's (POS contract §4), and go through the same intake: stored once per `event_id`, processed in the background, and retried. The answer is the same `202` with one result per event (POS contract §4.1).

What differs from POS's events:

| Field | Rule |
|---|---|
| `producer` | `genie-mini-program`. Anything else is rejected with `producer_mismatch`. |
| `data.pos_order_id` | The mini program's order ID, a UUID. |
| `data.channel` (`OrderCompleted`) | `mini_program`. |
| `data.member` (`OrderCompleted`) | `null` for a Walk-in, or `{ "member_id": … }`, from the Member Token. No offline capture by phone: sign the customer in first (§3.1). |
| `data.reservations` (`OrderCompleted`) | The `reservation_id`s of the points held on it (§3.2), which it spends. |
| `data.totals.collected` | What the customer paid, after the points' discount: what they earn on. |
| `data.payments` (`OrderCompleted`, optional) | How the customer paid, as for POS (POS contract §4.2): `method` (`cash`, `ewallet`, `card`, `cash_voucher`, `duitnow`, `loyalty` or `other`), `provider` (`TNG eWallet`, `VISA`, `Maybank`) and `amount`; a `cash_voucher`'s `reservation_id`, which `reservations` lists too (since v0.20). Recorded as sent. Points-to-cash stays a discount held as a reservation (§3.2): a `loyalty` payment spends no points. |

Breaking any of these rejects the event with `schema_invalid`, saying which field.

**Each producer reports only its own orders.**
- POS's API rejects `producer: genie-mini-program`, and an `OrderCompleted` with the channel `mini_program`.
- An event about an order the other producer reported fails with `order_not_for_producer`, and is not retried.

**What it does:** as for a POS order (POS contract §4.2 and §4.3).
- The order becomes a POS Order with `channel: mini_program`, on which its Member earns.
- It confirms the reservations it lists, which spends their points.
- A void, or a newer version, changes the points as at the POS.
- A refund takes back what the refunded amount earned.
- **What the order spent comes back** (since v0.16): the points held on it, in the share of `collected` refunded, rounded down, or all of them on a void, as a `given_back` entry. They keep the expiry dates they had; any already past their date expire at once.

### 3.5 Vouchers (mobile app only)

A Campaign or an Automation issues a Voucher, which puts a copy in each of its Members' **Wallets**; a Member also buys one with points in the reward shop (§3.7), or, since v0.27, collects one with a **promo code** typed in the app (item 5, [ADR-050](../../../adr/050-promo-code-vouchers.md)). Since v0.25 a Voucher may go **Direct to Wallet** ([ADR-049](../../../adr/049-direct-to-wallet-vouchers.md)): every Member it is for has it while the Tenant runs it, with nothing to claim, and the CDP makes their copy when a hold needs one. Only mobile app users use them: the mini program and the POS cannot ([slice 7](../archive/midfi-build/slices/07-vouchers.md) D1). A copy is used once, and an order takes one discount at most, unless both are `stackable` (since v0.21). Discounts are on the whole bill or its `menu_item_ids`: an amount off (RM5), or a percentage off with an optional cap (10%, up to RM20). Cash vouchers pay after tax. **Bonus points** (since v0.21, HITL 27) take nothing off: the completed order earns `points_multiplier` (percent) times its points at the base rate, on the order or its `menu_item_ids` lines' share, whatever the Member's tier, and a refund or void takes them back with the rest.

**Vouchers worked out on the order's lines** (since v0.28, [ADR-041 §1](../../../adr/041-discount-and-cash-vouchers.md)) take items off, not an amount: their `kind` says which, their deal is in `deal_item_ids`, `get_item_id`, `buy_qty`, `get_qty`, `get_percent` and `deal_price` (`null` on the other kinds), and `min_spend` is 0 except on a Free item.

| `kind` | The deal | What comes off |
|---|---|---|
| `buy_1_free_1` | Two units of `deal_item_ids`' one item | Its cheapest unit on the order |
| `buy_x_get_y` | `buy_qty` units of `deal_item_ids`' one item, and `get_qty` of `get_item_id` (the same item or another) | The `get_qty` cheapest units of `get_item_id`, whole, or `get_percent` of each, rounded down to the sen; the units bought are counted among the rest |
| `free_item` | `deal_item_ids`' one item, on a bill of `min_spend` or more, not counting that unit | Its cheapest unit on the order |
| `member_price` | `deal_item_ids`' one item at `deal_price` | Its dearest unit, less `deal_price` |
| `bundle` | One unit of each of `deal_item_ids` (2 to 20 items) for `deal_price` | The cheapest unit of each, less `deal_price` in all, spread over their lines by value |

- **The items must be on the order**: the CDP does not add a line, so a Free item, or the item got with Buy X Get Y, not in the cart is refused (`no_eligible_items` with none of the deal's items, `not_enough_items` with too few units). A deal that would take nothing off (a Member price not below the unit's, a Bundle not below its items') is refused with `nothing_off`.
- **Once per use**: one free unit, one Member price, one set, however many the order has. Holding the same Voucher again on the order replaces its hold (item 2). Since v0.29 a `stackable` one may be used again on the order, each use its own copy and the next whole set of units (item 2, `another_use`); one that is not is used once per order.
- **A unit is worth** its `unit_price`, or less once a promotion or a Voucher held before took some of its line: the line's `net` left, shared over its `qty`, rounded down to the sen. Equal units are taken in the order of the lines.
- **The prices are the order's**: the CDP knows no menu prices, so a Member price or a Bundle is worked out on what the app sends.

1. **`GET /members/{member_id}/vouchers`** lists the Member's Wallet: the Vouchers of which they hold a copy not yet used, that the Tenant has not ended and whose last day has not passed, soonest to expire first.
   - Each has its `voucher_id`, `copies` (the Member's unused copies of it, held ones included), `name`, `description` and terms: `discount_type` (`amount` or `percent`), `amount`, `percent`, `max_discount`, `min_spend`, `valid_from` and `valid_until` (days in Malaysian time, inclusive), and `outlet_ids`, `order_types`, `days` (ISO, 1 is Monday), each `null` for any, and `times` (since v0.26, in place of `starts_at` and `ends_at`): up to three times in the day on each of `days`, `{starts_at, ends_at}` in `HH:MM`, Malaysian time, by start, from `starts_at` until `ends_at` (not included; `24:00` is midnight), `null` for all day. `not_on_public_holidays` (since v0.26): it does not apply on a public holiday most of Malaysia's states keep.
   - Describe the order with `outlet_id`, `order_type` (`dine_in`, `pickup` or `delivery`) and `amount_due`, as far as they are known yet. Each copy then says whether it is `applicable` now, and if not the `not_applicable_reason` to show the customer: `not_yet_valid`, `outside_hours` (not on this day of the week, or at this time of day), `outlet_not_eligible`, `order_type_not_eligible` or `min_spend_not_met`; since v0.26 `public_holiday`, a Voucher `not_on_public_holidays` on one, said before `outside_hours`; since v0.20 `no_eligible_items` and `not_with_promotions`; since v0.21 `use_limit_reached`, `outlet_cap_reached` and, for bonus points, `no_points_earned`; since v0.24 `member_not_eligible`, the Voucher is for some tiers' or Segments' Members and the Member is not among them now, which nothing about the order changes. Since v0.28, for a line-level Voucher, `not_enough_items` (too few units of its items, or not all of a Bundle's) and `nothing_off` (its deal takes nothing off the order's prices); `no_eligible_items` is also none of its items on the order, or nothing left of them after the Vouchers held before. With `amount_due`, an applicable copy gives its `discount` (0 for bonus points). Send the order's `lines` (item 2) to check its menu items; a line-level Voucher (since v0.28) gives its `discount`, and is checked on its items, only when every line has its `qty` and `unit_price`, else its `discount` is `null` and the hold checks it.
   - Since v0.21 each also has `uses_per_member`, `uses_period`, `stackable` and `points_multiplier` (HITL 27, 31). Since v0.28, `deal_item_ids`, `get_item_id`, `buy_qty`, `get_qty`, `get_percent` and `deal_price`, a line-level Voucher's deal (above), `null` on the other kinds.
   - `holds` lists the orders it is held on now, a copy each, oldest first: `reservation_id`, `order_id`, `discount` and `held_until`.
   - **A Member may hold several copies of one Voucher** (since v0.13): bought more than once, or issued again. They share the Voucher's terms, so it is listed once, with its `copies` (since v0.14).
   - **A Direct to Wallet Voucher** (since v0.25) has `direct: true` and is listed for every Member it is for, as they are now, from its first day while the Tenant runs it, though they hold no copy (`copies` may be 0): offer it at checkout with nothing to claim. Its `valid_until` may be `null`: it runs until the Tenant pauses or ends it, and comes after the Vouchers with a last day. A paused one is not listed. Once its total cap is used up, it is listed only for the Members who hold a copy. A Member it is no longer for is listed only if they hold a copy, as `member_not_eligible`. It is not listed once the Member has used it as many times in total as its `uses_per_member` allows (`uses_period` `total`); with a limit per day, week or month it says `use_limit_reached` until the next.
2. **`POST /vouchers/reservations`** with `{ member_id, voucher_id, order_id, outlet_id, order_type, amount_due, hold_until?, another_use? }` holds the Voucher on the order.
   - **The CDP picks which copy** (since v0.14, ADR-034): a Campaign's or an Automation's first, the newest first, then the rest (bought in the reward shop), the oldest first. Campaign results credit the order to whatever issued that copy. The copies are alike, so the choice costs the customer nothing.
   - `amount_due` is the bill before tax in sen, after any points spent on it (§3.2). The CDP checks the minimum spend against it, and the discount never exceeds it.
   - `lines` (since v0.20) lists the order's lines: `{ line_id, item_id, qty?, unit_price?, net }`, `net` being what the line costs before tax after its promotions (sen). Since v0.28 each has a `line_id`, unique on the order (**required**, `400 invalid_request` without), and may have `qty` (1 to 1,000) and `unit_price` (sen). A discount on menu items needs the `lines`, and a line-level Voucher every line's `qty` and `unit_price` (`422 lines_required`). `promotion_discount` is what the order's promotions took off.
   - The CDP checks the Voucher's terms against the order and the time now. A refusal is `422 voucher_not_applicable`, with the `reason`. Since v0.24 it checks first that the Voucher is for the Member now, by their tier or Segments (`reason` `member_not_eligible`).
   - Then its limits on use (since v0.21, HITL 31): the Member's uses in the period, counted from their completed orders, and the outlet's today. A refusal is `409 voucher_use_limit_reached` or `409 voucher_outlet_cap_reached`. A hold that would pass the Member's limit with their holds of it on other orders lets the oldest of those go first.
   - `201` answers the reservation: `reservation_id`, `member_id`, `voucher_id`, `member_voucher_id` (the copy picked), `order_id`, `discount` (sen), `currency`, `status` (`held`) and `held_until`, and since v0.28 `lines`: what comes off each line, `{ line_id, discount }` in the order of the lines, only those something comes off, adding up to `discount`. It is answered for a discount on menu items and a line-level Voucher; `null` for a discount off the whole bill, a cash voucher and bonus points. A discount on menu items is spread over its items' lines by their `net`: each line its share rounded down, the sen left over to the lines with the largest remainders, ties to the earlier line; a Bundle's discount the same way, by the value of the unit each line gives.
   - A Voucher already held on the order is released: the new one replaces it, and holding the same Voucher again picks again (the way to re-price the order). Since v0.21, a held one stays when both it and the new one are `stackable`, and the new `discount` comes off what it leaves; cash vouchers always add up. Since v0.28 that is so line by line too: the new one is worked out on what the held ones left of each line, and is refused when they left its items nothing (`no_eligible_items`, or `nothing_off`). So is a stackable bonus points Voucher on `menu_item_ids`: held after a discount that left its items nothing, it is refused `no_eligible_items`, as it would earn nothing.
   - **Another use of the same Voucher** (since v0.29): `another_use: true` keeps the Voucher's holds on the order and holds it once more, for a `stackable` line-level Voucher only (else `422 voucher_not_repeatable`). Each use is its own reservation on its own copy, so the CDP needs a free copy (or a copy held on another order, which that order lets go), else `409 voucher_all_held_on_order`; a Direct to Wallet one makes the Member a new copy while under its total cap, else `409 voucher_sold_out`. The new use takes the next whole set: it is worked out on the units the earlier uses did not take, each at what it is worth (four Milos at RM12 on Buy 1 Free 1 give RM12 and RM12, a third use `not_enough_items`; over several uses the free units are the cheapest, and the units bought with them the dearest left), and on what other stacked Vouchers left. A Free item's each use needs `min_spend` again (two uses need twice it, not counting the free units). Each counts toward `uses_per_member` (the Member's holds of it on other orders let go first, then `409 voucher_use_limit_reached`) and the outlet's daily cap (`409 voucher_outlet_cap_reached`). Releasing one use keeps the others; completing the order uses every use listed; a void or full refund gives each copy back. Without `another_use` (or with `false`), holding the Voucher on the order again lets all its holds there go and holds it once.
   - A free copy is taken first. When every copy is held on another order, the first by the rule is let go there, so an abandoned order never blocks the next.
   - **A Direct to Wallet Voucher** (since v0.25) needs no copy: once the checks pass, the CDP holds the Member's free copy; else, while the Voucher has copies left under its total cap, makes them one (`member_voucher_id` in the `201`); else takes the copy held on another order, which that order lets go, as for any Voucher (item 2). A hold that finds none of these is `409 voucher_sold_out`. It is held once per order: holding it again on the order holds the same copy (a cash voucher's second hold on the order is `409 voucher_all_held_on_order`); since v0.29, `another_use` on a `stackable` line-level one makes another copy. A paused one is out of Wallets: a hold is `409 voucher_paused` until the Tenant resumes it, as it is for a copy the Member holds; a hold made before the pause still completes.
3. **Take a discount voucher's `discount` off the bill before tax; record a cash voucher's as a payment after tax** (since v0.20). With `lines` (since v0.28), take each line's `discount` off that line, and report it in the line's `voucher_discount` (POS contract §4.2). The order then reaches POS, which reports it completed with the `reservation_id`s, and a `payments` line (`cash_voucher`, with its `reservation_id`) for each cash voucher (POS contract §4.2, v0.9), and that uses the Vouchers.
   - *Assumed for now:* the Mini Program Backend queues the app's orders to the POS backend. POS reports each with the channel `app`, and with the app's `order_id` as its `pos_order_id`.
4. **`DELETE /vouchers/reservations/{reservation_id}`** releases the copy, if the customer changes their mind or the order is abandoned. Put the discount back on the bill.
   - It is safe to repeat.
   - A Voucher already used cannot be released (`409 reservation_spent`).
5. **`POST /members/{member_id}/voucher-codes`** with `{ code }` (since v0.27): the app's Vouchers screen has a box to enter a promo code, which the Tenant shares on posters, social posts, SMS, partners' flyers or influencers'. The CDP puts a copy of the code's Voucher in the Member's Wallet, and the copy is then held and used as any other (items 1 to 4). The Member Token proves the phone, so any signed-in Member can enter one.
   - Send the code as the Member typed it, up to 40 characters: case, spaces and dashes are ignored (`tea time-50` is `TEATIME50`). A code is one every Member shares (`TEATIME50`) or a single-use code (`HHK7M2QP`), which only one Member collects.
   - `201` answers `member_voucher_id` (the copy), `collected_at` and `voucher`, the Voucher as the Wallet lists it (item 1) for no order in particular: show it, or refresh the Wallet, where it is now listed.
   - **Each Member collects a Voucher once**, by any of its codes, used or not; its caps then apply.
   - **Five unknown codes in a row lock code entry** for the Member for 15 minutes, from the fifth. Only `promo_code_unknown` counts. A run of them lasts an hour from its first: an unknown code an hour later starts a new run of five, and a collect clears the run. Codes sent at once count as they arrive, so a sixth sent while five are still being checked is `promo_code_locked` too.
   - **Send each code the Member enters with a new `Idempotency-Key`.** A refusal (`promo_code_locked`, `promo_code_paused` and the rest) is replayed for 72 hours to the same key, so a retry with it gets the first answer again, and counts once, even after the lock has ended or the Voucher is resumed. Reuse a key only to retry the same attempt after a lost answer.
   - The refusals, and what to show the Member:

     | HTTP | `code` | When | Show |
     |---|---|---|---|
     | 404 | `promo_code_unknown` | No Voucher has this code; `attempts_left` says how many more lock code entry | The code is not right; check it and try again |
     | 429 | `promo_code_locked` | Five unknown codes in a row; `Retry-After` gives the seconds left | Too many wrong codes: try again in that many minutes |
     | 409 | `promo_code_expired` | Its Voucher ended, or its last day passed | The code has ended |
     | 409 | `promo_code_paused` | The Tenant paused its Voucher: the code works again once resumed | The code is not available right now |
     | 409 | `promo_code_not_started` | Its Voucher starts on `starts_on` (a Malaysian date) | The code works from that day |
     | 409 | `promo_code_used` | A single-use code another Member collected | The code has been used |
     | 409 | `promo_code_already_collected` | The Member collected this Voucher already, by this code or another of its codes | It is in their Wallet already |
     | 409 | `promo_code_not_eligible` | `reason`: `new_members_only` (the code is for Members who joined after it went live), `existing_members_only` (who joined before), or `member_not_eligible` (its Voucher is for some tiers' or Segments' Members, and the Member is not among them) | The code is for new Members, for existing Members, or not for this Member |
     | 409 | `promo_code_limit_reached` | `limit` `total`: the Voucher has no copies left under its total cap; `per_member`: the Member holds as many copies as one Member can | The code has run out |

**The hold** lasts 2 hours, or until `hold_until`, at most 72 hours ahead, as for points (§3.2).
- When it lapses, the copy is free again.
- **Paying through a gateway:** as for points (§3.2). The Voucher stays held while the payment settles, the order is reported completed only once it is paid, and a failed payment releases the hold.
- A completion that lists the reservation later still uses it, since the customer paid the discounted bill. So does one after the Tenant ended the Voucher: a bill the customer has seen does not change.
- Once the order is completed, no Voucher can be held on it (`409 order_completed`).
- **A void or full refund gives the copy back** (since v0.16): once POS reports the order voided, or refunded up to what it collected, the copy is unused in the Wallet again, and can be held on another order. A partial refund keeps it used. If POS then reports a newer completion of the order, it uses the copy again, unless another order has used it since.

### 3.6 The Member's account

The Mobile App Backend shows a signed-in Member their own account, and lets them change it ([slice 13c](../archive/midfi-build/slices/13c-member-account-and-reward-shop.md); K2, K3). Since v0.10 the Mini Program Backend gets `403 account_app_only` here (R1). Name the Member by the `sub` of their Member Token, as for points-to-cash.

1. **`GET /members/{member_id}`** answers the account:
   - `member_id`, `phone` (E.164: the Member's own, proven at Sign-in), `first_name`, `last_name`, `email`, `birthday`, `gender` and `joined_at`.
   - `consent`: `{ sms, email, whatsapp, push }` (`push` since v0.17), each `true` when the Member consents to marketing on it now.
   - `standing`: the same Member object Sign-in answers (§3.1): tier, points balance, held, available, expiring and the next tier.
2. **`PATCH /members/{member_id}`** with some of `{ first_name, last_name, email, birthday, gender }` changes those, and leaves the rest; `null` clears one. It answers the account.
   - **The phone is not the Member's to change:** staff change it. `phone` (and anything else) is ignored.
   - The edit goes on the Member's audit trail, which staff see, as done in the app. An edit that changes nothing is not recorded.
   - **An edit that completes the profile may earn points** (since v0.15): when `first_name`, `last_name`, `email`, `birthday` and `gender` are all filled in, and a profile offer that reached the Member is open, they earn its points, as a `profile` entry. A Member earns profile points once, ever: clearing a field and filling it in again earns nothing. Staff's edits never earn them.
3. **`PUT /members/{member_id}/consent`** with some of `{ sms, email, whatsapp, push }`, each `true` or `false`, records the Member's consent on those channels, with `app` as its source. It answers the account.
   - A channel whose consent does not change records nothing, so sending the same choice again is harmless.
   - Email can be `true` before the profile has an email (since v0.10, R4): the consent covers the details the Member gives. Nothing is emailed without an address.
   - A withdrawal stops marketing on the channel at once: every send checks consent when it goes out.
4. **`GET /members/{member_id}/points`** lists the Points Ledger, newest first, 20 to a page: each entry's `entry_id`, `kind` (`earn`, `redeem`, `order_change`, `expire`, `adjust`, since v0.15 `profile`, since v0.16 `given_back`, and since v0.21 `opening` and `referral`: a referral's reward, to the referrer or the friend, negative when a void or refund takes it back, §3.10), signed `points`, `balance_after`, the `order_id` it came from or was spent on, the `member_voucher_id` a Reward's exchange bought (since v0.9, §3.7), `offer_name` (since v0.15: on `profile`, the Campaign or Automation whose offer gave them), and `recorded_at`. Staff's notes on adjustments are not shown.
5. **`GET /members/{member_id}/offers`** (since v0.15) lists the Member's open points offers, the one that went out last first. Only offers the Member's Campaigns and Automations reached are listed, while they are open.
   - Each has `offer_id`, `kind`, `name` (the Campaign's or Automation's), `points`, `starts_on` and `ends_on` (Malaysian dates), and `used`.
   - **`profile`**, the only kind for now: `points` for completing the profile (item 2). It is listed while the profile is incomplete, and once its points were earned, with `used` true. The app needs no call to use it.
6. **Delivery addresses** (since v0.21, CDP HITL 11): the addresses the Member keeps in the app, in Malaysia. Staff see them on the Member's profile, and cannot change them.
   - **`GET /members/{member_id}/addresses`** lists them in `data`, their primary first, then the newest. Each has `id`, `label` (`home`, `work` or `other`), `line1`, `line2` (or `null`), `postcode` (five digits), `city`, `state` (`johor`, `kedah`, `kelantan`, `melaka`, `negeri_sembilan`, `pahang`, `penang`, `perak`, `perlis`, `sabah`, `sarawak`, `selangor`, `terengganu`, `kuala_lumpur`, `labuan` or `putrajaya`) and `primary`.
   - **`POST /members/{member_id}/addresses`** with `{ label, line1, line2, postcode, city, state, primary }` adds one (`201`, the address); every field but `line2` and `primary` is required. Their first address is their primary; `primary: true` makes a later one their primary instead. A Member keeps up to 10: the 11th is `409 too_many_addresses`.
   - **`PUT /members/{member_id}/addresses/{address_id}`** with the same body replaces the address's fields, and answers it. `primary: true` makes it their primary; a primary stays one until another is made so.
   - **`DELETE /members/{member_id}/addresses/{address_id}`** removes it (`204`). When it was their primary, their newest other address becomes their primary.
   - `{address_id}` is the address's `id`. One that is not one of the Member's is `404 address_not_found`.
   - Each change goes on the Member's audit trail as done in the app, without the address. A `PUT` that changes nothing is not recorded. When the Member is anonymised, their addresses go with the rest of their personal data.

**Pages:** the points history answers `{ data, links, meta }`. Pass `meta.next_cursor` as `?cursor=` for the next page; it is `null` on the last.

`PATCH`, `PUT` and `DELETE` give the same result when repeated, so they take no `Idempotency-Key`. Adding an address takes one, as every `POST` does.

### 3.7 The reward shop (mobile app only)

The Tenant's staff offer some of their Vouchers for points: each is a **Reward**, with its price in points ([slice 13d](../archive/midfi-build/slices/13c-member-account-and-reward-shop.md), [ADR-032](../../../adr/032-a-reward-is-a-voucher-sold-for-points.md); K4). Exchanging one spends the points at once and puts a copy of the Voucher in the Member's Wallet (§3.5), which the app then uses like any other. Only the Mobile App Backend may call the shop (`403 rewards_app_only`), as only the app uses Vouchers.

1. **`GET /rewards?member_id=`** lists the Rewards on sale now to the Member's Tier, cheapest first: offered by staff, to every Member or to their Tier, of a Voucher not ended and not past its last day. Empty while the Tenant's loyalty programme is off, or it does not let Members claim vouchers with points (since v0.21).
   - Each has its `reward_id`, `voucher_id`, `name`, `description`, `points` (its price), and its Voucher's terms, as the Wallet gives them (§3.5).
   - For the Member: `affordable`, whether they can spend that many points now (their balance less what points-to-cash holds), and `unused_copies`, how many unused copies of its Voucher they hold, however they got them.
   - **Several Rewards may sell one Voucher** (since v0.13), for example at a lower price for a higher Tier. A Member open to both sees both.
   - `sold_out` when its Voucher has no copies left (since v0.20), and `member_not_eligible` (since v0.24) when its Voucher is for some tiers' or Segments' Members and the Member is not among them now. Show either Reward as not available: it can't be exchanged.
2. **`POST /rewards/{reward_id}/exchanges`** with `{ member_id }` exchanges the Member's points for the Reward. `201` answers the exchange: `exchange_id` (its entry in the points history), `reward_id`, `points` spent, the `member_voucher_id` of the copy now in the Wallet, `exchanged_at`, and `member`, the Member's standing after it (§3.1).
   - **Each exchange adds a copy, whatever the Wallet holds** (since v0.13): three exchanges are three copies, each held on an order of its own (§3.5).
   - **Only a Reward open to the Member's Tier now** can be exchanged (`409 reward_not_for_tier`): their Tier may have changed since the shop was listed. Since v0.24, only one whose Voucher is for the Member now (`409 reward_not_for_member`).
   - **The points are spent, not held:** they are not given back if the copy expires unused. Staff can adjust points by hand.
   - The copy has the Voucher's terms: its valid days, minimum spend, outlets, order types and hours.
   - Refusals: `409 loyalty_not_enabled`, `409 points_to_voucher_off` (since v0.21: the Tenant does not let Members claim vouchers with points now), `409 reward_unavailable` (taken off sale, or its Voucher ended or expired), `409 reward_not_for_tier`, `409 reward_not_for_member` (since v0.24), `409 insufficient_points` (with `points_available`), `404 reward_not_found`.

### 3.8 The opt-out page

A signed-in Member stops all marketing from the Tenant on a page the CDP serves ([slice 9b](../archive/midfi-build/slices/09b-opt-out-page.md), [ADR-033](../../../adr/033-members-opt-out-on-a-cdp-page.md)). Either backend may open it; the app also has the account's consent (§3.6). Since v0.18, every marketing SMS also ends with the Member's own link to the page, `{CDP}/o/{code}` ([slice 9d](../archive/midfi-build/slices/09d-opt-out-link.md), [ADR-037](../../../adr/037-an-opt-out-link-in-every-marketing-sms.md)); the backends need do nothing for it.

1. **Show "Stop marketing messages" only while the customer is signed in**, for example on the order-complete screen. Do not sign a customer in for it: a right code signs an unknown phone up (§3.1).
2. **Open it in a new tab, by posting the Member Token in a form**, for example from a page of the backend's that submits itself:

   ```html
   <form method="post" action="{CDP}/o">
     <input type="hidden" name="member_token" value="{the Member Token}">
   </form>
   <script>document.forms[0].submit()</script>
   ```

   Never put the token in a URL: it lasts hours, and a URL is kept in the browser's history and in server logs. The page takes no service token, no `Idempotency-Key` and no CSRF cookie: the Member Token is the proof.
3. **The CDP withdraws marketing on every channel (SMS, email, WhatsApp, and since v0.17 push) at the Member's Tenant** and shows "Hungry House will no longer send you marketing messages." Sign-in codes still arrive. Posting again changes nothing. A deleted Member gets the same page.
4. **A missing, expired or foreign token, or a `GET`,** gets `403` and a page saying the link no longer works. Nothing changes.

5. **Since v0.18, the page offers *Opt in again*,** which turns back on exactly the channels it turned off, and then *Opt out* again. A channel turned off in the app stays off.

It is HTML for the Member, not JSON. It is limited to 30 requests a minute from one address (`429`). Sign-in still ignores consent for an existing Member: the page and the app's account (§3.6) are the ways to change it.

### 3.9 Push notifications (mobile app only)

The CDP pushes a Tenant's Campaigns and Automations to the phones its Members use the app on, through FCM and Apple's APNs ([slice 9c](../archive/midfi-build/slices/09c-push.md)), with the Firebase project and APNs key the Mobile App Backend's team gives the Tenant's CDP. The Mini Program Backend gets `403 devices_app_only` here. Name the Member by the `sub` of their Member Token.

1. **`PUT /members/{member_id}/devices/{device_id}`** with `{ platform, provider, token, environment? }` registers the push token of the phone the Member is signed in on, and answers `204`.
   - `device_id` is the app's own ID for the phone, the same on every request from it: 1–100 visible ASCII characters. Malformed is `400 invalid_request`.
   - `platform` is `android` or `ios`. `provider` is the provider that issued the token: `fcm`, or on an iPhone `apns` if the app uses APNs directly. An Android phone's is always `fcm`.
   - `environment` is for an APNs token only, and then required: `production`, or `sandbox` for a development build's token, which only Apple's sandbox accepts.
   - **Send it at each sign-in, whenever the provider gives the app a new token, and about once a month in the background.** Each send makes the phone active. **A phone not heard from for 60 days is set inactive** by a weekly check, and gets no push until it sends its token again.
   - The phone moves to the Member who signed in on it last. A token the provider says is no longer valid (the app was uninstalled) is set inactive at once.
   - Register only once the phone allows notifications: the phone's permission is the app's to ask. Push consent (§3.6) is the Member's choice to receive marketing by push.
2. **`DELETE /members/{member_id}/devices/{device_id}`** when the Member signs out of the app on the phone, answers `204`. It gets no push until someone signs in on it again. A phone that is not theirs, or not known, is left as it is.
3. **What a push carries.** A title and a body, and data the app reads when it is tapped (FCM's `data`, or keys beside APNs's `aps`), all strings:

   | Key | Value |
   |---|---|
   | `genie_open` | `voucher`: show the Voucher from the Wallet (§3.5); `profile`: the profile, for a points offer (§3.6); `home`: the app's home |
   | `voucher_id` | With `voucher` only |
   | `tenant_id` | The Tenant the push is from |

   A Member is pushed on every active phone where they allow it (`consent.push`), within the Tenant's quiet hours and frequency cap, which counts SMS and push together. Members push cannot reach may get the SMS instead, as staff choose.

`PUT` and `DELETE` give the same result when repeated, so they take no `Idempotency-Key`.

### 3.10 Referrals (mobile app only)

Since v0.21 (CDP D5). The Tenant's staff set the rules on the CDP's Referral Rules page: who may refer (any Member, or from a tier up), what a friend's first order must come to after refunds (`min_order`, sen) and in how many days from joining (`within_days`, or no limit), what each side gets (a copy of a Voucher, or points, or nothing), and how many rewarded referrals a referrer may have in a calendar year (`yearly_cap`). A friend who joins is held to the rules as they were that day.

1. **`GET /members/{member_id}/referral`** answers the Member's Refer a Friend:
   - `code`: their own code, 8 letters and digits, made the first time it is asked for and the same after; `null` while they may not refer. `can_refer` says whether they may now.
   - `rules`: what a friend who joins today must do and what each side gets: `min_order`, `within_days`, `yearly_cap`, `referrer_reward` and `member_reward`, each `{ kind: "voucher" | "points", points, voucher: { id, name } }` or `null` for nothing.
   - `friends`: `joined` (all who joined with their code), `waiting` (not rewarded yet), `rewarded`, and `rewarded_this_year`, which the cap counts.
2. **`POST /members/{member_id}/referral-invites`** with `{ channel? }` (`whatsapp`, `sms`, `copy` or `other`) counts an invite the Member sent, and answers `204`. Send it once each time they share. Only the count is kept, never the friend's name or number. `409 referrals_closed` while they may not refer.
3. **A friend joins** with the code on `POST /members/verify` (§3.1).
4. **Their first order that qualifies rewards both, once:** the first one, completed and not voided, at least `min_order` after refunds, within `within_days` of joining. The CDP gives the rewards when POS reports the order, with nothing to call:
   - a Voucher's copy goes in the Wallet (§3.5), with no message sent; points are a `referral` entry in the points history (§3.6);
   - a referrer past `yearly_cap` that calendar year gets nothing for it, and the friend is still rewarded;
   - a reward that can't be given (its Voucher ended or ran out) is tried again daily for 7 days.
5. **A void, or a refund that leaves the order under `min_order`, takes both rewards back:** an unused copy leaves the Wallet, one used already stays used, and the points are taken back with a negative `referral` entry. The friend does not qualify again with a later order.

When the Tenant turns referrals off, `code` is `null` and new friends can't join with a code; friends who joined already still qualify under their rules.

### 3.11 Banners and Pop-ups

Since v0.21 (CDP D6). The Tenant's staff make them on the CDP's Banners and Pop-ups page: a message of up to 60 characters on a colour, or on an image that shows instead, with one button. Everyone sees the same: there is no audience, no schedule, and the CDP counts no views or taps.

**`GET /content`**, with no Member Token, answers the caller's own platform:

- `banners`: the mobile app's homepage banners, first shown first. Always empty for the Mini Program Backend: banners are in the app only.
- `popup`: the pop-up to show when the customer opens the app or the mini program, or `null`. One shows on each platform at a time.

Each is `{ id, message, colour, image_url, image_width, image_height, button, voucher }`:

- `colour` is `#rrggbb`. Show it behind the message when `image_url` is `null`; with an image, show the image (its size in pixels is given) and the message over it.
- `image_url` is open to anyone; cache it by its URL, which changes when the image does.
- `button` says what it opens: `menu`, `membership` (the Member's points and tier), `app_download` (the app's download page, for the mini program), or `voucher`, in the app only, with `voucher: { id, name }`: open the Voucher's page (§3.5). One whose Voucher can't be given now (paused, ended or out of copies) is left out; since v0.25 its Voucher may be a Direct to Wallet one, left out while it is not in Wallets.

Ask again each time the app or the mini program opens; there is nothing to report back.

## 4. Error codes

Besides `invalid_request`, `unauthenticated`, `cdp_not_entitled`, `idempotency_conflict`, `request_in_progress`, `rate_limited` and `service_unavailable`, as in the [POS contract's §6](./genie-pos-cdp.md#6-error-codes):

| HTTP | `code` | When |
|---|---|---|
| 404 | `member_not_found` | The `member_id` is not the Tenant's Member, or that Member was deleted |
| 422 | `invalid_phone` | The customer's phone is not a Malaysian mobile |
| 409 | `loyalty_not_enabled`, `points_to_cash_off` | The Tenant's loyalty programme, or its points-to-cash, is off |
| 422 | `points_not_whole_units`, `points_below_minimum` | Not a whole number of `points_per_unit`, or fewer than `min_units` |
| 422 | `discount_exceeds_amount_due` | The discount would be more than the `amount_due` |
| 409 | `points_to_cash_not_here` | The Tenant lets Members spend points as cash, but not on this backend's orders (since v0.21) |
| 422 | `discount_exceeds_share` | The discount would be more than the share of the `amount_due` the Tenant lets points pay; `max_share`, `max_discount` and `max_points` say what fits (since v0.21) |
| 409 | `points_to_voucher_off` | The Tenant does not let Members claim vouchers with points now (since v0.21) |
| 409 | `insufficient_points` | The Member cannot spend that many now, on an order or a Reward; `points_available` says how many they can |
| 409 | `order_completed` | The order was completed already, so no points can be held on it |
| 409 | `points_already_reserved` | Another hold on the order was made at the same moment: try again |
| 422 | `otp_invalid` | The Sign-in code is wrong; `attempts_left` says how many tries are left |
| 409 | `otp_expired` | The Sign-in code expired, was used, ran out of tries or was replaced: ask for a new one |
| 404 | `reservation_not_found` | The Tenant has no such points or Voucher reservation |
| 409 | `reservation_spent` | Its order was completed, and the points were spent or the Voucher used |
| 403 | `vouchers_app_only` | A Voucher endpoint was called by a client other than `genie-mobile-app` |
| 403 | `mobile_app_not_entitled` | `genie-mobile-app` called for a Tenant without the `mobile_app` entitlement (since v0.11, R9) |
| 403 | `account_app_only` | An account endpoint (§3.6) was called by a client other than `genie-mobile-app` |
| 404 | `address_not_found` | The Member has no address with this `address_id` (since v0.21) |
| 409 | `too_many_addresses` | The Member keeps 10 addresses already: remove one first (since v0.21) |
| 403 | `devices_app_only` | A device endpoint (§3.9) was called by a client other than `genie-mobile-app` (since v0.17) |
| 403 | `events_mini_program_only` | `POST /events` was called by a client other than `genie-mini-program` |
| 404 | `voucher_not_found` | The Member holds no unused copy of this Voucher, and it is not a Direct to Wallet Voucher (since v0.14, also when every copy was used) |
| 409 | `voucher_ended`, `voucher_expired` | The Tenant ended the Voucher, or its last day has passed |
| 409 | `voucher_paused` | The Tenant paused this Direct to Wallet Voucher: it is out of Wallets until resumed (since v0.25) |
| 409 | `voucher_sold_out` | The Direct to Wallet Voucher has made as many copies as its total cap allows, and the Member holds none of it, free or on another order, to hold on this one (since v0.25) |
| 422 | `lines_required` | The Voucher is worked out on the order's lines: send `lines`, and for a line-level Voucher each line's `qty` and `unit_price` (§3.5, since v0.20; since v0.28 for line-level Vouchers) |
| 422 | `voucher_not_applicable` | Its terms do not let it apply to the order now; `reason` says why (§3.5) |
| 409 | `voucher_use_limit_reached` | The Member has used it as many times as its terms allow in the period; `uses_per_member` and `uses_period` say so (since v0.21) |
| 409 | `voucher_outlet_cap_reached` | It has been used, or is held, as many times as its daily cap allows at this outlet today (since v0.21) |
| 409 | `voucher_all_held_on_order` | Every copy of this Voucher the Member can use is held on this order already: a cash voucher's second hold, or since v0.29 another use with no copy left (§3.5, since v0.20) |
| 422 | `voucher_not_repeatable` | `another_use` is for a `stackable` line-level Voucher only: this one is used once per order (§3.5, since v0.29) |
| 409 | `voucher_already_held` | Another hold on the order, or of this Voucher, was made at the same moment: try again |
| 404 | `promo_code_unknown` | No Voucher has the promo code; `attempts_left` says how many more wrong codes lock code entry (§3.5, since v0.27) |
| 429 | `promo_code_locked` | Five unknown promo codes in a row lock code entry for the Member for 15 minutes; `Retry-After` says how many seconds are left (since v0.27) |
| 409 | `promo_code_expired`, `promo_code_paused`, `promo_code_not_started` | The code's Voucher ended or its last day passed, is paused, or starts on `starts_on` (since v0.27) |
| 409 | `promo_code_used`, `promo_code_already_collected` | Another Member collected the single-use code, or this Member collected the Voucher already (since v0.27) |
| 409 | `promo_code_not_eligible` | The Member cannot collect the code; `reason` says why: `new_members_only`, `existing_members_only` or `member_not_eligible` (since v0.27) |
| 409 | `promo_code_limit_reached` | The code's Voucher has no copies left under its total cap, or the Member holds as many as one Member can; `limit` says which, `total` or `per_member` (since v0.27) |
| 403 | `rewards_app_only` | A reward shop endpoint was called by a client other than `genie-mobile-app` |
| 403 | `referrals_app_only` | A referral endpoint (§3.10) was called by a client other than `genie-mobile-app` (since v0.21) |
| 422 | `referral_code_unknown` | Sign-in's `referral_code` is no Member's; the Sign-in code was not checked (since v0.21) |
| 422 | `referral_code_closed` | Sign-in's `referral_code` can't be used now: referrals are off, or its Member's tier may not refer; the Sign-in code was not checked (since v0.21) |
| 409 | `referrals_closed` | The Member may not refer now, so an invite is not counted (since v0.21) |
| 404 | `reward_not_found` | The Tenant has no Reward with this `reward_id` |
| 409 | `reward_unavailable` | The Tenant took the Reward off sale, or its Voucher ended or expired |
| 409 | `reward_not_for_tier` | The Reward is not offered to the Member's Tier now (§3.7) |
| 409 | `reward_not_for_member` | The Reward's Voucher is for some tiers' or Segments' Members, and the Member is not among them now (§3.7, since v0.24) |

Per event in a `POST /events` result (§3.4), as for POS: `schema_invalid`, `producer_mismatch`, `tenant_mismatch` and `unsupported_event`. Once processed, an event may fail with `order_not_for_producer`, `member_not_found` or `reservation_not_for_order`. Each is a bug in the Mini Program Backend: do not retry the event.

## 5. Not yet

- **Push to one Member, or pushes that are not marketing** (an order is ready, points earned): push carries Campaigns and Automations only (slice 9c).
- **Changing the phone, or deleting the account, in the app:** staff do both (K3; slice 14, D1).
- **Signing out everywhere, or refreshing a Member Token:** a sign-in server, if apps without a backend need it (ADR-030).
- **Vouchers** in the mini program or at the POS: only the mobile app uses them (slice 7, D1).
- **Issuing a Voucher to one Member, or claiming one in the app for free** (slice 7, D2). A Member buys one with points in the reward shop (§3.7), or collects one with a promo code (§3.5, since v0.27).
- **Rewards that are not Vouchers** (a free item, merchandise), **stock, and limits per Member** (slice 13d, R13).
- **Item or category discounts:** they wait for POS to publish its menu (POS contract §5).
- **A line the CDP adds**, for a Free item or Buy X Get Y item not in the cart (§6.2), and **categories** for Buy X Get Y: proposed in §6, not agreed.

## 6. Vouchers worked out line by line (HITL 27; since v0.28)

The CDP's Voucher builder offers the five mechanics the prototype shows (§3.5), and the CDP works out each on the order's lines. The bill is the Mobile App Backend's, so the app's part is to send the lines and charge them as answered:

1. **The app's lines carry quantity and unit price.** The Wallet and `POST /vouchers/reservations` take each line as `{ line_id, item_id, qty, unit_price, net }` (sen). *Built, v0.28*; `line_id` is required on every line, `qty` and `unit_price` on every line of an order a line-level Voucher is held on.
2. **The reservation answers what comes off each line.** `discount` stays the total; `lines` gives `{ line_id, discount }`, adding up to it exactly: a Bundle's or a discount on menu items' spread over its lines (by value or `net`), the odd sen to the lines with the largest remainders, ties to the earlier line. The app shows and charges the bill as answered. *Built, v0.28.* Still a proposal: for a free item not in the cart, `add: { item_id, qty, unit_price }`, the line the app adds at no charge; until then the item must be in the cart.
3. **POS reports the lines as charged**, each line's `voucher_discount` (POS contract §4.2, already there), so Campaign results and the warehouse see what each Voucher took. The app's part.
4. **The menu:** Buy X Get Y on a category, a Member price checked against the menu price, and the builder's prices, need the menu's prices and categories (POS contract §5). Until POS publishes its menu, staff type item IDs, as for discounts on items now, and the prices are the order's.

Open for the Mobile App Backend's team: adding a free line the CDP names (item 2); how a line split by a stacked discount is shown. Bonus points (§3.5) needed none of this: the CDP works them out from the completed order.
