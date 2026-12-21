# T2 notes: `pos_rules`, the domain rules in Dart

*The worker's notes for slice T2 ([slice-T2.md](./slice-T2.md)). After a compaction: read this and the map before any
code.*

## Status

Built, not committed. `apps/pos-terminal/packages/pos_rules`: `fvm dart test` passes 378 tests, every case of every
file; `fvm dart analyze` and `fvm flutter analyze` (in `apps/pos-terminal`, which covers the package) find no issues;
`fvm flutter test` in the app still passes its 56.

| Case file | Cases | Passed |
| --- | --- | --- |
| `rounding.json` | 19 | 19 |
| `modifiers.json` | 22 | 22 |
| `merge.json` | 18 | 18 |
| `bill.json` | 31 | 31 |
| `split.json` | 27 | 27 (and each item split checked to add up to the bill, line by line) |
| `transitions.json` | 99 | 99 (and a test that every pair of states has a case) |
| `permissions.json` | 64 | 64 (and a test for every role × permission, and the managers as approvers) |
| `pins.json` | 35 | 35 |

The other 63 tests: the backend's `MoneyTest` ported (with its 2000-run allocation property), overflow, the
no-floating-point scan, the case-file coverage, and what the cases don't cover (below). Two mutations (the allocation
tie-break, the 5-sen threshold) were checked to fail the cases, then reverted.

## Layout

```
apps/pos-terminal/
  pubspec.yaml                      workspace: [packages/pos_rules]; depends on pos_rules by path
  packages/pos_rules/
    pubspec.yaml                    resolution: workspace; bcrypt, meta; dev: test
    README.md                       what it is, how it stays in step, how to test
    lib/pos_rules.dart              the public API (explicit `show` lists)
    lib/src/money/money.dart        Money, Rate, RoundedCash, CashRounding; checked int helpers
    lib/src/menu/modifiers.dart     ModifierOption, ModifierGroup, SelectedOption, ModifierViolation(Code), ModifierSelection
    lib/src/order/line.dart         OrderType, Line, LineMergeKey, phpTrim (internal)
    lib/src/order/discount.dart     DiscountLevel, Discount
    lib/src/bill/bill.dart          Charges, BillLine, AppliedDiscount, Bill, BillCalculator
    lib/src/split/split.dart        LineShare, CheckLine, Check, SplitCalculator
    lib/src/split/split_error.dart  SplitError
    lib/src/status.dart             Transitions mixin + the five machines
    lib/src/staff/staff.dart        Permission, Role, Pin, PinHash
    lib/src/staff/pin_error.dart    PinError
    lib/src/rule_violation.dart     the sealed RuleViolation and all 13 kinds
    lib/src/value_enum.dart         ValueEnum, byValue / tryByValue
    test/support/rule_cases.dart    reads the cases in place; builders (lineOf, billOf, groupsOf, …)
    test/cases/<file>_test.dart     one per case file
    test/case_files_test.dart       fails while a case file has no test file (or the reverse), or the README misses one
    test/no_floating_point_test.dart, test/money_test.dart, test/rules_test.dart
```

## The public API (what T4–T10 call)

`import 'package:pos_rules/pos_rules.dart';`

- **Money:** `Money.sen(int)` (const), `Money.zero`, `Money.sum(Iterable<Money>)`, `Money.currency` (`'MYR'`);
  `+ - * (int)`, unary `-`, `< <= > >=`, `==`; `applyRate(Rate)`, `allocate(List<int> weights) → List<Money>` (one
  part per weight, in order), `min`, `max`, `compareTo`, `isZero`, `isPositive`, `isNegative`,
  `checkNotNegative(String what)` (the backend's `assertNotNegative`; void). `Rate.basisPoints(int)` (0–10000, else
  `InvalidRate`), `Rate.zero`, `Rate.whole`. `CashRounding.toFiveSen(Money) → RoundedCash {amount, adjustment}`.
