# Slice T10e: a paid part's details and refund, the rest as one, and the whole slice's tests

*The map for T10e's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Read first, and only these:*
- *[slice-T10.md](./slice-T10.md) calls 5–8, 11–14; `notes-T10.md` (T10b's names, T10c's strip and cards, T10d's checks);*
- *[pixel-rules.md](./pixel-rules.md).*

*This part has no reference screen: the prototype's behaviour and sizes are quoted here. Keep notes in `notes-T10.md`, section "T10e".*

## Goal

- Tapping a paid chip shows how that part was paid, and a manager can refund it.
- Once a guest has paid, the rest can be taken as one payment.
- The Paid card of a split order prints a receipt copy for each payer.
- The whole split is tested across two tills, offline, in training mode and after a restart.

## Calls this part makes (record any you change, with why)

1. **Refund works on checks too** (slice-T10 call 12), with the catalogue's refund reasons. With none set up, the toast is `drawerNoReasons`, as a void.
2. **Pay rest as one is only for an equal split with two or more parts unpaid**, once something is paid (the prototype's rule). It is a switch on the screen: nothing is recorded until the payment, which names no part and completes the order. While it is on, its slot reads "Back to guests".
3. **Copy per payer keeps the Paid card open** (the prototype's): it records a print request for each payment still holding money and turns into "Printed".

## Build

### 1. `features/checkout/ui/part_details.dart` (new): the paid chip's popover

`Future<void> showPartDetails(BuildContext chip, WidgetRef ref, OrderDocument order, SplitPartView part)`; `PartStrip.onPaid` (T10c) calls it from `checkout_page.dart`.

- Placed with `showAnchoredMenu` (`core/widgets/pos_menu.dart`), 8 under the chip, kept 16 inside the console. A tap outside closes it. 296 wide, padding 16, radius 16, white, border line, shadow 0 12 32 rgba(15,23,42,.16), rows 4 apart.
- Head: the paid check circle 24 and "{Guest 1} paid", bold.
- Rows, 14 on 32: Method; Paid (the collected amount); Rounding, when there is any ("+0.02", "−0.01"); Received and Change for cash. If a part has two payments (another till's), each payment's rows in turn under "Payment {n}", each with its own button.
- "Refund payment": danger, full width, 48.
- While it is open, its chip has a 2 px outer ring #86EFAC. Semantics: the chip is a button with "Guest 1 paid, RM 95.67"; the popover a dialog named "Guest 1 paid".

### 2. The refund, same file

`approveAndRun<OrderDocument>` (`staff/ui/approve_and_run.dart` 25) with `Permission.refund`:
- `what`: "Refund payment {n}, {method} {amount}" (the payment's place in the order; "Card RM 95.67"); `approveLabel` "Approve refund"; `reasons` from `catalog.reasons(api.ReasonKind.refund)` as `ReasonChoice`s, built as `_approveVoid` builds the void ones (`order/ui/void_flows.dart` 77).
- `run`: `refundActionsProvider.notifier.refundPayment(orderId:, paymentId:, reason:, approval:)`.
- `done`: "Payment refunded, {amount} left to pay"; `refused`: `ticketRefused(l10n, code)`.
- After it, the strip shows the part unpaid and the console lands on the first unpaid part. A check keeps its `pickCheck`. With no money held, Change split is back.

### 3. Pay rest as one

- `PartStrip`'s `trailing` (`checkout_page.dart`), when call 2 allows: "Pay rest as one" (the Change split button's look) calls `payRest(on: true)`. The current chip reads "The rest" with all that is left, the other due chips go, and the slot reads "Back to guests" (`payRest(on: false)`).
- The cash label is "The rest, cash due (rounded)". `commit` pays with `partId: null` and all that is left, so it completes the order.

### 4. Copy per payer: `features/checkout/ui/paid_card.dart` (the receipt row, 304–325)

- With two or more payments holding money, the receipt buttons become two by two, gap 8: Print, Email, QR e-receipt, "Copy per payer" (the users icon).
- A tap records `requestReceipt(kind: print, paymentId:)` for each and toasts "Printed a receipt copy for each payer ({n})"; the button becomes "Printed" with a green check. The card stays; the other three finish as today. It needs the sync outbox from `ref`, as `showPaidCard` has it.

### 5. Clean-up

- `grep -rn "T10" apps/pos-terminal/lib | head -n 20`: nothing left to do; comments no longer say a split is coming.
- The part card and the Paid card word a method the same way (`paid_parts.dart`).

## Strings (ms and zh marked x-review)

| Key | en | ms | zh |
|---|---|---|---|
| `splitMethod` / `splitPaid` / `splitRounding` / `splitChangeGiven` | Method / Paid / Rounding / Change | Kaedah / Dibayar / Pembundaran / Baki wang | 方式 / 已付 / 凑整 / 找零 |
| `splitRefund` / `splitRefundApprove` | Refund payment / Approve refund | Bayar balik bayaran / Luluskan bayaran balik | 退还付款 / 批准退款 |
| `splitRefundWhat` | Refund payment {n}, {method} {amount} | Bayar balik bayaran {n}, {method} {amount} | 退还第 {n} 笔付款，{method} {amount} |
| `splitRefundDone` | Payment refunded, {amount} left to pay | Bayaran dibayar balik, baki {amount} | 已退款，待付 {amount} |
| `splitPayRest` / `splitBackToGuests` | Pay rest as one / Back to guests | Bayar baki sekali gus / Kembali ke tetamu | 余款一次付清 / 返回各位客人 |
| `paidCopyPerPayer` / `paidCopiesPrinted` | Copy per payer / Printed a receipt copy for each payer ({n}) | Salinan setiap pembayar / Salinan resit dicetak untuk setiap pembayar ({n}) | 每位付款人一份 / 已为每位付款人打印收据（{n}） |

## Tests

**`test/features/checkout/split_refund_test.dart`** (new; screen), with `split_orders.dart`:
- guest 1's chip opens its details (card; then cash with Rounding, Received, Change); a tap outside closes it;
- Refund payment: reasons, the PIN, the toast, guest 1 unpaid and first again; the envelope has `PaymentRefunded` with the approval and cash rounding; a cancelled approval changes nothing;
- the only payment refunded: Change split back; the ticket's lines change again;
- a check refunded, with checks 2 and 3 still paid; by amount, the payments renumber;
- Pay rest as one after guest 1 of 3: all that is left, completes, the Paid card lists "Guest 1" and "Payment 2"; not offered by item, by amount, or with one guest left; Back to guests returns;
- Copy per payer: one request per payment, the card still open; a refunded payment gets none.

**`test/features/checkout/split_tills_test.dart`** (new; `Till` against `FakeSyncServer`, the other till through `applyFromOtherDevice`), each ending with the server's document equal to the tablet's after `sync()`:
- till A pays guest 1, till B pays guest 2, synced: A shows guest 3; B pays guest 1 while A's screen is on it → `PartChanged`, and the amount updates;
- both offline on the last two parts: the order stays open and settled; Complete order finishes it once, and a second completion is refused (`order_not_open`) without a second receipt;
- both offline on the same part: the flags of risk 4, and nothing left to pay;
- B adds a discount before any payment: the split goes, with its toast;
- the app restarted (a new container on the same database): the takeaway ticket and table reopen on the next unpaid part;
- in training (`storeTraining`, `floor_fixtures.dart` 573): every split action and payment on a real order says "End training first." and records nothing;
- the drawer: two cash parts file to the open session, and its expected cash is their collected amounts.

## Goldens: `test/goldens/t10e_golden_test.dart`

No references. `t10e_part_details_cash`, `t10e_refund_approval`, `t10e_rest_as_one`, `t10e_paid_two_payers` (the Paid card, two guests, Copy per payer). Check the sizes above against each; the coordinator's verifier compares them with the prototype.

## Expected differences from the prototype

- Refund is offered on checks, with refund reasons rather than void reasons.
- After a refund the amounts stay as set (C8); the prototype splits the bill again.
- "Back to guests": the prototype gives no way back from paying the rest as one.

## Checks before handing back

slice-T10.md "Checks for every part"; every T10c, T10d and T6 golden unchanged except the Paid card of two or more payments (say which). Then the emulator check with the coordinator, not on your own: a table split 3 ways in cash, card and QR; by item with a shared dish; a refund; offline.
