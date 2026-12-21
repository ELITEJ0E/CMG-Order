# Slice V14: a stackable line-level Voucher used more than once on an order

*Planned 2026-12-14 from the user's answers ("Line-level rules" in plan.md, decision (b)).* Keep `notes-V14.md` beside this map: status, signatures and line numbers you need again, and each call with its reason. Re-read both after a compaction, before any code. Paths are under `apps/cdp/` unless they start with `docs/`.

## The requirement
With **Stackable** on (Limits, step 4), a Member may use a line-level Voucher (Buy 1 Free 1, Buy X Get Y, Free Item, Member Price, Bundle) **more than once on one order**: each use is its own hold on its own copy, takes one more set from the units the earlier uses left, and counts against Uses per Member, the daily cap per outlet and (for a Direct to Wallet Voucher's new copies) the Total Cap, as any use does. With Stackable off, once per order, as today. The builder warns when a repeatable deal could cost too much, in v1.1's style (`voucher-builder.html:211, 294`).

Example: Buy 1 Free 1 on Iced Milo (stackable), four Milos at RM 12 on one line, a Member with two usable copies: the first hold takes RM 12, a second hold of the same Voucher (asking for another use) takes another RM 12, a third is `not_enough_items` (or `voucher_all_held_on_order` with no copy left).

## Calls (made by the coordinator; change one only with a reason in notes)
1. **Line-level kinds only.** A whole-bill discount (Percentage, Amount Off), Bonus Points and Cash keep today's rules (cash already adds up). Applying "10% off" twice is not a deal anyone means.
2. **Additive, not breaking (contract v0.29):** the hold request takes an optional `another_use: true`. Without it, holding a Voucher again on the order still releases its holds there and holds it once (D6: the app re-prices by holding again). With it, and the Voucher stackable and line-level, the CDP keeps the Voucher's holds on the order and adds one. `another_use` on a Voucher that isn't both → `422 voucher_not_repeatable`. No copy left → today's `409 voucher_all_held_on_order` (catalogue) or `voucher_sold_out` (direct). Over the uses limit → today's `makeRoom` (oldest holds on other orders let go first), then `voucher_use_limit_reached`.
3. **Each further use takes the next whole set.** Not the averaged value `Order::less` leaves (`OrderLine::unitValue` averages `net` over an unchanged `qty`, so a second B1F1 on 4 × RM 12 would take RM 9). The k-th hold of a Voucher on the order works its deal on the units the earlier k−1 sets of the same Voucher took removed (replayed deterministically from the same lines, or tracked as units per line in `reservations.lines`: your design, with the invariants below), and on what other Vouchers' holds left (B1, as today).
4. **Free Item:** each further use needs the minimum subtotal again (k uses need k × `min_spend`, the free units not counted).
5. **Member Price keeps the dearest unit** until the Back Office's menu brings base prices (plan.md "Line-level rules": the base-price rule is the menu slice's).
6. **Direct to Wallet:** `another_use` may make a new copy (`VoucherHolds.php:166-169`, today `! $held->contains($orderId)`), under the Total Cap.

