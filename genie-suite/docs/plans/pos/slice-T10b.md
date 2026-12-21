# Slice T10b: the split in the app's domain, and what a payment locks

*The map for T10b's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Read first, and only these:*
- *[slice-T10.md](./slice-T10.md) "Calls" (all) and "Seams"; `notes-T10.md` "T10a";*
- *[code-index.md](./code-index.md) §2; the files named below at their line ranges.*

*Keep notes in `notes-T10.md`, section "T10b". Paths below are under `lib/features/` unless they say otherwise.*

## Goal

- The app can set, change and clear a split, pay a part, complete a settled order, refund one payment and record a part's receipt, each tested against the fake server. No split screen yet: the Split bill button still says "Not available yet".
- A part-paid order's ticket shows what is left ("Pay RM 95.67 left", at a table too) and no longer offers changes the reducer refuses.

## Calls this map makes

1. **The domain lives in `checkout/domain/`**: pure classes with no Riverpod, so T10c and T10d only draw them.
2. **By item works on units.** A line of 2 is two tickable units (the prototype's rows). Units turn into the contract's whole-number weights only when the split is sent.
3. **The unfinished set-up stays in `CheckoutController`'s state**, so it goes when Checkout is left (as the prototype). A stored split survives; `CheckDraft.fromSplit` rebuilds the checks from it.
4. **A preview uses the same calculator as the split that is sent**, so the amount on a check never changes at Continue.
5. **The locked controls are drawn off, not hidden**, as the sent-line dialog does (`tables/ui/sent_line_dialog.dart` 115–140). A menu tile stays lit and says why when tapped: dimming the whole menu would read as "nothing to sell".

## Build

### 1. `checkout/domain/split_view.dart` (new)

```dart
/// A part of the stored split, or with a split by amount one payment held.
@immutable final class SplitPartView {
  final int number;            // 1-based: "Guest 2"
  final String? partId;        // null by amount
  final Money amount;
  final Money left;            // call 7's rule; zero once paid
  final List<Payment> payments; // those that still hold money
  bool get paid => left == Money.zero;
}

@immutable final class SplitView {
  static SplitView? of(OrderDocument order); // null with no split
  final OrderSplit split;
  final List<SplitPartView> parts;
  final Money left;            // PaymentDraft.leftOf(order), never below zero
  int get unpaid;
  SplitPartView? next([String? chosen]); // [chosen] while unpaid, else the first unpaid
}
```

- Equal and item: one view per `split.parts` entry. `payments` are those whose `partId` is the part's and `order.leftToRefund(payment)` is positive. `left` = `min(part.amount - order.partPaid(part.id), order left)`, never below zero.
- Amount: one view per payment still holding money, in payment order, numbered from 1, `amount` = what it still holds, `left` zero. The next payment's number is `parts.length + 1`.

### 2. `checkout/domain/check_draft.dart` (new)

```dart
typedef UnitId = ({String lineId, int unit}); // unit 0 … quantity − 1

@immutable final class CheckDraft {
  const new({this.count = 2, this.on = const {}});  // on: Map<UnitId, Set<int>>, checks from 0
  static const maxChecks = 6;

  List<UnitId> free(OrderDocument order);             // ticket order, voided lines out
  CheckDraft assign(Iterable<UnitId> units, int check);
  CheckDraft share(Iterable<UnitId> units, Set<int> checks); // 2 or more
  CheckDraft takeOff(UnitId unit, int check);         // the last sharer gone: free again
  CheckDraft add();                                   // up to maxChecks
  CheckDraft remove(int check);                       // an empty check past the 2nd; those after it move up
  CheckDraft prune(OrderDocument order);              // units no longer on the order
  List<int> get filled;                               // the checks holding something
  CheckBlock? whyNot(OrderDocument order);            // unitsFree(n), oneCheck
  List<CheckPreview> preview(OrderDocument order, Charges charges); // one per check
  List<SplitPart> toParts(OrderDocument order, Charges charges, String Function() newId);
  static CheckDraft fromSplit(OrderDocument order);
}

typedef CheckPreview = ({int units, Money amount, List<CheckRow> rows});
typedef CheckRow = ({OrderLine line, int unit, int sharers, Money gross});
```

- **Weights.** For a line, L is the least common multiple of its units' sharer counts; a check's weight is the sum over its units of L ÷ sharers; divide the line's weights by their greatest common divisor. A line all on one check is 1. A 2× line with unit 1 on A and unit 2 shared by A and B is A 3, B 1 (the README's example).
- **`toParts`.** Only filled checks, in order. `SplitCalculator.byItem(order.billAt(charges), ids, shares)`; each part's lines in the order's line order, with that check's gross, discount and net; `bill` a `BillTotals` of the check; `amount` its total.
- **`preview`.** `byItem` refuses a line on no check, an empty check and fewer than 2 checks. So pass only filled checks, plus one spare check holding the free units while there are any; drop the spare's figures. With one filled check and nothing free, its amount is the order's total. Check 1 of T3 with one Spicy Chicken Combo reads RM 30.08 (e27).
- A row's `gross` is the unit's price ÷ sharers. The sen left by a third goes on the last sharer's row, so the rows add up.
- **`fromSplit`.** Each check's units = quantity × weight ÷ the line's total weight. Give out whole units first, then share the units left among the checks with a fraction. Run the result back through the weights; a line whose weights differ goes back to free. The unfinished set-up normally survives in the controller, so this is for a reopened order.

