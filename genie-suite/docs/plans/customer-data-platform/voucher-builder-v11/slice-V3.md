# Slice V3 map: Who Can Use It (Tiers, Segments), with V8, V9 and V1's leftovers

The worktree is `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`. P/ is the read-only prototype in the main checkout, `/Users/bx.chiew/dev/work/genie-suite/docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`. V1 and V2 are committed (`dc30ea31`). Read `plan.md` and `notes-V1V2.md` first.

## What to build

### 1. Who Can Use It (V3, group B)

**v1.1** (P/voucher-builder.html):
- :265-269: tabs of All Members, Tiers and Segments.
  - Tiers are chips of the programme's tier names. Ours come from the Tenant's loyalty programme, not v1.1's fixed four.
  - Segments are a tag combobox ("Add a Segment", "Search segments by name", each with "N members").
  - Under it, the hint "N members can use it today."
- :165-166: "Choose at least one tier." / "Choose at least one segment."
- :250, :308: the Summary and Review text ("Gold, Platinum members" / "Tiers: …" / "Segments: …").

**Stored:** new term columns on the Voucher, as a term (add them to `Voucher::TERMS`, and to `Terms` and its `toArray`).
- Suggested: `eligibility` (all | tiers | segments), plus `tier_codes` (json list) or `segment_ids` (json list).
- A customer-database migration under `apps/cdp/database/migrations/customer/`.
- Existing Vouchers are `all`.
- Don't run it on the dev database: tests only.

**Checked by the CDP:**
- **When the app holds a copy:** `App\Customer\Vouchers\VoucherHolds` (:81-99 call `termsOf($copy)->notApplicable(...)` and `VoucherUses::notApplicable`).
  - Add a `NotApplicable` case (e.g. `MemberNotEligible`) with its customer-facing message where the others have theirs.
  - A tier rule uses the Member's tier at the time of the hold.
  - A Segment rule uses the Segment's current members (`app/Segments/SegmentMembers.php` / `SegmentMembership.php`; find the "is this Member in it now" query).
  - Keep `Terms::notApplicable(Order, …)` free of DB access if it is today. Put the Member check where `VoucherUses` sits, or in a small class beside it.
- **When copies are issued:** `App\Customer\Vouchers\VoucherWallets::underMemberCap` (:220-245) leaves Members out and counts them. Do the same for Members outside the rule, so they're never given a copy they can't use. Find each caller (Campaign broadcast, Automation, Reward exchange, Send to Test Members: test copies skip the rule) and check how "left out" is counted and reported. Follow ADR-041 §4's wording for the per-Member cap.
- **The consumer API:** a Reward whose Voucher a Member isn't eligible for (`app/Customer/Consumer/`, the reward shop) shows as not available to them. Check `ShopRewardResource` and the exchange path; follow how sold out is done.

**The member count hint:** "N members can use it today" from live data. Use the Tenant's members by current tier, or the Segment's last-run member count, summed (v1.1 sums Segments too, :248).

### 2. Usable at (V9, from C7; product decision PD-2 in `../product-decisions.md`)

- **v1.1** (:270-276): a "Usable at" section of channel cards.
- **Ours:** the same section with one card, "Mobile App", picked and fixed (not clickable), with a short line saying Vouchers are used in the Mobile App.
- **Review:** the row becomes "Order Types and Usable at", reading e.g. "Dine-in, Pickup on Mobile App".
- **Stored:** nothing.

### 3. Copies per Member (V8, from C3: follow v1.1)

- Drop the field from the builder's Caps and Stacking (`Edit.vue`, the Limits step).
- A stored Voucher that has one keeps the field, as Bonus Points' Minimum Spend does (V1's pattern in `Edit.vue`).
- The server still enforces stored values.
- deviations.md row "Voucher Limits: Copies per Member": narrow it to a stored Voucher's value.

### 4. V1's leftovers (prototype first)

- The Voucher Name field has no placeholder (v1.1 :262). Remove "e.g. RM5 off tea time".
- Valid For's description is v1.1's exactly: "Counted from the day a member gets it, or fixed dates." Drop " Malaysian time.".
- Tests for the two V1 test gaps:
  - a stored Voucher with 45 days shows a picked "45 Days" tab;
  - a stored Bonus Points Voucher with a Minimum Spend keeps the field.

  Use Pest for the props where possible, and the journey for the UI.

### 5. deviations.md

- Row "Voucher builder: Eligibility": rewrite it. Who Can Use It is now as v1.1. What's left is Usable at (fixed to Mobile App, PD-2), and Eligible Items and Outlets as typed IDs (V5 will rework those).
- Add a row for Bonus Points' "Applies To". v1.1 puts an item picker on the Offer step (P/voucher-builder.html:226-227); ours is Eligibility's Menu Item IDs. The reason is the same as V5's: no item names. Keep it short.

## Files and tests

- `apps/cdp/resources/js/pages/Vouchers/Edit.vue`: Eligibility around :709-747, Limits around :802-860. Line numbers moved in V1, so grep.
- `apps/cdp/app/Customer/Vouchers/`: `Voucher.php` (`TERMS` :65), `Terms.php`, `NotApplicable.php`, `VoucherHolds.php`, `VoucherWallets.php`, `Http/SaveVoucherRequest.php`, `Http/VouchersController.php` (the props for tiers and Segments).
- `apps/cdp/resources/js/types/cdp.ts`.
- Tests:
  - `tests/Feature/Vouchers/VouchersTest.php`, `VouchersV2Test.php`;
  - `tests/Feature/Consumer/VouchersTest.php`, `VoucherLimitsTest.php` (the hold refusal);
  - the issue tests (find the ones covering `underMemberCap`);
  - `tests/ui/specs/journeys/vouchers.spec.ts`.
- The consumer contract `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md`: add the new not-applicable reason and its meaning, and bump its version line in the file's own style. The OpenAPI file has a test that fails when stale: regenerate it as its README says.

## Checks

- Pint.
- `pnpm types:check`, `pnpm lint:check`, `pnpm test`.
- `composer test` (the whole CDP suite; 2 CheckDemoTenant architecture failures were already on main).
- `pnpm test:ui --project=journeys --no-deps specs/journeys/vouchers.spec.ts`.

Don't start or stop the dev servers, and don't migrate the dev database. Keep `notes-V3.md` beside this file, and read it and this map after a compaction.
