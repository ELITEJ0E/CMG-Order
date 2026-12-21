# B2 notes: money and order rules

*Worker's notes for slice B2 ([slice-B2.md](./slice-B2.md)). What a later slice needs: the classes and signatures,
the decisions (each with why), and where our figures differ from the prototype's floats.*

## What is where

All plain PHP 8.3 under `apps/pos/app/Domain` (`declare(strict_types=1)`, no Illuminate; B1's arch test holds it).
The shared cases are `apps/pos/resources/contracts/rules/*.json` with a `README.md`; the tests are
`apps/pos/tests/Unit/Domain/` (`RuleCases` reads the JSON and builds the objects; one `*RulesTest.php` per file).

| What | Class and signature |
|---|---|
| Base of every rule error | `App\Domain\RuleViolation extends DomainException`, `errorCode(): string` (stable snake_case; the README lists them all). B5 maps it to `ApiProblem` (422) |
| Money | `Money\Money` (final readonly, `public int $sen`, `CURRENCY = 'MYR'`): `sen(int)`, `zero()`, `sum(iterable)`, `add`, `subtract`, `multiply(int)`, `negate`, `applyRate(Rate)` (half-up, half a sen away from zero), `allocate(array<key,int> $weights): array<key,Money>` (largest remainder, keys kept, ties to the earlier weight), `min`, `max`, `compareTo`, `equals`, `isGreaterThan`, `isLessThan`, `isZero`, `isPositive`, `isNegative`, `assertNotNegative(string $what)` |
| Rates | `Money\Rate::basisPoints(int)` (0–10000, else `invalid_rate`), `Rate::zero()`, `public int $basisPoints` |
| Cash rounding | `Money\CashRounding::toFiveSen(Money): RoundedCash` (`amount`, `adjustment` = amount − total); negative amounts round as the mirror |
| Outlet charges | `Bill\Charges(Rate $serviceChargeRate, bool $serviceChargeOnTakeaway, Rate $taxRate, bool $taxOnTakeaway)` |
| Modifiers | `Menu\ModifierGroup(string $id, int $min, int $max, bool $required, list<ModifierOption>)`, `minimum()`, `option(id)`; `Menu\ModifierOption(string $id, Money $price, bool $takesQuantity = false)`; `Menu\SelectedOption(string $groupId, string $optionId, int $quantity = 1)`; `Menu\ModifierSelection(list<SelectedOption>)`: `validate(list<ModifierGroup>): list<ModifierViolation>`, `unitPrice(Money $itemPrice, list<ModifierGroup>): Money` (throws `InvalidModifierSelection` with `->violations`), `quantities()` |
| Violations | `Menu\ModifierViolation(ModifierViolationCode $code, string $groupId, ?string $optionId)`; codes `required_group_missing`, `under_min`, `over_max`, `unknown_group`, `unknown_option`, `quantity_not_allowed` |
| Order type | `Order\OrderType`: `dine_in`, `takeaway`, `delivery` (the CDP's `OrderCompleted.v1` `order_type` values); `hasTableService()`, `isTakeaway(Line)` |
| Lines | `Order\Line(string $id, string $itemId, string $categoryId, Money $unitPrice, int $quantity, list<SelectedOption> $options = [], string $note = '', bool $takeaway = false, ?string $discountId = null, LineStatus $status = Unsent)`: `gross()`, `canMergeWith(Line)`, `mergeWith(Line): Line` (throws `lines_cannot_merge`), `transitionTo(LineStatus): Line` |
| Merge key | `Order\LineMergeKey::of(Line): ?LineMergeKey` (null unless unsent), `equals()`, `public string $value` (a JSON string, usable as a lookup key) |
| Discounts | `Order\Discount::billPercentage(id, Rate, ?Money $cap)`, `::billAmount(id, Money)`, `::itemPercentage(id, categoryId, Rate, ?Money $cap)`, `::itemAmount(id, categoryId, Money)`; `valueOn(Money $base): Money`; `Order\DiscountLevel` |
| The bill | `(new Bill\BillCalculator(Charges))->calculate(OrderType, list<Line>, list<Discount> = []): Bill` |
| Bill | `Bill\Bill`: `lines` (`list<BillLine>`), `discounts` (`list<AppliedDiscount>`, in the order given), `gross`, `discount`, `net`, `serviceCharge`, `tax`, `total`; `cash(): RoundedCash`; `line(string $lineId): ?BillLine` |
| Bill line | `Bill\BillLine(lineId, gross, discount, net, bool $serviceCharged, bool $taxed)` |
| Applied discount | `Bill\AppliedDiscount(discountId, Money $amount, ?string $lineId)` (lineId: the line an item discount came off) |
| Split | `Split\SplitCalculator::equally(Money $total, int $parts): list<Money>`, `::byAmount(Money $total, list<Money>): list<Money>`, `::byItem(Bill, list<string> $checkIds, list<LineShare>): list<Check>`; `MIN_PARTS = 2`, `MAX_EQUAL_PARTS = 6` |
| Split pieces | `Split\LineShare(lineId, checkId, int $weight = 1)`; `Split\Check(id, list<CheckLine> $lines, gross, discount, net, serviceCharge, tax, total)` with `cash()`; `Split\CheckLine(lineId, gross, discount, net)`; `Split\InvalidSplit` (`->error` is a `SplitError`, whose value is the code) |
| State machines | `Order\OrderStatus`, `Order\LineStatus`, `Table\TableStatus`, `BusinessDay\BusinessDayStatus`, `Payment\CardPaymentStatus`: each `canTransitionTo(self): bool`, `transitionTo(self): self` (throws `State\IllegalTransition`, `illegal_transition`) through the `State\Transitions` trait. `OrderStatus::isFinal()`, `LineStatus::isCharged()` |

### What each later slice calls

- **B5 (orders, the totals check):** price a line with `ModifierSelection::unitPrice($item->price, $groups)` (answer the
  violations field by field on 422); build `Line`s; on `LinesAdded`, merge into the first existing line with
  `canMergeWith`, but only while the order has no split and no payment (the order's rule, see below); check a
  device's totals against `BillCalculator::calculate()`. An item discount applied to a line the cashier picked sets
  that line's `discountId`; otherwise leave it null and `AppliedDiscount::$lineId` says where it went. A discount's
  day and time lock (Burger Tuesday "Only on Tuesdays") is eligibility, B5's or the catalogue's check, not a money rule.
- **B6 (payments):** cash pays `CashRounding::toFiveSen($due)`; change = received − that amount; card, QR and
  e-wallet pay the exact amount. `CardPaymentStatus` for the terminal; cancelling while waiting is not a state here (the
  attempt is dropped; B6 decides whether to record it). What was collected is the total, or the rounded cash amount.
- **B7 (day close):** `BusinessDayStatus` (`not_opened → open → closing → closed`, `closing → open` to back out).
  Sum rounding adjustments and tenders with `Money::sum`.
- **B10 (split):** `SplitCalculator`. A client that shares units (the prototype does) converts to weights per line:
  of a 2× line, unit 1 to A and unit 2 shared by A and B is A 3, B 1. Each part paid in cash is rounded on its own.
  The lock after the first payment is B10's.
- **B11 (OrderCompleted.v1):** `lines[].unit_price` = `Line::$unitPrice`, `lines[].promotion_discount` =
  `BillLine::$discount`, `lines[].net` = `BillLine::$net`; `totals.gross` = `Bill::$gross`,
  `totals.promotion_discount` = `Bill::$discount`, `totals.service_charge`, `totals.tax`, `totals.collected` (B6's
  figure), `currency` = `Money::CURRENCY`. `voucher_discount` (line and totals) is optional in the schema and left out
  until C3.

## Decisions (each with why)

- **`declare(strict_types=1)` in the domain**, though the CDP and genie-period don't use it: a float or numeric
  string passed as sen would otherwise be coerced silently. Pint's Laravel preset accepts it.
- **One currency, as a constant (`Money::CURRENCY`)**, not a field: the POS sells in MYR only, and a currency field
  would be checked on every add for nothing. A second currency would be a new decision.
- **`Rate` value object for basis points**: rates and amounts are both ints, and a type keeps one from being passed as
  the other.
- **Half-up means half a sen away from zero** (`applyRate`, and cash rounding mirrored for negatives), so a refund of a
  charge rounds to the same figure as the charge.
- **Fixture files are `{ "description", "cases": [...] }`**, not bare lists: the description travels with the file, as
  in genie-period's `compare-cases.json`. Each case is `{name, input, expected}` or `{name, input, error}`.
- **The expected figures were computed by an independent reference** (a Python implementation in the session
  scratchpad, not the PHP), with the prototype's screen figures asserted where a case reproduces one; the PHP passed
  them all at the first run. The JSON is now the source: edit cases by hand, and `RuleFixturesTest` checks every file
  is well formed, float-free and listed in the README.
- **Bill and split lines in the fixtures carry no options**: the bill reads the unit price only; options are in
  `modifiers.json` and `merge.json`. Keeps `bill.json` readable.
- **`OrderType` is the CDP's `order_type`: `dine_in`, `takeaway`, `delivery`** (coordinator's review). v0.8 dropped
  the "Counter eat-in" / "Eat here" third mode (Changes Summary §2, "Eliminated Dead-Ends": Dine-in and Takeaway
  only), so it is not a type; delivery is an online or platform order (B12), so B11 maps the type as is. **Service
  charge only for dine-in** (table service), as the prototype's `orderType === "Dine-in"`.
- **A takeaway or delivery order treats every line as takeaway** (`OrderType::isTakeaway`): no service charge, and
  tax per `taxOnTakeaway`, whether the order or the line is takeaway.
- **SST is on the service charge too, whatever `taxOnTakeaway` says**: the charge is for the dine-in service, which is
  taxed (the prototype's `(net + sc) × 6 %`).
- **Item discounts come off one unit** (the prototype's `unit × pct` or `min(amt, unit)`), never more than what the
  line has left. **Its line:** the line pinned to it (`Line::$discountId`), which must be of its category
  (`discount_not_eligible`); otherwise the first line of its category that no other item discount has taken. So two
  item discounts of one category go to two lines, and one with no free line takes nothing (amount 0, still listed),
  rather than stacking on one line or throwing: a discount stays on the order when its line is removed, and applies
  again when a line comes. The prototype has one discount at a time, so it never meets these cases.
- **The bill discount is on what the item discounts left** (ADR-041's sequence: promotions, then the next
  adjustment), shared over the lines by what each has left, so no line goes below zero. The prototype never combines
  the two, so its figures agree. A flat bill discount larger than the bill takes it to zero and records only what it
  took (see differences).
- **One bill discount per order** (`one_bill_discount_per_order`), and the same discount twice is refused
  (`discount_applied_twice`).
- **The merge key includes the unit price**, which the prototype's `key52` does not: two lines at different prices
  (an open price, a price change mid-order) must never merge, or one price would be lost. **The note is trimmed and
  compared in any case**, as `key52` does.
- **Merging is per line; "no merging once a split or payment has started" is the order's rule** (B5/B10), so `Line`
  has no split flag. `LineMergeKey::of()` is null for any line not unsent.
- **Modifier options: `takesQuantity` per option**, where the prototype gives a quantity stepper to every option of a
  group with max > 1. Per option lets a group mix ("2× extra shot" but not "2× oat milk"); the fixtures set it on
  every option of the prototype's max > 1 groups. A required group (`required` from the item's link) needs one choice
  even with min 0, as the prototype's `min || (req ? 1 : 0)`. A repeated option counts as its quantities added (the
  prototype stores quantities as repeats).
- **Two more violation codes than the map lists**: `unknown_group` (an option for a group the item doesn't offer) and
  `quantity_not_allowed`. Option violations come first, in the order chosen; group violations after, in the groups'
  order: a stable order for the API's errors and the fixtures.
- **A group whose limits can't be met is refused** (`invalid_modifier_group`): catalogue data, caught when built.
- **Split by item shares the service charge and tax by largest remainder, not "the last check absorbs"**: each check's
  service charge is the bill's shared by each check's service-charged net, its tax the bill's shared by each check's
  taxed net plus its service charge. Each check's figure is within a sen of its own rate × its own base, and the
  checks' service charges and taxes add up to the bill's exactly (they go on tax invoices), never below zero. "The last
  absorbs" can make the last check's service charge negative when it has no dine-in line, and the prototype's version
  lets the checks' service charges add up to more than the bill's (it fixes the total through the last check's SST).
  Equal splits keep "the last takes the sen left", as the map says.
- **Split by item takes weights per line** (`LineShare`), not units: a line's discount and net go to its checks by
  weight (largest remainder), so an item discount follows its line into its checks (the prototype's 8 Dec rule) and a
  bill discount is shared by subtotal. A 2× line with an item discount shared unit by unit gives each check a share of
  the discount; the prototype gives it all to the check with unit 0 (see differences).
- **Split limits**: equally 2–6 parts (the inventory; the prototype's newer pay-in-parts stepper goes to 9); by amount
  and by item at least 2, no maximum (the prototype adds checks freely). Each part by amount is above zero.
- **State machines**, from the inventory's "Status transitions", where it is silent:
  - Order: `open → held, completed, cancelled, voided`; `held → open, cancelled` (a held order never resumed can still
    be dropped; the prototype has no rule, Q20); `completed → partially_refunded, refunded`;
    `partially_refunded → partially_refunded, refunded`. Cancelled (open order dropped at the counter, no PIN) and
    voided (an unpaid order written off after the kitchen, manager PIN: History "Unpaid → Voided") are both from open.
    No `completed → voided`: a paid order is refunded.
  - Line: `unsent → sent → served`, `sent | served → voided`. An unsent line is deleted, not voided (no approval).
  - Table: `free → seated`, `seated → billed | free`, `billed → seated | free` (more items after Print bill seat it again).
  - Business day: `not_opened → open → closing → closed`, `closing → open` (something reopened during the checks);
    closed is final (the next day is a new business day).
  - Card payment: `waiting → approved | declined`, `declined → waiting` (retry).

## Where member benefits would plug in (C3, out of this slice)

The prototype's `totals()` takes, after the POS discount: member vouchers (amount type when `sub ≥ min`; item type =
the item's price), the partner voucher (RM 10), the staff meal (the first combo's unit price), points (100 pts = RM 1)
and point rewards (the reward line's unit price). ADR-041 puts a CDP **discount voucher** after the POS promotions and
before service charge and tax: it would be one more step in `BillCalculator::calculate()` after the bill discount,
recorded as its own `voucher_discount` per line and in total (shared over the lines like the bill discount, or off its
menu items' lines). **Cash vouchers** pay after tax, as a tender (B6). Points-to-cash and rewards wait for the CDP's
contract (C3).

## Where our figures differ from the prototype's

Every bill and split case the prototype can express (one discount at most, its own 10 % / 6 % charges) was run
through the prototype's float rules (`totals()` with package 80's override, `billTotals()` as overridden in package
57, and `payingNow`'s `fl2`). Its screen figures all agree with ours: T3 RM 151.58 / cash RM 151.60 (e34), T3 with
one takeaway line RM 188.72 / cash RM 188.70 (e21), RM 191.34 (e24), its 4 equal parts (e24), takeaway with Senior
10 % RM 96.54 / cash RM 96.55 (e01), checks RM 95.61 and RM 95.73 (e29) with cash RM 95.60 (e30). Where they differ:

| Case (fixture) | Ours | Prototype | Why |
|---|---|---|---|
| Dine-in RM 122.50: SST on RM 134.75 is 808.5 sen (`bill.json`) | tax 809, total 14284 | 808, 14283 | `r2` on a binary float: `8.085 × 100` is `808.4999…`. Ours is half-up in integers. Under RM 200 it hits six dine-in nets with no discount: RM 82.50, 122.50, 127.50, 132.50, 137.50, 142.50 |
| A flat RM 5 bill discount on a RM 3.00 bill (`bill.json`) | discount 300 | adjustment −5.00 shown, net floored at 0 | Same total (0). Ours records what the discount took, so the discount and net add up |
| Equal parts after a payment (`split.json`, equally by 3 and by 6) | the last part takes all the sen left: 5052, 5052, 5054 | `payingNow` re-splits what is left after each payment: 5052, 5053, 5053 | The prototype's own setup screen (e24, `split-even`) shows the last absorbing, as ours; its payment flow recomputes. B10 chooses: fix the parts at the split, or call `equally()` again on what is left |
| A line shared by 3 checks, with Senior 10 % (`split.json`) | A 5554 gross, 556 discount; C 458 discount, 272 tax | A 5553, 555; C 459, 273 | The prototype rounds each check's float share with `r2` and fixes the last check's total through its SST; ours allocates each line by largest remainder, so lines and checks add up exactly. A sen moves between checks; totals agree |
| An item discount following its line into a check (`split.json`) | check 1 gross 3510, discount 500 | gross 30.10, no discount row | Presentation: the prototype prices the unit net of its item discount; ours keeps the gross and shows the discount. Totals agree |
| Two checks whose own service charges would both round up (`split.json`) | service charge 11 and 10 (= the bill's 21), tax 7 and 6 | 11 and 11 (= 22, more than the bill's 21), tax 7 and 6 by subtraction | See the decision on sharing service charge and tax by largest remainder |
| A 2× line with an item discount, split unit by unit (no fixture: the prototype's unit model) | the discount shared by weight | all of it on unit 0's check | Weights per line, not units (decision above) |
| Two discounts, an item and a bill discount (`bill.json`) | bill percentage on what the item discount left | not possible: one discount at a time | ADR-041's order |

## Left over

- Option prices for receipts: a `Line` keeps its selected options by id and quantity and the total unit price, not each
  option's price. B5 stores the catalogue's option prices at sale if the receipt shows "(+5.80)".
- `RuleViolation` is not mapped to a problem document yet: B5 adds it to `Problems::render` (422 with `errorCode()`).
- `Money::applyRate` and `allocate` multiply in native ints: `applyRate` is safe to about RM 9 × 10¹² per figure,
  `allocate` while amount × weight stays under 9.2 × 10¹⁸ (a RM 30 million amount over sen weights). Far above any bill.
