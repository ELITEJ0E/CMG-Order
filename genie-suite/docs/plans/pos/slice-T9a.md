# Slice T9a: the table commands in `pos_rules`

*The map for T9a's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal/packages/pos_rules`. Plan: [plan.md](./plan.md), the T9 row. Read first, and only these:*
- *[slice-T9.md](./slice-T9.md) "Calls" (1, 3, 15, 19, 20) and "The `pos_rules` work";*
- *[code-index.md](./code-index.md) §2 (`pos_rules`) and §3 (the shared cases, "read in place");*
- *`notes-B9.md` (the backend's signatures and refusal order) and `notes-T8.md` "Part 1" (T8a's port: the shape of this part).*

*Keep notes in `notes-T9.md`, section "T9a". After a compaction, read them and this map before any code.*

## Goal

No screens. `pos_rules` applies B9's six table commands as `App\Domain\Order\OrderReducer` does, and runs B9's shared cases (`tables.json`, `rounds.json`, `merge.json`) in place. After T9a, `SyncCommand.parse` throws `UnsupportedCommand` only for T10's, T11's and T15's commands.

## Port from PHP (`apps/pos/app/Domain/Order/OrderReducer.php`)

Each function line for line, keeping PHP's checks in PHP's order (the codes decide which case passes). PHP lines at the time of writing:

| PHP | Lines | Dart (`lib/src/sync/order_reducer.dart`) |
|---|---|---|
| `changeTicket` placement | 264–310 | `_changeTicket` (318–370): `BillPrinted` and `OrderMoved` join `RoundSent` **before** `_assertNoPayment` (they leave the bill); `LineVoided`, `LinesTakeawaySet`, `OrderSeated` join the switch **after** it, each with `command.bill`, then `_billed(changed.copyWith(split: null), …)` as the others |
| `merge` | 1212–1302 | `static (OrderDocument, OrderDocument) merge(OrderDocument? into, OrderDocument? from, CommandEnvelope envelope, OrdersMerged command, ReducerContext context)` |
| `seat` | 1303–1317 | `_seat` |
| `sendRound` | 1318–1348 | `_sendRound` exists (T6): check it against PHP (`round_exists`, `line_already_sent`, `line_voided`) |
| `move` | 1349–1367 | `_move` |
| `voidLine` | 1368–1386 | `_voidLine` (it takes the acting staff: `StaffChecks.actor`) |
| `setTakeaway` | 1387–1404 | `_setTakeaway` |
| `atTable`, `table`, `tableFlags` | 1405–1448 | exist (`_table` ≈1452, `tableFlags` ≈1467): check, extend if PHP's differ |
| `assertMode` | 1449–1455 | the training checks on both orders of a merge |
| `earlier` | 1456+ | `seated_at` of the merged order |

