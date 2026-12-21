# Slice T17: the tax invoice on the tablet

*The map for T17's worker. Work in `apps/pos-terminal`, branch `feature/pos-plan`, after [slice-T16b.md](./slice-T16b.md) is built. Read also: "Tax invoices" in the sync contract's README (`apps/pos/resources/contracts/sync/README.md`), the T17 parts of "For later slices" in [notes-B14a.md](./notes-B14a.md) and [notes-B14c.md](./notes-B14c.md), the prototype's [tax-invoice.md](./prototype/v0.8/tax-invoice.md), and the first section of [pixel-rules.md](./pixel-rules.md). Don't open the prototype's HTML. Line numbers: the working tree of 17 December, with T16a half built, so go by the symbol. Notes: `notes-T17.md`.*

**Two parts** (the coordinator, 2026-12-17, after the builder's planning judged one part several hours; [notes-T17.md](./notes-T17.md) §3):
- **T17a**, build steps 0–5: strings, test helpers, the form's rules (`tax_invoice_form.dart`), the outbox's refused request, the history's records, the engine's refresh, `tax_invoice_view.dart`, actions and news, the `Till` tests and the privacy guard. Nothing on screen changes. Its own commit and verifier.
- **T17b**, steps 6–10: `PosTextField`, the dialog, the status sheet, the flow, the ways in (Checkout, the Paid card, the order detail), the on-screen tests and `t17_golden_test.dart`. After T17a: it draws what T17a decides.
- **T17b is split again** (2026-12-17, its builder's planning: about 2,000 lines, two to three hours; notes-T17.md, "T17b plan"): **T17b1, the form**: `PosTextField`, the dialog, the flow's form path, Checkout's button, the form's tests, goldens `e14_tax_invoice` and `t17_form_errors`, and two privacy items from T17a's verifier. **T17b2, the answers**: the status sheet, the Paid card, the order detail, news, the merge words, their tests and the other six goldens. T17b2 after T17b1: it opens the same flow.
The estimate of 2,500 to 3,000 changed lines with tests, no schema change and no new rule in `pos_rules` is for both.

## 1. Goal

- From Checkout, the Paid card or an order in Order history, staff ask for a tax invoice with the buyer's details. A manager approves.
- It works offline: the request waits and is sent later.
- The till then shows the number, the customer's QR and LHDN's validation QR, or why there is no invoice.
- The buyer's details leave the tablet once the server has answered.

**Left out:** correcting, cancelling and re-issuing (Back Office); printing (T12); the customer screen (T13); an invoice for each payer; remembering a company (no endpoint).

## 2. Calls

**Where**

1. **One rule for the button**, `taxInvoiceEntryOf`, used by all three places:

   | The order | Button |
   |---|---|
   | has `taxInvoice`, or a refused request (call 14) | Opens the status sheet, also when the outlet no longer offers invoices |
   | none; open, held, completed or partly refunded; the outlet offers them (`devices.taxInvoices`) | Opens the form |
   | none; anything else | Hidden |
   | a practice order (checked before the rows above) | Checkout: `trainingBlocks` toast. Paid card: disabled (T16b). History: hidden |

2. **Checkout offers it before payment**, as the prototype. The server numbers it once the order is paid, or withdraws it if the order is cancelled.
3. **One invoice per order, for the whole bill** (B14 decision 3). A split bill's part card has no button. Checkout's, and the last Paid card's, are for the whole order, and with a split the form says so.
4. **Order history offers it for any order it can open,** also after the day has closed: an invoice is not a sale. An order this tablet doesn't hold is stored first, as `refundWhole` does (`OutletOrders.hold`, T16a).
5. **A sale already in the month's e-invoice** is taken, then declined by the server (B14c decision 1's default). The till can't know before.
6. **The amount shown is the order's `bill.total`**, the figure the server invoices. (The prototype rounds it on the Paid card, and can name another order's.)

**Asking**

