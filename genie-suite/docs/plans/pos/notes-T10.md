# Notes: T10 (split bill)

*One file for the slice, a section per part. After a compaction, read your part's section and its map before any code.*

## T10a: the split commands in `pos_rules`

### Progress

- [x] `commands.dart`: `deferredTo => 'T10'` gone from `SplitSet` and `SplitCleared`
- [x] `order_reducer.dart`: both go through `_changeTicket`; `_setSplit`, `_equalParts`, `_checks`, `_clearSplit`
- [x] `split.json`: all 58 cases run, none skipped; no contract case, schema or PHP changed; no disagreement found
- [x] `table_commands_test.dart`: `recordsOf` names the order for both commands
- [x] Final runs (below)

### Names later parts call

Nothing new is public. Build `SplitSet(orderId:, splitId:, mode:, parts:)` and `SplitCleared(orderId:, splitId:)`, and
apply them with `SyncReducers.apply`, as any order command; `recordsOf` answers their order. What the app should know:

- **`SplitSet`** replaces any split. `order.split` then holds the command's own parts, `setAt` and `setBy` from the
  envelope. The bill, server bill and discounts are unchanged.
- **Its refusals, in this order**: `order_closed` (or `order_not_open` when held), `order_has_payment`,
  `line_not_found` / `line_voided`, the calculator's (`split_parts_out_of_range`, `line_not_on_a_check`, `empty_check`), then
  `split_amount_not_positive` and `split_amounts_mismatch`.
- **No `split_differs` flag** needs the parts exactly as the reducer works them out: `SplitCalculator.equally` of
  `order.bill.total` by position with `lines: []` and `bill: null`; or `SplitCalculator.byItem` of
  `order.billAt(charges)`, each line's gross, discount and net and the check's `bill` from its `Check`. The order of the
  lines within a check is free.
- **`SplitCleared`** of a split the order no longer has is `split_not_found`.

### Departures from the map