### 3. `checkout/domain/checkout_stage.dart` (new)

`sealed class CheckoutStage` with `WholeBill`, `SetUp(SplitSetup)`, `PayPart(PayTarget)`, `EnterAmount(int number, Money left)`, `Settled`, and `static CheckoutStage of(OrderDocument order, CheckoutState state)`: the table in slice-T10.md call 2, checked in the order Settled, rest as one, SetUp, PayPart, EnterAmount, WholeBill.

```dart
/// What the console is taking now.
typedef PayTarget = ({SplitMode mode, int? number, int count, String? partId, Money amount});
```
`number` is null for "pay rest as one". `count` is the parts (by amount, 0).

`SplitSetup` (same file): `mode` (default `equal`), `guests` (default 2; 2–6), `typed` (`MoneyEntry`, `cash_setup/domain/money_entry.dart`), `checks` (`CheckDraft`), `picked` (`Set<UnitId>`); `copyWith`. Switching modes keeps all five.

### 4. A part's payment, receipt and refund

| File | Lines | Change |
|---|---|---|
| `checkout/domain/payment_draft.dart` | 17, 40, 92, 147 | `toCommand` gains `Money? amount, String? partId, String? receiptToken`. `amount` null pays all that is left (T6). `CashDraft`'s `CashDue.of` and `_slipPayment`'s `amount` (line 187) use it. |
| `checkout/domain/receipts.dart` | 11–19 | `requestReceipt` gains `String? paymentId`, passed to `ReceiptRequested`; its comment no longer says T10. |
| `orders/domain/refunds.dart` | in `RefundActions` | `Future<OrderDocument> refundPayment({required String orderId, required String paymentId, required ReasonChoice reason, required Approval approval})`: reads the order, then `PaymentRefunded` with a `RefundPart` of `leftToRefund(payment)` in the payment's tender, `CashRounding.toFiveSen(amount).adjustment` for cash when the outlet rounds (as `RefundPlan.whole` 55–62), approval `CommandApproval(approval.approverId, Permission.refund)`. Move the staff, business date and context reads `refundWhole` starts with (132–140) into a private function both use. |

### 5. `order/domain/ticket_controller.dart`, beside `pay` (390–426)

```dart
Future<OrderDocument> setSplit(String orderId, SplitMode mode, List<SplitPart> parts);
Future<OrderDocument> clearSplit(String orderId, String splitId);
Future<OrderDocument> payPart(String orderId, PaymentDraft draft,
    {required String splitId, required String? partId, required Money amount});
Future<OrderDocument> completeOrder(String orderId);
```

