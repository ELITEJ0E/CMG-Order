# Slice T2: `pos_rules`, the domain rules in Dart

*The map for T2's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, creating `apps/pos-terminal/packages/pos_rules`. Plan: [plan.md](./plan.md), "The backend and the app" ("The domain rules live in the backend… The app's Dart copy of the rules passes the same files") and the T2 row. Read first:*
- *`notes-B2.md` ("What is where" lists every class and signature; "Decisions" explains each rule);*
- *`notes-B3b.md` (`Permission`, `Role`, `Pin`, `PinHash`);*
- *`notes-T1.md` (the app's conventions: Dart 3.14, `very_good_analysis` 11, FVM).*

*Keep notes in `notes-T2.md`.*

## Goal

A pure Dart package with the same money and order rules as `apps/pos/app/Domain`. It passes every case in `apps/pos/resources/contracts/rules/*.json` (that folder's `README.md` describes each file's shape). The app (T4 onwards) prices lines, validates options, computes the bill, rounds cash, splits checks and checks PINs offline with it, and can never disagree with the server.

## Build

- **The package:** `apps/pos-terminal/packages/pos_rules`. Pure Dart: no Flutter import, so `dart test` runs it. It is a path dependency of the app (`pubspec.yaml`), and the app's `analysis_options` applies.
- **Port by meaning, not line by line:** idiomatic Dart (sealed classes, records, enums with values, `final class`), with the same names where they read naturally.
  - **Money:** integer sen in an extension type or a final class; no `double` anywhere (a test greps for it).
  - **Rate** in basis points.
  - **`CashRounding.toFiveSen`.**
  - **`Charges`, `BillCalculator`, `Bill`, `BillLine`, `AppliedDiscount`.**
  - **Modifiers:** `ModifierGroup`, `ModifierOption`, `SelectedOption`, `ModifierSelection` with its violations.
  - **Lines:** `Line`, `LineMergeKey`, `Discount`, `OrderType`.
  - **Splits:** `SplitCalculator` (equally, by amount, by item), `LineShare`, `Check`.
  - **The state machines:** `OrderStatus`, `LineStatus`, `TableStatus`, `BusinessDayStatus`, `CardPaymentStatus`.
  - **Staff:** `Permission`, `Role`, and `Pin` (the weak-PIN rules, and checking a PIN against a bcrypt `$2b$` hash with a maintained Dart bcrypt package: check its `$2b$` support and record the choice).
  - **Rule errors:** a sealed `RuleViolation` with the same `code` strings.
- **Cases are read from `apps/pos/resources/contracts/rules/` in place**, by a relative path from the package. Never copy them: a copy drifts. One test file per case file, and a test that fails if a case file exists that no test reads (the PHP side has the same check).
- **Rounding semantics must match PHP exactly:** half-up, half a sen away from zero (`Money::applyRate`), largest-remainder allocation and its tie-break order. Where Dart's integer division or `%` differs from PHP's for negative numbers, write the rule out explicitly. Note each such place.
- **`README.md`** for the package: what it is, how it stays in step with `App\Domain` (a change to a rule changes the PHP, the Dart and the cases together), how to run its tests.

## Not in T2

The sync reducer (`OrderReducer` and the `sync/cases/`) is T4's: it builds on this package, and B7 is changing those cases now.

## Checks before handing back

- `fvm dart test` in the package passes every case in every file.
- `fvm flutter analyze` in `apps/pos-terminal` is clean; `fvm flutter test` there still passes.
- `git status` lists only `apps/pos-terminal/**` and `docs/plans/pos/notes-T2.md`.
- B7 is being built in `apps/pos` at the same time: don't touch it (reading its `resources/contracts/rules/` is fine), or `docs/plans/pos/plan.md`.
