# Slice V13 (group C8) with B1: the five line-level types, the CDP side

Worktree `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`, branch `feature/cdp-voucher-builder-v11`. Paths are under `apps/cdp/` unless they start with `docs/` or `P/` (the read-only prototype, `docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`; never edit). Read `plan.md`, `voucher-types.md` §1.2, §2.5-2.9, §5-6 (the analysis this map builds on) and `notes-V3.md` first.

**Line numbers moved.** V7, V11, V4, V5 and V12 land before this slice and edit `Edit.vue`, `Terms.php`, `SaveVoucherRequest.php` and the contract. The numbers below are from `c673aed7` + B2: find each place by its **anchor** (the quoted text), not its number.

**Split in two**, each its own builder and commit:
- **V13a: terms, engine, contract and B1.** The server takes, stores, checks and answers the five kinds; the builder shows nothing new yet. Done when the Pest suite and the regenerated OpenAPI pass.
- **V13b: the builder.** The Offer step's five tiles, their fields, texts, Summary/Review, Change Log, All Vouchers' Type filter, Estimated Cost, journeys and deviations. It starts from V13a's committed server and TS types.

## The requirement

- **v1.1:** five more types can be chosen, with their own fields, texts and checks: Buy 1 Free 1, Buy X Get Y, Free Item, Member Price, Bundle.
- **Applying them:** the CDP works out each from the app's order lines. The new consumer contract version takes each line's `line_id`, `qty` and `unit_price`, and the hold answers what comes off each line.
- **No lines, no hold:** a hold of a line-level Voucher sent with no lines, or with lines missing `qty` / `unit_price`, is refused with a clear reason.
- **B1:** stacked discounts take from what is left of each line, not from the full line again.

## v1.1 lines (P/voucher-builder.html unless named)

| Type | Fields (benefitForm) | Checks (`errList` step 0) | Text (`benefitText` :117) |
|---|---|---|---|
| Buy 1 Free 1 | :213 `Item` (single, no category), hint "The free one is the same item." | :152 "Choose the item to buy." | "Buy one {item}, get one free" |
| Buy X Get Y | :214-217: `Buy (Qty)` + `Of Item` (item or category), `Get (Qty)` + `Of Item`, tabs `Free` / `At a Discount`, then "Discount on the Items They Get" (%) | :153-155: "Enter a quantity of 1 or more." (each qty), "Choose the item to buy.", "Choose the item they get.", "Enter a discount between 1% and 99%." | "Buy {n} × {item}, get {m} × {item} free" / "… at {pct}% off" |
| Free item | :218-219: `Free Item`, `Minimum Subtotal` (Optional, placeholder "None"), hint "Before tax and service charge, not counting the free item." | :156-157: "Choose the free item.", "Enter an amount of RM 0 or more." | "A free {item}[ with a subtotal of RM {min} or more]" |
| Member price | :220: `Item`, `Member Price` (RM), hint "Menu price: RM {p}" | :161-162: "Choose an item.", "Enter a member price above RM 0.", "Member price must be below menu RM {p}." | "{item} for RM {price}[ (usually RM {menu})]" |
| Bundle | :225-228: `Bundle Price` (RM), hint "Usual price: RM {sum}", `Items Included` (multi picker, "Add Item", "Search items or categories") | :159-160: "Choose at least 2 items for a bundle.", "Enter a bundle price above RM 0.", "Bundle price must be below usual RM {sum}." | "{a} + {b} for RM {price}[ (usually RM {sum})]" |

**Defaults** (:21): `buyQty 2`, `getQty 1`, `getKind 'free'`, `getPct 50`.

**What every line-level type shares:**
- **No Eligible Items:** `ITEM_TYPES` :102, :270.
- **No Minimum Spend in Limits** (`MONEY_OFF` :245, :288). Free item's Minimum Subtotal is on the Offer step.
- **Review** "Voucher Details" = "{type}, {benefitText}" (:307).
- **Wallet card** benefit = `benefitText` (:443-447).
- **Tile texts** are `P/voucher-data.js:23-30`. Ours already match them (`Edit.vue` `const types = computed`).
- **Estimated Cost:** `P/voucher-data.js:339-345` uses menu prices, which we lack.