7. **Anyone signed in may ask. A manager's approval is always asked**, with no reason step: `requestApproval(Permission.issueTaxInvoice)`. Cancel there returns to the form with everything still typed (the prototype drops it).
8. **`Issue tax invoice` is always on.** With something wrong it marks every bad field and scrolls to the first. A field is also judged when the cashier leaves it. A greyed-out button wouldn't say which of twelve fields is wrong.
9. **The fields.** Trimmed; limits in code points, as `TaxInvoiceBuyer.read` counts them.

   | Field | Rule | Keyboard | Message |
   |---|---|---|---|
   | Company or name | 1–300 | text | Enter the name |
   | Registration type | Business, MyKad, Passport, MyTentera (`BRN`, `NRIC`, `PASSPORT`, `ARMY`); starts on Business | – | – |
   | Its number (label follows the type) | 1–30. MyKad: spaces and dashes out, then 12 digits (stricter than the contract) | text; number for MyKad | Enter the number · A MyKad number has 12 digits |
   | Tax ID (TIN) | capitals, spaces and dashes out, then `TaxInvoiceBuyer.tinPattern` | text, capitals | One or two letters, then 8 to 12 digits |
   | SST number (optional) | up to 35; empty is `null` | text | Too long |
   | Phone | see below, then `phonePattern` | phone | Enter a full phone number |
   | Email (optional) | `ReceiptRequested.isEmail`; empty is `null` | email | Enter a full email address |
   | Address | 1–150 | text | Enter the address |
   | Address line 2 (optional) | up to 150; empty is `null`; `line3` is always `null` | text | Too long |
   | Postcode | 5 digits (the contract allows any 1–10) | number | Enter the 5-digit postcode |
   | City | 1–50 | text | Enter the city |
   | State | one of 16, codes `01`–`16` | a list | Choose the state |

   - *Phone:* often an office line, so not T11's `my_phone`. Spaces, dashes and brackets go; `0…` and `60…` become `+60…`, `+…` stays; anything else is refused.
   - *States, in code order:* Johor, Kedah, Kelantan, Melaka, Negeri Sembilan, Pahang, Pulau Pinang, Perak, Perlis, Selangor, Terengganu, Sabah, Sarawak, Kuala Lumpur, Labuan, Putrajaya. The contract names only 01, 10, 14, 15, 16 and 17: check the rest against LHDN's list. 17 (not applicable) isn't offered.
   - *Country* is always `MYS`, not shown. A linked member's name isn't filled in. Text over a limit is marked, not cut.
10. **With no email**, a line says the customer gets it only by scanning the code.
11. **The request is one command**, `TaxInvoiceRequested` with `newId()`, sent through the order book. What was under the form comes back, with a toast.

**Waiting and answers**

12. **The status sheet** shows one stage, from `taxInvoiceViewOf`. The invoice is `TaxInvoiceDocument.current` over the store's records. Order history adds the server's `tax_invoices`, since the store drops those of orders it no longer keeps; for the same ID, the store's copy wins.

    | Stage | When | Shows |
    |---|---|---|
    | waiting | asked for; not answered or no record yet | "Requested", and whether it waits for the connection |
    | unpaid | record `requested`, order not paid | "Issued once the order is paid" |
    | issued | `issued`, `submitted` | number, customer's QR, "LHDN is checking it" |
    | stuck | as issued, with a `problem` | the same, "Not with LHDN yet. Ask a manager to check it in the Back Office." |
    | valid | `valid` (a `cancel_refused` or `cancel_window_passed` problem is ignored) | number, both QRs |
    | invalid | `invalid` | number, "LHDN refused it", its codes, "A manager corrects it in the Back Office". No QR |
    | declined | `declined` | "Not issued", and the reason by `problem.code`; an unknown code gets the general words |
    | withdrawn | `withdrawn`, or the order is cancelled or voided before issue | "Not issued", the order was cancelled |
    | cancelled, credited | no current one, and the newest invoice was cancelled, or a credit note stands | its number and which. No QR |
    | refused | call 14 | "Not sent", the reason, `Ask again` |

    Older invoices and refund notes are listed under it, one line each: number and what it is.