- **Options (T5):** `ModifierGroup(id:, min:, max:, isRequired:, options:)` (`minimum`, `option(id)`, `options` by id),
  `ModifierOption(id:, price:, takesQuantity:)`, `SelectedOption(groupId:, optionId:, quantity: 1)`,
  `ModifierSelection(List<SelectedOption>)`: `validate(groups) → List<ModifierViolation>` (each `code`
  (`ModifierViolationCode`), `groupId`, `optionId?`), `unitPrice(Money itemPrice, groups) → Money` (throws
  `InvalidModifierSelection` with `.violations`), `quantities`.
- **Lines (T5, T4):** `Line(id:, itemId:, categoryId:, unitPrice:, quantity:, options:, note:, takeaway:,
  discountId:, status:)`: `gross`, `canMergeWith(Line)`, `mergeWith(Line)` (throws `LinesCannotMerge`),
  `transitionTo(LineStatus)`. `LineMergeKey.of(Line) → LineMergeKey?` (null unless unsent; `==`, `hashCode`, `value`).
  `OrderType` (`dineIn`, `takeaway`, `delivery`; `hasTableService`, `isTakeaway(line)`).
- **Discounts:** `Discount.billPercentage(id, rate, cap:)`, `.billAmount(id, amount)`,
  `.itemPercentage(id, categoryId, rate, cap:)`, `.itemAmount(id, categoryId, amount)`; `valueOn(base)`,
  `isBillLevel`, `level`.
- **The bill (T5, T6):** `BillCalculator(Charges(serviceChargeRate:, serviceChargeOnTakeaway:, taxRate:,
  taxOnTakeaway:)).calculate(orderType, lines, discounts: [...]) → Bill` with `lines` (`BillLine`: `lineId, gross,
  discount, net, serviceCharged, taxed`), `discounts` (`AppliedDiscount`: `discountId, amount, lineId?`), `gross`,
  `discount`, `net`, `serviceCharge`, `tax`, `total`, `cash` (getter), `line(lineId)`.
- **Splits (T10):** `SplitCalculator.equally(total, parts)`, `.byAmount(total, amounts)`,
  `.byItem(bill, checkIds, shares) → List<Check>` (`id, lines (CheckLine), gross, discount, net, serviceCharge, tax,
  total, cash`); `LineShare(lineId:, checkId:, weight: 1)`; `minParts` 2, `maxEqualParts` 6.
- **Status machines (T4 and on):** `OrderStatus` (`isFinal`), `LineStatus` (`isCharged`), `TableStatus`,
  `BusinessDayStatus`, `CardPaymentStatus`: `canTransitionTo(to)`, `transitionTo(to)` (throws `IllegalTransition`),
  `value`.
- **Staff (T3):** `Permission`, `Role` (`can(permission)`, `isManager`, `permissions`), `Pin.parse(String)` (throws
  `InvalidPin` with `.error`), `Pin.validate(String) → PinError?` (for a PIN pad as it is typed), `Pin.length`,
  `PinHash.check(String pin, String hash) → bool`, `PinHash.cost`, `PinHash.prefix`.
- **Errors:** `sealed class RuleViolation implements Exception` with `code` and `message`: `InvalidQuantity`,
  `InvalidAmount`, `InvalidRate`, `InvalidAllocation`, `InvalidModifierGroup`, `InvalidModifierSelection`,
  `LinesCannotMerge`, `TooManyBillDiscounts` (`one_bill_discount_per_order`), `DiscountAppliedTwice`,
  `DiscountNotEligible`, `InvalidSplit` (`.error`: `SplitError`), `IllegalTransition` (`.from`, `.to`), `InvalidPin`
  (`.error`: `PinError`). A `switch` over a violation is exhaustive.
- **Wire values:** every such enum implements `ValueEnum` (`value`); `X.values.byValue('…')` throws `ArgumentError` on
  an unknown value, `tryByValue` returns null (for parsing the change feed leniently).

