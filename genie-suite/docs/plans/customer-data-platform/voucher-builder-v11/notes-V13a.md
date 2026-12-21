# V13a notes (worker)

Read slice-V13.md (V13a part) and this after a compaction, before any code.

## Status
- [x] migration `database/migrations/customer/2026_12_13_000001_vouchers_line_level.php` (tests only; not run on dev)
- [x] VoucherKind, OrderLine, Order (less with byLine, hasQuantities), OffTheOrder, LineDeals, Terms (off, notApplicable, notApplicableOnLines), NotApplicable
- [x] Voucher (props, TERMS, casts, terms, termsSoFar, type), Reservation lines
- [x] VoucherHolds (lines_required for line kinds, B1 left order + recheck, store lines), Wallet discount null without quantities
- [x] consumer requests/resources/controller docs
- [x] SaveVoucherRequest
- [x] TS types + voucherKindLabel
- [x] contract v0.28, openapi, ContractTest
- [x] docs: ADR-041 §1 amendment, deviations (row 78 + new "Line-level Vouchers at checkout"), CONTEXT.md (Line-level Voucher), hitl-details §27, DiscountType docblock
- [x] tests: `tests/Feature/Vouchers/LineDealsTest.php` (new, unit-style + property), VouchersV2Test (hold per kind), Consumer/VoucherLimitsTest (B1), Consumer/VouchersTest (line_id checks, Wallet), Vouchers/VouchersTest (save, messages, DB check), VoucherDraftsTest (draft)
- [x] runs: composer test 1942 (1939 passed, 2 expected CheckDemoTenant arch failures, 1 skipped); pint; pnpm test 128; types, lint, build clean; journeys vouchers 26

## Calls (mine, on top of the map)
- Migration dated `2026_12_13_000001` so it sorts after V12a's `2026_12_13_000000` promo codes.
- B1 recheck after the stack is `Terms::notApplicableOnLines($left)` (line reasons only), not the whole `notApplicable($left)`: min spend is on the subtotal before Vouchers, and whole-bill stacking must not change.
- `nothing_off` covers any line kind whose answer is 0 (a B1F1 or Free item whose unit is already worth 0 too), not only Member price and Bundle.
- `lines` answer lists only lines something comes off, in order-line order. Item discounts answer `lines` too (spread by net, largest remainder); whole-bill discount, cash and bonus points answer `null`.
- A line kind with no quantities: `Terms::off` is 0, the Wallet's `discount` is null and `applicable` is judged without the line checks; the hold refuses `lines_required`.
- Free item with no lines: min spend checked against the whole `amount_due` (the free unit unknown).
- Bundle draft may hold 1 item (DB and request); Create needs 2..20.
- The Wallet does not answer per-line `lines` (only the hold).
- `Voucher::type()` returns the kind value for line kinds.
- Free item `min_spend` is optional (v1.1 "Minimum Subtotal (RM, optional)"); null saves as 0.
- The rounding rule: a unit is `min(unit_price, intdiv(net left, qty))`; BXGY percent `intdiv(value * pct, 100)` per unit (down); Bundle and item discounts spread by largest remainder, ties to the earlier line; a cap at `amount_due` re-spreads.

## Verifier's findings (fixed after the first report)
- Contract §3.5: "once per use, and once per order" (a second hold of the same Voucher replaces its hold; VoucherHolds' `$stacked` leaves out the same `voucher_id`).
- Kept: a stackable bonus points Voucher on `menu_item_ids` held after a discount that left its items nothing is refused `no_eligible_items` (it used to hold, earning nothing). Said in the v0.28 entry and §3.5 item 2; test in BonusPointsTest.
- Hold tests: whole-bill 10% and Member price stacked both ways (300/300, 300/270), and a released hold leaves its lines whole (VoucherLimitsTest).
- Migration `down` refuses before changing anything while a line-level Voucher is issued or held by `member_vouchers`, `offer_issues`, `rewards`, `content_items` or `voucher_cap_alerts` (a RuntimeException naming each); otherwise it deletes every line-level Voucher (promo codes cascade). Test in Vouchers/VouchersTest (round trip, as V4's).
- Contract: a discount on menu items is spread over its lines by `net`, largest remainder, ties to the earlier line (§3.5 item 2, §6.2, v0.28 entry). `types/cdp.ts`'s `VoucherKind` docblock is above its type again.
- Seen, not mine: `OfferShown.voucher` in `types/cdp.ts` has two docblocks (pre-existing).

## Signatures
- `OrderLine(string $lineId, string $itemId, int $net, ?int $qty = null, ?int $unitPrice = null)`; `hasQuantity()`, `unitValue()`, `less(int $off)`.
- `Order::less(int $discounts, array $byLine = [])`, `Order::hasQuantities()`.
- `OffTheOrder(int $total, ?array $lines = null)`; `nothing()`, `spread(int, array<string,int>)`, `atMost(?int)`, `linesList()`.
- `LineDeals::notApplicable(Terms, Order)`, `LineDeals::work(Terms, Order)`, `LineDeals::freeUnitValue(Terms, Order)`.
- `Terms::off(int|Order): OffTheOrder`, `Terms::discount()` = `off()->total`, `Terms::notApplicableOnLines(Order)`.
- `Terms` named params: `dealItemIds, getItemId, buyQty, getQty, getPercent, dealPrice` (default null).
- `HoldVoucherRequest::lineRules()` shared by `WalletRequest`.
- `SaveVoucherRequest::MAX_BUNDLE_ITEMS = 20`; private `dealRules()`.

## For V13b
- Request fields: `deal_item_ids` (list), `get_item_id`, `buy_qty`, `get_qty`, `get_percent` (null = free), `deal_price` (sen). Errors (keys and v1.1 words): `deal_item_ids` "Choose the item to buy." (B1F1, BXGY) / "Choose the free item." / "Choose an item." (Member price) / "Choose at least 2 items for a bundle."; `get_item_id` "Choose the item they get."; `buy_qty`, `get_qty` "Enter a quantity of 1 or more."; `get_percent` "Enter a discount between 1% and 99%."; `deal_price` "Enter a member price above RM 0." / "Enter a bundle price above RM 0."; free item `min_spend` "Enter an amount of RM 0 or more.". The server drops what a kind does not use.
- TS ready: `VoucherLineKind`, `VoucherKind`, `VoucherTerms` six fields, `voucherKindLabel`; `Edit.vue`'s `Tile` already includes the five; its preview sets the six fields null (placeholder to wire).
- Still to do in TS: `voucherTypeOf` / `VOUCHER_TYPES` / `voucherTypeName` (`resources/js/vouchers.ts:190-222`) know no line kinds (a line voucher reads "Amount off"); the server's `Voucher::type()` already returns the kind value. The All Vouchers type filter, `changes.ts` field labels, the review summary and Show.vue's terms need the six fields.
- Deviations row 78 says the five stay greyed "until V13b opens them": V13b rewrites it.
