# Slice V6: deviations.md closes the voucher builder plan

Starts after V13b is committed. Read plan.md's Handoff ("Open, for V6") and this map; keep `notes-V6.md` beside them.

## The requirement
deviations.md (`docs/plans/customer-data-platform/deviations.md`) says exactly where the voucher builder and its pages still differ from v1.1, each row with its reason; rows the slices closed are gone; and the one code item below follows v1.1. Every slice already edited its own rows: V6 checks them all against the code and v1.1 once more, and settles the open items.

## Rows to check (voucher builder, its pages and what the plan touched)
deviations.md rows 77-99 (Voucher builder, Line-level Vouchers, Voucher page, Edit Terms, Codes tab, Draft page, Limits, Terms), 100-108 (All Vouchers, a Voucher's tabs), 41 (Member's Points tab), 118/124 (Points-to-voucher), 125 (Campaign builder's voucher hint). Row numbers shift: find rows by their first cell. For each: still true of the code? Still a difference from v1.1 (`reference/CDP Prototype v1.1/`, read-only symlink)? Reason still right after the slices (HITL 108 is answered, V11/V12/V13 built)? Remove, rewrite or keep.

## The open items (plan.md Handoff, "Open, for V6")
1. **Order Types.** v1.1 `voucher-builder.html:21, 89-91, 168, 271-272, 310`: Dine-in, Takeaway, Pickup as chips; "Choose at least one order type." on the Where step; a new Voucher starts with none. Ours: `OrderType` (`app/Customer/Vouchers/OrderType.php`: dine_in, pickup, delivery), `ORDER_TYPES` (`resources/js/vouchers.ts:29`), checkboxes at `Edit.vue:1412-1420` with hint "None ticked for any order type.", payload `Edit.vue:639` (none → null = any), `SaveVoucherRequest.php:147-148, 405` (nullable).
   - Build "at least one" as v1.1: the request refuses an active Voucher's save with no order type (drafts may lack it, as V7's relaxed draft checks), the builder shows v1.1's message on the Eligibility step and in the error list / Review's missing rows (`voucherReview.ts` buildMissing), a stored Voucher with null order types opens with every type ticked (null still means any for the engine; do not migrate data). Drop the "None ticked…" hint. New Voucher: v1.1 starts with none; follow it. Check Duplicate, Edit Terms, Campaign/Automation/Reward paths that create Vouchers server-side keep working (null stays valid in the model).
   - Row: the types are the POS's (dine_in, pickup, delivery: what orders carry) not v1.1's Dine-in/Takeaway/Pickup; and v1.1's channel tie (`CH_TYPES`) doesn't apply since Usable at is fixed Mobile App (V9).
2. **`VoucherEligibility`'s removed-tier rule vs `MemberStanding`.** Read `app/Customer/Vouchers/VoucherEligibility.php` and `MemberStanding`; if a Voucher for a tier a Tenant has since removed behaves differently from v1.1 (v1.1 has no removed tiers), add a row; if not, nothing.
3. **Limits' defaults** (HITL 31; `docs/plans/customer-data-platform/hitl-details.md`): v1.1 line 25 starts a new Voucher with no per-member, total cap, daily cap or points. Compare our new Voucher's Limits defaults (`Edit.vue` form init); row or nothing.
4. **Points-to-voucher's Add Claimable Voucher** still opens /rewards/create; v1.1 opens the builder with Redeem with Points (`rewards-catalogue.html`). Row (V7 notes: decided to leave it), reason: Rewards' own create page carries the points price and stock.
5. **MemberRecord shows a paused Direct to Wallet copy as "expired"** (`notes-V11.md:30`; `MemberRecord` `copyUsable`). A bug, not a deviation: fix it (show it as paused, as the Wallet does) with a Pest test, unless it needs more than a small change; then record it in notes and the Log for the user.
6. **Rows 41 and 106** ("no Voucher has a code until HITL 108"; `notes-V12a.md:39`): HITL 108 is answered, but v1.1's Code column is the Voucher's own code, not a promo code. Rewrite the reasons.
7. **Voucher Name placeholder and Valid For's "Malaysian time."** (V1+V2 log): v1.1 `voucher-builder.html:262` has no placeholder; check our Voucher Name field and Valid For / Fixed Dates text for "Malaysian time."; follow v1.1 or add a row.
8. **openapi.json `info.version`**: `apps/cdp/resources/contracts/genie-mini-program-cdp/openapi.json` reads 0.18.0, as on main, while `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md` is at v0.28. Find how the version was set before (git log on both) and either raise it to match, regenerating per the repo's way (ContractTest), or leave it with the reason in notes.

## Tests
Pest: `tests/Feature/Vouchers/` (SaveVoucherRequest cases; find the file testing order types with `grep -rln order_types tests/Feature/Vouchers`), the Member page test for item 5. Vitest `resources/js/vouchers.test.ts`. Journeys `tests/ui/specs/journeys/vouchers.spec.ts` (a journey that creates a Voucher must now tick an order type). Runs: `pnpm test`, types, lint, `pnpm build`, journeys vouchers, `composer test` (only the 2 CheckDemoTenant arch failures expected).

## Not in V6
No migration. No consumer contract change (the engine's null = any stays).
