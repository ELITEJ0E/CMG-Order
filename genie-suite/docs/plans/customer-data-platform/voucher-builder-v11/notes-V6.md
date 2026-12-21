# V6 notes

Map: `slice-V6.md`. Re-read both after a compaction, before code.

## Status
- [x] 1 Order Types: at least one (request, builder chips, review, draft state), row
- [x] 2 VoucherEligibility removed tier vs MemberStanding: row for the builder's removed tier; mismatch for the user
- [x] 3 Limits defaults: row (Uses per Member starts Unlimited; v1.1 starts at 1 in total)
- [x] 4 Add Claimable Voucher → /rewards/create: row
- [x] 5 MemberRecord paused direct copy: 'paused' status + Pest
- [x] 6 Rows 41 and "All Vouchers: Code…": reasons rewritten
- [x] 7 Name placeholder (none, as v1.1: nothing to do); "Malaysian time" only in Limits' Period tip: row
- [x] 8 openapi info.version → 0.28.0 (config/scramble-consumer.php, `php artisan scramble:export --api=consumer`)
- [x] rows check pass (all voucher rows), blank line at deviations.md:80 splits the table
- [x] tests: Pest, Vitest, types, lint, build, journeys, composer test

## Pointers
- SaveVoucherRequest `app/Customer/Vouchers/Http/SaveVoucherRequest.php`: rules 147-148 (order_types), messages ~300,
  voucherAttributes `$list('order_types')` ~405, draftState ~534 (choose_outlets precedent).
- VouchersController::draftState ~512 (reads `$voucher->draft`), types `resources/js/types/cdp.ts` VoucherDraftState ~905.
- Edit.vue (`resources/js/pages/Vouchers/Edit.vue`): form init 189, preview 637, summary orderTypesText 738,
  payload 978, template 1412 (checkboxes → ChoiceChips, as Tiers at 1355).
- voucherReview.ts buildMissing ELIGIBILITY_STEP ~174; reviewRows order types ~299.
- Draft.vue terms computed ~40 (choose_outlets → outlet_ids []).
- vouchers.ts ORDER_TYPES :29; termsText ~612.
- MemberRecord::wallet `app/Customer/Members/MemberRecord.php:255-261` (already 'held' for paused direct since V11);
  PointsTab.vue:116, members.ts:101, cdp.ts:275, components.css:2719.
- v1.1: voucher-builder.html:21 (all three by default for edit/copy), 25 (new: none; useN stays '1'), 168 (message),
  272 (chips), 310 (Review "None"); voucher-model.js:113 (a record with none lists all three).

## Calls
- Order types: a Voucher ticked for every type is stored null (any), as before, so the engine, the consumer API and
  the terms text keep one "any"; null opens with every type ticked (v1.1 voucher-model.js:113 does the same).
- Draft with none ticked: kept in the draft state (`no_order_types`, as `choose_outlets`), so it reopens with none and
  its page reads Not set; a draft with no key (saved before V6) is any, so every type.
- Order types as v1.1's chips (ChoiceChips, as Who Can Use It's Tiers), not checkboxes.
- Item 5: status 'paused' (label Paused) for a paused Direct to Wallet Voucher's copy, not 'held': it is out of the
  app's Wallet until resumed.
- Item 8: raise to 0.28.0, matching the prose contract (the spec tracked it until v0.18; never raised since, on main
  too). POS spec (0.6.0 vs prose v0.9) left: outside this plan.

## Log
- Item 1 built: request `order_types` required (nullable on a draft), every type → null; draft state `no_order_types`;
  Edit.vue ChoiceChips `order-type-*`; buildMissing; Review/Show/BuilderSummary via `orderTypesOf` (vouchers.ts).
  Journeys: each new Voucher ticks an order type at step 2 (vouchers.spec.ts, handoff.spec.ts `createVoucher`).
- Item 5 built: `MemberRecord::wallet` status order used, expired by its terms, paused, not usable → expired, held;
  'paused' in cdp.ts, members.ts ('Paused'), PointsTab `is-paused`, components.css (`var(--warn)`). Pest: new test in
  MemberProfileTest; DirectToWalletTest's paused case now expects 'paused'.
- Item 7: Voucher Name has no placeholder and v1.1's description (`voucher-builder.html:262`): nothing to do. Period's
  tip kept, with a row.
- Item 8: config/scramble-consumer.php 0.28.0, exported (only `info.version` changed), ContractTest 17/17.
- deviations.md: blank line in the table removed; rows added: "Voucher builder: Order Types", "Voucher builder: a tier
  the programme no longer has", "Voucher builder: Uses per Member on a new Voucher", "Voucher Limits: Period's tip",
  "Points-to-voucher: Add Claimable Voucher"; rewritten: "A Member's Points tab", "All Vouchers: Type", "All Vouchers:
  Code, Eligible Tiers and our own columns", "Campaign builder: the voucher hint" (reason only). Other voucher rows
  checked against the code: still true, kept.
- Left for the user: `VoucherEligibility` (via `ProgrammeTiers::of`) puts a Member with no recorded tier on the first
  tier, where `MemberStanding` places them by points (notes-V3.md); a Voucher for tiers and a Reward for the same tiers
  can disagree on such a Member. Not a v1.1 difference, so no row.
- Tests: Pest full 1950 (4 failed: 2 CheckDemoTenant arch, DemoTenantSeederTest flake, DirectToWalletTest paused, then
  fixed and rerun 15/15); MemberProfileTest 42/42; Vitest 148; types, lint, build; journeys vouchers + handoff 38/38.


## Verifier fixes
- Offer words as v1.1 `benefitText`: `resources/js/vouchers.ts` `discountTextOnly` (now takes the items, "the order" otherwise):
  ":amount off :target", ":percent% off :target[, up to :max]"; `discountText` docblock updated. Money stays `formatMoney`
  (RM 3.00). Cash, Bonus Points, line-level kinds, and `voucherCost` basis texts unchanged (":amount off" key still used
  there). lang/ms.json, zh_CN.json: old ":percent% off*" keys replaced by the new ones, ":amount off :target" and "the
  order" added. Updated assertions: voucherReview.test.ts (off Nasi Lemak, ITM-9), vouchers.spec.ts :39, :386, :429.
  Server side: no copy of the sentence in app/ (grep "% off" finds none); campaign/wallet texts are not this sentence.
- deviations.md: row added "Voucher offer: the money format" (none existed); citations fixed (Edit Terms: Locked Rules
  :89; Campaign builder: the voucher hint :449; A Member's Points tab data.js:7); that row's Paused note now says it covers
  a paused direct copy held on an open order (`app/Customer/Vouchers/Wallet.php:36`; there is no Consumer/Wallet.php).
- Pest (EligibilityChoicesTest.php): pre-V6 draft without `no_order_types` reopens with every type and Create works;
  Edit Terms on an issued Voucher with null order types saves name and cap_total, order_types stays null.
- Runs: Pest Vouchers dir + MemberProfileTest 270/270; Vitest 148; types, lint, build ok; journeys 38/38.