## Decisions (each with why)

- **A pub workspace** (`workspace:` in the app's pubspec, `resolution: workspace` in the package), not a free-standing
  path package: one resolution and one `pubspec.lock`, `fvm flutter pub get` sets up both, and the app's
  `analysis_options.yaml` (very_good_analysis 11.1, strict casts/inference/raw types) resolves for the package with no
  copy of its own. The app still lists `pos_rules: {path: packages/pos_rules}`, as the map asks.
- **`test: ^1.32.0`, not 1.34.0:** in one workspace the package's `test` shares `test_api` with the app's
  `flutter_test`, which Flutter 3.50.2 pins to 0.7.14; 1.32.0 is the newest `test` on that. `fvm dart pub outdated`
  lists it (and `test_api`, `test_core`, `material_color_utilities`) as held back by the SDK; every direct dependency is
  current. A Flutter upgrade moves it on.
- **bcrypt: [`bcrypt`](https://pub.dev/packages/bcrypt) 1.2.2** (published 5 Dec 2026, 160 pub points, ~90k
  downloads a month, no dependencies, BSD-2). A port of jBCrypt; reads `$2a$`, `$2b$` and `$2y$` (its own tests cover
  all three since 1.2.1; ours check `$2b$` from `pins.json`, and `$2y$`/`$2a$` of the same hash), compares in constant
  time since 1.2.1, and builds fresh Blowfish tables per call (no shared state). Rejected: `dbcrypt` (last release
  2021), `flutter_bcrypt` (a native plugin, last release 2023, not pure Dart), `pointycastle` (raw bcrypt KDF, no
  `$2b$` string parsing). A check takes ~75 ms on the dev Mac (JIT and AOT alike); expect a few hundred on a tablet.
- **`PinHash.check` never throws and hashes only six ASCII digits.** The package throws `ArgumentError` for a hash it
  can't read and for input past 72 bytes; PHP's `password_verify` answers false, and truncates at 72 bytes and at NUL.
  So `check` refuses at once a hash that isn't `$2[aby]$NN$` + 53 characters (cost 4–31, what both accept), and input
  that isn't six digits: the backend only ever hashes valid PINs, so no such input can match, and the two places the
  libraries differ (72 bytes, NUL) are outside PINs. Same answer as PHP for every hash the backend makes.
- **`meta` 1.19.0** for `@immutable`: very_good_analysis wants it on classes with `==`; it also documents every value
  class as immutable.
- **`Money` is a `final class` with operators**, not an extension type: an extension type of `int` is an `int` at
  run time (`List<Money>` is `List<int>`, `Money == int` can be true, `is Money` matches any int), and a value object
  with `==` and `hashCode` behaves the same in maps and sets as in tests. Operators (`a + b`, `price * qty`) read as
  Dart; the PHP method names are kept where there is no operator (`applyRate`, `allocate`, `min`, `max`).
- **`assertNotNegative` is `checkNotNegative` and returns `void`:** Dart's `assert` means "debug only", and
  very_good_analysis refuses `return this` (`avoid_returning_this`); no call site used the return.
- **`allocate` takes and returns a `List`**, not PHP's keyed array: callers keep their keys in a parallel list (the
  split does, by check index). Simpler than a generic map version that nothing needs yet.
- **Every `RuleViolation` in one library** (`rule_violation.dart`): Dart's `sealed` needs its subclasses in the same
  library, and one file lists every code in one place. Messages match the backend's in content, not word for word
  (they are for logs; the app words each `code` itself in its ARB files).
- **`ValueEnum` with `byValue` / `tryByValue`** on `values`, rather than a `fromValue` on each of the 13 enums: one
  definition, and it reads like Dart's own `values.byName`.
- **The five status machines in one file** (`status.dart`) with a `Transitions` mixin: each machine's rule is one
  `switch`, as each PHP enum's `match`, and `transitionTo` throws the same way for all.
