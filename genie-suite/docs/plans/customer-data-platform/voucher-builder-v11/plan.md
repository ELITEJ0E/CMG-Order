# Voucher builder to v1.1

*2026-12-10. Branch `feature/cdp-voucher-builder-v11`, worktree `genie-suite-voucher-builder`.*

The user's ask: remove the voucher builder's deviations from prototype v1.1 and follow it as far as possible. The user chose groups A (page only) and B (CDP code, no outside party). Group C (the items that would reverse an earlier decision) is walked through with the user before anything is built.

P/ is `reference/CDP Prototype v1.1/`, `voucher-builder.html` and `voucher-data.js`. Ours is `apps/cdp/resources/js/pages/Vouchers/Edit.vue` (the builder and Edit Terms), `app/Customer/Vouchers/` (`Terms`, `NotApplicable`, `VoucherHolds`, `VoucherUses`, `Http/SaveVoucherRequest`), and `docs/plans/customer-data-platform/deviations.md` rows 76-96.

The annotated screenshots of today's builder are in the main checkout's `.playwright-mcp/voucher-1-offer.png` to `voucher-6-distribution.png` (red: no deviation row; amber: a row).

## Handoff (read first after a /clear)

*Written 2026-12-12; updated 2026-12-14 after V14's commit: every slice is done.*

- **Where:** worktree `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`, branch `feature/cdp-voucher-builder-v11`, not pushed. Committed: V1+V2 `dc30ea31`, V3/V8/V9 `c673aed7`, B2 `1db083af`, V7 `0abbae9f`, V11 `60ad1846`, V4 `9c1bb6d6`, V5 `15e099f5`, V12a `73b2d7aa`, V12b `e3cd1b63`, V13a with B1 `95856def`, V13b `17fab7ea`, V6 `3e904317`, V14 (this commit). All slices done; the menu slice waits for the Back Office's menu.
- **V13b** is committed; its verdict on the `DemoTenantSeederTest` flake is in the Log (2026-12-13): likely pre-existing, not proven.
- **V6** is committed (notes `notes-V6.md`).
- **V14** is committed (notes `notes-V14.md`): consumer contract **v0.29** (additive: `another_use`, `voucher_not_repeatable`) joins the versions the app team must hear about before merge.
- **Final report to the user** after V6. Include:
  - The consumer contract versions the app team must hear about before merge: v0.25 (V11, Direct to Wallet: `direct`, nullable `valid_until`, `voucher_paused`, `voucher_sold_out`), v0.26 (V4, **breaking**: `times` replaces `starts_at`/`ends_at`; `not_on_public_holidays`, `public_holiday`), v0.27 (V12b, a new endpoint to collect a promo code; a new Idempotency-Key per attempt), v0.28 (V13a, **breaking**: `line_id` required on lines; `qty`/`unit_price` for the five kinds; per-line `lines` in the hold).
  - Calls for the user to confirm (v1.1 is silent; `voucher-types.md` §6 Q4, Q5, Q8, Q9): the cheapest unit is free; Member Price takes the dearest unit; each deal applies once per order.
  - Outside this plan: v1.1's self-promote Campaign carries only promo code Vouchers; ours can't carry one (a deviation row). The Campaign builder would need changing.
  - V4 Q1's default in force: Not on Public Holidays skips holidays kept in at least 9 of 16 states.
