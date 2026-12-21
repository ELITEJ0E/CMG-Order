# V5 notes (worker)

Read slice-V5.md and this after a compaction, before any code.

## Status
- [x] server: KnownItems, choices prop, audience archived flag, SegmentMembers docblock, draft `choose_outlets`
- [x] TS types (VoucherChoices, segments archived, VoucherDraftState.choose_outlets)
- [x] TagCombobox groups + "Use “X”" (allowNew)
- [x] OutletChecklist extracted from OutletFilter; OutletPicker
- [x] Edit.vue: Eligible Items, Outlets mode + picker, Bonus Points' Applies To, Not run yet note + option subs
- [x] texts: review Outlets (voucherReview.outletsText), BuilderSummary outletTotal, offer names (discountText itemNames)
- [x] docs: deviations rows 77 (Eligibility) and 94 (Applies To) rewritten, new row 95 (an item or outlet no order carries)
- [x] tests: EligibilityChoicesTest (5), WhoCanUseTest (archived + never run), VoucherDraftsTest exact arrays, VoucherPageTest; Vitest voucherReview + TagCombobox.test.ts (items + outlets)
- [x] journey: new V5 test (item pick, Choose Outlets error, outlet pick, Review + Terms); Bonus Points test picks Applies To (ITM-LAUNCH via Use “X”)
- [x] runs (below)
- Item 7 of the map (Voucher Name no placeholder, Valid For, tabs wrap): checked, nothing to build; the journey asserts no placeholder.

## Calls (mine, on top of the map)
- Choose Outlets with none ticked is `outlet_ids: []` in the builder's preview/payload; All sends null. Save as Draft keeps
  that mode in `vouchers.draft.choose_outlets` (column stays null = all), as V4 kept an unfinished When. Draft.vue reads
  it as `outlet_ids: []`, so its Review row says None and is missing.
- The Outlets error shows at once once the picker was changed (v1.1 `refreshOutletUi`), else after Continue.
- "Use “X”" row: after the matches, whenever the search is no option's ID or label exactly (not only when nothing
  matches: ITM-1 beside ITM-10 must still be addable). Same in OutletChecklist (`allowNew`, emits `add`).
- Search placeholder for items: v1.1's "Search items or categories" (search matches the category heading too).
- Hints: none chosen → "All menu items."; some → "It comes off these items' lines only." / bonus "The bonus is on these
  items' share of the order."
- `maxOutlets` / `maxMenuItems` props dropped (no hint names the counts); the server still caps 50 / 200.
- Eligible Items and Outlets sections lose "Optional" (v1.1's tsec has none).
- Segment option sub: Archived / Not run yet / N members; `SegmentMembers::counted(array $alsoIds)` now returns archived
  ones too with `archived` and last run's count.
- Uncategorised items come first in KnownItems and in TagCombobox's groups (no heading), then categories.

## Verifier round 1 (fixes and calls)
1. Bonus Points' Applies To: `bare` dropped, so its label shows under Points Multiplier as v1.1's; the journey asserts it.
2. Caps raised: `SaveVoucherRequest::MAX_OUTLETS` 500 and `MAX_MENU_ITEMS` 2000, enough for any Tenant's whole list,
   so Select All always saves (v1.1's sample has 78 outlets); only a runaway request is refused. Test: 78 outlets and
   250 items save, MAX_OUTLETS + 1 is refused (EligibilityChoicesTest).
3. deviations.md row "Voucher builder: Segments in Who Can Use It" (Not run yet, Archived, the haven't-run warning).
4. Call: Edit Terms' Locked Rules (issued) lists Outlets by ID/name, not "All outlets" / ":count of :total outlets":
   there the builder offers no choices (`choices` null once terms are fixed), so no total is known; a list says
   exactly what is fixed. "All outlets" still shows for null.
5. Call: the analytics Outlets filter's search now clears when its popover closes (OutletChecklist owns the query and
   unmounts with the popover); before V5 it was kept. Accepted: each opening starts from the whole list, as the
   builder's picker does. Pinned in OutletFilter.test.ts.
6. Widths: `.outlet-trig` is `display: inline-flex; align-self: flex-start` (`.dd-trig` is `display: flex`, which
   filled the field), min 290px as v1.1's `.outlet-pill`; the builder's popover gets `.outlet-choose`, 380px as v1.1's
   `.fx-dimp`, max `calc(100vw - 24px)` from `.filter-pop`. The analytics filter keeps 280px. The journey asserts
   290-400px for the trigger and 380 for the popover at 1440, and both inside 390 on a phone.
7. Migration `database/migrations/customer/2026_12_12_000002_index_order_line_items.php`: index on
   `pos_order_lines (tenant_id, item_id, category_id)` (plain, as every migration here; not concurrently). KnownItems
   reads the items by a recursive CTE stepping item to item (as OrderLedger::valuesOf), then min(category_id) per item
   from the same index. EXPLAIN on the test DB (500k lines inserted in a rolled-back transaction): every scan is an
   Index Only Scan on the new index; the old group-by was a parallel seq scan (24ms vs 0.2ms warm). Not migrated on the
   dev DB: it needs `php artisan migrate` there.

Round 1 also: VouchersTest's "too many outlets" dataset now sends MAX_OUTLETS + 1.
Round 1 runs: composer test 1858 tests, 1855 pass, the 2 known CheckDemoTenant arch failures, 1 skipped; pint clean;
pnpm test 21 files 121 tests; types, lint, build clean; journeys vouchers 25 pass.

## Signatures
- `App\Customer\Orders\KnownItems::all(): list<array{id, name, category: ?string}>` (a loose index scan over `pos_order_lines_tenant_id_item_id_category_id_index`).
- `VouchersController::choices(?Voucher, KnownItems, KnownOutlets)`; prop `choices` (null once termsFixed).
- `SegmentMembers::counted(array $alsoIds = []): list<{id, name, members: ?int, archived: bool}>`.
- TS: `VoucherChoices`; `VoucherBuild.names?`; `outletsText(ids, names)` in voucherReview.ts; `discountText(terms, itemNames = {})`.
- Components: `components/list/OutletChecklist.vue` (props options, picked, testId, rowTestId, allowNew; emits pick, add,
  done; slots actions, count); `components/form/OutletPicker.vue` (v-model string[], options, invalid, testId).
  TagCombobox: `allowNew`, groups.

## Results
- composer test: 1857 tests, 1854 pass, 2 fail (the known CheckDemoTenant arch pair), 1 skipped.
- pint: fixed VouchersController formatting only.
- pnpm test: 21 files, 120 tests pass (new: TagCombobox.test 6 for both pickers, OutletFilter.test 2, voucherReview +2).
- types:check, lint:check, build: clean.
- journeys vouchers: 24 pass.
- Consumer contract unchanged (stays v0.26): no consumer API touched.

## Open
- The index migration is not run on the dev DB.
- The Voucher page's Terms tab lists Items and Outlets by ID (names are IDs until the POS sends them).
