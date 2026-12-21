# B10 notes: split bill

*Worker's notes for slice B10 ([slice-B10.md](./slice-B10.md)). After a compaction, read this and the map before any
code.*

## Progress

- [x] Domain: SplitMode, OrderSplit, SplitPart, SplitPartLine; Order, Payment, ReceiptRequest; OrderDocument
- [x] Commands SplitSet, SplitCleared; PaymentTaken, ReceiptRequested widened; codes; reducer
- [x] Schemas (commands, order, definitions); README
- [x] Cases: widen existing; refunds.json and merge.json changes; new split.json
- [x] Receipt document (payment receipts), receipt.schema.json, receipts.json cases, README
- [x] Storage: migration 000011, OrderStore, DatabaseContext, CommandProcessor, Receipts, ShowReceipt, emails, view
- [x] Tests: Pest helpers, SplitTest, SchemaTest (RefundTest needed no change: nothing leaned on `order_not_closed`)
- [x] ADR-050 lines; composer test (1314 pass); pint clean; OpenAPI exports current (unchanged)

## Decisions

Calls changed from the map, and why:

- **A check's `lines` may be empty in the schema and the reader** (the map said 1+). B2's `empty_check` is reachable
  only through `byItem` with a check that has no line, and the map's cases ask for `empty_check`; with 1+ in the
  schema it would be `invalid_command`.
- **Equal and item: the schema takes 1 to 99 parts, not 2 to 6** (amount exactly 0, by `if`/`then`). So 1 part or 7
  reach `SplitCalculator::equally` and are refused `split_parts_out_of_range`, as the map's cases want.
  `SplitSet::MAX_PARTS = Read::MAX_GUESTS` (99).
- **An equal part's `lines: []` and `bill: null` are in the schema** (`if mode = equal`), so not in `BEYOND_SCHEMA`;
  the reader checks them too. Beyond the schema: a part ID twice ("each part is named once"), a line twice in a part
  ("a line is shared once within a check, by its weight"), `bill.total` ≠ `amount` ("a check's bill totals its amount").
- A part's `amount` minimum is 0 (the `sen` def), so a zero part reaches `byAmount`: `split_amount_not_positive`.

Other calls the build made:

- `split_differs` compares the device's parts with the server's as the document writes them (`SplitPart::toArray`):
  equal by position with the device's part IDs; item in the device's part-line order, each line's figures taken from
  B2's `Check` by line ID, with the device's weight.
- The order document's split parts carry `id`; the `SplitSet` payload's parts carry `part_id`.
- Every command in the reducer's bill-changing `match` drops the split (`LinesAdded`, `LineChanged`, `LinesRemoved`,
  `DiscountApplied`, `DiscountRemoved`, `LineVoided`, `LinesTakeawaySet`, `OrderSeated`); `OrderMoved`, `RoundSent`,
  `BillPrinted`, `OrderNoteSet`, `OrderHeld` keep it. SplitSet/SplitCleared are not dated commands; no projection
  column for the split (it lives in the document).
- A payment receipt's part `number` is null for a payment naming no part (the rest paid as one) or an unknown part
  (view label "Rest of the bill"); in `amount` mode it is the payment's position among the order's payments, `parts` null.
- A check's receipt lists its lines in the order's line order; a line's `share` is null when the check has all of it.
- A payment receipt's refunds keep each refund's `lines` but only the parts against this payment.
- `ShowReceipt`: an order token first (paid statuses only); otherwise a payment token, on any order status.
- `Receipts::context` names every payment's staff member too (a payment receipt's cashier).
- `DatabaseContext::receiptTokenTaken` checks `orders.receipt_token` and `payments.receipt_token` of other orders,
  across Tenants; the reducer checks the order's own token and its payments' (`OrderReducer::receiptTokenTaken`), for
  a payment's token and for `OrderCompleted`'s.
- No permission to split (the map). The user's decision (a manager changing a part-paid order) stays open: built as
  the map's default, a payment fixes the lines and the split (`holdsPayment()`).

## Signatures

- `App\Domain\Order\SplitMode` enum `equal|item|amount`.
- `SplitPartLine(string lineId, int weight, Money gross, Money discount, Money net)`.
- `SplitPart(string id, Money amount, list<SplitPartLine> lines, ?BillTotals bill)`, `line(id)`, `toArray()`
  (`{id, amount, lines, bill}`), `fromArray()`.
- `OrderSplit(id, SplitMode mode, list<SplitPart> parts, DateTimeImmutable setAt, string setBy)`, `part(id)`,
  `number(partId): ?int` (from 1). Document: `{id, mode, parts, set_at, set_by}`.
- `Order`: `?OrderSplit $split` (after `$refunds`); `holdsPayment()` (replaced `hasPayments()`); `settledNet()`;
  `partPaid(string $partId)`; `mergesLines()` = `! holdsPayment() && split === null`.
