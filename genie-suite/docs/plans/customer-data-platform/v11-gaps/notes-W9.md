# W9 Vouchers: worker notes

Slice map: `slice-W9.md`. Plus VC-19 (six steps) and VC-20 (Limits as v1.1) from `vouchers.md`, Title Case on Voucher pages.

## Progress

- [x] VC-1 basis lines off (Performance.vue)
- [x] VC-3 ROI on discounted Vouchers only (VoucherPerformance::totals)
- [x] VC-4 Share of Uses
- [x] VC-5..8 Compare with (Measure.vue; useRate series)
- [x] VC-9 Status sort, VC-10 Type chip (Index.vue)
- [x] VC-11 Paused banner, VC-12 Reward profile rows, VC-13 Distribution links, VC-14 Delete Draft (Show.vue, VouchersController)
- [x] HITL 53 Repeat Orders on the Voucher page
- [x] VC-17, VC-18, VC-19, VC-20 builder (Edit.vue)
- [x] Title Case on Voucher pages
- [x] UI seed: voucherUses() in tests/ui/database.php (Lunch RM4 Off, weekly issues, 1 in 4 member orders used); vouchers.spec.ts six steps + Delete Draft; measure.spec.ts Compare with on the 4 voucher figure pages
- [x] deviations.md rows (10, W9)
- [x] checks: types, lint, pint, pest (132 + ChangeLog 22; Arch only the 2 known CheckDemoTenant), build, test:ui 571 passed

## Decisions

- VC-3: ROI per use: uses with discount > 0 give the sales (`discountedSales`), at every grain (point, part, total, per-Voucher read()).
- VC-5/8: per-point useRate from issuedTotals over the point's issued rows; overviewSeries keys issued/useRate/used/discount/sales/roi.
- HITL 53: the user's answer covered each Voucher's page, so Repeat Orders keeps counting uses there; deviations row (v1.1 counts users).
- VC-20: HITL 31 is built and enforced at hold time for app orders, so v1.1's Limits are followed in full. Kept: Copies per Member (cap_per_member, our issue cap) and Total Cap counts copies issued (tip says so) -> deviations rows citing HITL 31.
- VC-19 steps: Offer (name, type, details w/o min spend/items) / Eligibility (Who Can Use It fixed All Members, Eligible Items, Outlets, Order Types; no Usable at) / Schedule (Valid For, When It Can Be Used Any Time|Set Days and Times, one window, no Public Holidays) / Limits (Minimum Spend and Uses | Uses; Caps and Stacking; Availability) / Distribution (4 v1.1 cards, only Save to Catalogue choosable) / Review.
- VC-14: DELETE /vouchers/{voucher}/draft; refused unless Draft, never issued, no copies (test too), no offer issues, no Campaign (any status) or Automation names it. ChangeLog 'voucher.delete'.
- VC-12: profile.redeemed {rewards[{id,name,points}], redemptions (offer_issues issue_key reward:%), pointsSpent (PointEntry Redeem over copies)}.
- VC-13: distribution rows gain id + points; links when nav.campaigns / nav.vouchers.

- VC-14 header: Draft = [Delete Draft (if voucher.deletable)] [Continue Editing] [Activate] [Send to Test] [More w/o Edit]. ConfirmAction test-id delete-draft.
- Profile: Vouchers Issued hidden only when givenThrough is all 'reward' (v1.1 Claim with points); Redeemed In links /rewards when manages.
- Terms rows: v1.1 recordTerms order + Title Case, plus Valid (dates), Copies per Member.
- Builder: min spend optional (placeholder None), moved to Limits; items/outlets/order types to Eligibility; When It Can Be Used SegmentedSwitch (when ref); Distribution way ref (null for new -> must pick Save to Catalogue). Summary 5 rows; Eligibility row Not set until visited.
- Pest done: VouchersTest (delete draft x3), RewardsTest (VC-12/13), VoucherPerformanceTest (VC-3), Measure/Page/Stage/SendToTest updated. All pass.

## Signatures / line numbers

- Edit.vue dots: Eligibility '' until visited (new Voucher starts 1 of 5 set: Limits).
- Referral Vouchers Used stays empty in the UI seed: referral copies are issued as referrals() settles, today, so no later order can use them. Left open.
- Arch rule: Vouchers read Campaigns/Automations only via VoucherCarriers -> new `VoucherCarriers::name(int $voucherId): bool` (Campaign any status, Automation, AutomationRun); deletable() takes it.
- Show.vue Compare vouchers: `:max="COMPARE_COLORS.length"` (8 since W2) removed, so ComparePicker's default 4 (HITL 30) holds; the seeded 8th voucher exposed it (parity.spec Compare vouchers).
- Verifier round (coordinator): Repeat Orders on a Voucher's page counts users (last use per Member, `lastUses`), v1.1 wording + Users column; HITL 53 row removed from deviations; superseded line added in archive/hitl-closed.md (HITL 53 is there, not in hitl-details.md). Review's Schedule keeps case. usesTitle: 'Minimum Spend and Uses' only for discount; Bonus Points keeps Minimum Spend under 'Uses' (deviations row).
