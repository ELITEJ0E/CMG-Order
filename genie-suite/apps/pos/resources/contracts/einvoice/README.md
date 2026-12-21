# POS e-invoices: LHDN's UBL documents and their golden cases

A full tax invoice and a refund note as the POS submits them to LHDN's MyInvois (B14a), and a general-public invoice, a
consolidated invoice, a consolidated refund note and a credit note (B14c):
`App\Domain\Einvoice\EinvoiceDocument::invoice()`, `::refundNote()`, `::creditNote()`, `::consolidated()` and
`::consolidatedRefundNote()`, pure functions of the order document
(`../sync/order.schema.json`), the outlet's charges, the supplier, the buyer and the number. UBL 2.1 in LHDN's JSON
form, document version 1.0 (unsigned; B14b signs 1.1). Server-only: a device never builds one, so the Android app's
`pos_rules` does not read these files.

Each file in `cases/` is `{ "description", "charges", "supplier", "buyer", "number", "issued_at", "order", "expected" }`;
a refund note's adds `"invoice"` (`number`, `uuid`: the invoice it is against) and `"refund_id"`. A B14c case names
its `"kind"` (`general_public_invoice`, `credit_note`, `consolidated_invoice`, `consolidated_refund_note`; absent is
B14a's invoice or refund note): a general-public invoice has no `"buyer"`; a credit note adds `"invoice"` and
`"noted"` (the refund IDs of the refund notes standing against the invoice); a consolidated one has `"entries"` (each
`{ "order", "refund_id" }`, a sale or a sale refund as `App\Domain\Einvoice\ConsolidatedEntry` reads it) and
`"period"` (`start`, `end`) instead of an order, and its refund note `"invoice"`. `expected` is the document. `tests/Unit/Domain/Einvoice/EinvoiceDocumentTest.php` runs every case and holds the sums to the bill.

| File | Covers |
|---|---|
| `cases/takeaway.json` | A takeaway paid in cash: one line, SST, no service charge. |
| `cases/dine-in.json` | The prototype's T3: the service charge, SST on the lines and the service charge, cash rounding. |
| `cases/mixed.json` | Dine-in with a line set to takeaway: the service charge on the dine-in lines only. |
| `cases/discounts.json` | An item discount (the line's allowance) and a bill discount (the document's). |
| `cases/cash-rounding.json` | Card then cash: the cash rounding as the payable rounding, two payment means. |
| `cases/split-by-item.json` | A bill split by item: the invoice is the whole order. |
| `cases/no-sst.json` | An outlet charging no SST: tax not applicable. |
| `cases/refund-note-partial.json` | A line refund: its share of the service charge and SST, its rounding. |
| `cases/refund-note-whole.json` | A whole refund: every line, the bill as sold. |
| `cases/refund-note-discounted.json` | A refund of a discounted sale: the discount's share in the line's allowance. |
| `cases/general-public.json` | A sale above RM 10,000 nobody asked an invoice for: the General Public buyer. |
| `cases/credit-note-whole.json` | A credit note for a whole invoice: no payment means, the sale's rounding. |
| `cases/credit-note-after-refund.json` | A credit note after a refund note: what the invoice still stands for. |
| `cases/consolidated-day.json` | An outlet's sales of a day on two counters: a line per counter, runs with a gap. |
| `cases/consolidated-month.json` | A month: a line per day and counter, a long day split at 300 characters, tenders, rounding. |
| `cases/consolidated-no-sst.json` | A consolidated invoice of an outlet charging no SST: tax not applicable. |
| `cases/consolidated-refund-note.json` | Refunds of consolidated sales: one note against their consolidated invoice. |

## The mapping

**Amounts** are written from sen as two-decimal JSON numbers (`151.58`, `10.00`), never through a float
(`EinvoiceDocument::encode()`, the exact bytes hashed and submitted). Every element is a list of objects whose `_` is
its value, with LHDN's `_D`, `_A`, `_B` namespaces.

**An invoice** (type `01`) is the order as sold: the device's `bill` stands (ADR-050), never `server_bill`.

- One `InvoiceLine` per charged line (voided lines are off the bill): quantity (unit `C62`), unit price (the item and
  its options as sold), `ItemPriceExtension` the gross, its item discounts as the line's `AllowanceCharge`, and
  `LineExtensionAmount` the gross less them. The description is the item and its options, as the receipt has them.
  Classification `022` (others).
- The bill discount is the document's `AllowanceCharge` (false): what the lines' extensions come to beyond the bill's
  net. The service charge is a document `AllowanceCharge` (true). A bill whose lines come to less than its net (the
  device worked it otherwise: flagged `bill_differs`) has the difference as a charge, so the totals are the bill's.
- The tax is the bill's to the sen: service tax (`02`) at the outlet's rate, one `TaxSubtotal` on the taxed lines' net
  plus the service charge; lines the tax does not apply to are a second subtotal, not applicable (`06`). An outlet
  charging no SST has one subtotal, `06`. Each taxed line's tax and taxable amount are its share by largest remainder,
  weighted by its net on the server's working of the bill.
- `LegalMonetaryTotal`: the lines' extensions, the tax-exclusive amount (net plus service charge), the tax-inclusive
  amount (the bill's total), the allowance and charge totals, the cash rounding of the sale's payments
  (`PayableRoundingAmount`) and what was payable (total plus rounding).
- `PaymentMeans`: one per tender paid with, in order: cash `01`, DuitNow `03` (bank transfer), card `04`, e-wallet `06`.
- `IssueDate` and `IssueTime` are the issue's in UTC; the number's year is the issue's in Malaysia.

**A refund note** (type `04`) is one sale refund of an invoiced order (B8), its `BillingReference` the invoice's number
and LHDN UUID. Its lines are the refunded units; their extensions are the refund's net shared by their gross (the
discounts' share folded into each line's allowance); its service charge, tax and total are the refund's `bill`, its
rounding the refund's cash rounding, its payment means the tenders paid back by. A payment paid back on its own (an
overpayment, a checkout refund) refunds nothing the invoice sold and raises no note.

