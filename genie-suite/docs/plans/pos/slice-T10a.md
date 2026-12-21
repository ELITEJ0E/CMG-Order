# Slice T10a: `pos_rules` applies the split

*The map for T10a's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal/packages/pos_rules`. Read first, and only these:*
- *[slice-T10.md](./slice-T10.md) calls 3, 4, 9;*
- *`apps/pos/resources/contracts/sync/README.md`, "Split bills" (from line 164);*
- *the PHP to port: `apps/pos/app/Domain/Order/OrderReducer.php` 470–555 (`setSplit`, `equalParts`, `checks`) and 635–642 (`clearSplit`).*

*Keep notes in `notes-T10.md`, section "T10a".*

## Goal

`SyncReducers.apply` takes `SplitSet` and `SplitCleared` with the backend's result, refusals and flags, and all 58 cases of `split.json` run with none skipped. No app code changes.

Everything else the split needs is ported already: `SplitCalculator`, the commands and their parsing, `OrderSplit`, a payment's part flags and token, `PaymentRefunded` on an open order, `ReceiptRequested` with a `payment_id`, and the split dropped by a bill change. Don't rewrite it.

## Calls this map makes

1. **Both commands go through `_changeTicket`**, so the open check (`order_not_open`) and the payment check (`order_has_payment`) are the ones every bill change has. They return before `_billed`: the bill does not change, and `_billed`'s caller clears the split.
2. **Compare the parts as their documents** (`toJson`), as PHP compares `toArray()`: order, IDs, amounts, lines and bill. Encode both lists with `jsonEncode` and compare the strings; the same `toJson` writes both, so key order is the same.
3. **No change to the order of checks.** PHP's order decides which code a bad command answers: each part's lines exist and are not voided; then the mode's calculator; then the amounts add up; then the flag.

## Build

| File | Lines | Change | Calls |
|---|---|---|---|
| `lib/src/sync/commands.dart` | 1045–1046, 1092–1093 | Drop `deferredTo` from `SplitSet` and `SplitCleared`. | |
| `lib/src/sync/order_reducer.dart` | 69–71 | The comment no longer names B10's split. | |
| same | 340–362, 368–369 | Move `SplitSet() \|\| SplitCleared()` from the `UnsupportedCommand` arm to the `_changeTicket` arm. | |
| same | after 495 (`_assertNoPayment(order, 'its lines, discounts and split are fixed')`) | `if (command is SplitSet) return _setSplit(order, command, envelope, context, flags);` and `if (command is SplitCleared) return _clearSplit(order, command);` | below |
| same | beside `_calculate` (1525) | The four functions below. | `SplitCalculator`, `_calculate(order, context) → Bill` |

```dart
static OrderDocument _setSplit(OrderDocument order, SplitSet command,
    CommandEnvelope envelope, ReducerContext context, List<Flag> flags);
static List<SplitPart> _equalParts(OrderDocument order, SplitSet command);
static List<SplitPart> _checks(OrderDocument order, SplitSet command, ReducerContext context);
static OrderDocument _clearSplit(OrderDocument order, SplitCleared command);
```

`_setSplit`:
1. For each part's line: `order.line(id)`, else `lineNotFound` with "Order {displayNumber} has no line {id}."; a voided one is `lineVoided` with "Line {id} is voided: it is on no check.". Lines 789–800 have the same pattern.
2. `calculated` by mode: `equal` → `_equalParts`, `item` → `_checks`, `amount` → `[]`.
3. Unless `amount`: `SplitCalculator.byAmount(order.bill.total, [for (final part in command.parts) part.amount])`. Only its refusals matter (`split_amount_not_positive`, `split_amounts_mismatch`).
4. If the two lists differ, add `Flag(FlagCode.splitDiffers, {'split_id': …, 'sold': […toJson()], 'calculated': […toJson()]}, envelope.commandId)`.
5. Return `order.copyWith(split: OrderSplit(id: command.splitId, mode: command.mode, parts: command.parts, setAt: envelope.occurredAt, setBy: envelope.staffId))`. The device's parts stand.

`_equalParts`: `SplitCalculator.equally(order.bill.total, command.parts.length)`, each amount with the command's part ID in order, no lines, `bill: null`.

`_checks`: one `LineShare(lineId:, checkId: part.id, weight:)` per part line, in the command's order; `SplitCalculator.byItem(_calculate(order, context), [part ids], shares)`. Each `Check` becomes a `SplitPart`: its `total`; the command's lines in the command's order and weight, each with that check line's gross, discount and net; `bill` a `BillTotals` of the check's gross, discount, net, service charge, tax and total.

`_clearSplit`: `splitNotFound` ("Order {displayNumber} has no split {id}.") unless `order.split?.id == command.splitId`; else `copyWith(split: null)`.

An `InvalidSplit` is a `RuleViolation`: `SyncReducers` (`sync_reducers.dart` 86, 119) already turns it into a refusal with its code. Don't catch it.

## Tests

| File | Change |
|---|---|
| `test/sync/support/sync_cases.dart` | `'split'` from `deferredFiles` (79–86) to `runFiles` (45–75), with a one-line comment as its neighbours have; drop `SplitSet` and `SplitCleared` from `deferredCommands` (88–98). |
| `test/sync/cases/split_test.dart` (new) | As `rounds_test.dart`: the doc comment and `void main() => testCases('split');`. |
| `test/sync/table_commands_test.dart` | 54–61 says a split command is still deferred: replace it with a test that `recordsOf` names the order for `SplitSet` and `SplitCleared`, in the shape of the test above it (48–52). |
| `test/sync/applied_in_deferred_files_test.dart` | The doc comment names B10 and the split: only members and kitchen are left. Check it still finds cases to run. |
| `README.md` "Staying in step", `lib/src/sync/order_reducer.dart` class doc | Mention the split where the applied commands are listed, if they list them. |

`sync_case_files_test.dart` and `schemas_test.dart` should pass unchanged. A case that fails is a wrong port, or a contract and PHP that disagree: check the PHP, put a real disagreement in the notes, and don't edit the case.

The app must still compile: `grep -rn "deferredTo\|SplitSet" apps/pos-terminal/lib | head -n 20` finds nothing that relies on the deferral.

## Goldens, expected differences

None.

## Checks before handing back

- `fvm dart analyze` clean and `fvm dart test 2>&1 | tail -n 20` passes; the count rises by `split.json`'s 58 cases, less the ones the deferred-file test ran before. Give both counts.
- `fvm flutter analyze` and `fvm flutter test 2>&1 | tail -n 40` in `apps/pos-terminal` pass unchanged.
- The rest of slice-T10.md's "Checks for every part".
