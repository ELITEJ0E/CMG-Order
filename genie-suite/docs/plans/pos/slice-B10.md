# Slice B10: split bill

*The map for B10's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Plan: [plan.md](./plan.md), the B10 row and C8. Read first:*
- *`docs/adr/050-*.md`: "refuse only what cannot be applied", "the device's figures stand", "a payment is final once taken", "a payment is never refused for the order's state", the e-receipt token;*
- *`notes-B2.md` (`SplitCalculator`: equally, by amount, by item with `LineShare` weights; the split rows of "Where our figures differ");*
- *`notes-B5.md` ("How a later slice adds a command");*
- *`notes-B6.md` (`PaymentTaken`, cash rounding per cash payment, `OrderCompleted`, the receipt token, the receipt document, the email and PDPA);*
- *`notes-B8.md` (`PaymentRefunded`, `refund_beyond_excess`, `RefundCalculator`, "What later slices need": B10);*
- *`notes-B9.md` (table orders; "For later slices": B10).*

*Keep notes in `notes-B10.md`. After a compaction, read it and this map before any code.*

## Goal

At checkout a cashier splits an open order's bill three ways: **equally** (2–6 guests), **by item** into checks (a line on one check, or shared between checks), or **by amount** (each payment's amount typed as it is paid). Each part is paid on any tender, cash rounded on its own. Each paid part gets its own receipt (print, email, QR e-receipt). The split can be changed or dropped until the first payment; after that it is locked. A manager can pay back a part's payment at the checkout, and the guest pays again.

The prototype (inventory, and screens in `reference/screens/`):
- **§2 rows 5a and 6:** the split setup (`sp4-mode`, `sp4-n`, Continue to pay), the parts strip with "Change split" until the first payment, `p60-payrest` ("Pay remaining"), `p60-full` / `p60-exitsplit` ("Back to full bill", "Pay rest as one"), `part-refund`; `splitbills` (assign, share, add a check, Done).
- **§3:** `p60-part` (a part paid: amount, method, change, "Left to pay", Receipt Print / Email / QR e-receipt, "Continue to Guest 2") and `p60-disc` ("Discard these checks?").
- **§4.9** (all six points), **§4.15** (receipts "after each split check"), **§5:** the Split entity, the split's status line ("setup → paying (change allowed) → the first part paid (locked) → all paid"), money rule 8; **§7 Q25** (the partial refund of a split part).
- **Screens:** e07, e22–e31 (figures under "Inventory items to match").

This slice is the server side. The app side (the setup screens, the assignment, the parts strip, the paid-part dialog) is **T10**.

## Calls already made (with why)