- **`ModifierGroup.isRequired`**, not `required` (a Dart keyword in a parameter list). **`Pin.parse`**, not
  `fromString` (Dart's convention, as `int.parse`), plus **`Pin.validate`** returning the `PinError` for a PIN pad that
  checks as the staff member types (T3's change-PIN screen) without catching. `Pin.toString()` never shows the digits.
- **`Role.label` is left out:** UI text belongs in the app's ARB files (EN / MS / ZH), not in the rules.
- **`Bill.cash` and `Check.cash` are getters** (PHP methods `cash()`): they compute from final fields, cheaply.
  **`calculate`'s discounts are a named parameter** (`discounts:`), as PHP's optional third argument.
- **`LineMergeKey.value` is this package's own string** (JSON of the same fields), not byte-for-byte the backend's:
  PHP's `json_encode` escapes `/` and sorts with PHP's comparison; the key is compared only within one side. Equality
  of keys is what must match, and does (all 18 merge cases, plus options in another order with repeats).

## Where PHP and Dart differ, and how each is matched

Integer arithmetic:

1. **`intdiv` vs `~/`:** both truncate toward zero, so they agree for any sign. Used in `CashRounding.toFiveSen`,
   `Money._divideHalfUp`, `Money.allocate` and `SplitCalculator.equally`; in each, the operands are made zero or more
   first (magnitude, then the sign given back; `equally` checks the total is not negative), as the PHP does, so the
   rule reads the same either way.
2. **`%` vs `%`:** PHP's `%` takes the dividend's sign; Dart's `%` is always zero or more (Euclidean), and Dart's
   `remainder` is PHP's `%`. The one use (`allocate`'s remainders) uses `remainder` on non-negative operands, with a
   comment; no Dart `%` is used anywhere.
3. **Overflow:** PHP turns an `int` that overflows into a float, which `Money`'s typed constructor (strict types) or
   `intdiv` then refuses with a `TypeError`. The Dart VM wraps around silently. `money.dart` does every sum, product
   and negation with checked helpers (`_add`, `_multiply`, `_negate`, `_abs`) that throw a `RangeError` (an `Error`,
   not a `RuleViolation`, as PHP's `TypeError` is not). `abs` of the smallest int is negative in Dart; `_abs` throws.
   The limits: `applyRate` past about RM 9 trillion, `allocate` when amount × weight passes 9.2 × 10¹⁸. Tested.
4. **`/`:** Dart's `/` always gives a `double`. Not used; `no_floating_point_test.dart` scans `lib/` (strings and
   comments left out) for `double`, `num`, `toDouble`, `round/floor/ceil/truncate`, `/` and double literals.
5. **Sorting:** PHP 8's `usort` is stable and Dart's `List.sort` is not; `allocate`'s comparator (remainder, then
   position) is a total order, so both give one answer.
6. **The web:** Dart on the web has 53-bit integers. The package is for the Android app (VM/AOT, 64-bit); not
   supported on the web, and nothing guards it.

Strings and collections:

7. **`trim`:** PHP's strips space, `\t`, `\n`, `\r`, `\0`, `\x0B`; Dart's `String.trim` strips every Unicode space (a
   no-break space too) and not `\0`. `LineMergeKey` uses `phpTrim` (internal, in `line.dart`), PHP's exact set. Tested.
8. **`mb_strtolower` vs `toLowerCase`:** they agree for Latin, Greek and Cyrillic, but not everywhere: over every code
   point, PHP 8.5 lower-cases 465 that the Dart 3.14 VM leaves as they are (Cherokee, Georgian Mtavruli, some Cyrillic
   supplement; none the other way), and maps `İ` (U+0130) to `i` + combining dot where Dart gives `i`; PHP also
   applies Greek final sigma in context. **Left as Dart's `toLowerCase`**: matching exactly would need a generated table tied to one PHP
   version's Unicode data (the server's PHP may differ from the dev Mac's), for notes typed in English, Malay or
   Chinese. The effect of a difference is only that two lines merge on one side and not the other. If exact parity is
   ever wanted, the clean fix is on both sides: compare notes with ASCII-only lower-casing (PHP `strtolower`, which is
   ASCII-only since 8.2, and a Dart ASCII fold). Not changed here (the backend is B7's worker's while it builds).