- `Payment(..., ?string $partId, ?string $receiptToken)`; `ReceiptRequest(..., ?string $paymentId)`.
- Commands `SplitSet(orderId, splitId, SplitMode mode, list<SplitPart> parts)`, `SplitCleared(orderId, splitId)`;
  `PaymentTaken` gains `partId`, `receiptToken`; `ReceiptRequested(orderId, kind, email, paymentId)`.
- `OrderReducer` (private): `calculate(Order, OrderContext): Bill` (also used by `billed` and `refundSale`),
  `setSplit`, `equalParts`, `checks`, `clearSplit`, `receiptTokenTaken(Order, token, context)`.
- `ReceiptDocument::of(Order, ReceiptContext, ?string $paymentId = null)`; `Receipts::document(Order, ?string $paymentId = null)`;
  `ReceiptEmails::queue(int $tenantId, string $orderId, string $commandId, string $address, ?string $paymentId = null)`;
  `ReceiptFormat::part(array)`, `ReceiptFormat::share(array, int $quantity)`.
- Pest: `paymentTaken` gains `part_id`/`receipt_token` null before `...$more`; `splitSet($sequence, $orderId, $mode,
  $parts, ?$splitId)`; `equalParts(int $total, int $count)`; `receiptRequested($sequence, $orderId, $kind, ?$paymentId, ?$email)`.
- Migration `2026_12_10_000011_create_split_bills.php`: `payments.part_id` uuid null, `payments.receipt_token`
  string(32) null unique; `receipt_emails.payment_id` uuid null; stored documents gain `split: null`, payments'
  `part_id`/`receipt_token: null`, receipts' `payment_id: null`; `down()` strips them.

## State at handoff

Built in full; nothing staged or committed. `composer test` 1314 pass; `vendor/bin/pint --test` clean; both
`scramble:export` runs leave `resources/contracts/{terminal,admin}/openapi.json` unchanged. New `cases/split.json`
(58 cases), 5 payment receipt cases in `receipts/cases/receipts.json`, a split case in `merge.json` (index 3),
`refunds.json`'s open-order case now accepted. Figures came from a scratchpad generator, not kept: the JSON is the
source. `tests/Feature/Terminal/SplitTest.php` (8 tests) covers the end-to-end list in the map. ADR-050: a Conflicts
line (split) and the Security e-receipt line widened.

## For later slices

- **Dart side (`pos_rules`, T4 and after)** must change:
  - mirror `SplitSet` and `SplitCleared` (schemas in `resources/contracts/sync/commands/`) and the order's `split`
    (`{id, mode, parts: [{id, amount, lines: [{line_id, weight, gross, discount, net}], bill}], set_at, set_by}`);
    bill-changing commands set `split` null; a merge drops both orders' splits; lines don't merge while a split is set;
  - `PaymentTaken` gains `part_id`, `receipt_token` (required, null when unused), so does the payment document; new
    flags `split_part_unknown {payment_id, part_id}`, `split_part_overpaid {payment_id, part_id, amount, left}`,
    `split_differs {split_id, sold, calculated}`; `receipt_token_taken` also raised for a payment's token, detail
    `{receipt_token, payment_id}` (token dropped);
  - `ReceiptRequested` gains `payment_id` (required, null for the order's receipt), so do receipts entries; with a
    payment ID, `payment_not_found` if the order has no such payment, on any status;
  - `PaymentRefunded` is accepted on an open or held order (no `refund_beyond_excess` there): **`order_not_closed` is
    retired**, drop it from `rejection.dart`;
  - new rejection code `split_not_found`; B2's split codes now refuse commands: `split_parts_out_of_range`,
    `split_amount_not_positive`, `split_amounts_mismatch`, `line_not_on_a_check`, `empty_check`;
  - the lock is `holdsPayment()` (a payment not wholly paid back), not "has payments"; `OrderCompleted`'s
    under/overpaid use payments less those paid back (`settledNet`); its token check also covers payments' tokens;
  - case context `orders[].payment_receipt_tokens` (default `[]`);
  - new case file `cases/split.json`; changed `refunds.json` (open-order case accepted), `merge.json` (split case);
    every case widened with the keys above; receipts: `receipt.schema.json` gains `part` and each line's `share`,
    cases gain `payment_id`, `ReceiptDocument.of(order, context, paymentId)` per the receipts README.
- **B11:** `totals.collected` is the payments less those paid back at the checkout (`settledNet` plus rounding); a
  split changes nothing else in `OrderCompleted.v1`.
- **B13:** `payments.part_id` is there for a split view; the sale is one order.
- **B14:** a tax invoice for one part would use the payment receipt's figures.
- **Open:** the user's decision on a manager changing a part-paid order (the map's "Decision for the user").