13. **Two QR codes:** the customer's copy (`view_url`) from the moment it is issued, so nobody waits at the counter for LHDN, and LHDN's (`validation_url`) beside it once valid.
14. **A request the server refuses must not vanish.** The order goes back to having none, and the buyer is already gone from the outbox. So the sheet reads the refused command (kept 14 days) and offers the form again, empty, if the order can still be invoiced. `tax_invoices_not_offered` also calls `deviceRepository.refresh()`.
15. **Toasts for what this tablet asked for since it started:** the number when it comes (success), or declined, invalid or refused (failure, naming the order). After a restart only the sheet says it.
16. **Once asked for, the button's icon is a tick** and its screen-reader label says so. The words stay, so nothing moves.
17. **Above RM 10,000** (`bill.total` over 1,000,000 sen) the Paid card says to offer one, in the line T16b adds for training, if the button would open the form (B14c decision 2's default).
18. **Merging tables:** an order with a request can't be merged into another. This can now happen, so it gets its own words.

**Privacy**

19. The buyer exists in two places only:
    - *the form*, in memory: gone on Cancel, after the request, and when Checkout closes because the order went elsewhere;
    - *the outbox*, until the server answers. Then it is blanked and overwritten (`OutboxStore._withoutPersonalData`, `secure_delete`; both built).

    Never in logs, toasts, `toString`, routes, preferences, the order or the manager's approval card. Every field is `personal: true`. The customer's QR opens a page with the buyer's name, TIN and address, so it shows in the sheet alone.

## 3. Files

**New, `lib/features/tax_invoice/`**
- `domain/tax_invoice_form.dart`: pure. `enum BuyerField`; `enum MalaysianState` with its code; `TaxInvoiceForm` (the typed text) with `Map<BuyerField, BuyerProblem> get problems` and `TaxInvoiceBuyer? toBuyer()`.
- `domain/tax_invoice_view.dart`: `enum TaxInvoiceStage`; `TaxInvoiceView {stage, invoice, older, reason}`; `taxInvoiceViewOf(...)` and `taxInvoiceEntryOf(...)`, pure; `taxInvoicesOnProvider` (like `membersOn`); `taxInvoiceViewProvider(orderId)`.
- `domain/tax_invoice_actions.dart` `request({order, serverJson, buyer, approval}) → Future<OrderDocument>`.
- `domain/tax_invoice_news.dart`: kept alive; `expect(invoiceId, displayNumber)`; call 15's news. Emptied on unpairing.
- `ui/tax_invoice_flow.dart`
  ```dart
  /// The one way in: form, approval and request, or the status sheet. Answers the order as it now stands.
  Future<OrderDocument> showTaxInvoice(BuildContext context, WidgetRef ref, OrderDocument order,
      {Json? serverJson, List<TaxInvoiceDocument> served = const [], TaxInvoiceToast? toast});
  ```
- `ui/tax_invoice_dialog.dart` (form), `ui/tax_invoice_status.dart` (sheet, with `QrCodeView` from `receipt_qr_dialog.dart`), `ui/tax_invoice_words.dart`.

**Changed**

| Place | Change |
|---|---|
| `checkout_bill.dart` `_Footer` (Tax invoice, 547) | `showTaxInvoice` with `scope.toast`. Hidden: Discounts takes the row |
| `paid_card.dart` `PaidChoice`, `showPaidCard` (31), footer (248) | `PaidChoice.taxInvoice`: the sheet takes the card's place and the card comes back, with the order it answers. The card watches the view for its tick; call 17's line |
| `order_detail_dialog.dart` `openOrderDetail` (35), footer (239) | The button beside Reprint, not in the refund's reason step. It pops a choice; the flow runs; the detail opens again |
| `order_history_repository.dart` `HistoryDetail` (46), `detail` (106); `order_history.dart` `OrderDetail` (597) | `taxInvoices` from the answer, unreadable ones left out; empty for an order read from the tablet |
| `outbox_store.dart` | `Stream<OutboxCommand?> watchRefusedTaxInvoice(String orderId)`: the newest rejected request of the order |
| `app_shell.dart` | Shows the news as toasts (Checkout is inside it) |
| `move_merge_words.dart` `moveMergeOutcome` | `tax_invoice_exists` |
| `pos_text_field.dart` | `textCapitalization`, `none` by default |
| Strings | `orderNotYet` goes: the two buttons were its last users. Drop "(not available yet)" from their descriptions |

**Test helpers:** `testDevice()` gets `taxInvoices: true`, so Checkout and Paid card goldens keep the button. `taxInvoiceJson` takes the links, the problem and `refund_id`. `FakeSyncServer`'s `GET /orders/{id}` (401) answers the order's `taxInvoices`; `FakeOrderHistoryRepository` too.

## 4. Screens (1280×800)

| Screen | Look |
|---|---|
| Form | e14's frame, text field and footer: [tax-invoice.md](./prototype/v0.8/tax-invoice.md), "Dialog". `PosDialog`, `regular` (560); the body scrolls. Not dismissible |
| Form rows | Name · Registration type (`PosSegmented`, four) · number \| TIN · SST \| Phone · Email · Address · Address line 2 · Postcode \| City · State. 248 and 248, 16 apart, as e14 |
| A wrong field | Its edge and a line under it, 14/600, in danger. (Beside the label, as in T11, half a row is too narrow.) With the keyboard up, the field in use and its message stay in view |
| State | Drawn as a text field with a chevron; opens `showPillMenu`, which scrolls. The keyboard closes first |
| Status sheet (no reference) | `PosDialog`, `regular`, with ×. Number 28/800, stage line 16/600. QRs 200 square side by side, each with its caption 14/600 under it; before valid, the second place holds "LHDN is checking it" |

**Expected differences from the prototype:** seven more fields (LHDN's) with error words; calls 6 and 7; "requested" first, "issued" only with the server's number; the status sheet; the button in Order history, and none where the outlet doesn't offer invoices.

## 5. Strings (keys `taxInvoice…`; ms and zh marked `x-review`)

- **Form:** Full tax invoice · Order {number} ({amount}) · Order {number} ({amount}), the whole bill · the labels and messages of call 9 · {type} number, one for each · Without an email, the customer gets it only by scanning the code. · e14's placeholders, footer line and button
- **Approval:** Full tax invoice for Order {number} · Approve tax invoice
- **Toasts:** Tax invoice requested · Tax invoice requested. It is issued once the order is paid. · Tax invoice requested. Its number comes when this tablet is back online. · Tax invoice {invoice} issued · Order {number}: tax invoice not issued · Order {number}: LHDN refused the tax invoice · Order {number}: tax invoice not sent
- **Sheet:** the words of call 12 · Tax invoice · Waiting for the connection · Waiting for its number · Issued · Valid · Cancelled · Credited · Customer scans to open their invoice · Scan to check it with LHDN · Refund note · Ask again
- **Reasons:** This sale is already in the month's e-invoice. · This sale already has a general e-invoice. · This order already has a tax invoice. (the three codes of `declined`) · The order was cancelled. · This outlet doesn't issue tax invoices. · Nothing is left to invoice.
- **Button, Paid card, merge:** Tax invoice requested (screen reader) · Above RM 10,000: offer a full tax invoice · {from} has a tax invoice requested, so it can't be merged into {to}.

MyKad, MyTentera, MyInvois, LHDN, TIN and SST stay as they are in every language.

## 6. Tests (`test/features/tax_invoice/`)

- `tax_invoice_form_test`: each row of call 9, good, bad and at its limit; phones `03-2282 3456`, `012-345 6789`, `+65…`, `60…`, `1300…`. **Guard:** every form that gives a buyer passes `TaxInvoiceBuyer.read` with no problem.
- `tax_invoice_view_test`: one case per stage of call 12; a re-issue after a cancellation and after a credit note; an unknown code. **Guard:** `taxInvoiceEntryOf` over every order status, with and without a request, offered or not, training or not.
- `tax_invoice_flow_test` (`Till`, `FakeSyncServer`, on screen):
  - from Checkout before payment, then paid, then the number; from the Paid card; from Order history for an order not held, the day closed;
  - every bad field marked at once, the first in view; approval cancelled and everything still there; a double tap sends one command;
  - offline: requested, a restart, back online, the number;
  - another till asks first; refused after being offline, then asked again;
  - declined, for each code; a split bill (no button on a part's card); the line above RM 10,000, and none at exactly RM 10,000;
  - not offered, and training, in the three places; `tax_invoices_not_offered` from the server: the sheet says so without `Ask again`, and the next order has no button.
- **Guard, privacy:** with a buyer of made-up values, after the answer (accepted, and refused) no table of the store has any of them. Nothing printed or logged on the way has them either, also when the send fails.
- Changed: `order_detail_test`, `order_history_repository_test`, `move_merge_screen_test` (the refused merge), `outbox_store_test` (the new query).
- The form, the sheet and the order detail's footer in English, Malay and Chinese, with a 300-letter name.

**New goldens** (`t17_golden_test.dart`): `e14_tax_invoice`, `t17_form_errors`, `t17_paid_requested`, `t17_status_waiting`, `t17_status_issued`, `t17_status_valid`, `t17_status_not_issued`, `t17_order_detail`.

**Existing golden out of date** (not regenerated; for the pass after T17): `f13_order_detail`, whose footer gains the button. Any other that fails is a fault.

**Checks:** as [slice-T10.md](./slice-T10.md), tests with `--exclude-tags golden`.

**On an emulator**, with the POS on :8004 and its queue worker:
- The dev seeders make no supplier, and an outlet without one offers no invoices. Make one (values: `supplier()` in `apps/pos/tests/Pest.php`) and set the outlet's `supplier_id`. That writes to the shared `genie_pos`, so the coordinator asks the user first.
- `MYINVOIS_FAKE=true` never calls LHDN. No scheduler runs in dev, so `php artisan pos:einvoice-outbox` moves an invoice on from issued to valid.
- Try: the whole form with the touch keyboard up; a request before and after payment; one offline, with a force-stop before going back online; scanning both QRs; a refund after it; the store file searched for the buyer's name after the answer.

## 7. Questions for the user

**1. A manager's PIN for every tax invoice?** The prototype asks each time, without saying why. No money moves.
(a) every time; (b) not for a paid order. (b) needs a small backend change, or each one is flagged in the Back Office. Recommended: (a), until an outlet finds it slow. **Default: (a).**

**2. A person with a MyKad but no TIN.** The backend requires a TIN. LHDN may accept a general TIN with a MyKad number; this isn't checked.
(a) no TIN, no tax invoice; (b) allow it once LHDN's rule is confirmed (B14b). Recommended: (b), later. **Default: (a).**

**3. A company that comes every week** gives all its details each time: nothing keeps them, on purpose.
(a) stay so; (b) the server remembers companies, not persons, and finds them by TIN: its own slice. Recommended: (b), once outlets ask. **Default: (a).**

Still open from B14c, built here with their defaults: decisions 1 (call 5) and 2 (call 17).