- **Prototype:** `docs/plans/customer-data-platform/reference` in the worktree is a symlink to the main checkout's (git-ignored). Never edit it.
- **Servers:** Postgres (`genie-postgres`) and Keycloak (`genie-keycloak`) run in Docker, left up. The CDP on :8002 and the prototype on :8090 are not running; start them only if needed, telling the user. The UI journeys start their own servers, serve `apps/cdp/public/build` (`pnpm build` in apps/cdp first) and sign in through the real dev Keycloak (:8180).
- **The dev database:** run each slice's migration on the test databases and the dev database too (the user, 2026-12-10): `php artisan migrate --database=customer --path=database/migrations/customer --force` from this worktree's apps/cdp (its .env is the main checkout's dev database), after review, before the commit. Every committed slice's migration has run there (last: `2026_12_13_000001_vouchers_line_level`).
- **Commits:** the subject starts `feat(cdp):` for a slice, `fix(cdp):` for a bug, `docs(cdp):` for plan-only commits (the user, 2026-12-10). Stage by path; no attribution.
- **How a slice ran this session:** a worker (default model) with the map, the plan and the Log's last lines, keeping `notes-<id>.md`, migrating test databases only, not committing; then the `verifier` (against v1.1 at 1440 and 390 for UI slices; hand-worked cases and real concurrency for engine and API slices); findings sent back to the same worker; then the coordinator migrates the dev database, updates the Log and commits.
- **Tests:** a whole-suite `composer test` sometimes fails tests from one parallel worker's database setup ("relation tenants does not exist") or a one-off Postgres SSL drop; a rerun is clean. `AllMembersTest`'s "View N Failed Members" ordering check flakes. Expected otherwise: only the 2 CheckDemoTenant arch failures, as on main. `DemoTenantSeederTest`: see V13b above.
- **Decisions with a default in force** (build on the default unless the user answers):
  - V4 Q1: Not on Public Holidays skips holidays kept in at least 9 of 16 states.
  - PD-4: a Campaign's message still goes to Members its Voucher left out (today's rule).
  - V7: drafts are no longer tested (HITL 105 narrowed to Ready and Scheduled).
