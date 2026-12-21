# B6 notes: payments, discounts and receipts

*Worker's notes for slice B6 ([slice-B6.md](./slice-B6.md)). What a later slice (B7, B8, B10, B11, T6, T7, T12) needs:
each command's payload, the order document's new fields, the receipt document, and the decisions (each with why).
After a compaction, read this and the map before touching code.*

## Progress

- [x] Domain: Tender, Payment, DiscountTerms, OrderDiscount, CatalogDiscount, ReceiptKind, ReceiptRequest; Order and
      OrderLine fields; OrderDocument
- [x] Commands: DiscountApplied, DiscountRemoved, PaymentTaken, OrderCompleted, ReceiptRequested; reducer; codes
- [x] Schemas (order, definitions, commands), B5 fixtures migrated, new case files, README
- [x] Receipt document (App\Domain\Receipt) + contracts/receipts (schema, cases, README) + runner
- [x] Migration 000007, models, OrderStore, DatabaseOrderContext, CommandProcessor (email, redaction)
- [x] Receipt email (job, mailable, PDPA clearing), GET /r/{token}, GET device `receipt_base_url`
- [x] Feature tests; OpenAPI exports; pint; composer test

## Decisions (each with why)

### Payments

- **Mixed-tender rounding.** A payment's `amount` is the exact part of the bill (sen) it settles; each *cash* payment
  is rounded on its own: the device sends `rounding` (-2..+2, B2's `CashRounding::toFiveSen(amount)->adjustment`, or 0
  where the outlet's `cash_rounding` is off), collected = amount + rounding, change = received - collected (derived,
  not sent). Why: the prototype does it (`coll = r05(now)` per cash payment), and B2's rule says each part paid in
  cash is rounded on its own; sending the rounding (not deriving it) means a setting changed since the sale never
  refuses the till's payment. The server checks it and flags `rounding_differs` {payment_id, sold, calculated}.
  Other tenders: rounding 0, received null (schema). Cash received short of amount + rounding is `invalid_command`
  (beyond the schema: in `BEYOND_SCHEMA`).
- **Completing** checks Σ payment `amount` against the device's final bill total: short → flag `underpaid`
  {total, settled, short}, more → `overpaid` {total, settled, over}; never refused (the customer has left). Flags at
  completion only, not per payment. Completion re-checks the bill (bill_differs), sets `closed_at`, `closed_by`.
- **After a payment**, LinesAdded / LineChanged / LinesRemoved / DiscountApplied / DiscountRemoved and OrderCancelled
  are refused `order_has_payment` (the bill is settled in part; B8 refunds). OrderHeld, OrderResumed, OrderNoteSet are
  allowed. A second PaymentTaken with the same payment_id on the order: `payment_exists`.
- **Declined or cancelled card attempts are not recorded**: no money moved; the device keeps its card screen state.
- **Offline payment** (card or e-wallet only) carries `reason` (the `offline_payment` reason's text, 1-200); slip
  details (provider = card type or e-wallet, approval_code, trace_number, reference) are optional, as the prototype.
- **A payment is never refused for the order's state** (coordinator's review): money has moved, so dropping it would
  lose a real tender from the order, its receipt and the drawer. On an order another device completed (or since
  refunded): kept, flag `payment_after_completion` {payment_id, status, total, settled}, the order stays completed. On
  an order another device cancelled or voided: kept, flag `payment_on_cancelled_order` (same detail), the order stays
  cancelled. On a held order: kept with no flag (the order can be resumed and completed). Only `payment_exists`
  (the same payment_id twice: a duplicate, not money) is refused. The settled figure in the detail is the
  overpaid/underpaid reading after the payment.

### Discounts

- **As sold**: DiscountApplied carries the discount's code, name and terms as the device's catalogue had them; the
  server's bill uses the sold terms. Flags: `discount_differs` {discount_id, sold, catalog} (terms only),
  `discount_inactive` {discount_id}, `discount_not_offered` {discount_id, day (ISO 1-7, outlet tz), days},
  `approval_missing` {permission} when the catalogue's `requires_permission` is set, the staff member's role lacks it
  and the envelope's approval is absent or for another permission.