- **A part's amount is fixed when the split is set (C8).** Equal parts are `SplitCalculator::equally(order.bill.total, n)`: the last takes the sen left (5052, 5052, 5054), never re-split after a payment as the prototype's `payingNow` does. A device that sends other amounts is applied and flagged `split_differs`.
- **By amount has no parts set ahead: each payment is its own part.** The prototype types only the payment about to be made (`parts.typed`, `payingNow` = min(typed, left)); after Payment 1 of RM 50.00, Payment 2 is typed afresh against RM 141.34 (e26), so no list of amounts is ever fixed. The split record says `mode: amount` with `parts: []`, and each payment on it is a part (its receipt says "Payment n"). B2's `byAmount` stays, as the check that an equal or by-item split's parts are each above zero and add up to the bill.
- **The split is one record on the order (`split`), set by `SplitSet` when the cashier presses Continue to pay.** The setup screens and the by-item assignment are the device's alone until then. `SplitSet` again replaces it (Change split); `SplitCleared` drops it (Back to full bill, Discard these checks).
- **Parts and splits are named by device-made UUIDv7s** (`split_id`, `part_id`), not by position. A payment for part 2 of a split another device has since replaced then names a part the order does not have, and is flagged; with numbers it would silently land on the new split's part 2. A part's number on screen and receipt is its position.
- **"Locked after the first payment" is the gate that already fixes the lines: the order holds a payment.** `SplitSet` and `SplitCleared` are refused `order_has_payment`, as `LinesAdded` or `DiscountApplied` are after a payment (ADR-050: a command that would change a paid amount is refused). With the lines fixed too, a part can never go stale under a guest who has paid it.
- **A payment paid back in whole at the checkout no longer holds the order.** "Holds a payment" means a payment with something left after its refunds (`Order::holdsPayment()`, replacing `hasPayments()` at its five uses). The prototype does the same (`paidSoFar` drops a refunded part). Otherwise an order whose only payment was given back could never change or be cancelled, and would block the day's close (`orders_cleared`).
- **Any change to the bill drops the split**, as it clears Print bill (B9). The parts point at a bill; the prototype resets the assignment when the cart changes (`S.sb.sig !== cartSig()`). Only the commands that change the bill drop it: `RoundSent`, `BillPrinted`, `OrderMoved`, `OrderNoteSet` and `OrderHeld` keep it. **Lines don't merge while a split is set** (inventory §4.2, B2's notes): `Order::mergesLines()` is false with a split, as its docblock already says.
- **A payment names its part (`part_id`), and is never refused for it** (ADR-050: money has moved). A part the order's split does not have (no split, another split, a by-amount split) is flagged `split_part_unknown`; more than the part has left, `split_part_overpaid`. A payment with `part_id: null` on a split order is "the rest paid as one" (the prototype's Pay rest as one): no flag.
- **A by-item check carries the device's figures**, for the check and for each of its lines (`gross`, `discount`, `net`, as B2's `CheckLine`), as a bill does (ADR-050: the device's figures stand). The server works its own with `SplitCalculator::byItem` and flags a difference. The part receipt is then a pure function of the order document, with no second working.
- **One receipt per payment of a split order.** The prototype offers Print, Email and QR e-receipt on each part's paid dialog (e23, e26, e31). The guest leaves before the order completes, so:
  - `PaymentTaken` gains `receipt_token`, made by the device as `OrderCompleted`'s is, so a part's receipt prints with its QR offline;
  - `ReceiptRequested` gains `payment_id`, the payment's receipt, allowed on an order still open;
  - `GET /r/{token}` finds a payment's token too.

  The whole order's receipt (token at `OrderCompleted`, reprint from History) stays as B6 made it, listing every payment.
- **A part paid back at the checkout is B8's `PaymentRefunded`, now allowed on an open or held order.** The prototype's `part-refund` takes void reasons and a manager PIN; here that is the `refund` permission, flagged when missing (B8). Its cash comes out of the drawer, as B8's does. `refund_beyond_excess` is not checked on an open order: nothing is settled yet, so there is no excess to measure. **`order_not_closed` is retired**: nothing refuses with it any more.
- **Refunds after completion are B8's, unchanged.** The prototype has no refund of one guest's part after completion (Q25 is open); History refunds are whole or by line. A whole refund already pays each payment back what it paid, so each guest's tender gets its part back. A line refund goes cash first. A device that sends it back to the guest's own card instead is applied and flagged `refund_tenders_differ`, as B8 does for any other split.
- **Completion checks the money held:** `underpaid` / `overpaid` compare the bill with the payments less what was paid back at the checkout (B6 compared all payments taken).
- **No permission is needed to split.** The prototype asks none. Equal is 2–6 parts (`GMAX60 = 6`, B2's `MAX_EQUAL_PARTS`); by item at least 2 checks, no maximum (B2).
- **Reports gain nothing.** A split order's sale is one order. Its payments are counted per tender as they are taken, and a payment paid back at the checkout is a `payment` refund on its day, as B8 counts them.

## Commands (the B5 recipe; ADR-050's rule: refuse only what can't apply, flag what the till did)

Each new command follows `notes-B5.md`'s recipe:
1. A class in `app/Domain/Order/Commands/`.
2. An entry in `CommandTypes::COMMANDS` (`app/Domain/Sync/CommandTypes.php` 46–78).
3. `resources/contracts/sync/commands/<Type>.schema.json`.
4. A branch in `OrderReducer`.
5. Codes in `RejectionCode` and `FlagCode`, with their README rows.

Neither new command is dated: neither closes a sale into a business day.

**Where each goes in `OrderReducer`** (`app/Domain/Order/OrderReducer.php`):
- **`changeTicket()` (214–250), after `assertNoPayment` (236) and before the bill-changing `match` (238–247):** `SplitSet` and `SplitCleared`. Each returns at once, without `billed()`.
- **Then the bill-changing `match`:** its result takes `split: null` before `billed()`. Not inside `billed()`: `complete()` (570–597) calls `billed()`, and a completed split order keeps its split for its part receipts.
- **`merge()` (866+):** the target and the source take `split: null`.

| Command | Payload | Effect | Refused | Flagged |
|---|---|---|---|---|
| `SplitSet` | `order_id`; `split_id` (uuid7); `mode` (`equal`, `item`, `amount`); `parts`: `equal` 2–6 × `{part_id, amount, lines: [], bill: null}`, `item` 2+ × `{part_id, amount, lines: [{line_id, weight, gross, discount, net}] (1+), bill}`, `amount` exactly `[]` | `split` = `{id, mode, parts, set_at: occurred_at, set_by: staff}`, replacing any split | `order_closed`, `order_not_open` (held), `order_has_payment` (the lock); `line_not_found`, `line_voided`; B2's `InvalidSplit` codes (below); `invalid_command` | `split_differs` |
| `SplitCleared` | `order_id`, `split_id` | `split` = null | `order_closed`, `order_not_open`, `order_has_payment`; `split_not_found` (the order has no split, or another one: a device must not drop a split it never saw) | none |
| `PaymentTaken` (widened) | gains `part_id` (uuid7 \| null) and `receipt_token` (`^[0-9a-f]{32}$` \| null), both required, null when unused | the payment keeps both | as B6: only `payment_exists` | `split_part_unknown`, `split_part_overpaid`, `receipt_token_taken` (the token dropped) |
| `PaymentRefunded` (lifted) | unchanged | on an open or held order: a payment paid back at the checkout | as B8, but no longer `order_not_closed` | as B8, but no `refund_beyond_excess` on an open or held order |
| `ReceiptRequested` (widened) | gains `payment_id` (uuid7 \| null, required) | the request (`receipts[]`) keeps `payment_id` | with a payment: `payment_not_found` (the order has none such), on any status; without one: as B6, `order_not_completed` | none |

**`SplitSet`, beyond its schema** (`invalid_command`, and listed in `SyncContractsTest`'s `BEYOND_SCHEMA`, line 53):
- part IDs are distinct;
- equal and amount parts carry `lines: []` and `bill: null`;
- an item part's `bill.total` is its `amount`;
- a line appears once within a part.

**`SplitSet`'s checks, in this order:**
1. Staff checks.
2. The order's state: `order_not_found`, `order_closed`, `order_not_open`, `order_has_payment`.
3. Each item line is the order's (`line_not_found`) and not voided (`line_voided`), so B2's `unknown_line` never arises.
4. The server's working, whose `InvalidSplit` refuses with its own code (a `RuleViolation`, like `illegal_transition`):
   - `equal`: `SplitCalculator::equally($order->bill->total, count)` (`split_parts_out_of_range` outside 2–6);
   - `item`: `SplitCalculator::byItem($bill, $partIds, $shares)`. `$bill` is the server's `BillCalculator` working of the order's lines and discounts, as `refundSale` makes it (around 650). `$shares` holds one `LineShare(line_id, part_id, weight)` per part line. Its codes: `split_parts_out_of_range`, `line_not_on_a_check`, `empty_check`.
5. The device's amounts: `SplitCalculator::byAmount($order->bill->total, $amounts)` refuses `split_amount_not_positive` and `split_amounts_mismatch`. The parts must add up to the bill the order has, which is the device's.
6. Compare and flag. The device's parts stand. They are flagged `split_differs {split_id, sold, calculated}` when they are not the server's working:
   - equal: the amounts, by position;
   - item: each check's `amount`, `bill` and line figures.

   `sold` and `calculated` are lists of parts as the document writes them.

**`PaymentTaken`'s part checks**, in `takePayment` (504–561) after the existing flags, on any order status:
- `part_id` given and `$order->split?->part($partId)` null: flag `split_part_unknown {payment_id, part_id}`. The payment keeps its `part_id` as sent, for the audit.
- Otherwise, when `amount` is above what the part has left: flag `split_part_overpaid {payment_id, part_id, amount, left}`. A part has left its amount less `Order::partPaid()` before this payment.
- `receipt_token` given and taken: flag `receipt_token_taken {receipt_token, payment_id}`, and keep `null`. Taken means another order has it (`$context->receiptTokenTaken`, widened to payments) or this order has it already (its own token or another payment's).

**`OrderCompleted`** (`complete`, 570–597):
- the token check also refuses a token one of the order's payments has;
- `settled` is `Order::settledNet()`, the payments less what was paid back, both for `underpaid` / `overpaid` and in their detail.

**`PaymentRefunded`** (`refundPayment`, 685–718):
- drop the open/held refusal (687–689);
- compute `owed` and `refund_beyond_excess` only for closed statuses.

**New codes:**
- **`RejectionCode`** (`app/Domain/Sync/RejectionCode.php`): add `split_not_found`; remove `order_not_closed` (56, its message at 112).
- **README's refusal table:** add rows for B2's `split_parts_out_of_range`, `split_amount_not_positive`, `split_amounts_mismatch`, `line_not_on_a_check`, `empty_check`, as it lists `illegal_transition`.
- **`FlagCode`** (`app/Domain/Sync/FlagCode.php`): `split_differs`, `split_part_unknown`, `split_part_overpaid`. Give each a detail row in the README's flag table (172–207). Widen `receipt_token_taken`'s row with `payment_id`.

## The order document and storage

**New classes in `App\Domain\Order`** (records, like B9's `Round`):
- `SplitMode` (`equal`, `item`, `amount`);
- `OrderSplit(id, SplitMode mode, list<SplitPart> parts, DateTimeImmutable setAt, string setBy)` with `part(string $id): ?SplitPart`;
- `SplitPart(id, Money amount, list<SplitPartLine> lines, ?BillTotals bill)`;
- `SplitPartLine(lineId, int weight, Money gross, Money discount, Money net)`.

**`Order`** (`app/Domain/Order/Order.php`; constructor 52–89, `with` 211–223):
- `?OrderSplit $split`;
- `holdsPayment(): bool` replaces `hasPayments()` (135–138): some payment has `leftToRefund() > 0`;
- `settledNet(): Money`: `settled()` less `refunded()`;
- `partPaid(string $partId): Money`: the amounts of the payments naming the part, each less what it has paid back;
- `mergesLines()` (199–206): `! holdsPayment() && split === null`;
- update the class docblock: the split, the lock, a payment paid back at the checkout.

**`Payment`** (`app/Domain/Payment/Payment.php` 26–58) gains `?string $partId` and `?string $receiptToken`. **`ReceiptRequest`** gains `?string $paymentId`.

**`OrderDocument`** (`app/Domain/Order/OrderDocument.php`):
- `toArray` (30–150):
  - `split`: null or `{id, mode, parts: [{id, amount, lines: [{line_id, weight, gross, discount, net}], bill}], set_at, set_by}`;
  - each payment (75–93): `part_id`, `receipt_token`;
  - each receipt (100–105): `payment_id`;
- `fromArray` (154–275) reads them as strictly as the rest;
- `order.schema.json` and `definitions.schema.json` (`payment`, line 120): the same keys, all required (null or `[]` when unused). Add a `split` definition.

**Migration `2026_12_10_000011_create_split_bills.php`:**
- `payments`: `part_id` uuid nullable; `receipt_token` string(32) nullable unique (one index across Tenants, as `orders.receipt_token`: the token is the e-receipt's only key);
- `receipt_emails`: `payment_id` uuid nullable;
- update every stored document, as 000009 and 000010 do: `split: null`, each payment `part_id: null, receipt_token: null`, each receipt `payment_id: null`. Give it a `down()` that strips them.

  Feed changes already stored are not rewritten: readers treat a missing key as empty (B8's rule).

The split lives in `orders.document` only, as rounds do. No B10 query needs a projection column.

**`OrderStore::paymentRow`** (`app/Sync/OrderStore.php` 222+) writes `part_id` and `receipt_token`.

**`DatabaseContext::receiptTokenTaken`** (`app/Sync/DatabaseContext.php` 147–154) also looks in `payments.receipt_token` (across Tenants, any order but `$exceptOrderId`).

**`CaseContext`** (`tests/Unit/Domain/Sync/CaseContext.php`, around 170–178): each `orders` entry gains `payment_receipt_tokens` (default `[]`).

## Receipts

**`ReceiptDocument::of(Order $order, ReceiptContext $context, ?string $paymentId = null)`** (`app/Domain/Receipt/ReceiptDocument.php` 33–109). With a payment (a `LogicException` if the order has none such), the document is that payment's receipt:
- `issued_at`: the payment's `taken_at`, in the outlet's time; `cashier`: the payment's staff member.
- `part`, a new key, null on the order's own receipt:
  - `{split_id, mode, number, parts, amount}`;
  - `number` is the part's position, from 1. In `amount` mode it is the payment's position among the order's payments. It is null for a payment naming no part, or an unknown one.
  - `parts` is the split's part count; null in `amount` mode.
  - `amount` is the part's amount; the payment's in `amount` mode or with no part.
  - On an order with no split, `part` is null too.
- **Lines and figures:**
  - **equal, amount, no split:** the whole order's lines and bill, as today. The guest's share is `part.amount`.
  - **item:** the check's lines and figures:
    - each line `{…as today, amount: the part line's gross, share}`;
    - `share` is `{weight, of}`: `of` adds up every part's weight for that line. It is null when this part holds the whole line. Add `share: null` to every order receipt line too.
    - `subtotal`, `discount`, `service_charge.amount`, `tax.amount` and `total` are the part's `bill`;
    - `discounts: []`, since a check carries one discount figure, not one per discount.
- `payments`: this payment only. `rounding`, `paid` and `change` are this payment's.
- `refunds`: only the refunds with a part against this payment, each listing only that part. `refunded` adds them up.
- `url`: base URL + the payment's token, or null.

**`receipt.schema.json`** gains `part` and each line's `share`. **`receipts/README.md`** gains a paragraph on payment receipts and the case key `payment_id`.

**The server:**
- `App\Receipts\Receipts::document(Order $order, ?string $paymentId = null)` (28–31).
- `ShowReceipt` (`app/Http/Receipts/ShowReceipt.php` 18–38): the order's token as today. Otherwise a payment's token, across Tenants, shown whatever the order's status: the money was paid.
- `ReceiptEmails::queue` (`app/Receipts/ReceiptEmails.php` 10) takes `?string $paymentId`. `CommandProcessor` (172–174) passes `$parsed->paymentId`. `SendReceiptEmail::handle` (29–41) renders the payment's receipt when the row has one.
- `resources/views/receipts/_receipt.blade.php` shows `part` ("Guest 1 of 4", "Check 1 of 2", "Payment 1") and a line's share ("½ of 2×").

## Contracts and shared cases

**`resources/contracts/sync/`:**
- `commands/`: new `SplitSet.schema.json` (an `if`/`then` per mode) and `SplitCleared.schema.json`. Widen `PaymentTaken.schema.json` (`part_id`, `receipt_token`) and `ReceiptRequested.schema.json` (`payment_id`).
- `order.schema.json`, `definitions.schema.json`: as above.
- **README:**
  - the command table (50–82): the two new rows, and the three widened ones. `PaymentRefunded` now pays back "a payment of an open order at the checkout, or of a closed order it did not need";
  - a new section **"Split bills"** after "Refunds" (101–124): modes, fixed parts, the lock and what frees it, a bill change dropping the split, a payment naming its part, payment receipts;
  - the refusal table (125–170): the new codes; drop `order_not_closed`; reword `order_has_payment` (adds "setting or clearing a split") and `order_not_completed` (the whole order's receipt);
  - the flag table (172–207);
  - the context list (`orders[].payment_receipt_tokens`);
  - the file table (246–260).
- **New `cases/split.json`**, added to `SyncCases::FILES` (`tests/Unit/Domain/Sync/SyncCases.php` 40). The T3 table bill is RM 191.34 (gross 16410, service charge 1641, tax 1083); e07's takeaway is RM 107.27.
  - **Equal:**
    - T3 by 4: 4783 ×3, then 4785 (e24);
    - by 3: 6378 each (e25);
    - by 2: 9567 each (e23);
    - e07's takeaway by 2: 5363, 5364;
    - C8's 15158 by 3: 5052, 5052, 5054;
    - a device's 5052, 5053, 5053: applied, flagged `split_differs`;
    - 1 part and 7 parts: `split_parts_out_of_range`;
    - parts that don't add up to the bill: `split_amounts_mismatch`;
    - a zero part: `split_amount_not_positive`.
  - **By item:**
    - e29's two checks, 9561 and 9573 (check 1: the 2× combo at weight 1, Classic Burger Combo, Cheesy Potato Wedges, Classic Beef Burger: 8200 + 820 + 541);
    - a line shared by three checks;
    - e21's takeaway line;
    - figures off by a sen: flagged `split_differs`;
    - a line on no check: `line_not_on_a_check`;
    - an empty check: `empty_check`;
    - a line not the order's: `line_not_found`;
    - a voided line: `line_voided`;
    - weight 0: `invalid_command`;
    - `bill.total` ≠ `amount`: `invalid_command` (beyond schema).
  - **By amount:** set with `parts: []`; with parts: `invalid_command`.
  - **Setting and clearing:**
    - a second `SplitSet` replaces the first;
    - `SplitCleared`;
    - `SplitCleared` with no split, or of another split: `split_not_found`;
    - on a held order: `order_not_open`; on a completed one: `order_closed`.
  - **The lock:**
    - `SplitSet` and `SplitCleared` after a payment: `order_has_payment`;
    - `LinesAdded` during a split drops it and does not merge into a like line;
    - `OrderSeated` drops it;
    - `RoundSent`, `BillPrinted`, `OrderNoteSet` keep it.
  - **Payments:**
    - a part paid in cash: 6378 with rounding +2 (e25), and check 1's 9561 with rounding −1, received 10000 (e30, e31);
    - a part on card: 9567 (e23);
    - by amount: 5000 on card, then the rest (e26);
    - `split_part_unknown`: no split, a cleared split, a by-amount split;
    - `split_part_overpaid`;
    - the rest paid as one (`part_id: null`) and completed with no flag;
    - a payment's `receipt_token` kept, and taken: flagged, dropped.
  - **Paid back at the checkout:**
    - a part's payment paid back with `refund` (cash: the drawer case in `drawer.json`), and without: `approval_missing`;
    - the part paid again with no `split_part_overpaid`;
    - every payment paid back, after which `SplitSet` and `OrderCancelled` are accepted;
    - completion after a checkout refund flagged `underpaid` on the money held.
  - **Receipts:**
    - `ReceiptRequested` with a `payment_id` on an open order: accepted;
    - an unknown payment: `payment_not_found`;
    - without one, on an open order: still `order_not_completed`.
- **Existing case files:**
  - `refunds.json`'s "a payment of an open order is not paid back on its own" becomes "a payment of an open order is paid back at the checkout (B10)", accepted;
  - `merge.json` gains a target with a split, dropped by the merge.
- **Widen every existing case** with a script in the scratchpad, as B9's `widen.py`:
  - each order document: `split: null`; each payment: `part_id: null, receipt_token: null`; each receipt: `payment_id: null`;
  - each `PaymentTaken` payload: `part_id: null, receipt_token: null`; each `ReceiptRequested`: `payment_id: null`;
  - in `receipts/cases/receipts.json`: each line `share: null`, each expected `part: null`.

  The JSON is the source, so don't keep the script.
- **Figures for the new cases** come from your own arithmetic in the script, not from PHP's output, as B2, B5 and B9 did. B2's `split.json` rule cases already hold e24, e22 and e29: reuse them.

**`resources/contracts/receipts/cases/receipts.json`:** a case gains an optional `payment_id`. Add:
- e25's guest 1 of 3, cash 6380 (equal);
- e31's check 1, cash: received 10000, change 440, the combo's `share {1, 2}` (item);
- e26's payment 1, RM 50.00 on card (amount);
- a payment paid back at the checkout;
- the completed split order's own receipt, listing every payment.

## Tests

- **Shared cases:**
  - run through `ReducerCasesTest.php` and `SyncContractsTest.php`. The README lists exactly the files and command types (lines 88–95). Add the beyond-schema cases to `BEYOND_SCHEMA` (53).
  - `tests/Unit/Domain/Receipt/ReceiptDocumentTest.php` passes `payment_id` through from each case.
- **`tests/Feature/Terminal/SplitTest.php`**, end to end through `sendCommands()` and `readChanges()`:
  - **T3 equally by 3:** each part on a different tender, one cash with its rounding; then completed:
    - the feed carries the split and each payment's `part_id`;
    - the drawer's expected cash counts the cash part.
  - **e29 by item:** check 1 in cash (e30, e31), check 2 by card.
  - **e26 by amount:** RM 50 by card, then the rest.
  - **The lock:** `SplitSet` after a payment is rejected `order_has_payment`, as is a `LinesAdded`.
  - **A part paid back at the checkout** with a manager's approval:
    - the cash comes out of the drawer;
    - the day's summary counts a `payment` refund;
    - the part is paid again, and the order completes with no flag.
  - **Every payment paid back:** the takeaway order can be cancelled.
  - **Two devices:** a payment naming a part of a split another device cleared is kept, flagged `split_part_unknown`.
  - **Payment receipts:**
    - `GET /r/{payment token}` shows the part's receipt while the order is still open, and 404 for an unknown token;
    - `ReceiptRequested` email with a `payment_id` queues a mail with it (`Mail::fake`; the address cleared once sent);
    - the history's ledger lists `SplitSet`.
- **Helpers in `tests/Pest.php`:**
  - `paymentTaken` (363–380) gains `'part_id' => null, 'receipt_token' => null` before `...$more`;
  - `splitSet(int $sequence, string $orderId, string $mode, array $parts, ?string $splitId = null): array`;
  - `equalParts(int $total, int $count): array` (parts with new UUIDv7s and `SplitCalculator::equally`'s amounts);
  - `receiptRequested(int $sequence, string $orderId, string $kind, ?string $paymentId = null, ?string $email = null): array`, if no test file has one already.
- **`tests/Feature/SchemaTest.php`:** the new columns; migration 000011's `down` and `up`; an order saved before 000011 reads back.
- **`RefundTest`:** whatever leaned on `order_not_closed` (grep tests).

## Inventory items to match

| Screen | What the server must give |
|---|---|
| e07 | Takeaway RM 107.27 equally by 2: 5363, 5364 (no service charge) |
| e22 | By amount: Payment 1 typed RM 30.00 against RM 191.34. Nothing is set but `mode: amount`; the payment is the part |
| e23 | Equally by 2, guest 1 paid by card 9567, left 9567; the part's receipt (Print, Email, QR) |
| e24 | Equally by 4: 4783, 4783, 4783, 4785 |
| e25 | Equally by 3: 6378 each; guest 1 in cash: due 6380, rounding +2 |
| e26 | By amount: payment 1 RM 50.00 by card, left 14134; its receipt |
| e27 | "Discard these checks?": `SplitCleared` before any payment; once a check is paid, refused `order_has_payment` (the prototype: "A check is already paid, so the checks stay") |
| e28 | The assignment is the device's; the 2× combo's units become weights 1 and 1 on two checks (B2's `LineShare`) |
| e29 | Checks 9561 (subtotal 8200, SC 820, SST 541) and 9573 (8210, 821, 542), adding up to 19134 |
| e30 | Check 1 in cash: due 9560, rounding −1 |
| e31 | Check 1 paid: 9560, received 10000, change 440, left 9573; its receipt |

**Also:**
- §4.9: change until the first payment; any tender per part; the part refund with a manager.
- §5's split line.
- Money rule 8, with B2's largest remainder in place of "the last check absorbs" (notes-B2).

## Not in B10

- **The app (T10):**
  - the setup screens, guest stepper, assignment and shares (units to weights), the parts strip, Continue to Guest n, Pay rest as one (equal and amount only, as the prototype), Back to full bill;
  - sending `SplitSet` at Continue to pay;
  - making a payment's receipt token for each part;
  - the prototype's "Only one item on this bill" guard (device-side; the server takes any split B2 allows).
- **Printing** a part's receipt (T12); the customer screen's part (T13).
- **Changing a part-paid order with `change_part_paid_order`** (inventory §4.9 point 6, the prototype's `unlock-line`): see the decision below. Until then, a payment still fixes the lines.
- **Refunding one guest's part after completion** as a part (Q25): B8's whole and line refunds stand.
- **A tax invoice per part** (B14); members and points per part (B11); splitting delivery orders (B12).
- **The Dart `pos_rules`:** T6, T8 and T10 bring it up.

## For later slices (put in `notes-B10.md`)

- **T10 / the Dart side:**
  - mirror `SplitSet`, `SplitCleared`, the widened `PaymentTaken`, `ReceiptRequested` and `PaymentRefunded`;
  - the codes; `holdsPayment`, and a bill change dropping the split;
  - `split.json`, and the widened documents (missing keys read as empty);
  - `rejection.dart` still lists `order_not_closed`: drop it;
  - the "After T4: bring the Dart side up" list in plan.md gains B10.
- **B11:**
  - `totals.collected` is the payments less those paid back at the checkout (`settledNet` plus rounding);
  - a split changes nothing else in `OrderCompleted.v1`.
- **B13:** `payments.part_id` is there for a split view; the sale is one order.
- **B14:** a tax invoice for one part would use the payment receipt's figures.
- **ADR-050:**
  - a Conflicts line: "A split is one record on the order, its parts fixed when set (C8). It changes until the order holds a payment, then it is locked as the lines are. A payment names its part and is never refused for it (flagged). A payment paid back at the checkout frees the lock once the order holds no money";
  - the Security e-receipt line: tokens are also sent with a split's `PaymentTaken`.

## Decision for the user

- **Decision:** may a manager change a part-paid order (add lines, or change a line with `change_part_paid_order`), as the prototype's `unlock-line` allows?
- **Options:**
  - **(a)** Not in B10. A later slice builds it with its own rule: how the unpaid parts take the change, and an ADR-050 line.
  - **(b)** Build it in B10.
  - **(c)** Never: a part-paid order's lines stay fixed. Later items go on a new order at the table.
- **Recommendation:** (a). It reverses B6's rule that a payment fixes the bill, and needs a rule of its own for re-splitting the unpaid parts. B10 keeps that to one gate, `holdsPayment()`.
- **If you don't answer:** B10 builds without it, and a payment fixes the lines as today.
- **Details:** this map, "Calls already made" and "Not in B10"; inventory §4.9 point 6.

## Checks before handing back

- `composer test` passes; `vendor/bin/pint --test` is clean.
- The OpenAPI exports are refreshed (no new route, but check the receipt and sync docs).
- `git status` lists only:
  - `apps/pos/**`;
  - `docs/plans/pos/notes-B10.md`;
  - `docs/adr/050-*.md` (the two lines above).
- **The test database may be shared.** If the coordinator says a T-slice worker is running the backend on `genie_pos_testing_pos`, message the coordinator before your **first** test run ("B10: ready to run tests") and wait for the go-ahead.
- **T4's worker builds `apps/pos-terminal`** against the contracts pinned at 7867345c, so widening the case files does not break it. Don't touch `apps/pos-terminal`, or `docs/plans/pos/plan.md`. Leave the untracked `apps/pos/CONTEXT.md` alone.
- **Migration 000011 reaches the dev `genie_pos` only through the coordinator,** after telling the user.
- Commit message for the coordinator: `feat(pos): B10, split bill`.