- **Open, for V6:** Order Types (v1.1 Dine-in / Takeaway / Pickup, at least one; ours Dine-in / Pickup / Delivery, optional): a row plus "at least one"; `VoucherEligibility`'s removed-tier rule vs `MemberStanding`; Limits' defaults row (HITL 31); Points-to-voucher's Add Claimable Voucher still opens /rewards/create (v1.1 opens the builder with Redeem with Points); MemberRecord shows a paused direct Voucher's copy as "expired" (`notes-V11.md`); rows 41 and 98 (`notes-V12a.md`; the row numbers shifted by one after V12b removed a row); the Voucher Name placeholder and Valid For's "Malaysian time." (V1+V2's log).
- **Left on purpose:** uses per member can be passed by carts completed at once (`VoucherUses`' design); no race test of two simultaneous Direct to Wallet holds (the row lock is in code).

## Slices

| Slice | Group | What | Status |
|---|---|---|---|
| V1 | A | Offer step: v1.1's type tiles (Percentage and Amount off apart; Cash and Bonus points kept); v1.1's text on every tile, the five greyed ones included; Percentage's "Discount" and "Maximum Discount per Order" with v1.1's 40% warning; no Description field; Bonus Points' Minimum Spend only when a stored Voucher has one | done |
| V2 | A | Schedule's Valid For: v1.1's tabs (7, 14, 30, 60 Days, Fixed Dates). A stored Voucher whose terms are another count, or To Month End (a birthday Automation's), shows its own value as one more tab, as v1.1 shows "Birthday month" for a birthday source | done |
| V3 | B | Who Can Use It: All Members, Tiers or Segments, as v1.1. Stored in the terms; the CDP refuses a hold by a Member outside it (`NotApplicable`), and an issue leaves them out and counts them, as the per-Member cap does | done |
| V4 | B | When It Can Be Used: up to three windows (Add Time), and Not on Public Holidays. Stored in the terms, checked in `Terms::notApplicable`. The holiday list's source is chosen before the slice starts || done |
| V5 | B | Eligible Items and Outlets as v1.1's pickers, over the item and outlet IDs the Tenant's orders carry (no names exist yet: `OrderNames::of`) || done |
| V7 | C2 | Create as v1.1: Create Voucher lands it Ready or Scheduled; "Save as Draft" in the header saves an unfinished Draft (terms may be missing: a migration). ADR-041 §3 revised. Redeem with Points can be chosen at create; the Campaign and Automation builders drop "activate it first" (rows 76, 81, 84) | done |
| V8 | C3 | Copies per Member as v1.1: not in the builder; a stored Voucher with one keeps the field (row 82) | done |
| V9 | C7 | Usable at: v1.1's section, "Mobile App" fixed (PD-2) | done |
| V11 | C6 | Direct to Wallet, as v1.1's tile: an active Voucher shows in every eligible Member's Wallet (Who Can Use It, V3), until paused; nothing to claim. The consumer API lists it and holds it as a copy | done |
| V12 (a, b) | C5 | Promo codes, the CDP side: the builder's Promo Code (Shared or Unique codes, Who Can Collect the Code), Add Voucher Codes, the Codes tab, code batches, and a consumer API to collect a code. The consumer contract gets the app's code-entry box || done |
| V13 (a, b) | C8 | The five line-level types, the CDP side: terms and builder fields for Buy 1 Free 1, Free Item, Member Price, Buy X Get Y and Bundle; a consumer contract version taking each line's `line_id`, `qty` and `unit_price` and answering what comes off each line (§6). Each type applies once the app sends lines | done |
| B1 | bug | `Order::less` takes stacked discounts off the lines as well as the amount due (with V13's per-line answers, or before it) || done (with V13a) |
| B2 | bug | A birthday Automation's month-end copy lasts to the end of the birthday month, not the issue month | done |
| V6 | — | deviations.md: remove the rows the slices close, add rows for what stays, each with its reason (map: `slice-V6.md`) | done |
| V14 | — | A stackable line-level Voucher used more than once on an order (the user's (b), 2026-12-14): `another_use` on the hold, each further use the next whole set, warnings when a repeatable deal could cost too much; contract v0.29 (map: `slice-V14.md`) | done |

Each slice updates deviations.md for what it changes. V12 and V13 are each built in two (map: `slice-V12.md`, `slice-V13.md`): V12a staff side, V12b collecting a code (consumer API); V13a terms, engine, B1 and contract, V13b the builder. Each slice that changes the consumer contract takes the next version after the one in its header when it starts (V11, V4, V12b, V13a).

## Group C (the user, 2026-12-10)

- C1 Cash Voucher: a voucher type, kept; named "Cash Voucher", never "Cash" (done: the list's Type and the Rewards filter). Whether it is also a payment type: PD-3.
- C2 Draft: follow v1.1 (V7). C3 Copies per Member: follow v1.1 (V8).
- C4 Total Cap: keep; raised as PD-1 in `../product-decisions.md`.
- C5 Promo codes and C6 Direct to Wallet: build both, as v1.1 has them (V11, V12).
- C8: build the CDP side of the line-level types (V13). Bugs B1 and B2: fix in this branch.
- C7 Usable at: middle way (V9); raised as PD-2.


## Line-level rules (the user, 2026-12-14; `voucher-types.md` §6)

- Q5, Buy 1 Free 1, Buy X Get Y, Free Item, Bundle: the cheapest unit is free. Confirmed, as built.
- Q5/Q8, Member Price: on the item's **base price**, never its add-ons: a Nasi Lemak RM 9 with fried chicken +RM 3 gets the member price on the RM 9 only (RM 9 − RM 5 off; the RM 3 is paid). A member price must be below the base price. The base price is the **menu's price for the line's `item_id`**: the CDP will get the menu and its prices from the Back Office (the user, 2026-12-14; POS contract v0.9 changed 2026-12-14, §5). No contract change for add-ons. Until the menu arrives, the base price is the line's `unit_price`, as built (a deviation row). With the menu, the builder follows v1.1: "Menu price" / "Usual price" hints and "Member price must be below menu RM X" (`voucher-builder.html:162, 220, 225`). The same base price applies to a free unit (Buy 1 Free 1, Buy X Get Y, Free Item, Bundle): its add-ons stay paid (call, 2026-12-14).
- Q4, once per order: **depends on Stackable** (Limits, step 4), with a warning in the builder when the discount could be too big, in v1.1's style (`voucher-builder.html:211, 294`). The warnings use the menu and price data too (the user, 2026-12-14), as v1.1's Estimated Cost does ("40% of an average RM 38.00 order"). What Stackable switches on is decided below.
  - Decided (the user, 2026-12-14): **(b)**, with Stackable on the Member applies several uses of the Voucher on one order, each its own copy, counted against Uses per Member and the caps. Slice V14 (`slice-V14.md`). Either changes the consumer contract (v0.29: today a second hold of the same Voucher replaces the first).
- Work these answers make (not started; slices to plan with the user):
  - **Now:** Stackable's repeat per the decision above (engine, hold, contract v0.29); warnings that need no prices: Buy 1 Free 1 and Buy X Get Y can repeat at 40% or more off their units (Buy 1 Free 1 = 50%, Buy 2 Get 1 = 33%), and a repeatable deal with no total cap.
  - **When the Back Office's menu arrives:** base prices for the deals; v1.1's menu price hints and checks; price-based warnings and Estimated Cost for Member Price and Bundle; the deviation rows those close.
- Q9, Bundle's discount spread over its lines by value: confirmed, as built.

## Not built here (before the user's answers)

- Cash type (HITL 27, ADR-041)
- Draft first, then Activate (HITL 104)
- Copies per Member (HITL 31, ADR-041 §4)
- Total Cap counts copies issued, not uses (ADR-041 §4)
- Promo Code distribution (HITL 108)
- Direct to Wallet: v1.1's "Member offer", which applies by itself at the app's checkout (`voucher-data.js:40`), so the app must change
- Usable at: Vouchers are used only in the mobile app (POS contract v0.5, consumer contract §3.5)
- The five greyed types: each needs the app's checkout to apply it (HITL 27, group D)

## Notes

- 2026-12-10: Pause is not a deviation. It is in v1.1's Edit Terms (`voucher-terms.html`) and is backed by HITL 32; the builder shows it only when editing a live Voucher.
- 2026-12-10: Row 78's reason ("POS checks none") predates POS contract v0.5. The CDP checks every term itself when the app holds a copy, which is why V3 can be built in the CDP alone.

- 2026-12-10 (call, V5): the item and outlet pickers also offer "Use “X”" for an ID no order carries yet (a new outlet or item), with a deviation row, so a launch Voucher stays possible.

## Log
- 2026-12-10 V1+V2 built (uncommitted, in verification).
  - Type tiles as v1.1, plus Cash; Percentage and Amount Off as tiles. Percentage's fields and the 40% warning. No Description: the request no longer takes it, so stored ones are kept. Bonus Points' Minimum Spend only when stored. Valid For tabs 7/14/30/60/Fixed Dates.
  - Calls, each with a deviation row: To Month End stays, as a birthday Automation's only path to a `month_end` Voucher (ADR-041 §5); a new Voucher still starts on Amount Off and Fixed Dates; the lines under Voucher Details stay.
  - Tests: Vitest 98, Pest Voucher 293, CDP suite 1795 (2 CheckDemoTenant arch failures, as on main), journeys vouchers 18, sweeps 30.
- 2026-12-10 V1+V2 verified: PASS on items 1-6. Amount Off's blue border and the plain stepper step were transitions caught mid-fade, not bugs.
  - Open for V5 or V6: the Voucher Name placeholder and Valid For's "Malaysian time." (both on main before, with no row); Bonus Points' "Applies To" picker (v1.1 has it on the Offer step); seven Valid For tabs wrap for a stored count.
  - Test gaps: a stored count's extra tab, and a stored Bonus Points Voucher's Minimum Spend.
- 2026-12-10 C8 research written to `voucher-types.md` (uncommitted until the next commit).
  - Percentage, Amount Off, Cash and Bonus Points already work. A category option is small.
  - The five greyed types need line-level checkout: the app's lines with `line_id`, `qty` and `unit_price`, and an answer per line (consumer contract §6, not agreed with the app's team).
  - Birthday is not a type (v1.1 leaves it out). The paid types are on no v1.1 page.
  - Two bugs found, both checked by the coordinator:
    - B1: `Order::less` (`Order.php:24-29`) lowers the amount due but not the lines, so two stackable item discounts can both take from the same lines.
    - B2: `Validity::MonthEnd` (`Validity.php`) ends a copy in its issue month, so a birthday Automation timed days before a birthday early in the month gives a copy that expires before the birthday month.
- 2026-12-10 The user: build V11, V12 and V13; fix B1 and B2. Order after V3: B2, V7, V11, V4, V5, V12, V13 with B1.
- 2026-12-10 V3 (with V8, V9 and V1's leftovers) built and committed `c673aed7`. Notes in `notes-V3.md`.
  - `vouchers.who_can_use` / `tier_codes` / `segment_ids` (terms, fixed after first issue), `offer_issues.not_eligible`; `WhoCanUse`, `VoucherEligibility`; `NotApplicable::MemberNotEligible`; hold and Wallet refuse, issue skips and counts, `addCopy` throws `CannotIssueVoucher`, reward shop `member_not_eligible` and `409 reward_not_for_member`; test copies skip the rule. Consumer contract v0.24.
  - Builder: tabs, tier chips, `components/form/TagCombobox.vue` for Segments, "N members can use it today."; Usable at fixed Mobile App; Copies per Member only when stored. "Cash voucher" label (C1). PD-3 and PD-4 in `../product-decisions.md`.
  - Tests: CDP suite 1801 pass (2 CheckDemoTenant arch failures, as on main), Vitest 98, journeys vouchers 20.
  - Verified PASS on all items; its smaller findings are in the Handoff above.
- 2026-12-10 B2 built and committed. Notes in `notes-B2.md`.
  - `Validity::copyDays` takes an optional occasion: `month_end` ends at the later of the issue month and the occasion's month, compared as calendar months. `DeliverAutomationRun::birthdays` maps each fired Member to the firing's `occurred_on`, only for a birthday Automation, down through `Outreach::giveOfferUpToCap`, `Offers::giveUpToCap` and `VoucherWallets::issue` (each copy's days now per Member). Every other issue keeps the month issued. ADR-041 §5 amended; deviations row 82's reason; staff words "To the end of the birthday month, or the month issued".
  - Tests: 5 new (7 days before; on the day; one run across the year end with two birthday months; a Welcome Automation keeps the month issued; `Validity` rows). CDP suite 1807 pass (2 CheckDemoTenant arch failures, as on main); a first run had 23 errors from one parallel worker's empty test database, gone on rerun.
  - Verified: rule and timezones PASS; test gaps it named are covered above, except a retry (the `issue_key` return, unchanged) and Days / Fixed end to end (unchanged paths).
- 2026-12-10 V7 built, verified and committed. Notes in `notes-V7.md`.
  - Create Voucher makes it active (VoucherStage reads Ready, Scheduled or Running); Save as Draft keeps an unfinished one (`draft` jsonb, `draft_step`; `valid_from`/`valid_until` nullable; checks relaxed for drafts only): migration `2026_12_11_000000_unfinished_voucher_drafts`, run on the dev database. Draft page `Vouchers/Draft.vue` as v1.1's; no Activate; drafts are not tested (HITL 105 narrowed), issued, held or listed. Redeem with Points at Create makes its Reward. `voucherReview.ts` shares Review's rows with the Draft page. Builders' hint reads month end / birthday month. ADR-041 §3 amended; HITL 104 answered 2; deviation rows: two removed, Distribution rewritten, "Edit Terms: Distribution" and "A Voucher Draft's page" added.
  - Verified: behaviour PASS; fixed after it: v1.1's "Choose how members get this voucher.", the Draft page's rail and crumb, Points to Redeem's width, "Untitled draft", stale comments, three test gaps. Left: the status chip's dot (DV-45 row) and the field kit's "Optional". Data pipeline reads only `member_vouchers`, so null Voucher dates are safe.
  - Tests: CDP suite 1819 pass (2 CheckDemoTenant arch failures, as on main), Vitest 105, journeys vouchers + handoff 25. A whole-suite run sometimes fails dozens of tests from one parallel worker's database setup ("relation tenants does not exist"); a rerun is clean.
  - Open for V6: Points-to-voucher's Add Claimable Voucher still opens /rewards/create (v1.1 opens the builder with Redeem with Points).

- 2026-12-10 V11 built (uncommitted). Notes in `notes-V11.md`. Migration `2026_12_12_000000_direct_to_wallet_vouchers` (`vouchers.distribution`, `until_paused` validity, nullable copy `expires_on`), ADR-049, contract v0.25. Suite: only the 2 known arch failures; Vitest 106; vouchers journeys 22/22 three runs. Verified: FAIL narrowly (items in the Handoff); fixes in progress when the user wrapped up.
- 2026-12-12 V11 review fixes finished, verified PASS (second pass) and committed. Notes in `notes-V11.md`.
  - F1 hold order for a direct Voucher: a free copy, else a new copy under the total cap, else the Member's copy held on another order, then `voucher_sold_out` / `voucher_all_held_on_order`. F2 the direct Voucher's Show and Edit texts (Campaigns, Issues, Started = first day, "Fixed once in Wallets"). F3 v1.1's Valid For description and "Direct to wallet" / "Save to catalogue" casing in rows (`distributionName()`; the issue source name too). F4 `OfferIssue.members` counts a Member once. F5 tests.
  - Call: a Member who left a direct Voucher's Segment but holds a copy sees it in the Wallet marked `member_not_eligible`, as a catalogue Voucher's copy (`Wallet.php`); one with no copy doesn't see it. Contract §3.5 and ADR-049 say so. `openapi.json` regenerated.
  - Tests: CDP suite 1839 (1835 pass, the 2 CheckDemoTenant arch failures, 1 SSL flake that passes alone), Vitest 106, journeys vouchers 22/22. Migration run on the dev database.
  - Left: no race test for simultaneous holds (the Voucher row lock is in code).
- 2026-12-12 V4 built, verified PASS, follow-ups fixed and committed. Notes in `notes-V4.md`.
  - When It Can Be Used: up to three times a day (`vouchers.times` jsonb, `TimeWindows` cast so jsonb's key order logs no false change), Not on Public Holidays (`not_on_public_holidays`; `NotApplicable::PublicHoliday`, after the dates, before the hours). `PublicHolidays` moved to `App\Customer`, `isVoucherHoliday`: a holiday kept in at least 9 of 16 states, each holiday counted on its own. Migration `2026_12_12_000001_voucher_time_windows`, run on the dev database. Consumer contract v0.26 (`times` replaces `starts_at`/`ends_at`; `not_on_public_holidays`, `public_holiday`). ADR-041 §1 amended.
  - Follow-ups from the verifier: invalid days/times previewed as v1.1 (no "Every day", Wallet card leaves them out); Save as Draft keeps bad times in `draft.when` (columns stay valid); v1.1's layout of the time rows at both widths; Pest edge tests (`TermsWhenTest`). Left: a draft saved with no day chosen reopens as every day (the server reads no days as every day).
  - Rows: "Not on Public Holidays" (9 of 16 states), "Edit Terms: Locked Rules" (lists When and every term D9 fixes; v1.1's rail lists six). When stays fixed once issued, as v1.1.
  - Tests: CDP suite 1852 (2 CheckDemoTenant arch failures, as on main), Vitest 110, journeys vouchers 23/23. Screens `screens/v4-*.png`, prototype `screens/v11-v4-*.png`.
- 2026-12-12 V5 built, verified (FAIL narrowly), fixed and committed. Notes in `notes-V5.md`.
  - Eligible Items and Outlets as v1.1's pickers over the IDs the Tenant's orders carry (`KnownItems`, the builder's `choices` prop; a stored ID no order carries still shows), "Use “X”" for a new one (row). Outlets: All Outlets / Choose Outlets (`OutletPicker`, sharing `OutletChecklist` with the analytics `OutletFilter`). Bonus Points' Applies To on the Offer step. Segment options read N members, Not run yet or Archived (row). Caps raised to 500 outlets and 2000 items (v1.1's sample has 78 outlets).
  - Verifier fixes: Applies To's visible label; v1.1's trigger and popover widths; the analytics filter's search now clears on close (accepted, pinned by Vitest); issued Locked Rules list the outlets (no total is known there).
  - `KnownItems` reads the items by a loose index scan over a new index `pos_order_lines (tenant_id, item_id, category_id)` (migration `2026_12_12_000002_index_order_line_items`, run on the dev database): the demo Tenant's 2.4M lines, 285 ms to 0.33 ms.
  - Tests: CDP suite 1858 (2 CheckDemoTenant arch failures, as on main), Vitest 121, journeys vouchers 25. Consumer contract unchanged (v0.26).
- 2026-12-12 V12a built, verified (FAIL narrowly, data PASS), fixed and committed. Notes in `notes-V12a.md` (its "For V12b" list is checked against the code).
  - Promo Code distribution: Shared code or Unique codes (count, prefix, suffix; v1.1's example codes), Who Can Collect the Code; `vouchers.promo_*`, `voucher_code_batches`, `voucher_codes` (unique per Tenant, normalised; generation in one insert skipping taken codes: 10k in 0.23 s). Migration `2026_12_13_000000_voucher_promo_codes`, run on the dev database. Add Voucher Codes page, the Codes tab (batches, Download CSV per unique batch), Edit Terms before the first copy remakes the first batch. A promo Voucher is never issuable; test sends allowed (ADR-050 §5). ADR-050; HITL 108 answered.
  - Verifier fixes: the Codes tab scrolls sideways with names in full; Add Voucher Codes' title and "Back to {name}" (top bar `backLabel`); v1.1's field widths (`.inp` is width 100% outside any layer: widths go as `max-w-*`); no Campaigns tab for a promo Voucher; Change Log and ReadyCheck tests.
  - Open for the final report: v1.1's self-promote Campaign carries only promo code Vouchers; ours can't carry one (a deviation row; the Campaign builder is outside this plan).
  - Tests: CDP suite 1872 (2 CheckDemoTenant arch failures, as on main), Vitest 128, journeys vouchers 26.
- 2026-12-12 V12b built, verified PASS, low findings fixed and committed. Notes in `notes-V12b.md`. No migration.
  - `POST /members/{member}/voucher-codes` (Mobile App only): `CollectPromoCode` checks the wrong-code lock, the code, the Voucher running, a unique code untaken, once per Member, Who Can Collect and Who Can Use It, the total then per-Member cap, then `addCopy` under `IssueSource::promoCode` and takes a unique code by a conditional update. The Voucher row is locked first, so collects of one Voucher run one at a time: the verifier proved it with two real concurrent processes (last unique code, shared code at its cap, a double tap). Wrong codes: counted atomically before the lookup (a real code gives its attempt back), five in an hour lock for 15 minutes from the fifth.
  - Fixes after the verifier: Edit Terms locks and rereads the Voucher before deciding its terms are open (a collect landing mid-edit keeps the terms; flash says so); a code remade mid-collect is unknown, not counted; the not-started detail gives the date.
  - Consumer contract v0.27 (new endpoint; nine `promo_code_*` refusals; a new Idempotency-Key per attempt). ADR-050 §7. Deviation row "Voucher builder: Promo Code" removed.
  - Tests: CDP suite 1893 (2 CheckDemoTenant arch failures, as on main), Consumer PromoCodesTest 21, ContractTest 17.
- 2026-12-12 V13a with B1 built, verified PASS, low findings fixed and committed. Notes in `notes-V13a.md` (its "For V13b" list).
  - Five line-level kinds (`buy_1_free_1`, `buy_x_get_y`, `free_item`, `member_price`, `bundle`): six deal columns, `reservations.lines`, `LineDeals`, `OrderLine`, `OffTheOrder` (largest-remainder spread by net, ties to the earlier line; per-line answers sum exactly to the discount). Migration `2026_12_13_000001_vouchers_line_level`, run on the dev database; its `down` refuses, naming them, while a line-level Voucher is issued or referenced.
  - B1: stacking works line by line (`notApplicableOnLines` on what earlier holds left); minimum spend still judged on the bill before other Vouchers, as today.
  - Calls (v1.1 is silent; `voucher-types.md` §6 Q4, Q5, Q8, Q9): the cheapest unit is free, Member Price takes the dearest, each deal applies once per order. In the contract and deviations; for the user to confirm in the final report.
  - Consumer contract v0.28, breaking: `line_id` required on lines (400); `qty`/`unit_price` required for the five kinds (`422 lines_required`); the hold answers `lines`; `not_enough_items`, `nothing_off`. A stackable bonus-points Voucher on items left nothing is refused `no_eligible_items`.
  - Verified by hand-worked orders per type and HTTP stacking runs. Tests: CDP suite 1946 (2 CheckDemoTenant arch failures, as on main), LineDealsTest's 500-order property test, Vitest 128, journeys vouchers 26.
- 2026-12-12 V13b built (uncommitted), not yet verified: the verifier was stopped when the user wrapped up (see the Handoff).
- 2026-12-13 V13b verified: no blocking defect; journeys not run (Keycloak's container had stopped). Types, offer fields, errors, Review and texts PASS against v1.1. Lows sent to a worker: a Dropdown Vitest, its search aria-label, case-insensitive "Use “x”" (Dropdown and TagCombobox), Buy X Get Y's row gap at 390, v1.1's "Enter a voucher name.", changes.ts and journey gaps, rows for the kit's hint-under-error and Buy 1 Free 1's "or another". Left: the Voucher page lists deal items by ID, as `menu_item_ids`.
  - `DemoTenantSeederTest` flake: no branch change in its paths (main is the merge base; each parallel worker has its own warehouse copy, so not shared marts). Most likely pre-existing order or worker dependence; not proven (needs a full parallel run on main). V6 map written: `slice-V6.md`.
- 2026-12-13 V13b fixes reviewed and committed (Keycloak's container restarted with the user's OK). Fixes in `notes-V13b.md` "Verifier fixes"; the search's aria-label already kept the field's name (a misread). A new journey's Edit Terms save lands on `?tab=terms`, fixed in the spec. No migration.
  - Tests: CDP suite 1947 (1943 pass: the 2 CheckDemoTenant arch failures and `DemoTenantSeederTest`'s flake), Vitest 147, types, lint, build; journeys vouchers 34/34, the whole UI suite 599 pass with only that journey failing before its fix.
- 2026-12-13 V6 built (uncommitted), not yet verified. Order Types need at least one, as v1.1 (a draft may have none; every type is kept as any, null); a paused Direct to Wallet copy reads Paused on the Member page; the consumer spec's `info.version` raised to 0.28.0; deviations.md's voucher rows checked, five added and four rewritten (`notes-V6.md`). No migration.
  - Tests: CDP suite 1950 (only the 2 CheckDemoTenant arch failures and `DemoTenantSeederTest`'s flake after the one fix), Vitest 148, types, lint, build; journeys vouchers and handoff 38/38.
- 2026-12-13 V6 verified (FAIL narrowly: docs only; Order Types proved on every path by a throwaway Pest and journey), fixed and committed. Notes in `notes-V6.md` "Verifier fixes".
  - Fixes: the offer's words as v1.1's `benefitText` ("RM 3.00 off the order", "10% off Nasi, up to RM 20.00"; ms and zh_CN keys kept in step), a row for the money format (RM 3.00, the CDP's), three v1.1 cites corrected, Paused covers a paused direct copy held on an order; Pest for a pre-V6 draft and an issued Voucher's null order types.
  - Tests: CDP suite 1952 (1948 pass: the 2 CheckDemoTenant arch failures and `DemoTenantSeederTest`'s flake), Vitest 148, journeys vouchers + handoff 38/38, ContractTest 17/17. No migration. Screens `screens/v6-*.png`, prototype `screens/v11-v6-*.png`.
- 2026-12-14 The user answered the line-level questions ("Line-level rules"): cheapest unit free and Bundle's spread confirmed; Member Price on the menu's base price (the menu and prices from the Back Office: POS contract v0.9 changed, `74f5f429`); a deal repeats per use when Stackable (b). V14 planned (`slice-V14.md`, from an exploration of holds, copies and counting); the menu slice waits for the Back Office.
- 2026-12-14 V14 built (uncommitted; `notes-V14.md`): a `stackable` line-level Voucher may be used more than once on an order (`another_use` on the hold; consumer contract v0.29, ADR-041 §1 amended). Each use its own hold and copy, taking the next whole set of units from what earlier uses left (`Order::taking`, `OffTheOrder::took`, the units and their worth kept in `reservations.lines`, the API answering `{line_id, discount}` as before); bought units the dearest left, so over k uses the free ones are the cheapest. Counts toward uses per Member, the outlet's daily cap (the order's kept uses too) and a direct Voucher's total cap; a Free item needs k × its minimum spend. Without `another_use`, D6 as before; `422 voucher_not_repeatable` otherwise. Builder: Stackable reads "…and more than once…" on the five kinds, and warns (`repeat-share-notice` at 40% or more off a Buy 1 Free 1 / Buy X Get Y's units, `repeat-cap-notice` with no total cap) in place of v1.1's Unlimited-uses warning; a deviations row.
  - Tests: CDP suite 1969 (1965 pass: the 2 CheckDemoTenant arch failures and `DemoTenantSeederTest`'s flake, 14/14 alone), Vitest 151, types, lint, build; journeys vouchers 35/35; ContractTest 26/26. Hand-worked engine cases per kind and a property test (500 random orders, k up to 6) in `LineDealsTest`; API cases in `VoucherLimitsTest` and `DirectToWalletTest`. No migration.
- 2026-12-14 V14 verified: PASS but one medium finding. The engine: 13 hand-worked orders; single use identical to the pre-V14 engine on 20,000 random orders; property runs over about 70,000 holds. Real concurrency: 84 runs, nothing over a limit. The medium finding: the share warning showed with a total cap set. Lows: the no-cap warning only on 3 kinds; a flash while the percent was empty; pre-V14 holds without `units`; Voucher Performance counted an order's sales per use. Fixed: the warnings show only with no total cap, the share one at 40% or more, otherwise the cap one, for every repeatable line-level kind; a hold without `units` is released on `another_use`; an order's sales count once per Voucher (`VoucherPerformance::salesOncePerVoucher`); tests for a different stackable Voucher between two uses, a refund with two uses, and the k cheapest free.
  - Tests: CDP suite 1974 (1971 pass: the 2 CheckDemoTenant arch failures), Vitest 151, types, lint, build; journeys vouchers 35/35; openapi unchanged by the fixes. No migration. Screens `screens/v14-*.png`, prototype `screens/v11-v14-*.png`. Committed.