- **Refused**: `discount_not_found` (catalogue never had it), `discount_applied_twice`, `one_bill_discount_per_order`
  (device removes the first; B2's codes), `line_not_found`, `discount_not_eligible` (line of another category),
  `line_has_discount`, `order_has_payment`; DiscountRemoved of one not applied: `discount_not_applied`.
- An item discount with `line_id` null takes B2's first free line of its category; the document's discount keeps
  `taken` and `line_id` from the server's BillCalculator after each bill.

### Receipts

- **Receipt token**: the device makes it (128 random bits, 32 lowercase hex) and sends it in OrderCompleted, so the
  QR prints offline. The server keeps tokens unique: one another order has → flag `receipt_token_taken`, and the order
  keeps none (completion is never refused). The URL is in the receipt document (`url`), not the order document: the
  reducer stays free of deployment config. GET device and the pairing answer carry `receipt_base_url`.
- **PDPA**: the email address is never in the order document or the feed. The stored command row's
  `payload.email` is nulled (`ReceiptRequested::withoutAddress`); the address lives in `receipt_emails.address`
  (encrypted cast) only until the mail is sent (or fails for good), then is cleared.
- ReceiptRequested is for a paid order (completed, partially_refunded, refunded), else `order_not_completed`. It
  appends {kind, staff_id, requested_at, command_id} to `receipts`. Print is only recorded.
- `closed_by` added: set by cancel (B5 fixtures updated) and completion.

## Map deviations (calls the map didn't make)

- **The e-receipt URL is not in the order document**: the document has `receipt_token`; the URL is in the receipt
  document (`url`), and `GET /device` and the pairing answer carry `receipt_base_url` (`url('r').'/'`). Why: the
  reducer is pure and shared with Dart, so it can't know the server's host; the device needs the base URL offline anyway.
- **`closed_by`** added to the order document (cancel and completion set it); B5's cancel fixtures were migrated.
- **`approval_missing` is not raised when the staff member's own role holds the permission** (a manager applying a
  manager's discount), as B5's approvals: the approval is for someone who lacks it.
- **OrderCancelled is refused once a payment is taken** (`order_has_payment`): the map lists only line changes; a paid
  order is refunded (B8), and cancelling would leave money taken on a cancelled order.
- **`receipts` on the order document** records each ReceiptRequested (kind, staff, time, command) for B8's reprint
  counts; print is only recorded.
- The sync helpers `envelope()`, `soldLine()`, `takeawayBill()`, `openWith()`, `sendCommands()`, `readChanges()`,
  `statuses()` moved from SyncTest.php to tests/Pest.php, so SaleTest.php shares them.

## Command payloads (all also carry `order_id`)

| Type | Payload |
|---|---|
| DiscountApplied | `discount_id` (uuid), `code` (1-20), `name` (1-100), `level` bill/item, `percent_bp` (1-10000) xor `amount` (sen), `cap` (sen, percentage only), `category_id` (item only, required), `line_id` (uuid7, item only, null = first free line of the category), `bill` |
| DiscountRemoved | `discount_id`, `bill` |
| PaymentTaken | `payment_id` (uuid7), `tender` cash/card/duitnow/ewallet, `amount` (1..1e9 sen settled), `rounding` (-2..2; non-cash 0), `received` (cash only, required, >= amount+rounding), `offline` (card/ewallet only), `reason` (offline only, required, 1-200), `provider` (1-50), `approval_code` (1-20), `trace_number` (1-20), `reference` (1-64): the last four null for cash |
| OrderCompleted | `bill`, `receipt_token` (`^[0-9a-f]{32}$`) |
| ReceiptRequested | `kind` print/email/qr, `email` (email kind only, required, 3-254, `^[^@\s]+@[^@\s]+\.[^@\s]+$`) |

## Order document additions

- line `discount_id`; `discounts` [{discount_id, code, name, level, percent_bp, amount, cap, category_id, taken,
  line_id}] in the order applied; `payments` [{id, tender, amount, rounding, received, change, offline, reason,
  provider, approval_code, trace_number, reference, staff_id, taken_at}]; `receipt_token`; `receipts` [{kind,
  staff_id, requested_at, command_id}]; `closed_by`. New flags: discount_differs, discount_inactive,
  discount_not_offered, approval_missing, rounding_differs, underpaid, overpaid, receipt_token_taken,
  payment_after_completion, payment_on_cancelled_order. New codes:
  discount_not_found, discount_not_applied, line_has_discount, order_has_payment, payment_exists, order_not_completed.
- Case context gains `settings.cash_rounding`, `settings.timezone`, `discounts` [...], `orders[].receipt_token`.

## The receipt document

`App\Domain\Receipt\ReceiptDocument::of(Order, ReceiptContext)`; schema `resources/contracts/receipts/receipt.schema.json`:
order_id, order_number, type, status, issued_at (closed_at in outlet tz, `Y-m-d\TH:i:sP`), merchant {company_name,
sst_registration_no, outlet_name}, header, footer, counter, cashier (closed_by's short name, else opened_by's), lines
[{name, quantity, unit_price, amount, options [{name, quantity, price}], note|null, takeaway}] (voided left off),
subtotal (bill gross), discounts [{name, amount}] (taken > 0), discount, service_charge {rate_bp, amount}, tax
{rate_bp, amount}, total, rounding (Σ), paid (Σ collected), payments [{tender, provider, offline, amount = collected,
received, change}], change (Σ), url. Figures are the device's bill. 5 cases in `cases/receipts.json` (made from the
sync cases' completed orders by an independent Python script).

## Where things are

- Domain: `app/Domain/Payment/{Tender,Payment}`, `app/Domain/Order/{DiscountTerms,OrderDiscount,CatalogDiscount}`,
  `app/Domain/Order/Commands/{DiscountApplied,DiscountRemoved,PaymentTaken,OrderCompleted,ReceiptRequested}`,
  `app/Domain/Receipt/{ReceiptKind,ReceiptRequest,ReceiptContext,ReceiptDocument}`.
- Server: migration `2026_12_10_000007_create_payments_tables` (orders.rounding/paid/receipt_token/closed_by,
  order_lines.discount_id, order_discounts, payments, receipt_emails); models Payment, OrderDiscount, ReceiptEmail;
  `app/Receipts/{Receipts,ReceiptEmails,SendReceiptEmail,ReceiptMail,ReceiptFormat,ReceiptEmailStatus}`;
  `app/Http/Receipts/ShowReceipt`, `routes/receipts.php` (`throttle:receipts`, `pos.receipts.requests_per_minute`
  30); views `resources/views/receipts/{_receipt,email,show}.blade.php`.
- Tests: sync cases discounts.json (24), payments.json (25), complete.json (19); `tests/Unit/Domain/Receipt/
  ReceiptDocumentTest.php`; `tests/Feature/Terminal/SaleTest.php` (15). Generators were in the session scratchpad
  (gen_b6.py, gen_receipts.py): the JSON is the source.

## For later slices

- **B7 (drawer)**: each cash payment puts `received - change` = `amount + rounding` in the drawer; the `payments`
  table has it (tender, amount, rounding, received, change, staff_id, taken_at). Payments have no business day yet:
  B7 adds it.
- **B8 (voids, refunds)**: `order_has_payment` refuses line changes and cancels on a paid order: B8's void/refund
  commands are the way. `receipts` on the document counts reprints (kind print). Refunded orders still show their
  e-receipt (status partially_refunded/refunded allowed in ShowReceipt and ReceiptRequested).
- **B10 (split)**: `mergesLines()` is already false once a payment exists; a split's payments can reuse PaymentTaken
  with `amount` = the part's share; each cash part rounds on its own already.
- **B8 / B7, payments after the fact**: a `payment_on_cancelled_order` is money held for no sale: B8 must offer a
  refund of that payment (the order stays cancelled) and the drawer counts it until refunded. A
  `payment_after_completion` is usually a double charge: B8 refunds the excess (the flag's `settled - total`), or the
  Back Office reviews it; B7's drawer counts the cash one as taken either way. Both are flagged orders for B13's review
  list.
- **T7 / T12 (terminal)**: the Dart reducer runs the three new case files; the device makes `receipt_token` with a
  secure RNG (32 lowercase hex), builds the QR from `GET /device`'s `receipt_base_url` + token, and the printer lays
  out the receipt document (cases in `resources/contracts/receipts/`). The device sends `rounding` per cash payment
  (CashRounding on the payment's amount, 0 when `settings.cash_rounding` is off). Declined card attempts are never
  sent.
