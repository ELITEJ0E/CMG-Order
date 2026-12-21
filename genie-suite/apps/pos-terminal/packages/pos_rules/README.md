# pos_rules

The POS's money and order rules in pure Dart: a copy of the backend's `apps/pos/app/Domain` (PHP) that passes the same
shared cases, so the counter app prices lines, checks options, works out the bill, rounds cash, splits checks and checks
PINs offline exactly as the server will.

Pure Dart (no Flutter import), so `dart test` runs it. The app depends on it by path, and both resolve together in the
app's pub workspace (`apps/pos-terminal/pubspec.yaml`, `workspace:`), with one lock file.

## What is in it

| Area | Pieces |
| --- | --- |
| Money | `Money` (whole sen, checked 64-bit arithmetic), `Rate` (basis points), `CashRounding.toFiveSen` → `RoundedCash` |
| Options | `ModifierGroup`, `ModifierOption`, `SelectedOption`, `ModifierSelection` (`validate` → `ModifierViolation`s, `unitPrice`) |
| Lines | `Line`, `LineMergeKey`, `OrderType`, `Discount`, `DiscountLevel` |
| The bill | `Charges`, `BillCalculator.calculate` → `Bill` (`BillLine`s, `AppliedDiscount`s, `cash`) |
| Splits | `SplitCalculator.equally`, `.byAmount`, `.byItem` → `Check`s (`CheckLine`s), `LineShare` |
| Status machines | `OrderStatus`, `LineStatus`, `TableStatus`, `BusinessDayStatus`, `CardPaymentStatus` (`canTransitionTo`, `transitionTo`) |
| Staff | `Permission`, `Role` (`can`, `isManager`, `permissions`), `Pin` (`parse`, `validate`), `PinHash.check` (bcrypt) |
| Rule errors | the sealed `RuleViolation`, whose `code` is the backend's error code (`invalid_rate`, `illegal_transition`, …) |
| Sync | `CommandEnvelope` (`fromJson`, `of`, `toJson`), `SyncCommand.parse` → the typed commands, `PayloadReader`, `Time` (UTC with milliseconds); the five documents (`OrderDocument`, `BusinessDayDocument`, `DrawerSessionDocument`, `ClockEntryDocument`, `TrainingSessionDocument`: the sealed `RecordDocument`, read and written whole), and the server's `TaxInvoiceDocument`, which no reducer answers; `ReducerContext`; `recordsOf` → `RecordRef`s; `SyncReducers.apply` (the `OrderReducer`, the `BusinessDayReducer`, the `TrainingReducer`) → the new document, or `CommandRejected` (`RejectionCode`), or `UnsupportedCommand` for a type a later slice applies; `Flag`, `FlagCode`; `OutletTime` (the outlet's day in its IANA zone, the `timezone` package's data) |

Every enum with a backend value implements `ValueEnum`: `value` is the wire string, and `OrderStatus.values.byValue(…)`
(or `tryByValue`) reads one. There is no `double` anywhere: a test reads the code for one.

## Staying in step with the backend

The rules live in the backend (`apps/pos/app/Domain`); this is a copy. The cases in
`apps/pos/resources/contracts/rules/*.json` (described in that folder's `README.md`) are the contract between the two:
both run every case.

- **A change to a rule changes the PHP, this package and the cases together**, in one commit. Change the cases first;
  both test suites then say what is left to do.
- **The cases are read in place**, by a path relative to this package (`test/support/rule_cases.dart`). Never copy them.
  `POS_CONTRACTS=<a contracts folder>` runs them against another copy (a commit's, from `git archive`).
- **The sync cases too** (`apps/pos/resources/contracts/sync/cases`, `test/sync/support/sync_cases.dart`): each file
  the app applies has `test/sync/cases/<file>_test.dart` (hyphens as underscores), and `test/sync/sync_case_files_test.dart` fails while a case
  file is neither run nor deferred to a named slice, or a command type is neither parsed nor deferred. Every document
  in them reads and writes back the same (`documents_round_trip_test.dart`), and they match the JSON Schemas
  (`schemas_test.dart`). `docs/plans/pos/notes-T4.md` lists where PHP and Dart read JSON differently and how this
  package answers as PHP does.
- **Practice orders are the exception (T16).** Their rules are the tablet's alone: the server refuses every one, so no
  shared case can hold them. They are the practice branches of `OrderReducer`, taken only with `ReducerContext.practice`
  (the app's `PracticeStore` alone sets it): numbers in their own series (`TR-T1-0001`), no drawer, no flag for a day, a
  drawer or a table, and no member, email or QR receipt or tax invoice. They were ported from the backend at 1cd1cdff,
  which dropped them since. Their cases are here, in `test/practice/cases`, run by `test/practice/practice_cases_test.dart`
  and checked against the shared schemas. When the order document gains a field, bring these cases up to it too.
  `receipts.json` there isn't run yet: this package has no receipt document until T12.
- **Each case file has one test file**, `test/cases/<file>_test.dart`; `test/case_files_test.dart` fails while a case
  file has none (or a test file has no case file), as the backend's `RuleFixturesTest` does for its own side.
- Port by meaning, not line by line, but keep every rounding and ordering rule exactly: half-up away from zero,
  largest remainder with ties to the earlier weight, the order violations are reported in. Where PHP and Dart integers
  or strings behave differently, the code says so where it matters, and `docs/plans/pos/notes-T2.md` lists each place.

## Tests

From this folder, with FVM as for the app:

```sh
fvm dart test                 # every shared case, plus the package's own tests
fvm dart analyze              # the app's analysis_options (very_good_analysis) applies here too
```

`fvm flutter analyze` in `apps/pos-terminal` covers this package as well. `fvm flutter pub get` there resolves the
whole workspace.