## V13a: terms, engine, contract, B1

### Migration
`database/migrations/customer/<date>_vouchers_line_level.php`: date it the day you build, after the newest file in the folder. Follow `2026_12_10_000000_vouchers_who_can_use.php`'s style.
- **`vouchers.kind`:** the check `vouchers_kind` (last set in `2026_11_26_000013_bonus_points_vouchers.php:30`) gains `buy_1_free_1`, `buy_x_get_y`, `free_item`, `member_price`, `bundle`. Each fits the column's 15 characters.
- **New nullable columns:**
  - `deal_item_ids` jsonb: Buy 1 Free 1's item, Free item's, Member price's, BXGY's buy item, each a 1-item list; Bundle's 2+ items.
  - `get_item_id` string(100), `buy_qty` and `get_qty` smallint, `get_percent` smallint (null = free): BXGY's.
  - `deal_price` integer, in sen: Member price, Bundle.
- **Check `vouchers_line_deals`:** each kind has exactly its columns; the five have null `discount_type`/`amount`/`percent`/`max_discount`/`points_multiplier`/`menu_item_ids`; `min_spend` = 0 except for `free_item`. The discount, cash and bonus kinds have all six new columns null.
- **`reservations.lines`** jsonb null: `[{line_id, discount}]`, what a hold took off each line.

### Code
- **`app/Customer/Vouchers/VoucherKind.php`:** the five cases, each with a docblock. Add `takesOffLines(): bool` (true for the five) and `offTheBill(): bool` (all but Cash and BonusPoints).
- **`Voucher.php`:**
  - The `@property` lines.
  - `TERMS` (anchor `public const array TERMS`): add the six columns.
  - `casts()`.
  - `terms()` (anchor `public function terms(): Terms`).
- **`Terms.php`:**
  - New constructor params: named, defaulting to null.
  - **`withDays` (anchor `public function withDays`) lists every param by position: add the new ones there too.**
  - `toArray()` and its `@return` shape.
- **`Order.php`:**
  - Lines become `list<OrderLine>`. New `final readonly class OrderLine { string $lineId; string $itemId; int $net; ?int $qty; ?int $unitPrice }`.
  - `netOf` reads them.
  - Add `hasQuantities(): bool` (every line has `qty` and `unitPrice`).
  - **B1:** `less(int $discounts)` (anchor `public function less`) becomes `less(int $discounts, array $byLine = [])`, where `$byLine` is `line_id ⇒ sen`. It lowers `amountDue` as today, and also each line's `net` by its own entry (never below 0).
- **The answer:** new `OffTheOrder` (readonly: `int $total`, `?array $lines` as `line_id ⇒ sen`, null when off the bill as a whole).
  - New `Terms::off(Order): OffTheOrder`. `discount(int|Order)` (anchor `public function discount`) stays, as `off()->total`, so Wallet and every other caller keep working.
  - Item discounts (`menu_item_ids`, Percentage / Amount off) now answer `lines` too. Work out the total as today, then spread it over the eligible lines by their remaining net. Use the largest remainder, ties in line order, so today's totals (and tests) don't change.
- **Per kind** (a new `LineDeals` class beside Terms; pure, no DB access, as `Terms` is):
  - **A unit's value** = min(`unit_price`, intdiv(remaining `net`, `qty`)).
  - **Buy 1 Free 1:** at least 2 units of the item; the cheapest unit is free.
  - **BXGY:** the cheapest `get_qty` units of the get item are taken first. Then `buy_qty` more units of the buy item are needed from the rest. Each get unit's discount is its value, or floor(value × `get_percent` / 100).
  - **Free item:** the cheapest unit of the item is free. The minimum subtotal is checked against `amountDue` less that unit's value.
  - **Member price:** one unit, the dearest. Discount = value − `deal_price`.
  - **Bundle:** the cheapest unit of each item. Discount = Σ values − `deal_price`, spread over those units' lines by value (largest remainder).
  - **Every kind:** one application per use; total capped at `amountDue`, then spread again if the cap cut it.
