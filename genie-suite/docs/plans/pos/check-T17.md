# T17 on the emulator (17 Dec 2026, 5:50 to 6:30 pm)

The debug app from a97cf317, then the same with the fixes below, against the POS server on :8004, its queue worker and
the fake LHDN (`MYINVOIS_FAKE=true`; `php artisan pos:einvoice-outbox` moves an invoice from issued to valid). First on
`emulator-5556`, then on the user's `pos_tablet` (5554), which holds Counter 1 now. Screens: [screens-T17](./screens-T17/).

| Tried | Result |
|---|---|
| Issue on an empty form, touch keyboard up | pass: the first wrong field is in focus, whole, with its words |
| Every field reached by Next; the phone, MyKad and postcode pads; the State menu after the keyboard closes | pass but for Address (finding 1) |
| Cancel at the approval | pass: every field comes back |
| A double tap on Issue | pass: one approval, one command |
| Asked before payment (T1-0030), then paid | pass: "It is issued once the order is paid", the tick, then the number and Valid arriving with the sheet open; closing goes back to the Paid card |
| Asked offline after payment (T1-0031), force-stopped, reopened offline, then online | pass: the request and its buyer are kept while it waits, then sent once and numbered. No toast, as designed: after a restart only the sheet tells |
| Asked from Order history for an order this tablet didn't make (T1-0024), a person with a MyKad | pass: the toast with the number, the detail again with its tick, the sheet |
| Refund after the invoice (T1-0031) | pass: RN-2026-00001, listed on the sheet as Refund note |
| The line above RM 10,000 | pass: on the Paid card at RM 10,055.58, not at RM 9,719.56 |
| Both QR codes, read from the screen | the customer's opens the invoice page; LHDN's has the portal's address (a made-up document, not opened). Finding 3 |
| The tablet's files and the log searched for each buyer, once answered | pass: nothing |

## Findings, all fixed

1. **Address mostly hidden by the form's footer** once the keyboard had opened (30 of its 48 px in view, or 14). The form
   brought the field into view when the keyboard's height last changed, but `KeyboardLift` goes on resizing the dialog
   for 120 ms after. It now follows the form's own height. The new test, over every field, fails at Address on the old
   form.
2. **Checkout squeezed and overflowing behind the form:** its console lifted for any keyboard. It lifts now only while
   one of its own fields has the focus.
3. **The customer's code could hold an address their phone can't reach:** `view_url` in an order's detail, and
   `receipt_base_url`, were built from the address the tablet used (`10.0.2.2`). Both are under `APP_URL` now
   (`App\Receipts\PublicPage`), so `APP_URL` must be the public address on staging and in production (D1, D2). A paired
   tablet keeps the old `receipt_base_url` until it next reads `GET /device`.

Tried again on `pos_tablet`: 1 and 2 pass. 3 passes for the e-receipt address, read again at the app's start; the
tax invoice's link has its own test through another address. The tablet keeps each invoice's link as it was synced, so
INV-2026-00001 and 00002, synced before the fix, still show `10.0.2.2` there until it is paired again. Dev data only.

## Not tried

Declined, invalid and refused answers (the fake LHDN accepts everything); a split bill; the form and sheet in Malay and
Chinese; yesterday's order.

## Left behind

- **`genie_pos`:** the supplier Hungry House Sdn. Bhd. (e-invoicing from 2026-12-17) on Mid Valley Megamall, so its
  tablets offer tax invoices from now on; INV-2026-00001 to 00003 and RN-2026-00001; orders T1-0030 (paid), T1-0031,
  T1-0032 and T1-0033 (refunded, so today's sales show about RM 19,777 sold and refunded).
- **`pos_tablet`:** paired to Counter 1, the fixed app, signed in as Faizal R. `emulator-5556` is revoked and shut down.