**The parties.** The supplier: `IndustryClassificationCode` (MSIC, with the business activity), `PartyIdentification`
TIN, the registration number under its kind (`BRN`, `NRIC`, `PASSPORT`, `ARMY`), `SST` and `TTX` (`NA` when none),
`PostalAddress` (lines, postcode, city, state code, country ISO 3166-1 alpha-3), `RegistrationName`, phone and email.
The buyer likewise, without MSIC or tourism tax; an email not given is `NA`.

## Consolidated and general-public e-invoices (B14c)

A sale nobody asked a full invoice for is the supplier's to report all the same: in the outlet's **consolidated
invoice** for the month, or, above RM 10,000 (`myinvois.consolidation_limit`, strictly above), in a
**general-public invoice** of its own. `App\Einvoice\Consolidations` builds both, per supplier under its lock, through
the hourly `pos:einvoice-consolidate` (`ConsolidateSupplier`):

- **General public, every hour.** A sold order above the limit, its business day closed or its sale 24 hours old, with
  no invoice standing and none cancelled or credited within `reissue_grace_hours`: built from the order like a full
  invoice, the General Public party as buyer. Its refunds raise refund notes as a full invoice's.
- **The month, from the 1st to the 7th (Malaysia).** Per outlet, once no business day of the month is open there (from
  the 5th regardless, with a warning): every sold order whose closed business day is in or before the month and on or
  after the supplier's `einvoicing_from`, not above the limit, not covered, with no invoice standing and none cancelled
  or credited within the grace. One line per counter per day per run of receipt numbers (`Consolidation`), split at
  300 characters; split by day into several documents past `consolidated_max_bytes`. A later run finds late sales
  and builds a supplementary document for the month; from the 8th they wait for the next month's. A critical log on
  the 7th at 20:20 for any of last month's not valid.
- **Refunds of consolidated sales.** In the same run, one consolidated refund note per consolidated invoice the
  refunds are against.
- **Covered.** `consolidated_orders` and `consolidated_refunds` hold what each document covers; cancelling the invoice
  releases its rows (`released_at`) to the next build. A till's request for a covered sale is declined.

## Corrections (B14c)

- **Cancel, within 72 hours of validation.** A valid invoice of any kind, with no note against it standing: a
  `cancel` step to LHDN (`PUT documents/state/{uuid}/state`); `cancelled` when LHDN takes it, else still valid with
  `problem` `cancel_refused`. A full or general-public invoice's sale goes back to the month unless re-issued within the
  grace; a consolidated invoice's sales go to the next build.
- **Credit note, after.** A valid full or general-public invoice: a credit note (`CN`, type 02) for what it still stands
  for, the order less the refunds its refund notes cover, no payment means. No partial credit note.
- **Re-issue.** Once an order's invoice is cancelled or credited and none stands: a new full invoice from the Back
  Office, with a refund note for each refund. Never a first invoice: that comes from the till.