- Each runs in `_run`, reads `_openOrder(orderId)`, submits, then `_show`s the open order, or moves on as `pay` does once it completed.
- `payPart` throws `PartChanged` (new, beside the controller) when `order.split?.id != splitId`, when a named part's `left` (through `SplitView`) differs from `amount`, or when `amount` is more than the order's left. Its batch: `draft.toCommand(order, …, amount:, partId:, receiptToken: newReceiptToken())`; and when `order.settledNet + amount >= order.bill.total`, the unsent lines' `RoundSent` and `OrderCompleted` exactly as `pay`.
- `completeOrder`: `RoundSent` of unsent lines, `OrderCompleted`. Throws `PartChanged` if something is left to pay.
- Pull the "unsent round + completed" commands and the move on out of `pay` into private functions the three share. `pay`'s batch must not change.

### 6. `checkout/domain/checkout_controller.dart`

- `CheckoutState` (97–) gains `SplitSetup? setup`, `Money? amount` (by amount, chosen), `String? check` (the part picked to pay now), `bool rest`; `copyWith` can set each to null (`_keep`, line 75).
- Methods: `openSplit()` (Equally, 2), `pickMode`, `setGuests`, `amountKey(String, {required Money left})` (a key that would go above what is left is not taken; answers false), `amountBackspace`, `pickUnit`, `assignPicked(int)`, `sharePicked(Set<int>)`, `takeOff`, `addCheck`, `removeCheck`, `changeSplit(OrderDocument)` (the set-up of the stored split: its guests, or `fromSplit`), `chooseAmount(Money)`, `pickCheck(String partId)`, `payRest({required bool on})`, `pruneSetup(OrderDocument)`.
- `Future<int?> continueToPay(OrderDocument order, Charges charges)`: builds the parts (equal: `SplitCalculator.equally`, each `newId()`), sends `setSplit` unless the stored split has the same mode and the same amounts and lines, closes the set-up, and answers how many parts (by amount: `chooseAmount(typed)`, 0). Null when a send is running.
- `Future<void> leaveSplit(OrderDocument order)`: drops the set-up, `amount`, `check`, `rest`; `clearSplit` if a split is stored.
- `partPaid()`, called by `commit` once a part is paid and the order is still open: empty cash, slips and offline reason; `amount`, `check` and `rest` cleared; the tab stays (e23 shows Card behind guest 1's card). `nextPart()`: also back to `CheckoutTab.cash`; the page calls it when the part's card closes, and `pickCheck` when the cashier picks another check.
- `commit(CashDue due)` (266–286): with `CheckoutStage.of` a `PayPart`, calls `payPart`; with `WholeBill`, `pay` as today. Add `Future<OrderDocument?> complete()` for `Settled`. The source lookup (272–282) becomes a private function all of them use.

### 7. What a payment locks (slice-T10.md call 10)

| File | Lines | Change |
|---|---|---|
| `order/ui/order_actions.dart` | `tapMenuItem` 120–170, first statement | If the source's ticket `holdsPayment`: toast `orderItemsFixed`, return. `openItemSheet`'s callers are then all guarded: `editTicketLine` (208–221) gets the same check. |
| `order/ui/ticket_lines.dart` | `_unsentLine` 106–143 | With `ticket.holdsPayment`, pass null for `onEdit`, `onQuantity`, `onRemove`, and `onTakeaway` with `locked: true`. |
| `order/ui/ticket_line.dart` | 27–46, 108–128, `_TakeawayToggle` 192, `TrashButton` 374 | `onEdit`, `onQuantity`, `onRemove` nullable; `bool locked = false`. Null `onQuantity` draws `PosStepper` with both buttons off (`min` and `max` = the quantity, `canIncrease: false`). The toggle and trash off at 0.45 with no tap and `Semantics(enabled: false)`. The line's text stays at full strength. |
| `order/ui/dining_option_dialog.dart` | 46–64 | `canTakeaway: !ticket.isEmpty && !ticket.holdsPayment`, and Dine-in off too when `holdsPayment` (`_showDiningMenu` has `canDineIn`). |
| `order/ui/order_menu.dart` | 88–96 | Clear new items: `onTap: ticket.holdsPayment ? null : …`, as its neighbours. |
| `order/ui/ticket_footer.dart` | 148–150 | The label with money held: `orderPayLeft(formatRinggit(left))`. |
| same | 216 | With money held: `orderPayLeft(…)` too (the prototype uses one label for both). Hold (138–145) is off already. |
| `order/domain/ticket.dart` | 60–72 and the three classes | `Money get leftToPay` beside `holdsPayment`: the order's, else the bill's total. |
| `lib/app/router.dart` | 60–64 | `routesWithoutNav`'s comment no longer says T10 adds its own. |

Check the label fits beside "Print bill" at 1280 wide with RM 1,234.56 and in Malay; it stays on one line.

## Strings

| Key | en | ms | zh |
|---|---|---|---|
| `orderItemsFixed` | Part of this order is paid, so its items can't change | Sebahagian pesanan ini sudah dibayar, jadi itemnya tidak boleh diubah | 此订单已付部分款项，不能更改餐点 |
| `orderPayLeft` | Pay {amount} left | Bayar baki {amount} | 付余款 {amount} |

## Tests

Bounded: `fvm flutter test <files> 2>&1 | tail -n 40`.

**`test/features/checkout/check_draft_test.dart`** (new; orders from `support/orders.dart` `orderOf`, `lineJson`): weights for a whole line, a 2× line on two checks (1 and 1), the README's A 3 / B 1, one unit by three; `takeOff` of one of two sharers leaves it whole on the other; `remove` renumbers; `whyNot`; `prune`; the e29 checks of T3 (191.34) are 95.61 and 95.73; the e27 preview is 30.08; `fromSplit(toParts)` gives the same weights for each case above, and a set-up it can't rebuild goes back to free.

**`test/features/checkout/split_view_test.dart`** and **`checkout_stage_test.dart`** (new): each row of call 2's table; a refunded part is unpaid again; a payment with no part lowers what the next part owes; by amount numbers only payments that hold money.

**`test/features/checkout/split_flow_test.dart`** (new; `Till` and `FakeSyncServer` set up as `checkout_flow_test.dart` 22–108). After each, `till.sync()`, no flags but `cash_without_drawer` on an order with a cash payment (as `checkout_flow_test.dart` 316), and the server's document equals the tablet's:
- 107.27 by 2: `SplitSet` with 5363 and 5364; guest 1 in cash 53.65 (rounding +2) sends `PaymentTaken` alone, with its part and token; guest 2 by card sends payment, round and completion; the order completed, the ticket a new draft;
- the same at a table with `TableTicket`: the table free only after the last part;
- by item with a shared line; by amount 50.00, then the rest;
- Continue with the same parts sends nothing; Change split sends a new ID; `clearSplit`;
- a discount after `SplitSet` drops it; after a payment, setting a split is refused `order_has_payment`;
- `PartChanged` when the server's copy had the part paid: `till.server.applyFromOtherDevice([...])` then `till.sync()` before `payPart`;
- settled but open: both parts paid, one from the other device while this till is offline; `completeOrder` closes it;
- `refundPayment` of a cash part (rounding −), the part unpaid again, then paid by card and completed; refunding the only payment unlocks `SplitSet`;
- `requestReceipt(paymentId:)` keeps the payment's ID in its envelope.

**`payment_draft_test.dart`**: an amount, part and token for cash and card. Its existing tests pass unchanged.

**Locks**: in `test/features/order/order_screen_test.dart` beside "a payment on the order turns Dine-in off" (500) and in `test/features/tables/table_order_actions_test.dart` beside "once the order holds a payment, nothing changes" (304): with `withCardPayment(...)`, tapping a tile toasts `orderItemsFixed` and no command is recorded; stepper, toggle, trash, options, Clear new items and both dining rows do nothing; Send and Print bill still work; the buttons read what is left.

## Goldens

None new. Every T5, T6 and T9 golden unchanged.

## Expected differences

- The prototype leaves the ticket's controls on when part-paid and offers a manager's unlock (decision 1). Here they are off.

## Checks before handing back

slice-T10.md "Checks for every part". In the notes: the names T10c–T10e call, and any signature that changed from this map.
