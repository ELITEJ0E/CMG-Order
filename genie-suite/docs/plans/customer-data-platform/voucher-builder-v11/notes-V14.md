# V14 notes (worker)

Map: `slice-V14.md`. Paths under `apps/cdp/` unless `docs/`.

## Status
- [x] Engine: units taken per set (OffTheOrder::took, Order/OrderLine::taking, LineDeals per kind, Terms::offLeft/minSpendMetFor)
- [x] Hold: `another_use` (request, controller docblock, VoucherHolds, VoucherUses outlet cap, Voucher::repeatsOnOrder)
- [x] Reservation lines keep units/worth; resource answers `{line_id, discount}` only (Reservation::discountLines)
- [x] Pest engine (hand-worked + property, LineDealsTest), Pest API (VoucherLimitsTest, DirectToWalletTest)
- [x] Builder: Stackable description, two warnings, vouchers.ts pure fns + Vitest, journey
- [x] Contract v0.29, scramble 0.29.0 + export, ADR-041, CONTEXT.md, deviations.md, wallet `stackable` description
- [x] Runs; Log entry in plan.md

## Signatures and lines (HEAD d76985b7)
- `VoucherHolds::hold(string $memberId, int $voucherId, string $orderId, Order $order, ?CarbonInterface $until = null)` (`:53`); release block `:148-157`; makeRoom `:159`; copy pick `:163-175`; work-out `:179-186`.
- `VoucherUses::notApplicable(Voucher, memberId, ?outletId, at)`; `makeRoom(Voucher, memberId, orderId, at)` counts every open hold of the member incl. this order's (right for kept holds).
- `LineDeals::work(Terms, Order)`, `units()` (row per line), `answer()`.
- `Terms::off(int|Order)`: line-level -> `LineDeals::work(...)->atMost(amountDue)`.
- Resource `VoucherReservationResource` `'lines' => $this->lines` (the only API reader of reservation lines; the other reader is `VoucherHolds::takenOffLines`).

## Calls on top of the map
1. **Storage: per line `{line_id, discount, units, worth}` in `reservations.lines`** (no migration). `worth` = what the units the set took (paid and free) were worth when worked; the next use's line is `qty - units`, `net - worth` (`Order::taking`), so it takes the next set at the units' real value, not `less`'s average. A line the set took units of but nothing off is kept with discount 0; the resource answers only discount > 0 as `{line_id, discount}` (contract unchanged). Menu-item discounts keep `{line_id, discount}`. A hold without `units` (none exist: line-level holds came on this unmerged branch) counts units 0, worth = discount.
2. **Which units are bought:** B1F1's bought unit and BXGY's bought units are the dearest left (ties in line order). So over k uses the free units are the cheapest ones (prices 1..6 -> 1, 2, 3 free), the merchant-safe reading of "the cheapest unit is free"; one use's discount is unchanged.
3. **All of an item's units taken -> `not_enough_items`** (item on the order, none left), not `no_eligible_items` (`LineDeals::onOrder`). Needed `OrderLine::hasQuantity` to allow qty 0 (validation still requires qty >= 1 on the wire).
4. **Outlet cap counts the order's own kept uses** (`VoucherUses::notApplicable(..., ?string $keptOn)`): it counts other Members' holds only, so without this k uses on one order would pass the cap.
5. **A lapsed same-Voucher hold is not an earlier use**: released with the others, its units free again.
6. **`another_use` refusal before every other check but 404** (`voucher_not_repeatable` right after the Voucher is found): it is a property of the Voucher, not of the order.
7. **Free item's k uses**: `Terms::minSpendMetFor(k, amountDue as sent, free worth of all k)`; the lines' reason first (`not_enough_items` before `min_spend_not_met`). Other kinds' min spend once, as call 4.
8. **`Terms::offLeft(order, left, use, freeBefore)`** is the one pure step the hold and the tests' `dealUses()` both call.

## Calls after the builder

9. The builder's two warnings stand in place of v1.1's Unlimited-uses one (one warning at a time, `limitsWarning`), below the Stackable card; deviations row "Voucher Limits: Stackable on a line-level Voucher, and its warnings". Show.vue's Terms row says the same as the card. Review/Summary still read only "Stackable" (no change).
10. Contract: the error table gains `voucher_all_held_on_order` (409, since v0.20, where it first appeared) beside `voucher_not_repeatable`; §6 unchanged (the per-line answer is unchanged in shape).

## Runs (2026-12-14)

- composer test: 1969 tests, 1965 pass, 1 skipped; failures only the 2 CheckDemoTenant arch tests and DemoTenantSeederTest (passes alone, 14/14).
- ContractTest 26/26 after the export. Vitest 25 files / 151. types, lint, build pass. Journeys vouchers.spec.ts 35/35.

## Fixes after the verifier (2026-12-14)

1. `limitsWarning` (`resources/js/vouchers.ts`): any repeatable line-level deal with no total cap shows `repeat-share` (share >= 40) or else `repeat-cap`; a total cap hides both (then null, or nothing since `unbounded` needs no cap too). Findings 1 and 2 are the one rewrite. Vitest in `vouchers.test.ts`; journey step in `vouchers.spec.ts` (uses back to 2, notice shows, set cap, gone); deviations.md row reworded (cap hides it; every repeatable line-level deal gets the no-cap warning).
2. Finding 3: `dealShare` returns null for a NaN or <= 0 percent (null stays "free", 100%); `Edit.vue` `dealNumbers` sends `NaN` for an empty percent in "% off" mode (as `:663` does). Vitest.
3. Finding 4: `VoucherHolds::keepsUnits` (a hold whose any line lacks `units`); such a same-Voucher hold is out of `$earlier`, so it is released with the others on `another_use`. Contract unchanged (it does not describe kept holds that way). Pest in `VoucherLimitsTest`.
4. Finding 5: `VoucherPerformance::uses()` selects `pos_order_id`; `salesOncePerVoucher` zeroes the order's sales on all but one use per (Voucher, order) (the use with the most discount carries it, so ROI keeps it). Every per-Voucher, trend, breakdown and Campaign-free figure reads `uses()`, so one place. Pest in `VoucherPerformanceTest`.
5. Finding 6 tests: `VoucherLimitsTest` (different stackable Voucher between two uses: 1200, 360, 1020; full refund gives both copies back), `LineDealsTest` (B1F1 property: k cheapest, floor(n/2)).