9. **PHP `sort($options)` in `LineMergeKey`:** PHP 8 compares two numeric strings as numbers and otherwise as strings,
   which is not a total order (`"9" < "10"`, `"10" < "1a"`, `"1a" < "9"`), so the PHP key of the same options can
   depend on the order they were chosen in when group or option ids mix numeric strings with strings starting with
   digits (checked: four orders of `10`, `9`, `1a` give three sorts). Dart sorts by code unit, a total order. Harmless
   with the catalogue's UUID ids (never numeric strings); the PHP fix is a `usort` with `strcmp`. Reported, not
   changed.
10. **PHP arrays with numeric-string keys** become int keys (`"1"` → `1`); the PHP casts them back (`(string)`). Dart
    maps keep strings, so nothing to match.
11. **Duplicates:** an option id twice in one group keeps its first place and its last definition in both (PHP array
    assignment, Dart map literal). Two bill lines with one id share one weight row in `byItem` in both.
12. **Regular expressions:** PHP's `/^[0-9]{6}$/D` and Dart's `^[0-9]{6}$` (non-multiline `$` is end of input only)
    both refuse a trailing newline and full-width digits; `pins.json` checks both.

## What the cases don't cover (tested in the package, or noted)

- `invalid_rate`, `invalid_amount` (negative price, option price, item price after a valid selection, discount amount
  or cap, a negative total to split equally), `invalid_allocation`, `invalid_quantity` on a line: in `money_test.dart`
  and `rules_test.dart`, not in the shared cases. Worth adding to the cases when the backend next changes them (the
  PHP has them only in `MoneyTest`).
- Options on bill lines (`bill.json` and `split.json` lines carry none): the bill reads the unit price only, so nothing
  to cover.
- Non-ASCII notes in `merge.json` (see 8): all three note cases are ASCII.
- A bcrypt hash that isn't one, and `$2y$` / `$2a$` forms: in `rules_test.dart`.
- `Line.transitionTo`, `OrderStatus.isFinal`, `LineStatus.isCharged`, `byValue`: in `rules_test.dart`.

## For T3 and on

- **T3:** `PinHash.check` costs one bcrypt at cost 10: run it off the UI isolate (`Isolate.run(() =>
  PinHash.check(pin, hash))`); the package itself stays synchronous. Use `Pin.validate` on the change-PIN screen.
- **T4:** the sync reducer builds on `Line`, `LineMergeKey`, the status machines and `BillCalculator`; parse wire values
  with `values.byValue` (or `tryByValue` where an unknown value should be skipped, not fail).
- **T10:** a client that shares units converts to weights per line (2× line, unit 1 to A, unit 2 shared by A and B →
  A 3, B 1), as notes-B2 says.

## Left over

- Notes compare with Dart's `toLowerCase` (8 above): a known, narrow difference from the backend.
- The PHP `LineMergeKey` sort (9 above): a latent backend issue to fix in `apps/pos`.

## Resolved by the coordinator (fix after B7)

- Notes in the merge key are lowered in ASCII only on both sides (PHP `strtolower`, Dart `_asciiLower`): "CAFÉ" and "café" are different notes. A case in `merge.json`.
- PHP sorts `LineMergeKey`'s options with `strcmp`, a total order. A case in `merge.json` ("10", "9", "1a" in two orders) fails on the old `sort()`.
- Still open: shared cases for `invalid_rate`, `invalid_amount`, `invalid_allocation` and a line's `invalid_quantity`.