- `_checks` has a helper, `_checkPart(SplitPart, Check)`, for one check's document part.
- `README.md` is unchanged: neither "Staying in step" nor its table lists the applied commands.
- `applied_in_deferred_files_test.dart` still finds one case to run (24 before, 23 of them `split.json`'s): a
  `kitchen.json` round. `members.json` has none, so the doc comment names only `kitchen.json`'s.
- `table_commands_test.dart`: the two commands are rows of the existing `recordsOf` loop, not a test of their own.

### Final runs

| Run | Before | After |
|---|---|---|
| `fvm dart test`, `packages/pos_rules` | 2703 | 2774 |
| `fvm flutter test`, `apps/pos-terminal` | 1099 | 1099 |

`fvm dart analyze` and `fvm flutter analyze` are clean; no golden changed. The 71 more: `split.json`'s 58 less the 23
the deferred-file test ran, the 35 cases of it that `schemas_test.dart` now writes out, and `recordsOf` (two in, one
out).

## T10b: the app's split domain, and the payment locks

### Progress

- [x] `split_view.dart`, `check_draft.dart`, `checkout_stage.dart` and their tests
- [x] A part's payment, receipt and refund
- [x] The ticket controller's and the checkout controller's actions; `split_flow_test.dart` against the fake server
- [x] What a payment locks, and "Pay RM x left"
- [x] Final runs (below)

No split screen is drawn: Split bill still says "Not available yet". No bug found in `pos_rules` or the PHP.

### Names later parts call

In `features/checkout/domain/`:

- **`SplitView.of(order)`** (null with no split): `split`, `parts`, `left`, `unpaid`, `part(partId)`, `next([chosen])`.
  `SplitPartView`: `number`, `partId` (null for a payment by amount), `amount`, `left`, `payments`, `paid`.
- **`CheckDraft({count, on})`**, by item, immutable: `assign(units, check)`, `share(units, checks)`,
  `takeOff(unit, check)`, `add()`, `remove(check)`, `prune(order)`, `free(order)`, `preview(order, charges)`,
  `toParts(order, charges, newId)`, `CheckDraft.fromSplit(order)`. Checks count from 0. `whyNot(order)` is null when ready,
  else `UnitsFree(count)` or `OneCheck()`. `UnitId` is `(lineId:, unit:)`.
- **`CheckoutStage.of(order, state)`**: `WholeBill`, `SetUp(setup)`, `PayPart(target)`, `EnterAmount(number:, left:)`,
  `Settled`. `SplitSetup`: `mode`, `guests`, `typed`, `checks`, `picked`.
- **`CheckoutController`**: `openSplit()`, `changeSplit(order)`, `pickMode`, `setGuests`, `amountKey(key, left:)` (false when
  it would pass what is left), `amountBackspace()`, `pickUnit`, `assignPicked(check)`, `sharePicked(checks)`,
  `takeOff(unit, check)`, `addCheck()`, `removeCheck(check)`, `pruneSetup(order)`, `chooseAmount(amount)`,
  `pickCheck(partId)`, `payRest(on:)`, `nextPart()`, `continueToPay(order, charges)`, `leaveSplit(order)`, `commit(due)`,
  `complete()`. `state.paying` is true while any of the last four sends.
- **`requestReceipt(..., paymentId:)`** for a part's receipt; `PaymentDraft.toCommand(..., amount:, partId:, receiptToken:)`.

Elsewhere:

- **`TicketController`**: `setSplit(orderId, mode, parts)`, `clearSplit(orderId, splitId)`,
  `payPart(orderId, draft, splitId:, partId:, amount:)`, `completeOrder(orderId)`. The last two throw **`PartChanged`** when the
  order is no longer as the page showed it; nothing is sent. The page must catch it, as it does `CommandRejected`.
- **`RefundActions.refundPayment(orderId:, paymentId:, reason:, approval:)`**.
- **`Ticket.leftToPay`**; strings `orderPayLeft(amount)` and `orderItemsFixed`.

### Departures from the map

- `partPaid()` is not public: `commit` starts the next part fresh itself. `pickCheck`, `nextPart` and `payRest` start
  fresh too; the first two go to Cash, `payRest` keeps the tab.
- A chosen amount above what is left now (another till paid) goes back to `EnterAmount` or the set-up. "The rest" counts
  only while money is held, and `Settled` only on an open order.
- What is typed by amount lives in `setup.typed`. In `EnterAmount` the first key opens a set-up for it; the stage stays
  `EnterAmount`.
- `commit` answers null in `SetUp`, `EnterAmount` and `Settled`. `continueToPay` answers null when the set-up isn't ready.
- `payPart` also throws `PartChanged` for an amount of nothing, and for "the rest" when it isn't all that is left.
- `TicketLine` takes one `locked` flag; its callbacks stay required and are ignored while locked. A tap on a locked
  line's name does nothing; `editTicketLine` still says "items are fixed" if a payment lands first.
- **"Pay RM 1,234.56 left" did not fit** (166 px in English, 192 in Malay; 112 beside Send, 165 beside Print bill or
  Hold). While a payment is held, the pay button and Send have 8 px of padding instead of 24, and the pay button has
  the wider share of the row beside Send. Without a payment nothing is drawn differently.
- **One T9 expectation is reversed**: "a payment turns Move table and Void order off" expected Clear new items to stay on
  (T9e's call 2). slice-T10's call 10 turns it off, as the reducer refuses it.

### For later parts

- A check worth RM 0.00 (only free items on it) is refused by the reducer, `split_amount_not_positive`. The draft doesn't
  foresee it, so the cashier gets the toast for a refused change (T10d).
- The test bill of RM 107.27 is `BUR-003`, `PIT-002`, `STK-002`.

### Final runs

| Run | Before | After |
|---|---|---|
| `fvm flutter test`, `apps/pos-terminal` | 1099 | 1187 |

`fvm flutter analyze` is clean; no golden changed.

## T10c: the split screens, Equally and By amount

### Progress

- [x] Strings in the three ARBs (ms and zh `x-review`), all of the map's plus `splitTooSmall`
- [x] Equally: set-up, strip, a part's payment, its card (e07, e24, e25, e23)
- [x] By amount (e22, e26)
- [x] Settled, and the Paid card's rows
- [x] `split_screen_test.dart`, `t10c_golden_test.dart`, `test/helpers/split_orders.dart`
- [x] Measured: [notes-T10c-measurements.md](./notes-T10c-measurements.md), nothing over 2 px but the order number's width
- [x] Final runs (below)

Not done here: no run on the emulator.

### Names later parts call

- **`CheckoutConsole`** (`checkout_console.dart`): the console by stage, out of `checkout_page.dart`. T10d gives
  `SetUp(setup: item)` its body there (empty now), and the By item tab its set-up in place of the toast; `_ChangeSplit`
  opens Equally for another till's checks until then.
- **`CheckoutScope`** gained `openSplit`, `continueToPay`, `leaveSplit`, `complete`. T10d's question before Back to full
  bill goes in the page's `_leaveSplit`. `_run` is where every send answers `CommandRejected` and `PartChanged`.
- **`PartStrip(view:, target:, onPick:, onPaid:, trailing:)`**: T10e passes `onPaid` (a paid chip is a button once it has one).
- **`showPartPaidCard`**, **`PaidFrame`**, `PaidHead`, `PaidTile`, `PaidRow`, `PaidReceiptButton(done:)`, `paidMethodOf`,
  `paidChangeOf`, `paidSubtitleOf` (`paid_parts.dart`). `part: true` on the frame and the rows is the part's card.
- **`l10n.partName(mode, n)`, `paymentName(order, payment)`, `splitTag(order, state)`, `partSemantics(...)`** (`split_words.dart`).
- **`ConsoleTab`** and `PartCircle` (`checkout_parts.dart`); `PosStepperStyle.guests`; `MoneyEntry.of(amount)`.
- Tests: `t3SplitJson(catalog, split:, payments:)` (RM 191.34), `equalSplit`, `partPayment`, `pumpTableCheckout`.

### Departures from the map

Domain (T10b's names, changed):

- **`amountKey(key, left)` answers `Money?`**: the amount refused because it is above what is left, else null, also for a
  key that changes nothing. Only the first may show "RM x is more than the RM y left"; a bool could not tell them apart.
- **`chooseAmount(amount)` types the amount** and `continueToPay` takes it. It used to close the set-up without storing a
  split, so Pay remaining fell back to the whole bill.
- `pickMode` opens a set-up when none is open: with a split by amount stored and nothing paid, the tabs did nothing.

Screens:

- **A bill too small to split**: Split bill on less than 2 sen stays on the whole bill and toasts `splitTooSmall`; Equally
  with a guest at RM 0.00 holds Continue and says the same. Back to full bill always works. RM 0.00 is paid whole in cash.
- The set-ups own their commit (and the keypad), so each has one place for why it is off.
- Split bill is off while money is held. The "split was removed" toast is not shown while a set-up is open (it reckons
  again and stays) or when this till took the split off.
- A part's name wins over "Balance" on the cash display while its card is up: the next part already stands behind it.
- The Paid card's rows scroll past 8 (a bill paid by amount many times over). With no payment holding money (a bill of
  RM 0.00) it lists them all.
- With no next part the card's button says "Done" (the split was dropped by another till meanwhile).
- **Where the references differ from the map, they won**: the strip's amounts are 16 bold (not 14 semibold); grey labels, a due
  chip's amount and the tag's icon are `#4B5565` (not `#64748B`); Change split and Pay remaining have 18 px of padding;
  Back to full bill's label sits 10 from the left and 18 from the right; the Guests stepper is 135×51 (`large` is 50 tall
  and 5 px narrower, hence the new style).
- **The Paid card keeps T6's greys and footer**, which are not the prototype's (row labels `#334155` for `#4B5565`,
  "Receipt" `#0F172A` for `#334155`, 24 under the footer for 20), since its goldens may not move. `PaidFrame.part` is that
  difference only; drop it if those goldens are ever remade.
- `t10c_six_guests_paying`: six chips of RM 31.89 just fit, so nothing scrolls in it. A test with 9 payments covers it.

### Final runs

| Run | Before | After |
|---|---|---|
| `fvm flutter test`, `apps/pos-terminal` | 1187 | 1225 |

`fvm flutter analyze` is clean; no existing golden changed. One test was edited, not weakened: `split_flow_test.dart`'s
`amountKey` expectations follow its new answer.

## T10d: splitting by item

### Progress

- [x] The bill as the items to put on checks (`check_items.dart`), the checks (`check_board.dart`)
- [x] Share between checks, and Discard these checks?
- [x] A check's own bill in the panel while it is paid
- [x] Change split opens the same checks, whoever stored them; By item's toast gone but for a bill of one item
- [x] `split_by_item_test.dart`, `t10d_golden_test.dart`
- [x] Measured: [notes-T10d-measurements.md](./notes-T10d-measurements.md), nothing over 2 px but the order number's width
- [x] Final runs (below)

Not done here: no run on the emulator.

### Names later parts call

- **`CheckDraft.whyNot(order, charges)`** takes the charges now, and answers `NothingToPay(check)` for a check of free
  items (the reducer's `split_amount_not_positive`). `CheckDraft.largestShare(units, sharers)`. `CheckPreview` has
  `serviceCharge` and `tax`.
- **`BillRow(line:, share:, ruled:)`** and **`LineDetails(line:, units:, note:, tag:)`** (`bill_row.dart`): what `_Line` in
  `checkout_bill.dart` was. `LinePart` is a check's part of a line; `shareText(...)` (`split_words.dart`) reads it, "1 1/2".
- `CheckoutBill._checkOf(stage)` picks the check whose bill the panel shows; `_Totals(check:)` draws its figures. Anything
  but a check to pay, and a check stored without its bill, has the whole order's panel.
- `showShareChecksDialog`, `showDiscardChecksDialog`; `MoveButton` (`checkout_parts.dart`), white with a thin edge.
- Core: `SideFade(extent:)` (`scroll_fade.dart`, out of `part_strip.dart`), `PosDialog` without a `body`,
  `PosButtonColors.borderWidth`.

### Departures from the map

Behaviour:

- **A toast without an action lets taps through** (`toasts.dart`, every screen). "Split into 2 checks" lies over the
  keypad's 0 for 2.6 s as in e29, and took its taps: 50 was entered as 5.
- **Leaving Checkout closes a dialog over it first** (`_leave`): with Discard or Share open on a takeaway cancelled by
  another till, going back closed the dialog and left the cashier on a dead page.
- **Continue is held for a check with nothing to pay**: "Check 2 has nothing to pay. Add an item with a price to it."
- The columns scroll to a check just added, and fade on both sides.
- A check's meta says "with SC" alone too (an order without SST). The Move button's label names its check for a screen reader.

Looks:

- **A column is at least 232 wide, not 200**: at 200 the menu's longer words broke in two ("Carbona/ra"). 2 and 3 checks
  share the width as before; the fourth still shows at the edge.
- Where the references differ from the map, they won: Share and Move are white with a `#D5DCE8` edge and ink labels 18 bold
  (not accent); type is 16 and 14; greys are `#4B5565`; the items to split leave out the kitchen's note; the dialog's text is
  its subtitle; the last row of a check has no line under it.
- **The whole order's panel keeps that last line**, which the references don't have either (e01, e07): T6's and T10c's
  goldens have it and may not move. `BillRow.ruled` is there if they are ever remade.

Known: a share's sen left goes to the last sharer on the board, and where the calculator puts it on the bill once split. The
checks' totals are the same before and after.

### Final runs

| Run | Before | After |
|---|---|---|
| `fvm flutter test`, `apps/pos-terminal` | 1225 | 1259 |

`fvm flutter analyze` is clean; no existing golden changed. One test was replaced: `split_screen_test.dart`'s "By item is
not available yet" is now "By item opens the checks, and another way its own set-up". `check_draft_test.dart`'s `whyNot` calls
pass the charges, their expectations as before.

## T10e: refunding a part, the rest as one, copies, and two tills

### Progress

- [x] A paid chip's details (`part_details.dart`), and the refund with a reason and a manager's PIN
- [x] Pay rest as one, and Back to guests
- [x] Copy per payer on the Paid card
- [x] `split_refund_test.dart` (screens), `split_tills_test.dart` (two tills, offline, a restart, the drawer),
  `t10e_golden_test.dart`
- [x] Final runs (below)

Not done here: no run on the emulator. `t10c_six_guests_paying.png` fails and waits for a decision (below).

### A fault in T10b and T10c, fixed

**What was typed for one payer was carried to the next.** With guest 2's approval code or cash typed, another till paying
guest 2 moved the console to guest 3 with both still in. `CheckoutStage.payer` says whose turn a stage is, and
`_followSplit` (`checkout_page.dart`) starts afresh (`payerChanged()`) when it changes, also after a payment that was
refused while the page was frozen (`_resume`). By amount the payer stays when the payments before are renumbered.

### Names

- `showPartDetails(chip, order, part, within:)` answers the `Payment` to refund; `approvePartRefund(...)` asks for it.
  `PartStrip.onPaid` gives the chip's context. `CheckoutScope.refund`, `CheckoutController.refund` and `payerChanged()`.
- `SplitView.canPayRest`; `CheckoutStage` takes `state.rest` only then. `requestCopies(...)` (`receipts.dart`): all or none.
- `paymentNumberOf(order, payment)` (`split_words.dart`); `formatSigned` (`money_format.dart`, out of `cash_stage.dart`).
- Core: `showAnchoredMenu(within:)` (under its widget, inside a rectangle, no scrim), `showPosDialog(scrim:)`,
  `SideFade(overhang:)`.

### Departures from the map

- **The details close before the approval opens**, and follow the order while open: another till's payment of the part joins
  them, and they close once none holds money. They have no scrim: the map gives a soft shadow and a ring, and no scrim.
- **A refused refund says "That payment was already refunded."** (`splitRefundGone`, new) for `refund_exceeds_paid` and
  `payment_not_found`, not the general refusal.
- **Payments are numbered among those that still hold money**, as the chips by amount and the Paid card are, not by their
  place in the order.
- **`refundPayment` refuses an order that is not open** (`order_not_open`): the reducer takes it and flags it
  `refund_beyond_excess`.
- **The rest ends** when its only payment is refunded or one guest is left, and does not come back by itself.
- The Paid card's rows scroll when the screen is too low for them. Two rows of receipts left no room for 8.

### Existing golden that has to change

`t10c_six_guests_paying.png` (guest 4 of 6, 3 paid) was made before Pay rest as one, which section 3 of the map puts in that
strip: the button takes its place and the chips scroll in what is left. Only the strip differs (x 457 to 1247, y 33 to 77).
The map expected no golden to change but a Paid card of two payments, and none of those exists. Not regenerated.

### Final runs

| Run | Before | After |
|---|---|---|
| `fvm flutter test`, `apps/pos-terminal` | 1259 | 1326, 1 failing (the golden above) |

`fvm flutter analyze` is clean.

## T10: fixes after the checks

Nine faults two independent checks found in T10a to T10e.

| # | Fault | Fix |
|---|---|---|
| 1 | Big amounts cut on the paid cards | `PaidTile` shrinks an amount only when it is too wide, and keeps its line's height so both tiles stay level. The cash display, the amount set-up and the strip were measured up to RM 99,999.99 in the three languages: nothing is cut there. |
| 2 | A part-paid takeaway could be held | `TicketController._held`, the one sender of `OrderHeld`, refuses an order that holds money (`order_has_payment`), for `hold()` and `resume()`. "Held orders" is off in the order menu meanwhile. |
| 3 | A set-up outlived another till's first payment | `CheckoutController.dropSetup()`, called by `_followSplit` when the order starts to hold money. It leaves `amount`, what this till chose at Continue. |
| 4 | More than 100 lines on a check | `CheckDraft.whyNot` gives `TooManyLines`. |
| 5 | The paid chip's details too small | 16 px rows, a 28 circle, 4 under the header, 12 above the button: 296 x 306 with five rows. |
| 6 | By amount's error in two lines under "Remaining" | One line, 16 px bold, left of "Pay remaining" and centred on it; two lines at most. |
| 7 | An empty check's x | A 40 circle in place of the total, tap area 48 x 50. |
| 8 | Options cut in the check columns | `LineDetails(wraps: true)`, there only. |
| 9 | The strip centred the paying chip | It scrolls as far as needed to leave 24 at the right edge, and back when the payer is left of the view. |

### Departures

- **`TooFinelyShared` as well as `TooManyLines`.** `SplitSet`'s schema also limits a line's weight to 9999, which hundreds of
  one item shared three, four and five ways would pass. Continue says so too.
- **An earlier payer also gets 24 px** at the left edge, where the strip has room; the prototype doesn't say.
- The error by amount is `dangerInk` (#B01238), the prototype's colour, not `danger`.
- `slice-T10e.md`'s "14 on 32" for the details' rows was wrong: 16 on 32.

### Left as it is

The Order screen's ticket footer (`ticket_footer.dart`, from T5, not Checkout) overflows by 4 px at a total of RM 99,999.99.

### Goldens that have to change

Not regenerated, and failing: `t10c_six_guests_paying` (9, and T10e's Pay rest as one), `t10d_four_checks` (7 and 8) and
`t10d_share_dialog` (7, the x seen behind the dialog). No committed golden shows the error by amount.

### Final runs

| Run | Before | After |
|---|---|---|
| `fvm flutter test`, `apps/pos-terminal` | 1326, 1 failing | 1342, 3 failing (the goldens above) |

`fvm flutter analyze` is clean.

### Goldens left out of date

The user chose not to regenerate these for now (16 Dec), so their tests fail on
purpose. The new looks were compared with the old ones and are right:

- `t10c_six_guests_paying`: "Pay rest as one" beside the guests, the row scrolls.
- `t10d_four_checks`: the × of an empty check, and option lines that wrap.
- `t10d_share_dialog`: the same ×, behind the dialog.

Any other failing golden is a real change.
