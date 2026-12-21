# POS receipts: the receipt document and its shared cases

A receipt as **data, not layout**: `App\Domain\Receipt\ReceiptDocument::of($order, $context, $paymentId)`, a pure function of the
order document (`../sync/order.schema.json`) and the outlet's receipt context. The printer (the Android app's
`pos_rules`, T7), the receipt email and the e-receipt page (`GET /r/{token}`) each lay out the same document.

| File | What |
|---|---|
| `receipt.schema.json` | The receipt document. |
| `cases/receipts.json` | Orders and contexts, and the receipt each makes. |

**Its figures are the order's**: the bill the device showed (ADR-050), each line's prices as sold, each discount's
name as sold and what it took (discounts that took nothing are left off), each payment as taken. Voided lines are left
off. A payment's `amount` is what it **collected**: its part of the bill and its cash rounding; `received` and `change`
are cash's. `rounding`, `paid` and `change` add up the payments'. `issued_at` is when the order was completed, in the
outlet's time; `cashier` is the short name of who completed it. `url` is `receipt_base_url` and the order's receipt
token, or null.

**Training** (B15): `training` is true only on the tablet's practice receipts (printed TRAINING, its number from the
practice series `TR-T1-0001`, no `url`), and is always false from the server (B15r): practice orders stay on the tablet,
and their receipt's case is the tablet's (`pos_rules/test/practice/cases/receipts.json`).

**Refunds** (B8) follow, in the order made: when (the outlet's time), the units each took back at their price as sold
(none for a payment paid back on its own), its `amount` and cash `rounding`, what went back (`refunded`) in all and by
each tender (`payments`: the part and its cash rounding), and its reason. `refunded` adds them up.

**A payment's receipt** (B10: a split part's, printed when the part is paid, the order often still open) is that
payment's alone. `issued_at` is when it was taken and `cashier` who took it; `part` says which part it pays:
`split_id`, `mode`, `number` (from 1: "Guest 1", "Check 1"; by amount, the payment's place among the order's payments,
"Payment 1"; null for the rest paid as one), `parts` (how many; null by amount) and `amount` (the part's, fixed when
the split was set; by amount or with no part, the payment's). An equal part or a payment by amount shows the whole
order's lines and bill. A check by item shows only its lines, each `amount` its share of the line's gross, with `share`
`{weight, of}` when other checks share the line too ("½ of 2×"), and its own bill (`subtotal` to `total`), with
`discounts` empty: a check carries one discount figure. `payments`, `rounding`, `paid` and `change` are the payment's;
`refunds` are those against it, each with only its part. `url` is the payment's own token, or null. The order's own
receipt has `part` null and each line's `share` null.

A case is `{ "name", "order", "payment_id", "context", "expected" }`, `payment_id` null for the order's own receipt.
The `context`:

- `company_name`, `sst_registration_no`, `receipt_header`, `receipt_footer`: the outlet's receipt settings (null
  when unset);
- `outlet_name`, `counter_name` (null when the counter is gone), `timezone`;
- `service_charge_bp`, `tax_bp`: the outlet's rates, printed beside the amounts;
- `receipt_base_url`: the e-receipt page with the token left off (the device has it from `GET /device`);
- `staff`: `id`, `short_name`.

Amounts are integer sen; two documents are equal when their JSON is, whatever the order of an object's keys.

## The tax invoice page (B14a)

`tax-invoice-page.schema.json`: the buyer's copy of a full tax invoice or refund note, as the page `GET /i/{token}`
and its email lay it out (`App\Einvoice\TaxInvoicePage`). Server-side only: the device has the feed's `tax_invoice`
record (`../sync/tax-invoice.schema.json`), whose `view_url` is this page.

It is read from the document submitted to LHDN, so the copy says what LHDN has: the lines as invoiced (each `amount`
after its discounts, tax excluded), the document's allowances and charges (`adjustments`: a bill discount negative, the
service charge positive), and LHDN's totals. Until the document is built (a refund note waits for its invoice to be
valid) `lines` and `adjustments` are empty and `totals` null. The buyer's name, TIN, SST number and address only: never
the phone or the email, though the token is the buyer's. `validation_url` is LHDN's link once valid. A requested or
withdrawn invoice has no page (404), as any unknown token.