## Code map (from the exploration, HEAD 74f5f429)
- Hold: `app/Customer/Consumer/Http/HoldVoucherRequest.php:21-60` (add `another_use`), `VouchersController::hold` `:116-127` (docblock `:74-99` feeds openapi), `app/Customer/Vouchers/VoucherHolds.php::hold()` `:53-204`:
  - the release of same-Voucher holds: `:148-157` (`$stacked` leaves out the same `voucher_id` at `:154`);
  - uses check `:139-143` (`VoucherUses::notApplicable`), `makeRoom` `:159-161` (`VoucherUses.php:53-78`: counts open holds including this order's: with several same-Voucher holds on the order kept, check it counts them right);
  - copy pick `:163-175` (`$held` map, `:168` free copy, `:169` direct new copy, `:170` copy on another order);
  - work-out `:179-186` (`$left`, `takenOffLines` `:235-246`, `Terms::notApplicableOnLines`, `Terms::off`), create `:188-199`, unique violation → `voucher_already_held` `:201-202`.
- Data: `reservations` (`lines` jsonb `{line_id, discount}`), unique `reservations_one_hold_per_member_voucher` (one held reservation per copy: stays right, each use is its own copy). No per-order unique on vouchers (dropped in `2026_11_26_000012_voucher_limits.php:36`). Migration only if you store units per line and need a column (prefer the jsonb).
- Engine: `app/Customer/Vouchers/LineDeals.php` (B1F1 `:66-75`, BXGY `:77-105`, Free item `:107-112`, Member price `:114-126`, Bundle `:131-154`, `units()` `:161-175`, `answer()` `:214-225`), `OffTheOrder.php` (`spread`, `linesList`), `Terms::off` `:124-165`, `Order::less` `Order.php:33-46`, `OrderLine.php:35-46`.
- Completion and refunds need no change (each hold is its own copy): `ApplyPosEvent::confirm` `:282-318`, `useVoucher` `:325-335`, `settleVouchers` `:343-373`. Check, don't change.
- Wallet: `WalletVoucherResource.php:124-125` (`stackable` description: say it repeats for a line-level Voucher).
- Builder: `resources/js/pages/Vouchers/Edit.vue` Limits step: Uses per Member `:1520-1531`, Caps `:1535-1562`, `unbounded-notice` `:1563-1565`, Stackable `SwitchCard` `:1566` (`test-id="voucher-stackable"`). Warnings markup: `<p class="form-note form-note--warn" data-test="…"><IconAlertTriangle aria-hidden="true" />…</p>`. Review `voucherReview.ts:302`, Summary `BuilderSummary.vue:116-133`.

## The builder
- For a line-level kind, the Stackable card's description says it also repeats: "Can be used with other vouchers, and more than once, on the same order" (v1.1 has only the first half: a deviation row). Review and Summary: "Stackable" stays.
- Warnings, only when the deal can repeat (Stackable on, a line-level kind, Uses per Member unlimited or more than 1):
  - `repeat-share-notice`, Buy 1 Free 1 and Buy X Get Y at 40% or more off their units (share = get_qty × (get_percent or 100%) ÷ (buy_qty + get_qty); Buy 1 Free 1 = 50%): "Stackable at {share}% off its items: a large group order can use it again and again. Set a total cap or fewer uses per member." (adjust the words to the kit's tone; keep the 40% threshold, v1.1's).
  - `repeat-cap-notice`, the other three kinds, with no total cap: "Stackable with no total cap: a large group order can use it again and again." Don't show it beside `unbounded-notice` saying the same thing: one warning at a time, the more specific first.
  - Pure functions in `vouchers.ts` (e.g. `dealShare(terms)`, `repeatable(form)`), with Vitest.
- Prices: none yet (the Back Office's menu is a later slice); the warnings use only the deal's own numbers.

## Contract and docs
- Consumer contract `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md` → **v0.29** (header line 1; a new entry first in the newest-first list at `:40`, in v0.28's shape, ending "A field and a refusal added."): §3.5 `:295` ("Once per use, and once per order…"), `:306-313` (request, response, the stacking paragraph), `:315` (direct), `:282`, the error table `:509-513` (`voucher_not_repeatable`; add the missing `voucher_all_held_on_order` row too). `config/scramble-consumer.php` → 0.29.0 and `php artisan scramble:export --api=consumer`; ContractTest.
- ADR-041 (§1 amendment, dated): a stackable line-level Voucher repeats per use. `apps/cdp/CONTEXT.md` "Stackable" if it defines it.
- deviations.md: a row for the Stackable card's description on line-level kinds and the two warnings (v1.1 has neither).
- plan.md: the Log (the coordinator writes the Handoff).

## Tests
- Pest, engine (`tests/Feature/Vouchers/LineDealsTest.php`): k sets of each kind on hand-worked orders: B1F1 4 × RM 12 → 1200, 1200, then not enough; BXGY buy 2 get 1 on 6 units; Member Price on 3 units at different prices (dearest, then the next); Bundle two sets; Free Item with k × min_spend. Extend the property test: k sets never take more units than the lines have, each answer ≤ what is left, per-line answers non-negative and adding up.
- Pest, API (`tests/Feature/Consumer/VoucherLimitsTest.php` beside `:225`): `another_use` keeps and adds; without it holding again still replaces (D6, `VouchersTest.php:180`); not stackable or whole-bill → 422; no copy left → 409; uses per member counts the order's own holds (`makeRoom`), a hold on another order let go first; Direct to Wallet new copy under the total cap (`DirectToWalletTest.php`); completion confirms each, a void gives every use back (`GiveBackTest`); releasing one of two keeps the other.
- Vitest: `dealShare`, `repeatable`, the warnings' conditions.
- Journey (`tests/ui/specs/journeys/vouchers.spec.ts`, beside the Limits test `:467`): a Buy 1 Free 1 with Stackable on and unlimited uses shows `repeat-share-notice`; uses per member 1 hides it; Member Price with no cap shows `repeat-cap-notice`.
- Runs: `pnpm test`, `pnpm types:check`, `pnpm lint:check`, `pnpm build`, `composer test` (expected failures only the 2 CheckDemoTenant arch tests and the `DemoTenantSeederTest` flake), journeys `pnpm test:ui --project=journeys --no-deps specs/journeys/vouchers.spec.ts --reporter=line`.

## Not in V14
Base prices from the menu, menu price hints and checks, price-based warnings and Estimated Cost (the menu slice, when the Back Office's menu arrives).