- **The buyer's rejection.** A valid full invoice is read back at 24, 48 and 71 hours (`watch`): a rejection request is
  shown (`rejection_requested_at`), a cancellation in LHDN's portal makes it `cancelled`.

## [LHDN: check] before B14b

Each is an assumption from LHDN's published SDK as we read it, to confirm against the sandbox:

1. The JSON form (`_D`/`_A`/`_B`, every value a list of `{"_": ...}`) and the element order.
2. Type codes `01` invoice, `02` credit note, `04` refund note; `listVersionID` `1.0` unsigned.
3. `IssueDate` / `IssueTime` in UTC, `HH:MM:SSZ`; the submission within 72 hours of the issue time.
4. Unit code `C62`; classification `022` for food and drink sold; the description up to 300 characters.
5. Tax type `02` (service tax) for F&B, `06` not applicable; the tax scheme `OTH` / `UN/ECE 5153` / agency `6`.
6. A line's tax subtotal carrying its share of the service charge in its taxable amount (LHDN may check line sums).
7. The bill discount and service charge as document-level `AllowanceCharge`, with `AllowanceTotalAmount` and
   `ChargeTotalAmount`; `PayableRoundingAmount` for cash rounding, negative when rounded down.
8. Payment mode codes `01` cash, `03` bank transfer, `04` credit card, `06` e-wallet (a card tender does not say credit
   or debit).
9. Party identification schemes `TIN`, `BRN`, `NRIC`, `PASSPORT`, `ARMY`, `SST`, `TTX`; `NA` for a missing SST, tourism
   tax number or buyer email.
10. State codes two digits (`01`–`16`, `17` not applicable); country `MYS` with `listID` `ISO3166-1`, `listAgencyID` `6`.
11. A refund note's `BillingReference` / `InvoiceDocumentReference` with the invoice's number (`ID`) and LHDN UUID.
12. `documentHash` the SHA-256 in hex of the exact bytes submitted, base64 of the same bytes as `document`.
13. Consolidation is allowed for a restaurant's B2C sales where the buyer asks for no e-invoice, per calendar month,
    submitted within 7 days after the month's end.
14. The general-public buyer: name "General Public", TIN `EI00000000010`, registration "NA" under `BRN`, SST "NA",
    address "NA" (state `17`, country `MYS`), contact and email "NA".
15. Classification `004` on every line of a consolidated invoice and its refund note; a description up to 300
    characters holding receipt ranges.
16. A consolidated document per branch (outlet), and several for one month (a size split, a supplementary document for
    late sales); a line per run of receipt numbers per counter per day as one of LHDN's accepted forms.
17. A consolidated line as quantity 1 `C62`, its discounts as the line's allowance, its tax and taxable amount the sums.
18. `InvoicePeriod` (`StartDate`, `EndDate`, `Description` "Monthly") on a consolidated document; whether a billing
    frequency field is also required.
19. From 1 January 2026, a single sale above RM 10,000 (tax included, strictly above) may not be consolidated and needs
    its own e-invoice, to General Public when the buyer asks for none; issued once the business day closes (or 24
    hours after the sale) is timely.
20. A sale of an earlier month carried into a later month's consolidated invoice (late sync, or its own invoice
    cancelled or credited after the window), its line dated with its own day.
21. LHDN's limit of 300 KB a document (the split at 250 KB leaves room for B14b's signature).
22. A consolidated refund note (type 04) referencing one consolidated invoice, for refunds of consolidated sales, within
    the same 7 days; refunds of a later month against an earlier month's invoice.
23. Cancellation by the supplier within 72 hours of validation, a reason required:
    `PUT /api/v1.0/documents/state/{uuid}/state` `{status: "cancelled", reason}`; the codes `OperationPeriodOver`,
    `IncorrectState`, `ActiveReferencingDocuments`.
24. A document referenced by an active note cannot be cancelled until the note is.
25. After 72 hours, a credit note (type 02) for what the invoice still stands for, then a new invoice under a new number
    for the same sale; a general-public invoice may be replaced by a full one this way.
26. A credit note with no `PaymentMeans` and the remaining cash rounding as its `PayableRoundingAmount`.
27. The buyer's rejection request within 72 hours, read from `GET /api/v1.0/documents/{uuid}/details`
    (`rejectRequestDateTime`, `cancelDateTime`, `status` `Cancelled` after a cancellation in the portal).
28. Whether a full e-invoice may be issued for a sale after the month's consolidated invoice was submitted: the POS
    declines a till's late request (`already_consolidated`) until LHDN says it may.
