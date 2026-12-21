# Slice T6: checkout and payment (takeaway)

*The map for T6's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T6 row, C6, "Where to pick up" and the Log. Read first:*
- *`notes-T5.md` (the domain and UI files, `runTicketAction`, the test helpers). Its "For later slices" swaps T6 and T9: checkout is **T6**, tables are T9. This map rules;*
- *`notes-T4.md`: the tables of `pos_rules`' sync domain, "To add a command", "For T6 and later", the catch-ups to B9/B10 and to B11/B12a (`MemberCaptured.redact`, which `ReceiptRequested` now copies);*
- *`notes-B6.md` and `slice-B6.md` (payloads and rules of `DiscountApplied`, `DiscountRemoved`, `PaymentTaken`, `OrderCompleted`, `ReceiptRequested`), `notes-B10.md` (`holdsPayment`, `settledNet`, `part_id`, `receipt_token` on a payment), `notes-B12a.md` (a takeaway's round goes with its payment), `notes-B11.md` (what T11 adds to the Paid card);*
- *`apps/pos/resources/contracts/sync/README.md` and the schemas beside it: `PaymentTaken`, `OrderCompleted`, `DiscountApplied`, `DiscountRemoved`, `ReceiptRequested`, `RoundSent`; the cases `discounts.json`, `payments.json`, `complete.json`;*
- *`slice-T5.md` and `verify-T5.md` (the verifier's lessons: line height, flex shares on the border box, keycap lips, the latest CSS layer, muted ink `#4B5565`);*
- *`prototype-inventory.md` §2 rows 5 and 7, §3 rows `disc`, `approve`, `email`, `receipt-qr`, `taxinv`, and §4.8, §4.10, §4.11, §4.13, §4.15, §4.17, §5 rule 10, §6;*
- *the screens in `reference/screens/`: `e01`–`e05`, `e08`, `e09`, `e11`, `e12`, `e15`–`e20`, `e32` (file names under "Goldens").*

*Builders work from the inventory, the screenshots and this map, which quotes the prototype's copy, rules and CSS. Don't open the prototype's HTML: the coordinator and the verifier read it.*

*Keep notes in `notes-T6.md`. After a compaction, read them and this map before any code.*

## Goal

The ticket's **Pay {total}** opens Checkout: the bill on the left, the payment console on the right, no navigation. A cashier can:
- take cash: the amount due rounded to 5 sen, the cash received from the keypad or a quick chip, the change;
- record a card, DuitNow QR or e-wallet payment taken on a standalone terminal or QR stand (C6), with its slip details;
- record an offline card or e-wallet payment, with its reason (the Offline tab);
- apply and remove bill and item discounts from the Member & Benefits sheet, with a manager's PIN where the discount needs one;
- finish on the Payment completed card: Print (recorded, printing is T12), Email, QR e-receipt, or No receipt; each starts the next order.

Every step is a command through `SyncOutbox.submit`, applied locally first, so checkout works the same offline (with the network tenders dimmed).

T6 covers a takeaway order paid in one payment. Later slices own the rest:
- dine-in checkout from a table (e19, e21, e34, e35): T9, on this page;
- split bill, paying by amount, refunding a part at the checkout (e07, e22–e31): T10, on this page;
- the member, points, vouchers, the staff meal (e06, e10, the Vouchers & Points and Partner tabs): T11 under C3;
- printing receipts and kicking the drawer: T12;
- the customer screen (and the customer's own email entry, e33): T13;
- the integrated card terminal and QR (e02–e05 as drawn, with Simulate buttons and declines): T14;
- the tax invoice (e14): B14;
- the drawer's own record of cash (`cash_sales`): T7;
- training mode (never opening the drawer, kept apart): B15.

## Calls this map makes (record any you change, with why)

1. **Checkout is a route of the Takeaway branch, named for the order.** `GoRoute(path: 'checkout/:orderId', name: 'checkout')` under the `/takeaway` branch route (`router.dart:93`), so the shell stays built and the navigation hides through `routesWithoutNav` (`router.dart:57`), which gains `'checkout'`. Why the order ID in the path: after the payment the ticket moves on to the next order while the Paid card still shows the paid one, and T9 opens the same page for a table's order. Back (the bill's back button, "Back to the order") pops to the Order screen.

2. **The page watches its order from the store; the Paid card shows the document the payment returned.** `RecordStore` gains `Stream<OrderDocument?> watchOrder(String id)` (one row of `storedOrders`, like `watchOpenOrders` at `record_store.dart:303`). If the order leaves the open state while Checkout shows it and no Paid card is up (another device cancelled or completed it), Checkout pops to the Order screen and T5's `OrderGone` toast says so. The Paid card uses the `OrderDocument` that `submit` returned (`documents.last`), never the stream: the order is no longer open, and pruning (48 h, `record_store.dart:221`) must not matter.

3. **Payments and discounts are `TicketController` actions,** on its queue (`_run`, `ticket_controller.dart:366`), reading the order from the store inside the action as T5's do: `applyDiscount`, `removeDiscount`, `pay`. Why: the ticket's queue already orders every command on this order (an Undo landing during Pay must queue behind or ahead, never between). What is typed and not yet a command (the tab, the cash received, the offline form) lives in a `CheckoutController` (`@riverpod`, auto-dispose, family by order ID), which calls the ticket's actions.

4. **One payment pays what is left; the order completes in the same batch.** The prototype only takes part of a bill through Split bill › By amount (`A.paid3`: a payment outside a split always pays the whole remainder; partial payments and "Cash + Card (2 payments)" come from split parts). So `pay` builds, in **one** `submit`:
   - `PaymentTaken` for `left = order.bill.total − order.settledNet` (`order_document.dart:176`);
   - `RoundSent` for every line with no `roundId`, if any (B12a: a takeaway is sent to the kitchen with its payment; KitchenTest's `paidTakeaway()` is the reference sequence);
   - `OrderCompleted` with `order.bill`, a new receipt token and the business date.

   Then the ticket moves on (`_orderId = null; await _moveOn(till)`, `ticket_controller.dart:434`) inside the same action, so `_settle` never sees the completed order as "gone" and no `OrderGone` toast fires. The order's payments are a list all the same: the bill shows "Paid so far" and "Left to pay" when the order holds payments (one a T10 part took, or another device), the Paid card lists each payment when there are several, and `left` already subtracts them. T10 adds the By amount entry that makes `pay` take less than `left` (and then sends `PaymentTaken` alone).

5. **The figures of a payment** (contract and `OrderReducer::takePayment`, PHP l.724–805):
   - `amount` is what the payment settles of the bill, in sen: `left`.
   - **Cash:** `rounding = CashRounding.toFiveSen(left).adjustment` when the outlet's `cash_rounding` is on (`Catalog.outletSettings`, `catalog.dart:76`), else `0`; due = `left + rounding`; `received` is what the customer handed over, at least the due; change = `received − due`.
   - **Card, DuitNow QR, e-wallet:** `rounding 0`, `received null`, the amount exact.
   - `part_id null`, `receipt_token null` (a part's own token is T10's), `business_date` the till's.
   - `offline: true` only from the Offline tab, with `reason` (the reason's text); the Card, DuitNow QR and E-wallet tabs send `offline: false`, `reason: null`.
   - Slip fields: card → `provider` (the card type tile), `approval_code`, `trace_number`; DuitNow → `reference`; e-wallet → `provider` (the provider tile), `reference`. An empty field is `null`, never `""`.

6. **Card, DuitNow QR and E-wallet are record forms (C6).** C6: the cashier keys the approval code or reference "as the prototype's Offline tab does". So each network tab shows the Offline console's Slip details tray, without the reason and the Card/E-wallet switch:
   - **Card:** a line "Take the payment on the card terminal, then record it here."; the tray "Slip details" with Card type tiles (Visa, Mastercard, MyDebit, Amex), Approval code ("e.g. A10422") and Trace number ("e.g. 000318", numeric keyboard); the commit "Record card payment ({amount})".
   - **DuitNow QR:** "Check the payment on the DuitNow QR stand or app, then record it here."; Reference number ("e.g. 2026113000418"); "Record DuitNow QR payment ({amount})".
   - **E-wallet:** "Check the payment on the e-wallet app, then record it here."; E-wallet provider tiles (Touch 'n Go eWallet, GrabPay, Boost, ShopeePay, Maybank QR); Reference number; "Record e-wallet payment ({amount})".

   The waiting, declined and Simulate panes (e02–e05) are T14's: a declined attempt is never recorded (B6), and with nothing integrated there is no attempt to see. Whether the slip fields are required here is decision 1 (default: required).

7. **The card types and e-wallet providers are the prototype's fixed lists,** in one Dart file (`lib/features/checkout/domain/tender_options.dart`). The catalogue serves no such list; `provider` is free text (1–50) in the contract. Decision 2 asks whether the Back Office should own them.

8. **Offline reasons come from the catalogue,** `catalog.reasons(ReasonKind.offlinePayment)` (`catalog.dart:115`), the same list for card and e-wallet. The prototype's two lists ("Card terminal disconnected from POS"…, "QR code failed to generate"…) are its demo data; the Back Office owns reasons as it does the cancel and void reasons T5 uses. The payload carries the reason's text.

9. **Offline** (`connectionMonitorProvider` is `ConnectionOffline`; NET60):
   - Card, DuitNow QR and E-wallet are dimmed (opacity .45, `aria-disabled`); a tap toasts "The card terminal is offline. Use Offline to record the slip." for Card, "DuitNow QR needs an internet connection" and "E-wallet needs an internet connection" for the others, and the tab doesn't change. A network tab already open when the connection drops switches to Offline.
   - Cash and Offline work as online. Discounts work offline (the catalogue is local). Email and QR e-receipt work offline too (call 15).
   - The shell's offline banner sits above the page as on every page (h02).

10. **The cash keypad** (`key3`, `smartCashChips`, `cash-quick3`):
    - The keys 1–9, 00, 0 and ⌫ type **whole ringgit**: "1", "2", "0" is RM 120.00; "00" adds two zeros, never as the first key; at most 7 digits; ⌫ drops the last digit.
    - The chips are "Exact" (the due) and up to three amounts above it, in whole ringgit: from `ceil(due)`, `ceil(due/5)·5`, `ceil(due/10)·10`, `ceil(due/20)·20`, `ceil(due/50)·50`, 50, 100, 150, 200, sorted, those above the due and not already shown, first three. A chip sets the received amount; the chip equal to it is selected (`sel`).
    - A key after a chip starts a new amount (the prototype appends digits to "96.55"; that is a prototype slip).
    - Switching tabs clears the cash received (`tender4`).
    - Pure Dart in `lib/features/checkout/domain/cash_entry.dart`, unit-tested.

11. **Confirm cash payment** is full width (the "why" text beside it is hidden in the latest layer, `.k60-why{display:none}`). Disabled, it still takes taps: with nothing entered it toasts "Enter the cash received first"; short, "Cash received must be at least {due}" (`cash-hint`, e20). The LCD's right slot reads "Short by {amount}" in rose when short.

12. **The record commits** are disabled until they can be sent: Offline until a reason is picked ("Pick a reason" is the toast on a tap; the prototype's hint text is hidden too); Card, DuitNow and E-wallet per decision 1 (default: until the approval code, or the reference, is typed; the toast "Enter the approval code" / "Enter the reference number").

13. **Discounts** (`disc` sheet, layer 64; ADR-041; the contract):
    - **The sheet** opens from the bill's "Discounts & vouchers". With no member (T11 adds members), its header is e09's: a person icon, "No member", "Find a member to use points and vouchers", and a "Find member" button that toasts "Not available yet" (T5's `showNotYet`). Its tabs are **Discounts** only: Partner needs a voucher contract C3 leaves out. One tab still draws the tab bar (it shows where Vouchers & Points will go).
    - **Bill discounts** ("One per order, check ID at counter") and **Item discounts**, each from the catalogue's discounts in catalogue order. Each row: a tag icon, the name, one line, then Apply, Remove (applied) or a neutral "Locked" tag:
      - a bill line reads "10% off the bill, max RM 20.00" or "RM 5.00 off the bill", plus ", needs manager approval" when `requires_permission` is set; an item line is the discount's `description`;
      - locked when not offered today, in the outlet's time zone: the line "Only on {days}" ("Only on Tuesdays"; two or more days "Only on Tuesdays and Thursdays");
      - an item discount with no line of its category on the order: locked, "Needs an item from {category} on the order" in amber.
    - **Applied** discounts also show as emerald chips under the tabs, each with its own remove. The footer reads "Total savings −RM x" (emerald) when any discount is applied, else "Member vouchers and points need a member on the order"; then **Done**.
    - **One bill discount per order:** Apply on a second bill discount sends `[DiscountRemoved(first), DiscountApplied(second)]` in one batch, as the prototype replaces it (the reducer refuses a second, `one_bill_discount_per_order`). **Item discounts:** as many as the contract allows (one per line), not the prototype's single discount: the backend's rule rules.
    - **Which line** an item discount takes: the first line, in ticket order, of the discount's category with no discount, sent as `line_id` (the device's choice, the same rule the server uses for `null`). One unit of it comes off (`discounts.json`).
    - **The command** carries the catalogue's terms as sold: `discount_id`, `code`, `name`, `level`, `percent_bp` xor `amount`, `cap`, `category_id`, `line_id`, and `bill`, the bill after the change (call 14).
    - **Approval:** when the discount has `requires_permission` and the signed-in staff member doesn't `holds()` it (`staff_member.dart:26`), `requestApproval(context, permission, what: '{name} for Order {number}', approveLabel: 'Approve discount')` (`manager_approval.dart:51`, PIN only, no reasons) and the batch carries `CommandApproval(approverId, permission)`. Cancel leaves the sheet as it was. After the approval the sheet is shown again with the discount applied (no toast over the sheet).
    - Removing never needs approval (the contract has none).
    - **After a payment** the bill is fixed (`order_has_payment`): every Apply and Remove is disabled with the line "The bill is fixed once a payment is taken". Only a T10 part payment can reach this; build it now, it is two conditions.

14. **Every bill a command carries counts the discounts.** `billAfter` (`order_bill.dart`) becomes `billAfter(Catalog, List<OrderLine> lines, List<OrderDiscount> discounts)`, passing `discounts: [for (d in discounts) d.toDiscount()]` to `BillCalculator.calculate` (`bill.dart:133`), each line's `discountId` pinning it (`OrderLine.toLine()`). Every T5 caller (`LinesAdded`, `LineChanged`, `LinesRemoved` in `ticket_controller.dart`) passes `order.discounts`, so a line added after a discount is not flagged `bill_differs`. Removing the only line of a category an item discount is pinned to: the reducer refuses nothing here (PHP `removeLines`, l.397, keeps the discount on the order); what it takes then is `BillCalculator`'s answer (another line of the category, or nothing). The device's `billAfter` must give the same answer: test it.

15. **Receipts on the Paid card** (layers 60 and 80, `done80`):
    - **Print** records `ReceiptRequested(kind: print)` and finishes; the printer is T12's (`ReceiptPrinter` with a fake). Until T12, nothing prints and the toast says what the prototype's does.
    - **Email** opens the Email receipt dialog; **Send receipt** records `ReceiptRequested(kind: email, email)` and finishes. Offline it is recorded the same: the server mails it once the command arrives (`ReceiptEmails::queue`, `CommandProcessor.php:181`).
    - **QR e-receipt** opens the QR dialog: the QR of `receipt_base_url + token` (`devices.receipt_base_url`, `tables.dart:26`; the server answers `GET /r/{token}` once the order has synced); **Done** records `ReceiptRequested(kind: qr)` and finishes.
    - **No receipt** (the footer's right) finishes and records nothing.
    - **Tax invoice** (the footer's left) toasts "Not available yet" until B14.
    - **Finishing** pops to the Order screen (the ticket has already moved on, call 4) and toasts, as success, "{said}. Order {next number} is ready": said is "Receipt printed", "Receipt emailed", "E-receipt code scanned" or "No receipt"; the number is the new ticket's (`S.orderNo++` before the toast).
    - `payment_id` is `null` for the order's receipt (a part's receipt is T10's).
    - The Paid card can't be dismissed by the scrim: one of its four choices finishes.

16. **The receipt token** is 32 lowercase hex characters from 128 bits of `Random.secure()` (B6: device-made, unguessable), in `lib/features/checkout/domain/receipt_token.dart`. `local_context.dart` gives each order its `paymentReceiptTokens` too (T4's catch-up left them out), so the local reducer flags a taken token as the server does.

17. **The email address leaves the device's records once answered (PDPA),** as the server keeps the command: `ReceiptRequested.redact(envelope)` (the address set to `null`, PHP `ReceiptRequested::withoutAddress`) joins `MemberCaptured.redact` in `OutboxStore._withoutPersonalData` (`outbox_store.dart:135`). A redacted email receipt must still refold (`commandsFor(withAccepted: true)`): the reducer applies the receipt from its kind, so the reader takes `email: null` on a stored, redacted envelope only (the same problem notes-T4 records for T11's `MemberCaptured`; solve it once for both, and test it). `ReceiptRequested.toString` and payload problems never repeat the address.

18. **The cash drawer.** A cash payment records the drawer through the reducer only: `takePayment` files it on `context.openDrawer(counterId)` as `drawerSessionId` and flags `cash_without_drawer` when the counter has none open. T7 opens drawers; until then every cash payment is flagged, locally and on the server, and that is expected (say so in the notes). The drawer's own record (`DrawerReducer::cashTaken`, the second record of a cash payment) is T7's: `recordsOf(PaymentTaken)` stays `[order]` and `sync_outbox.dart:76-78`'s comment is updated to name T7. The drawer opening is hardware (T12, kicked through the receipt printer) and never in training (B15): T6 opens nothing.

19. **No refunds at the checkout in T6.** A T6 payment completes the order in its own batch, so nothing is left to pay back before completion. The prototype's `part-refund` lives in the split strip (T10), and `PaymentRefunded` is T8's port.

20. **The outlet's day for a discount** needs the outlet's time zone in pure Dart (`discount_not_offered`, and the sheet's Locked rows; the case "16:30 UTC Thursday is Friday 00:30 in Kuala Lumpur"). `pos_rules` gains the `timezone` package (pure Dart; `package:timezone/data/latest_10y.dart`, initialised once), and a helper `OutletTime.weekday(DateTime utc, String timezone)` the reducer and the sheet share. A fixed +08:00 would pass today's cases and break the first outlet elsewhere.

21. **Checkout's Cancel order is gone** (layer 60: "the ⋯ menu is gone… Cancel order moves to the ticket's ⋯ menu"). T5's ⋯ › Cancel order is already disabled by `holdsPayment` (`order_menu.dart:58`).

22. **The Split bill pill** is drawn and toasts "Not available yet" until T10 (T5's stub pattern). **Tax invoice** in the bill's footer does the same until B14.

## Build

### Part 1: `pos_rules` (the port)

As notes-T4's "To add a command": a class in `commands.dart` with `SyncCommand.parse`, a reducer branch, off `deferredCommands`, the case file off `deferredFiles` with `test/sync/cases/<file>_test.dart`, the exports.

| What | Where |
|---|---|
| `DiscountApplied`, `DiscountRemoved`, `PaymentTaken`, `OrderCompleted`, `ReceiptRequested` (+ `redact`, call 17) | `lib/src/sync/commands.dart`, read with PHP's strictness (each `fromPayload` in `apps/pos/app/Domain/Order/Commands/`), `toPayload` writing the same JSON back |
| The reducer branches | `lib/src/sync/order_reducer.dart`. Mirror PHP's `apply` (l.104–148): `ReceiptRequested` and `PaymentTaken` are handled **before** the open-or-held check (a payment is kept on any order, flagged; a receipt is for a completed order); `OrderCompleted`, `RoundSent`, `DiscountApplied`, `DiscountRemoved` go through `_changeTicket(_assertOpen(…))` as PHP's `changeTicket` (l.172–212): note, completion and `RoundSent` before `assertNoPayment`, discounts after it, each discount change re-billed (`billed`, l.413). Port `applyDiscount` (627), `discountFlags` (676), `removeDiscount` (702), `takePayment` (724), `receiptTokenTaken` (806), `complete` (828), `receiptRequested` (1099), `sendRound` (1227) |
| `RoundSent`'s reducer | T6 ports it (takeaway is enough; B12a dropped `order_not_dine_in`) and takes `RoundSent` off `deferredCommands`; `rounds.json` stays T9's file, and `applied_in_deferred_files_test.dart` then runs whichever of its cases need only applied commands |
| `SplitSet`, `SplitCleared` | their `deferredTo` (`commands.dart:966`, `:1013`) and `sync_cases.dart` entries (`'split'`, l.67, l.99–100) move from `'T6'` to `'T10'` |
| Context | `OutletOrder` gains `paymentReceiptTokens` (if absent) and `ReducerContext.receiptTokenTaken(token, orderId)`; `CatalogDiscount` gains `code` and `name` only if a reducer needs them (PHP's `discountFlags` compares terms, not names: likely not) |
| `OutletTime` | `lib/src/sync/outlet_time.dart` (call 20), `timezone` in `pubspec.yaml` |
| Tests | `test/sync/cases/discounts_test.dart`, `payments_test.dart`, `complete_test.dart` (as the T4 case runners); a round-trip test for each new command; `ReceiptRequested.redact` and the redacted refold (call 17) |

`fvm dart test` in `pos_rules` must pass in place (no `POS_CONTRACTS`). Any disagreement with PHP goes to the notes, not into the contracts.

### Part 2: the app's sync layer

- `lib/features/sync/data/record_store.dart`: `watchOrder(id)` (call 2).
- `lib/features/sync/data/outbox_store.dart`: `_withoutPersonalData` redacts `ReceiptRequested` too (call 17).
- `lib/features/sync/domain/local_context.dart` (l.76–134, `contextWith`): orders carry `paymentReceiptTokens` (call 16).
- `lib/features/sync/domain/sync_outbox.dart:76-78`: the comment names T7 (call 18).

### Part 3: the domain (no Flutter imports)

| File | What |
|---|---|
| `lib/features/order/domain/order_bill.dart` | `billAfter(catalog, lines, discounts)` (call 14), every caller updated. |
| `lib/features/order/domain/ticket_controller.dart` | New queued actions (call 3):<br>- `applyDiscount(String discountId, {Approval? approval})` → the applied order (replaces a bill discount, call 13);<br>- `removeDiscount(String discountId)`;<br>- `pay(PaymentDraft draft)` → the completed `OrderDocument` (call 4). It refuses (throws `CommandRejected(orderNotOpen)`) when the order is no longer open, before sending anything.<br>`_submit` gains `approval:` (`SyncOutbox.submit` already takes it, one per batch). |
| `lib/features/checkout/domain/payment_draft.dart` | `sealed class PaymentDraft`: `CashDraft{received}`, `RecordedDraft{tender, provider?, approvalCode?, traceNumber?, reference?}`, `OfflineDraft{kind card/ewallet, reason, provider?, approvalCode?, traceNumber?, reference?}`; `PaymentTaken toCommand(order, settings, businessDate)` with call 5's figures. |
| `lib/features/checkout/domain/cash_entry.dart` | `CashEntry` (the typed digits or a chip's amount, call 10), `CashDue.of(left, cashRounding)` → `{due, rounding}`, `smartCashChips(due)`, `change`, `shortBy`. |
| `lib/features/checkout/domain/tender_options.dart` | The card types and providers (call 7). |
| `lib/features/checkout/domain/receipt_token.dart` | `newReceiptToken()` (call 16). |
| `lib/features/checkout/domain/checkout_controller.dart` | `CheckoutController` (call 3): state `{tab, cash: CashEntry, recorded form, offline form}`; `selectTab`, `key`, `chip`, `pickReason`, `pickKind`, field setters; `canCommit`, `whyNot` (the toast text); `commit()` → `TicketController.pay`. |
| `lib/features/checkout/domain/discount_offers.dart` | The sheet's rows: for each catalogue discount, its state (`ready`, `applied`, `lockedDay{days}`, `lockedNoItem{category}`, `fixed`), its line, whether it needs approval for this staff member; `totalSavings(order)`. Uses `OutletTime` (call 20) and `ReceiptKind`-free inputs so it is unit-testable. |
| `lib/features/checkout/domain/receipts.dart` | `requestReceipt(order, kind, {email})` → `ReceiptRequested` through the outbox (not on the ticket's queue: the order is completed and off the ticket). |

### Part 4: the screens (`lib/features/checkout/ui/`)

Sizes at 1280×800 from the prototype's CSS (`#app.v4`, layers 60, 64, 80; the latest layer wins). The screenshots rule anything not given here.

| File | What |
|---|---|
| `checkout_page.dart` | The page: on `colors.background` (pool), padding 16, the bill **408** wide and the console flexible, 16 apart (`.k60-co`). Both panels white, border `rgba(15,23,42,.12)`, radius 18, shadow `0 4px 16px -8px rgba(15,23,42,.10)` (bill) and `0 6px 20px -10px rgba(15,23,42,.12)` (console). Toasts over Checkout sit centred over the console, `bottom: 104` (above the commit), so `left = 440 + (width − 456) / 2`. |
| `checkout_bill.dart` | **Header** (`.k60-bill .k-co3-th`: padding 12/16, gap 12, hairline `#EAEEF5` below): back button (icon, small), the title "Order {number}" (md, 800, line height 1.3) over "Takeaway" (xs, muted, the member joins in T11), the Split bill pill (`k-btn sm tonal`, padding 0/16, split icon 16).<br>**Order note** (when set): T5's inline note row, min height 40.<br>**Lines** (`.k60-ln`: padding 12/16, gap 12, flat, no hover): quantity "2×" (28 wide, sm 700, ink2), the name (sm 700), option lines (T5's `modLines`), the note in amber with a pencil (xs 700, icon 16), the price (68 wide, sm 700, tabular, right). They scroll with T5's `ScrollFade` (36px mask at the bottom when more).<br>**Totals** (`.k-co3-tot`: background `#FAFBFD`, padding 12/16, gap 4, hairline above): rows of min height 24, sm 600 ("Subtotal", each discount as its name with "−RM x" in green 700, "Service charge 10%" when charged, "SST 6%"), then **Total** (`.k60-ttl`: margin-top 4, padding-top 8, hairline `#DCE2EE`; md 800 / lg 800 line height 1.2). With payments: "Paid so far" (green) and "Left to pay" (700).<br>**Footer** (padding 12/16, gap 8, hairline above): "Discounts & vouchers" (`sm tonal`, flexible, tag icon 16, a count badge 24 tall, min width 24, padding 0/8, when the sheet has rows ready to apply) and "Tax invoice" (`sm tonal`, receipt icon). |
| `tender_tabs.dart` | `.k-co2-tabs`: a 5-column grid, gap 8, padding 4, radius 14, track `#EEF1F6`. Each tab `--b-md` tall, radius 10, sm 700 ink2, icon 18 + 8 + label; the active tab slate fill, white, 700, shadow `0 4px 12px -6px rgba(15,23,42,.40)`; offline-dimmed opacity .45 (call 9). Icons: cash, card, QR, wallet, alert. |
| `cash_stage.dart` | **LCD** (`.k-co-lcd`: slate, radius 14, padding 16, gap 8, white): left "Cash due (rounded)" (xs 700 `#9AA5BE`) over the due (xl 900, line height 1.1); right "Change" over the change, green `#34D399` when there is change, `#B8C2DA` idle (nothing entered, or RM 0.00), or "Short by" in rose; a row under a hairline `rgba(255,255,255,.12)`, padding-top 8: "Received" + the amount (white 800), and at the right "Rounding +0.01" / "Rounding −0.02" / "No rounding" (sm 600 `#B8C2DA`).<br>**Chips** (`.k-co-qrow`: 4 columns, gap 8; `k-btn sm`, tonal, the matching one `sel`).<br>**Keypad** (`.k-co-kp`: flexible height, 3×4 grid, rows min 40, gap 8, padding 8, radius 16, tray `#DFE4EF` with border `#CBD3E2`): keys white, border `#C8D0E0`, radius 12, lg 800, a 3px lip `#B6C0D4` (counts against the key's height, verify-T5); ⌫ grey (`#CFD6E5`, border `#B8C2D6`, ink2, icon 24).<br>**Confirm cash payment** (`k-btn lg pri`, keycap, full width; call 11). |
| `record_stage.dart` | Card, DuitNow QR, E-wallet (call 6) and Offline: the Offline console's parts. **Offline** (`off60`, e12/e17/e18): the segmented "Offline card" / "Offline e-wallet" (full width, icons 16, sm); then, scrolling (`.k60-offb`, gap 16, ScrollFade): "Reason for offline payment" with the amber Required pill turning green "Selected" (T5's `ReasonList` grouped list); the **Slip details** tray (`.k60-slip`: padding 16, radius 14, `#F6F8FC`, gap 12) with its grey "Optional" pill, the type or provider tiles (`.k60-kinds`: 4 or 5 equal columns, gap 8; each 48 tall, radius 12, border 1.5 `#D5DDEA`, sm 700, line height 1.15; picked: accent border, accent-soft fill, accent ink; a second tap unpicks), the fields (labels xs 700; inputs 48 tall, padding 0/16, sm 700, placeholder ink3 600; card: Approval code and Trace number side by side, gap 12; e-wallet: Reference number). The commit "Record offline payment ({amount})", full width. The network tabs: the instruction line, the same tray without "Optional" when decision 1 makes the fields required, and their commits. |
| `discounts_sheet.dart` | Call 13. `.sheet.k64`: **640** wide, top 24, max height min(680, h − 48), radius 20, no padding; header (`k-mb-top`: avatar 40 `#EEF1F6` with a user icon 20, "No member" md 700 line 24, the line xs line 20, "Find member" `sm tonal` with a search icon 16, close); the tab bar (`k-oh-seg`, the tab 700); the chips row (`k-mb-chip`: emerald, check icon 16, remove 32 round); the body scrolls (sections gap 8: heading sm 700 with the note xs 600 ink3; rows `k-ben-row`, min height 64: icon, name sm 700 line 1.35 with an optional tag, the line xs 600 ink3 (amber 700 for "Needs an item…"), then `k-btn sm` Apply / `sm tonal` Remove / the `k-oh-tag` "Locked"); the footer (`k-mb-foot`): "Total savings" (xs muted) over "−RM x" (md 700 emerald), or the help line (xs 600 ink3), and Done (`k-btn pri`, commit). Opened with `showPosSheet` or a top-aligned variant of it. |
| `paid_card.dart` | e15. `.sheet.k60-paid`: **560** wide (max w − 48), no gap. Head: a 48 green circle with a check (28), "Payment completed" (3xl 800, line 1.2) over "Order {number}, Takeaway". Body: two tiles (`.paid-amt`, gap 12; each padding 12/16, radius 14, gap 4): "Amount paid" (background pool) and, for cash, "Change due" (`--ok-bg`, green label and figure; xl 900). Rows (`.paid-rows .kv`: min height 40, sm; hairline `--line2` between): one payment: "Payment method" (Cash, Card · Visa, DuitNow QR, E-wallet · GrabPay, and "Offline card" / "Offline e-wallet") and, for cash, "Received"; several: "Payment 1" … "{method} {amount}, change {x}". "Amount paid" is what was collected: for cash the rounded due (RM 107.25 of a RM 107.27 bill). Then the field "Receipt": Print, Email, QR e-receipt, three equal columns, gap 8, each 48 tall, md 700, padding 0/8, icons (print, mail, QR). Foot: "Tax invoice" (`lg`, secondary, receipt icon) at the left, "No receipt" (`lg tonal`, padding 0/24) at the right. The points row is T11's: leave the rows list open to it. Not dismissible (call 15). |
| `email_receipt_dialog.dart` | e16. `PosDialog` "Email receipt", subtitle "Official PDF e-receipt"; the field "Customer email" (placeholder "e.g. you@yourcompany.com", email keyboard); the note "Used only to send this receipt. We won't send marketing emails." (sm 600 ink3); foot: the help "Enter an email to send" (while invalid), Cancel, **Send receipt** (disabled until valid). Valid: the contract's rule (3–254 characters and `ReceiptRequested`'s pattern), which is stricter than the prototype's `\S+@\S+\.\S+`. Cancel returns to the Paid card. |
| `receipt_qr_dialog.dart` | `PosDialog` "QR e-receipt", subtitle "Customer scans to download their PDF e-receipt", the QR 240×240 centred, foot **Done** (`lg pri`). The QR is drawn by a pure-Dart encoder (add `qr` or `qr_flutter`; pick one and say why in the notes). |

### Part 5: wiring and strings

- `lib/features/order/ui/ticket_panel.dart:572`: Pay opens `context.goNamed('checkout', pathParameters: {'orderId': order.id})` when the ticket is an `OrderTicket` (call 1). The member row's `showNotYet` (l.211) stays.
- `lib/app/router.dart`: the route (call 1); `routesWithoutNav = {'checkout'}`; the comment above it keeps naming T10's split route.
- **New strings** in `app_en.arb`, `app_ms.arb`, `app_zh.arb` under `checkout…`, `paid…`, `discount…`, `receipt…`: the copy quoted in the calls and the parts. English with a `description`; MS and ZH with `"x-review": "needs a native speaker's review"`. Amounts through `formatRinggit` (`lib/core/format/money_format.dart`), chips in whole ringgit ("RM 100").

## Tests

### `pos_rules`
The three case files in place, the new commands' round trips, `OutletTime` (the Kuala Lumpur case and a DST zone), `ReceiptRequested.redact`.

### Domain (`test/features/checkout/`)
- `cash_entry_test.dart`: keys (00 first is ignored, 7 digits, ⌫), a key after a chip, the chips for RM 96.55 (Exact, RM 97, RM 100, RM 150, e01), RM 107.25 (Exact, RM 108, RM 110, RM 120, e20), a round due (RM 50.00: Exact, RM 100, RM 150, RM 200), the due with rounding on and off, change and short.
- `payment_draft_test.dart`: call 5's figures for each tender, empty fields as `null`, `offline` and `reason` only from the Offline draft.
- `discount_offers_test.dart`: every state, the day in the outlet's zone at testNow (Thursday 10 Dec 2026: Burger Tuesday locked "Only on Tuesdays"), approval needed for a cashier and not for a manager, the savings.
- `receipt_token_test.dart`: 32 lowercase hex, distinct.

### Controller (on a Till with `FakeSyncServer`, `test/helpers/till.dart`)
- `pay` with cash: one batch of `PaymentTaken`, `RoundSent` (all unsent lines), `OrderCompleted`, in that order, one sequence each; the local order completed with `receipt_token`, its round `new`; the ticket on the next draft, **no** `OrderGone` event.
- Cash with rounding on (RM 39.86 → amount 3986, rounding −1) and off (rounding 0).
- Card recorded, DuitNow recorded, offline card with reason, offline e-wallet.
- An order already holding a payment (seeded through the fake server's pull): `pay` takes only what is left, the Paid card's rows list both.
- Discounts: apply a bill discount, replace it (two commands, one batch), an item discount pinned to the first free line, remove, a manager discount with an approval (the envelope's `approval`), a manager signed in (no approval asked); a line added after a discount carries the discounted bill (no `bill_differs` from the server).
- Receipts: print, email (the outbox row holds the address until accepted, then not), QR; a redacted email receipt refolds.
- The server answering: no flags but `cash_without_drawer` on the cash payments (call 18).

### Screen tests (`pumpPosApp`, `pumpOrderScreen`, `fillDemoTicket`)
- Pay opens Checkout without the navigation; Back returns to the ticket.
- Cash: the keypad and chips drive the LCD; Confirm disabled toasts the two `cash-hint` texts; confirming shows the Paid card with the change.
- The Offline commit waits for a reason; offline, the network tabs are dimmed and toast; a network tab open when the connection drops switches to Offline.
- The sheet: Apply, the chip, Remove, the Locked rows, the approval dialog for Service Recovery RM 5.
- The Paid card: each choice finishes with its toast naming the next order; Email's Send waits for a valid address; QR shows the URL's code.
- The order cancelled by another device while in Checkout pops with T5's toast.

### Goldens (`test/goldens/t6_golden_test.dart`, 1280×800, the Hungry House fixture and T5's demo ticket)

| Golden | Reference | State |
|---|---|---|
| `e01_checkout_cash.png` | e01 | Senior Citizen 10% applied, Cash, nothing entered |
| `e20_cash_short.png` | e20 | RM 50 typed, Confirm tapped: "Short by", the toast over the console |
| `t6_cash_change.png` | e01 (ours) | the RM 100 chip picked: change in green |
| `t6_card_record.png` | e12's tray (ours, replaces e02/e03) | Card: Visa, an approval code |
| `t6_duitnow_record.png` | e18's fields (ours, replaces e04) | DuitNow QR with a reference |
| `t6_ewallet_record.png` | e17's tray (ours, replaces e05) | E-wallet: GrabPay, a reference |
| `e12_offline_card.png` | e12 | Offline card, nothing picked |
| `e18_offline_card_reason_picked.png` | e18 | the first reason, Visa, A10422, 000318 |
| `e17_offline_e_wallet.png` | e17 | Offline e-wallet, nothing picked |
| `t6_offline_mode.png` | e19's console (its bill is a table's) | offline: the banner, the network tabs dimmed, Offline open |
| `e09_discounts_no_member.png` | e09 | the sheet, nothing applied |
| `e32_discounts_applied.png` | e32 (rows, chips, footer; e32 has a member) | Senior Citizen 10% and Student Combo RM 5 applied |
| `e11_approval_discount.png` | e11's layout (its text is the staff meal's) | "Service Recovery RM 5 for Order T1-0421", Approve discount |
| `e15_paid_receipt_choice.png` | e15 | cash, RM 120 received |
| `e16_email_receipt.png` | e16 | the dialog, empty |
| `t6_receipt_qr.png` | none (ours) | the QR dialog |

Expected differences, to list in the notes and not to chase:
- no member in the bill's sub line or on the Paid card, no Vouchers & Points or Partner tab, no points row (T11);
- the totals: T5's demo ticket, not e01's lines;
- `T1-0421`, not `T-0421`;
- the network tabs' record forms instead of e02–e05's panes (call 6);
- the offline reasons are the fixture's (call 8).

The T5 goldens change nowhere (the Pay button looks the same).

## On the emulator, against the real backend

The coordinator arranges this: it needs the shared Postgres and Keycloak, which is the user's call (and migrations 000010–000014 on the dev stack, per "Where to pick up").
- **The server:** as slice-T5's, with a database `genie_pos_t6`: `migrate:fresh --force`, `pos:demo`, PHP's built-in server on :8799 from `apps/pos`, the APK with `{"FLAVOR": "dev", "API_BASE_URL": "http://10.0.2.2:8799"}` on `pos_tablet`. Pair (`pos:pairing-code MVM 1`), sign in as Faizal (098098), open the day.
- **Online**, on Takeaway, each a new order:
  1. two items, Pay, Senior Citizen 10%, cash from a chip: the Paid card, Print;
  2. one item, cash typed so the change is odd sen, the rounding shown: Email to a test address;
  3. Card with Visa and an approval code: QR e-receipt; open the QR's URL from the host (`curl` it): the receipt answers once synced;
  4. DuitNow with a reference: No receipt;
  5. Service Recovery RM 5 as a cashier (a manager's PIN from `pos:demo`'s staff), then E-wallet.
  - On the server (psql in the container): the orders `completed` with `receipt_token`; their payments (tender, amount, rounding, received, provider, codes, `offline`); one round per order; the discounts; `receipts` (print, email, qr); `receipt_emails` holding the queued mail while the stored command's `email` is null; the flags: **only** `cash_without_drawer` on cash payments (call 18), no `bill_differs`, `rounding_differs`, `approval_missing`, `underpaid`.
- **Offline.** Stop the server; one order paid by Offline card with a reason and one by cash: the network tabs dimmed, both completed locally, "2 orders are waiting to sync" (or the count the banner shows). Start it again: the server matches, `offline: true` with the reason.
- **Screenshots** in `docs/plans/pos/screens-T6/` (1280×800): `e01.png`, `e20.png`, `e12.png`, `e18.png`, `e09.png`, `e11.png`, `e15.png`, `e16.png`, `t6_card.png`, `t6_offline.png`.
- **Clean up:** stop what you started, by PID, and drop `genie_pos_t6`.

## For the user (the build's default meanwhile)

**1. Slip details on a recorded card or QR payment**
- **Decision:** must the cashier type the approval code (card) or reference (DuitNow QR, e-wallet) to record a payment taken on a standalone terminal or QR stand (C6)?
- **Options:** (a) required on the Card, DuitNow QR and E-wallet tabs, optional on Offline, as the prototype marks them; (b) optional everywhere, as the prototype's Offline tab and the contract allow; (c) required everywhere, Offline included.
- **Recommendation:** (a). Under C6 the code or reference is the only link between the till and the acquirer's settlement, and the slip is in the cashier's hand. On the Offline tab the slip may not exist (the terminal failed), so the prototype's Optional stays.
- **If you don't answer:** (a).

**2. Who owns the card types and e-wallet providers**
- **Decision:** the card types (Visa, Mastercard, MyDebit, Amex) and e-wallet providers (Touch 'n Go eWallet, GrabPay, Boost, ShopeePay, Maybank QR) the cashier picks from.
- **Options:** (a) fixed in the app, the prototype's lists; (b) the Back Office sets them per Tenant or outlet, served in the catalogue (a backend change and a contract change first).
- **Recommendation:** (a) now, (b) when the acquirer is chosen (T14), since that choice decides which providers an outlet accepts.
- **If you don't answer:** (a).

The coordinator words them in chat. The build doesn't wait on either.

## Checks before handing back

- `fvm flutter analyze` clean; `fvm flutter test` passes; `fvm dart analyze` and `fvm dart test` in `pos_rules` pass in place. The dev debug APK builds.
- `grep -rn "'T6'" apps/pos-terminal/packages/pos_rules` finds nothing (split moved to T10, the rest ported).
- Each golden has been opened next to its screen, and the differences are in the notes.
- `git status` lists only `apps/pos-terminal/**`, `docs/plans/pos/notes-T6.md` and `docs/plans/pos/screens-T6/` (if the emulator ran).
- Don't edit `docs/plans/pos/plan.md`, the contracts, the PHP app, or the prototype.

## What later slices need from T6 (write them in the notes' "For later slices")

- **T7:** the drawer side of a cash payment (`DrawerReducer::cashTaken`, `recordsOf` returning two records, the loop in `SyncOutbox.submit`); `cash_without_drawer` stops once drawers open; whether Checkout refuses cash with no drawer open is T7's question.
- **T9:** Checkout for a table's order (`checkout/:orderId` from the Tables branch, its own nav rule), the service charge row, "Back to Table T3", the Paid card finishing to Tables ("{said}. Table {n} is free").
- **T10:** the split strip and setup above the tabs; By amount making `pay` take less than `left` and send `PaymentTaken` alone with its `part_id` and part receipt token; the part's Paid card (`p60-part`, "Continue to…"); `part-refund` (`PaymentRefunded` at the checkout, void reasons, manager PIN); "Copy per payer".
- **T11:** the member in the bill's sub line, the sheet's member header and Vouchers & Points tab, "Points earned" on the Paid card, the email prefilled from the member's record.
- **T12:** Print prints the receipt document (`receipts/receipt.schema.json`) and kicks the drawer on cash.
- **T13:** the customer screen's receipt choice and email entry (e33).
- **T14:** the integrated card and QR panes (e02–e05) replacing the record forms where the acquirer is connected.
- **B14:** Tax invoice from the bill and the Paid card.
- **B15:** training: no drawer, a "Training mode (nothing charged)" pill on the Paid card.
