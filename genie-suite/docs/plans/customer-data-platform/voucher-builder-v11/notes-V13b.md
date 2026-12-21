# V13b notes (worker)

Read slice-V13.md (V13b part) and this after a compaction, before any code.

## Status
- [x] vouchers.ts: types/names/filter, discountText per line kind (dealText), dealSet, dealItems, walletTerms/termsText min spend
- [x] voucherCost.ts per use null for line kinds, per-kind basis (itemNames 3rd arg; EstimatedCost `item-names` prop)
- [x] voucherReview.ts: buildOffer, buildMissing (v1.1 errList via dealMissing), minSpendStep, DEAL_FIELDS, reviewRows
- [x] Dropdown: searchPlaceholder, allowNew ("Use “x”", test id `${testId}-new`), search matches the group
- [x] Edit.vue: tiles (keys = kinds, no disabled), form fields (deal_items, get_item, buy_qty, get_qty, get_kind, get_percent, deal_price_ringgit), `v-else-if="lines"` section, preview, payload, STEP_OF, stepOf(min_spend) dynamic, Eligible Items hidden, summary rows
- [x] BuilderSummary limits (no Min. for line kinds), Show.vue terms (Items = dealItems, no Minimum Spend), Draft.vue get_kind NaN
- [x] changes.ts words + fields
- [x] server: SaveVoucherRequest::draftState get_kind + VouchersController::draftState + TS VoucherDraftState
- [x] Vitest resources/js/vouchers.test.ts (10)
- [x] Pest (VoucherDraftsTest: draft get_kind), journeys (line-level Vouchers: one per type; Bonus points journey retitled)
- [x] docs: deviations rows 78 and 79 rewritten (Minimum Spend only for money off is v1.1's own `minSpendAsked`: no row)
- [x] runs: composer test 1943/1947 (2 CheckDemoTenant arch + DemoTenantSeederTest, which fails only in parallel: shared warehouse marts, passes alone), pnpm test 138, types, lint, build, journeys vouchers 31

## Test ids (Edit.vue Offer step)
kind-<kind> tiles; deal-item (Dropdown), buy-qty, get-qty, get-item, get-kind (SegmentedSwitch), get-percent,
min-subtotal, deal-price, bundle-items (TagCombobox).

## Calls (mine, on top of the map)
- lang/ms.json and zh_CN.json carry no Voucher builder keys: no locale edits.
- Single-item pickers = form kit Dropdown (v1.1's single renderItemPicker is a dropdown trigger), with new allowNew and
  searchPlaceholder; search now also matches group headings (all Dropdowns).
- One `deal_items` list in the form; single kinds send `deal_items.slice(0,1)`; Bundle uses TagCombobox.
- BXGY At a Discount with empty percent: preview get_percent NaN; draft keeps it (draft.get_kind).
- Free item's Minimum Subtotal binds min_spend_ringgit, on the Offer step; not a Limits/summary row; not in wallet terms.
- Locked Rules summary: no Items / Minimum Spend for line kinds (v1.1 `norm`); Show Terms: Items = dealItems, no Min Spend.
- Estimated Cost: Depends on the order, per-kind basis (no menu prices, HITL 106).

## Verifier fixes
1. components/form/Dropdown.test.ts (6 tests: no Use row by default, allowNew offers and emits, case-insensitive, heading match, placeholder).
2. Dropdown.vue search input aria-label is always "Search :name"; placeholder stays a placeholder (tested).
3. Edit.vue two wrapped Buy X Get Y rows: `gap-y-3.5` (14px, v1.1 `.frow` gap). Other kinds have no wrapped rows (single stacked fields).
4. Dropdown.vue and TagCombobox.vue `typed`: compares value/label case-insensitively on the trimmed text; a test in each.
5. voucherReview.ts:156 and journey (vouchers.spec.ts:21): "Enter a voucher name." (server has no such message; grep found only these).
6. changes.test.ts: 2 tests (V13 fields, create and edit). Journeys: Free item with empty Minimum Subtotal, Review error state (Member price), stored Member price Edit Terms and save (not run: Keycloak down; types pass).
7. deviations.md: Voucher Type row (Buy 1 Free 1 same item only), Eligibility row (Terms tab items by ID), new row "Form kit: hints and "Optional"".