- `OrderReducer.apply` (60–230): drop the `deferredTo` refusal for the six (line 69 stays for the later ones); route `OrderSeated`, `LineVoided`, `LinesTakeawaySet`, `BillPrinted`, `OrderMoved` to `_changeTicket` (where `RoundSent` is routed at 202); `OrdersMerged()` in `apply` throws `StateError('OrdersMerged changes two orders: OrderReducer.merge.')`, as PHP's `apply` refuses it.
- `merge` refusal order (notes-B9): staff checks (`StaffChecks.actor`, `flags`), `merge_same_order`, then per side, target first: `order_not_found`, `order_closed`, `order_not_open`, `order_not_dine_in`, `order_has_payment`; training: `assertMode` on both, then `tax_invoice_exists` for a source with a request; then `line_exists`, `discount_applied_twice`, `one_bill_discount_per_order`. The result: target with the source's lines and rounds (rounds in `sent_at` order), guests summed, the earlier `seated_at`, the source's bill discount carried, the split dropped on both, the member rule (the target keeps its own; with none it takes the source's capture), then `_billed` with `command.bill` (`bill_differs` on the target); the source with status `merged`, its lines and discounts as they were (read the PHP for exactly what the source keeps). Every code already exists in `rejection.dart` / `flags.dart`; add one only if PHP has one Dart lacks.
- `lib/src/sync/commands.dart`: remove `String get deferredTo => 'T9';` from `OrderSeated` (702), `LineVoided` (787), `LinesTakeawaySet` (835), `BillPrinted` (865), `OrderMoved` (893), `OrdersMerged` (936), and the doc lines that say "applies it with the tables (T9)". `SyncCommand.parse` needs no change (the classes parse already).
- `lib/src/sync/records.dart`, `recordsOf` (60–80): `OrdersMerged(:final orderId, :final sourceOrderId) => [RecordRef(order, orderId), RecordRef(order, sourceOrderId)]` before the generic `OrderCommand` arm (target first: the app's outbox reads `first` as the answer).
- `lib/src/sync/sync_reducers.dart`: `apply` (37–84) throws `ArgumentError` for an `OrdersMerged` (two records); a new `static (OrderDocument, OrderDocument) applyMerge(OrderDocument? into, OrderDocument? from, CommandEnvelope envelope, ReducerContext context)` parses the envelope (stored as `apply` does) and calls `OrderReducer.merge`. Export it as `apply` is.

## The shared cases

- `test/sync/support/sync_cases.dart`:
  - `runFiles` gains `tables`, `rounds`, `merge`; `deferredFiles` (75–85) loses them; `deferredCommands` (89–104) loses the six T9 entries;
  - `run` (241–255): for an `isMerge` case, `state` and `expected` are `{into, from}`; every merge case holds one command, an `OrdersMerged` (assert it, so a case added later with more fails loudly rather than running wrong), applied through `SyncReducers.applyMerge(into, from, …)`, and the answer compared as `{into: …toJson(), from: …toJson()}` (a side null stays null), as PHP's `SyncCases.php:98`;
  - `checkCase` (214–238): the read-back check per side for a merge;
  - `testAppliedCasesOfDeferredFiles` (430–439): its `isMerge` skip stays (only `split` and later files remain deferred; `split.json`'s two cases with T9 commands now run there, since `deferredTo` no longer names T9).
- `test/sync/sync_case_files_test.dart` checks `runFiles` ∪ `deferredFiles` = the files and no case skipped in a run file: it passes once the maps move.
- `test/practice/cases/merge.json` (`contracts/rules/merge.json`) is T16's practice file: leave it.
- Counts to expect: tables 25, rounds 26, merge 20 cases newly run (71); `split.json` 2 more applied-in-deferred cases. Baseline at T8a: 2603 passing, 0 skipped (`notes-T8.md`); give the new total in the notes.

## Tests beyond the cases

`test/sync/table_commands_test.dart` (as `refund_commands_test.dart`):
- `recordsOf` a merge → `[target, source]`; any other T9 command → its order;
- `SyncReducers.apply` refuses an `OrdersMerged` (`ArgumentError`); `applyMerge` routes it;
- `SyncCommand.parse` no longer throws `UnsupportedCommand` for the six, still does for `SplitSet` (T10).

## Checks before handing back

- `cd apps/pos-terminal/packages/pos_rules && dart analyze && dart test 2>&1 | tail -n 40`: all pass, none skipped.
- `grep -rn "'T9'" lib test | head -n 5` finds nothing.
- The app still builds against the package: `cd apps/pos-terminal && fvm flutter analyze 2>&1 | tail -n 20` (a `switch` over commands in the app that the new arms affect: none expected; the app's own tests are T9b's).
- `git status --short` shows only `packages/pos_rules` and `docs/plans/pos/notes-T9.md`.
- Notes "T9a" in `notes-T9.md`: the signatures (`OrderReducer.merge`, `SyncReducers.applyMerge`, `recordsOf` for a merge), the test count, any PHP behaviour the port found surprising.
- Report at most 15 lines, pointing to the notes.