- **`Terms::notApplicable`** (anchor `public function notApplicable`):
  - `$discount` becomes `$this->kind->offTheBill() && ! cash`, so **NotWithPromotions** also covers the five.
  - **Free item:** MinSpendNotMet is checked against `amountDue` less the free unit.
  - **When lines with quantities are sent**, the five's checks are:
    - none of the Voucher's items on the order: `NoEligibleItems`;
    - too few units, or a Bundle item missing: new **`NotEnoughItems`** (`not_enough_items`);
    - a Member price or Bundle that would take nothing off: new **`NothingOff`** (`nothing_off`).

    Add both cases to `NotApplicable.php` with docblocks.
  - **With no lines** (the Wallet before checkout), these checks are skipped, as `Order`'s docblock says, and the Wallet's `discount` is null for the five.
- **`VoucherHolds::hold`:**
  - Anchor `// A discount on menu items is worked out on their lines`: also refuse a line-level kind with lines null or `! hasQuantities()`. Use the same **`422 lines_required`**, with a detail naming `line_id`, `qty` and `unit_price`.
  - **B1:** anchor `'discount' => $voucher->termsOf($copy)->discount($order->less(`. Build `$left = $order->less(sum, merged byLine of $stacked->pluck('lines'))`. Then check `notApplicable($left, …)` again: a reason refuses the hold, and the transaction rolls back the releases. Store `off($left)` as `discount` + `lines`.
- **`Reservation.php`:** a `lines` `@property` and an array cast.
- **`Consumer/Http/HoldVoucherRequest.php`** (anchors `'lines.*.item_id'`, `public static function lines`):
  - Lines gain `line_id` (required, string ≤100, distinct), `qty` (nullable integer 1-1000) and `unit_price` (nullable integer 0-100000000).
  - The docblocks say a line-level Voucher needs `qty` and `unit_price`.
  - `lines()` returns `OrderLine`s.
- **`WalletRequest.php`:** the same rules.
- **`Consumer/Http/VouchersController.php:64`:** the `RespondsWithProblem` `lines_required` text.
- **`VoucherReservationResource`:** `lines` (`[{line_id, discount}]` or null), with its docblock.
- **`WalletVoucherResource`, `ShopRewardResource`:** the six term fields. The `kind` docblocks list the five.
- **`Vouchers/Http/SaveVoucherRequest.php`:**
  - `kind` takes the five.
  - Each column is `exclude_unless` its kinds, with v1.1's messages (table above) in `messages()`, keyed per field.
  - `buy_qty`/`get_qty`: 1-99. `get_percent`: 1-99. `deal_price`: ≥1 sen. `deal_item_ids`: 1 for the single-item kinds, 2-20 distinct for Bundle.
  - `voucherAttributes()` nulls what a kind doesn't use (anchor `$cash = $kind === VoucherKind::Cash`).
- **TS types only:**
  - In `resources/js/types/cdp.ts`, add the five to `VoucherKind` (anchor `export type VoucherKind`) and the six fields to `VoucherTerms`.
  - `vouchers.ts` `voucherKindLabel`: "Buy 1 Free 1 voucher" etc., so `pnpm types:check` passes.
  - Leave every other text to V13b.

### Contract
`docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md`. V11 and V12 bump the version before this: take the next one after the header's (expected v0.27).
- **Version line**, in the v0.24 entry's style. Mark it **Breaking**: `line_id` is now required on every line sent. Explain why: per-line answers need a key, and no backend sends lines yet (open question 1).
- **§3.5:**
  - The five kinds.
  - The line shape `{line_id, item_id, qty?, unit_price?, net}`; the five need `qty` and `unit_price`.
  - The new reasons and the reservation's `lines`.
  - Stacked discounts come off what is left of each line.
  - The "new `kind` values" caution, as v0.21's.
- **§5:** drop the "Buy 1 Free 1, …" bullet.
- **§6:** rewrite it from "Proposal" to what the CDP now does, with the app's part named. Free lines the app adds (§6.2 `add`) stay a proposal (open question 3).
- **§4 table:** `lines_required`'s meaning.
- **OpenAPI:** run `php artisan scramble:export --api=consumer` (`tests/Feature/Api/ContractTest.php:71`).

### Tests (V13a)
- **`tests/Feature/Vouchers/VouchersV2Test.php`:** add a block after the test anchored "a discount on menu items comes off their lines only". Use `holdVoucherV2` (:43), `makeVoucher` (`tests/Pest.php:511`) and `issueVoucher` (:542). `holdVoucherV2` is declared in this file, so keep the new tests here.
  - One test per kind: the hold's `discount` and `lines`, and the not-applicable reasons.
  - `lines_required` with no lines, and with lines missing `qty`.
  - Free item's minimum subtotal leaves out the free unit.
  - BXGY at 50%.
  - Bundle's spread adds up to its total.
  - NotWithPromotions for a line kind.
- **`tests/Feature/Consumer/VoucherLimitsTest.php`, B1:** beside the test anchored "stackable discounts stay held together" (`holdWithLimits`, `limitedVoucher`). A line A of 1000 on an amount due of 5000:
  - 60% off A, stackable ⇒ 600;
  - then RM5 off A, stackable ⇒ 400 (today 500);
  - a third 100% off A ⇒ `422 no_eligible_items`.
  - The existing whole-bill stacking figures are unchanged.
- **`tests/Feature/Vouchers/VouchersTest.php`:** add a save test per kind, beside the one anchored "a bonus points Voucher is saved with its multiplier". Cover the DB check and v1.1's messages.
- **`tests/Feature/Consumer/VouchersTest.php`:** the request-check dataset (anchor `the request is checked`) gains `line_id` missing or duplicated. The Wallet shows the new fields, and `discount` is null for a line kind with no lines.

## V13b: the builder

`resources/js/pages/Vouchers/Edit.vue`:
- **Tiles** (anchors `const types = computed`, `type Tile =`, `const tile = computed`):
  - Every type gets a `tile`. `Tile` gains the five kind values; rename the `bogo` key to `buy_1_free_1`.
  - In the template (anchor `:title="__('Voucher Type')"`), drop the disabled radio and `ochip-why`.
  - Update the docblock above `types`.
- **The form** (anchor `const form = useForm({`):
  - `deal_items` (string list), `get_item`, `buy_qty` ('2'), `get_qty` ('1'), `get_kind` ('free' | 'percent'), `get_percent` ('50'), `deal_price_ringgit`.
  - Free item's Minimum Subtotal binds `min_spend_ringgit`.
- **The Offer step** (anchor `<template v-if="stepped && step === 0">`, the `Voucher Details` FormSections): one `FormSection` per kind, with v1.1's labels, hints, order and defaults (table above).
  - **Item fields** use V5's item picker (single mode; multi mode for Bundle). If V5 left typed IDs, use typed IDs as Eligibility's `menu_items`.
  - **BXGY** uses `.tabs` as Valid For does.
  - **Hints:** "Menu price: RM {p}" and "Usual price: RM {sum}" only if V5 gives prices; else none (deviation).
- **`missing()`** (anchor `if (index === 0) {`) and **`STEP_OF`** (anchor `const STEP_OF`): v1.1's messages for each new field, on step 0.
- **Eligibility:** the Eligible Items section (anchor `:title="__('Eligible Items')"`) is hidden for the five, as `!cash` is today.
- **Limits:**
  - `minSpendShown` (anchor `const minSpendShown`) excludes the five.
  - `usesTitle` reads "Uses" for them.
- **The preview** (anchor `const preview = computed`):
  - The new fields.
  - `menu_item_ids` null for the five.
  - The `offer` computed (anchor `const offer = computed`) knows when a line kind has its value.
- **`summary`** (anchor `const summary = computed`): the `Items` row and `Minimum Spend` row as v1.1 (Free item's subtotal shows under Offer's text, not as a row).

Other files:
- **`resources/js/vouchers.ts`:**
  - `discountText` (anchor `export function discountText`) gets `benefitText`'s five sentences, item IDs by name where V5 gives names.
  - `VoucherType` / `VOUCHER_TYPES` / `voucherTypeOf` / `voucherTypeName` get the five, named "Buy 1 Free 1", "Buy X Get Y", "Free item", "Member price", "Bundle".
  - `termsText` if it lists terms.
- **`resources/js/voucherCost.ts`** (`perUse`): the five's `perUse` is null, with a basis such as ":item's price on the order sets it." There are no menu prices (HITL 106's default).
- **`resources/js/changes.ts`** (anchor `'voucher.kind'`): the five words, plus fields:
  - `voucher.deal_item_ids` (list);
  - `voucher.get_item_id`, `voucher.buy_qty`, `voucher.get_qty`;
  - `voucher.get_percent` (percent, none "Free");
  - `voucher.deal_price` (money).
- **`resources/js/pages/Transactions/Show.vue:416`:** a chip for the five isn't needed; check that their `less(copy.discount)` reads right.
- **i18n:** new `__()` keys in every locale file that has the Voucher keys (`grep -rn "Needs the app's checkout" apps/cdp packages/i18n`). Remove that key.

Tests (V13b):
- **`tests/ui/specs/journeys/vouchers.spec.ts`:** one journey building a Buy X Get Y at a discount and a Bundle to Review. Check the texts, plus the v1.1 errors on Continue.
- **Pest:** `VouchersTest` props for a stored line Voucher.
- **Vitest:** a `resources/js/vouchers.test.ts` for `discountText` per kind, if cheap.

## Docs (V13a writes the contract; V13b the rest)

- **`deviations.md`, row "Voucher builder: Voucher Type"** (line 79): rewrite it. All nine tiles can be chosen; Cash is ours. Add one row for what stays:
  - no menu prices: no "Menu price" / "Usual price" hints, no below-the-price checks (checkout answers `nothing_off`), no Estimated Cost;
  - BXGY's buy side takes an item only;
  - Free item, BXGY: the item must be in the cart.
- **`docs/adr/041-discount-and-cash-vouchers.md` §1:** a dated amendment in §6's "*Superseded …*" style. Add the five kinds; each is worked out on the app's lines and answered per line; stacked discounts take from what is left of each line (B1).
- **`docs/plans/customer-data-platform/hitl-details.md` §27** (`## 27. Voucher mechanics`): a dated line. The CDP side is built (V13); the app applies the lines.
- **`DiscountType.php`'s docblock** ("no item or category rules until …") is stale: fix it.

## Calls made (change only with a reason in `notes-V13a.md` / `notes-V13b.md`)

1. **New `kind` values, not a `mechanic` column.** `kind` already says what a Voucher is worth (Cash, Bonus points), and every reader branches on it.
2. **Explicit columns with a check constraint, not a jsonb `deal`.** This is V3's pattern: the DB enforces each kind, and the Change Log, `Terms::toArray` and the API stay flat.
3. **A unit is worth min(`unit_price`, remaining net ÷ qty)**, so promotions and stacked discounts are already off. **Cheapest unit free** (B1F1, BXGY, Free item, Bundle); **Member price takes the dearest unit**, so the member pays the stated price. **Once per use.**
4. **Buy 1 Free 1 is the same item only**, as the builder field says (:213); "or another" is BXGY.
5. **The five count as discounts** for the Tenant's promotions setting (ADR-041 §8).
6. **Item discounts answer `lines` too**, so B1 holds for them. Whole-bill discounts, cash and bonus points answer `lines: null`.
7. **The Wallet's applicable state and `discount` are worked out without the held stacked discounts**, as today; only the hold takes them off.

## Open questions (each with the default the build uses)

1. **`line_id` required on every line** (breaking for any backend sending v0.24 lines), or optional, with a line named by its position? Default: **required**. Lines need a key for per-line answers and B1, and no backend sends lines yet. The coordinator tells the app team (plan's Handoff). **Needs the user only if a backend already sends lines.**
2. **BXGY "from a category":** default **item only** (a deviation row). Category waits for F1 (lines' `category_id`), unless V5 built category eligibility; then follow V5.
3. **A free item not in the cart:** default **refused** (`no_eligible_items`, or `not_enough_items` for BXGY's get item). The app's free added line (§6.2 `add`, F3) stays a proposal.
4. **Member price / Bundle below the menu price:** default **no builder check** (no menu, F4). Checkout refuses with `nothing_off`.
