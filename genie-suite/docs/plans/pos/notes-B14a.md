# Notes: slice B14a (the full tax invoice against a fake LHDN)

*The worker's notes. Map: [slice-B14.md](./slice-B14.md), the B14a part. After a compaction, read these and the map
before any code.*

## State

- Baseline before B14a: `composer test` 1600 tests (1599 passed, 1 skipped), 95870 assertions.
- Order of work: domain (command, reducer, document) → contracts and cases → e-invoice domain (numbers, UBL) →
  storage → outbox move → sync path → MyInvois client and outbox → buyer's page and mail → admin → tests → exports.
- Done: domain (command, reducer, document, context), contracts and cases (Unit suite green, 1054); e-invoice domain
  (InvoiceNumber, Series, Supplier, Decimal, EinvoiceDocument + 10 golden cases, unit tests); migration 000016; models;
  outbox move; MyInvois layer (config, interface, client, token, errors, DTOs, LocalMyInvois); TaxInvoices service;
  CommandProcessor/ChangeFeed/DeviceIdentity/OrderHistory wiring; DeliverEinvoices; Sweep/Retry commands; buyer's page
  and mail; admin (suppliers, outlets supplier_id, tax-invoices); FakeMyInvois + Pest helpers; TaxInvoiceTest (14 green).
- **Handoff (done).** `composer test` (parallel): 1718 tests, 1717 passed, 1 skipped (the pre-existing skip), 96750
  assertions (+118 tests over the baseline). One run of four lost worker 3's tables mid-run (`relation "outlets" does
  not exist` in 45 tests of SyncTest, TaxInvoiceTest, TaxInvoicePageTest); the two runs after were clean: not traced,
  likely another process on this worktree's test databases. `vendor/bin/pint --test` passes. Scramble exports run:
  terminal and admin updated, pipeline unchanged; ContractTest green (admin path list widened). Nothing staged.
- New tests: TaxInvoiceTest 15, TaxInvoicePageTest 4, DeliverEinvoicesTest 20, SuppliersTest 10, Admin TaxInvoicesTest 6,
  SchemaTest +1 (000016), Unit Einvoice (EinvoiceDocumentTest, InvoiceNumberTest), sync cases +24 (tax-invoices 22,
  merge 2). DeviceSignInTest's exact JSON gained `tax_invoices: false`.
- Scratch generator for the golden e-invoice cases: /private/tmp/claude-502/s/120749934390/scratchpad/gen_einvoice_cases.php.
- Pest output parser: /private/tmp/claude-502/s/120749934390/scratchpad/pest.py (`php artisan test X 2>&1 | python3 it`).
- Scratch generator for the cases: /private/tmp/claude-502/s/120749934390/scratchpad/gen_tax_cases.php (states from
  complete/refunds/status/merge/training-orders, expected from the PHP reducer, then json.dumps indent=4).

## Decisions

- Command payload: every buyer key required; `sst_no`, `email`, `address.line2`, `address.line3` required-but-nullable
  (B11's convention); `country_code` required non-null (the map said "defaults to MYS": a default would make the two
  reducers disagree over a missing key; T17 sends "MYS").
- Buyer limits: name 1–300, tin 9–14 + `^[A-Z]{1,2}[0-9]{8,12}$`, id_value 1–30, sst_no 1–35, email 3–254 + the
  receipt's email rule, phone E.164 `^\+[1-9][0-9]{7,14}$`, address line 1–150, postcode 1–10, city 1–50, state
  `^[0-9]{2}$`, country `^[A-Z]{3}$`. Classes `App\Domain\Einvoice\{Buyer, Address, IdType}`.
- `approved_by` only for an `issue_tax_invoice` approval (as B15's); another permission's approval → flagged, no approver.
- Not refused after day close, and no `after_day_close` flag (an invoice is not a sale). Case added.
- `tax_invoices_not_offered` checked before `order_not_found` (like `members_not_offered`): a case for each.
- Merge: source with a request → `tax_invoice_exists` (map's call); target's request kept. Cases in merge.json
  (record kind `order_merge`), not tax-invoices.json.
- Training refusal: the reducer's existing training-order guard now includes `TaxInvoiceRequested`; the case is in
  tax-invoices.json (context `terminal` from training-orders.json).
- An invoice ID another invoice has (any order, any Tenant) → `tax_invoice_exists`, the server's check before the reducer
  (not in the cases: the device cannot know). Feature test.

- EinvoiceDocument takes the outlet's `Charges` too (the map's signatures lacked it): `invoice(Order, Charges, Supplier,
  Buyer, number, issuedAt)`, `refundNote(Order, Refund, Charges, Supplier, Buyer, number, issuedAt, invoiceNumber,
  invoiceUuid)`.
- **PaymentRefunded raises no refund note** (differs from the map's call 9): it pays back money beyond the sale (excess
  or checkout refund), so a note would understate the supply. The payment refund-note golden case was dropped.
- PaymentMeans codes 01 cash, 03 DuitNow (bank transfer), 04 card, 06 e-wallet (the map had 01/03/05) [LHDN: check].
- A refund note's document is built when it is submitted (it needs its invoice's LHDN UUID): IssueDate = build time,
  number and `issued_at` kept from issue. A buyer correction likewise rebuilds with IssueDate = now. Charges are read from
  the outlet's settings at build time.
- At issue on a partly refunded order, a note is raised for each earlier sale refund too.
- The lost-answer lookup uses `GET /api/v1.0/documents/search?searchQuery={number}&issueDateFrom/To&invoiceDirection=Sent`
  matched on `internalId` (map said `/documents/recent`) [LHDN: check]. A duplicate answer (code `DuplicateSubmission`
  / `DS302` [LHDN: check]) is handled the same way: the row is marked `unanswered` and looks itself up next.
- `validation_url` is a column (map: derived). Feed records changed by the outbox carry `command_id` null.
- Self-FK `tax_invoices.references_id` is added after the table (Postgres needs the PK first), nullOnDelete.
- OutboxStatus moved to `App\Outbox\OutboxStatus` (plain move); `App\Outbox\Backoff::seconds(attempts, ?retryAfter)`.
  Touched files not of B14a: `tests/Feature/Terminal/CdpOutboxTest.php` (`use` line), migration 000012's comment.
- MyInvois bound in AppServiceProvider: `LocalMyInvois` when `myinvois.fake` and not production, else `MyInvoisClient`.
- DeliverEinvoices: a note waits (5 min while its invoice is issued/submitted, hourly otherwise), its give-up time pushed
  on; a refused submission (other than 401/403/duplicate) fails the batch's rows with the problem; a document refused
  inside a 202 is `invalid`. Polls: Valid → valid + email; Invalid → errors from details; Cancelled → cancelled; else
  `poll_after` [5,15,60,300] then hourly until the 24 h give-up.
- Retry (console and admin) puts back `failed` **and `parked`** rows (map: failed), clearing the POS's own problem.
- Buyer correction of an invoice also updates its notes still `issued` (not yet sent): buyer copied, document cleared.
- Order history (terminal and admin, one `OrderHistory::detail`) gains `tax_invoices` (the feed records).
- `GET /device` gains `tax_invoices` (bool, `Outlet::offersTaxInvoices()`).
- Admin supplier DELETE answers 204 (the admin API otherwise deactivates); refused 409 `supplier_in_use`.
- Buyer's page `/i/{token}` reads the stored UBL document (amounts × 100 → sen); 404 for requested/withdrawn.
- A delivery run submits, polls, and submits again when the poll validated an invoice (so its waiting refund notes go
  in the same run).
- Admin list's `from`/`to` filter `created_at` by Malaysian dates.
- The sweep and retry command tests live in `tests/Feature/Einvoice/DeliverEinvoicesTest.php` (they share its helpers);
  the outlet `supplier_id` test in SuppliersTest.
- The page has its own schema (`receipts/tax-invoice-page.schema.json`), checked in TaxInvoicePageTest.

## Signatures and places

- `App\Domain\Order\Commands\TaxInvoiceRequested` (orderId, taxInvoiceId, Buyer buyer); `::withoutBuyer(array $command): array`
  sets `payload.buyer = null`.
- `App\Domain\Order\OrderTaxInvoice` (id, requestedAt, requestedBy, ?approvedBy); `Order::$taxInvoice` after `member`.
- `OrderContext::taxInvoicesOffered(): bool` — `DatabaseContext` (the device's outlet's supplier has `einvoicing`),
  `CaseContext` (`tax_invoices`, false when absent).
- `RejectionCode::TaxInvoicesNotOffered`, `::TaxInvoiceExists`.
- `App\Domain\Einvoice\`: `Series` (INV/RN/CN), `InvoiceNumber::format(Series, year, count)` / `::parse`, `Supplier`
  (readonly doc), `Decimal` (marker for exact amounts), `EinvoiceDocument::invoice/refundNote/encode/hash`.
- `App\Einvoice\`: `InvoiceStatus`, `InvoiceKind` (`series()`, `typeCode()`), `OutboxAction` (submit 72 h, poll 24 h),
  `MyInvois` (interface: `submit(Supplier, list{number,document,hash}): SubmissionAnswer`, `submission(Supplier, uid):
  SubmissionState`, `errors(Supplier, uuid): list{code,target}`, `find(Supplier, number, issuedAt): ?FoundDocument`,
  `validationUrl(uuid, longId)`), `MyInvoisClient`, `MyInvoisToken::for(Supplier)/forget`, `LocalMyInvois`,
  `MyInvoisUnavailable(message, ?status, ?retryAfter, unanswered)`, `MyInvoisRefused(status, errorCode, message, errors)`
  (`isAuthorisation()`, `isDuplicate()`), `TaxInvoices` (`follow(tenantId, ?before, after, command, envelope)`,
  `taken(id)`, `compose(invoice, ?order)`, `correctBuyer(invoice, buyer)`, `retry(?invoiceId): int`, `publish`, `queue`,
  `::record(invoice)`), `DeliverEinvoices(supplierId)`, `SendTaxInvoiceEmail(tenantId, invoiceId)`, `TaxInvoiceMail`,
  `TaxInvoicePage::document(invoice)`.
- Models `Supplier` (`toDocument()`), `TaxInvoice` (`buyer(): ?Buyer`, `viewUrl()`, `invoice()`, prunable),
  `EinvoiceOutboxRow`; `Outlet::supplier()`, `Outlet::offersTaxInvoices()`.
- `config/myinvois.php` (api_url, identity_url, portal_url, timeout, submit_batch 100, submit_bytes 5 MB,
  batches_per_run 10, poll_after [5,15,60,300], client_id/secret, fake). phpunit.xml MYINVOIS_* empty; .env.example
  `MYINVOIS_FAKE=true`.
- Console `pos:einvoice-outbox` (every minute, withoutOverlapping), `pos:einvoice-outbox-retry {--invoice=}`; prune list
  gains TaxInvoice, EinvoiceOutboxRow.
- Routes: `GET /i/{token}` (throttle:receipts); admin `suppliers` (index/store/show/update/destroy), `tax-invoices`
  (index, show, `POST {id}/retry`, `PATCH {id}/buyer`); `PATCH outlets/{outlet}` takes `supplier_id`.
- Tests: `tests/Support/FakeMyInvois.php`; Pest `supplier()`, `buyer()`, `taxInvoiceRequested()`, `fakeMyInvois()`;
  `tests/Feature/Terminal/TaxInvoiceTest.php`, `TaxInvoicePageTest.php`, `tests/Feature/Einvoice/DeliverEinvoicesTest.php`
  (with the sweep and retry tests: they share its sale helper; map named separate Console files),
  `tests/Feature/Admin/SuppliersTest.php` (outlet `supplier_id` there too, not OutletsTest), `TaxInvoicesTest.php`,
  SchemaTest (000016), ContractTest (admin paths), `tests/Unit/Domain/Einvoice/*`.

## Contract changes (cases, schemas)

- `sync/commands/TaxInvoiceRequested.schema.json` (new).
- `sync/definitions.schema.json`: `$defs.tax_invoice` (id, requested_at, requested_by, approved_by), after `member`.
- `sync/order.schema.json`: `tax_invoice` required, null or `$defs.tax_invoice`, after `member`.
- `sync/tax-invoice.schema.json` (new): the feed record; `SyncCases::SCHEMAS` gains `tax_invoice`.
- Every order document widened with `"tax_invoice": null` after `"member"`: sync/cases complete 30, discounts 38,
  envelope 1, flags 21, kitchen 26, lines 31, members 27, merge 51, open 8, payments 39, refunds 54, rounds 40, split 93,
  status 31, tables 33, training-orders 46; receipts/cases/receipts.json 12; tests/Unit/Domain/Cdp/cases.json 13;
  tests/Unit/Domain/Pipeline/cases.json 1. Context `orders[]` entries untouched. Layout json.dumps(indent=4,
  ensure_ascii=False) + "\n", as before.
- New `sync/cases/tax-invoices.json` (22 cases; context = complete.json's + `tax_invoices: true`), in `SyncCases::FILES`
  and the README list.
- merge.json: two cases at the end, "one tax invoice per order: the target's request stays with it (B14a)" and "a source
  with a tax invoice requested is not merged: the request has nowhere to go (B14a)" (`tax_invoice_exists`).
- sync README: intro (record type, IDs), schemas table, command row, two codes, `training_mode` row, Training bullet,
  context key `tax_invoices`, a "Tax invoices" section, case file rows (tax-invoices, merge).
- New `einvoice/` (server only): `README.md` (format, mapping, 12 [LHDN: check] items) and `cases/*.json`, 10 golden
  pairs: takeaway, dine-in, mixed, discounts, cash-rounding, split-by-item, no-sst, refund-note-partial,
  refund-note-whole, refund-note-discounted (no payment refund note: see Decisions).
- New `receipts/tax-invoice-page.schema.json` and a README section (server only, not read by Dart).
- OpenAPI: terminal (`GET /device` `tax_invoices`; feed `type` gains `tax_invoice`; order detail `tax_invoices`), admin
  (suppliers, tax-invoices, outlet `supplier_id`, order detail `tax_invoices`); pipeline unchanged. One Scramble warning
  left on purpose: `SupplierResource.outlet_ids`'s `@var list<string>` is called redundant but is what gives `items:
  string`.

## [LHDN: check] assumptions encoded

- TIN format `^[A-Z]{1,2}[0-9]{8,12}$`; state codes two digits (01–16, 17 not applicable); country ISO alpha-3.
- The buyer's mandatory fields: name, TIN, registration (BRN/NRIC/PASSPORT/ARMY), SST (NA when none), email optional,
  phone, address.

- Every item of `resources/contracts/einvoice/README.md` "[LHDN: check] before B14b" (12: JSON form and order, type
  codes, UTC issue time and the 72 h window, unit C62 and classification 022, tax type 02/06 and scheme, line tax
  subtotals carrying the service charge, document allowances/charges and PayableRoundingAmount, payment codes
  01/03/04/06, party schemes and NA, state and country codes, BillingReference, documentHash).
- MyInvois API shapes in `MyInvoisClient` and `FakeMyInvois`: identity `POST {identity}/connect/token` (client
  credentials, `scope=InvoicingAPI`, `onbehalfof` header with the supplier's TIN for an intermediary); submit
  `POST /api/v1.0/documentsubmissions` `{documents: [{format: JSON, document: base64, documentHash, codeNumber}]}` →
  `{submissionUid, acceptedDocuments[{uuid, invoiceCodeNumber}], rejectedDocuments[{invoiceCodeNumber, error}]}`;
  `GET /api/v1.0/documentsubmissions/{uid}?pageNo&pageSize` → `{overallStatus, documentSummary[{uuid, internalId,
  status, longId}]}`; `GET /api/v1.0/documents/{uuid}/details` → `validationResults.validationSteps[].error{errorCode,
  propertyPath, innerError[]}`; `GET /api/v1.0/documents/search?searchQuery&issueDateFrom&issueDateTo&invoiceDirection`
  → `result[{uuid, submissionUid, internalId, status, longId}]`; the validation link `{portal}/{uuid}/share/{longId}`;
  the duplicate code `DuplicateSubmission` / `DS302`; limits 100 documents and 5 MB a submission.
- Retention 7 years after the end of the year of issue.
- The consolidation-free rule that a full invoice may be issued for any sold order of an e-invoicing outlet (B14c's
  "already consolidated" check is not built).

## For later slices

**The coordinator (ADR-050, not written by me):**
- Numbers: "the tax invoice number is the one number the server makes, at issue (`INV-YYYY-nnnnn` per supplier, series
  and Malaysian calendar year, from a counter locked in the order's transaction: no gaps); the device makes the
  invoice's ID".
- Security: "a tax invoice's buyer (name, TIN, registration, SST number, email, phone, address) is kept encrypted in
  `tax_invoices` only, 7 years after the end of the year of issue (a withdrawn request 30 days); never in the order
  document, the feed, the stored command, CDP events, the pipeline or logs".
- Conflicts: "a merge whose source holds a tax invoice request is refused `tax_invoice_exists`; the target's request
  stays".
- Record types: `tax_invoice` is the server's record (no reducer): `{id, order_id, kind, refund_id, number, status,
  total, issued_at, validated_at, validation_url, view_url, problem}`.
- plan.md (coordinator): the deviation of call 4 (buyer fields per LHDN), the B14 row split, "Waits on the user".

**T17 (Dart, `apps/pos-terminal`), everything the app must change:**
- `pos_rules`: command `TaxInvoiceRequested` `{order_id, tax_invoice_id (UUIDv7), buyer {name, tin, id_type
  (BRN|NRIC|PASSPORT|ARMY), id_value, sst_no|null, email|null, phone (E.164), address {line1, line2|null, line3|null,
  postcode, city, state_code (2 digits), country_code (alpha-3, send "MYS")}}}`, every key present; limits as in
  Decisions; problems' paths `payload.buyer.<field>` / `payload.buyer.address.<field>`.
- `pos_rules` reducer arm as PHP's (`OrderReducer`, "Tax invoices (B14a)" paragraph): allowed on open, held,
  completed, partially_refunded; refused `order_closed` (cancelled, voided, merged, refunded), `tax_invoice_exists`
  (order already has one), `tax_invoices_not_offered` (context false; checked before `order_not_found`),
  `training_mode` (a training order); `approval_missing` flag without `issue_tax_invoice` (manager alone, or approval);
  `approved_by` only from an `issue_tax_invoice` approval; no `after_day_close` flag; no revision effect beyond the
  order's usual.
- `OrderTaxInvoice` `{id, requested_at, requested_by, approved_by}` on the order document as `tax_invoice` (after
  `member`), null otherwise; the document never holds the buyer.
- Merge: a source with `tax_invoice` → refused `tax_invoice_exists`; the target's kept.
- Context: `taxInvoicesOffered` (case context key `tax_invoices`, false when absent) from `GET /device`'s
  `tax_invoices`.
- Codes: `tax_invoices_not_offered`, `tax_invoice_exists` (and `training_mode` now covers it).
- New case file `sync/cases/tax-invoices.json` (22) and the two merge.json cases; every expected order document now has
  `"tax_invoice": null` (all case files listed above): the Dart case runner reads them in place.
- New record type `tax_invoice` on the feed and in the snapshot (schema `sync/tax-invoice.schema.json`): store it
  locally per order; show status (Issued, Validating = submitted, Valid, Invalid → ask a manager to fix it in the
  Back Office), the number toast when it arrives, "requested" offline; `view_url` for an optional QR.
- Order history detail (`GET /orders/{order}`) gains `tax_invoices` (the same records).
- The outbox redacts the buyer once the command is answered (as `MemberCaptured`); the buyer is never kept in the
  local database past the send.
- UI per the map's T17 line (the `taxinv` dialog, approval "Approve tax invoice", fields of call 4).

**B14c needs:** `TaxInvoices` numbering (`issue` is private: add a public issue for a server-made invoice, e.g.
`issueConsolidated`), `InvoiceKind::CreditNote`/`Series::CreditNote` exist; `MyInvois` gains `cancel(Supplier, uuid,
reason)` and `OutboxAction::Cancel`; `EinvoiceDocument` needs a consolidated builder (classification 004, buyer
EI00000000010) and a credit note (type 02, `InvoiceKind::typeCode()` has it); `consolidated_orders` and a `declined`
status (InvoiceStatus lacks it; the feed schema's `status` enum must widen); the migration number after 000016 (and
B4b's, if it took 000017). The feed record's `kind` already allows `credit_note`.

**B14b needs:** confirm every [LHDN: check] above against the sandbox and fix `MyInvoisClient` and `FakeMyInvois`
together; signing (document version 1.1, `UBLExtensions`/`Signature`) in `EinvoiceDocument` (`VERSION` const) or a
`DocumentSigner`; `validateTin` on `MyInvois`; supplier certificate columns; the `sandbox` Pest group.

## Left open

- A `refund_beyond_excess` case: a PaymentRefunded that pays back more than the overpayment (part of the sale) raises
  no note today. Rare (the reducer allows it only up to what was paid); needs LHDN's view.
- Charges (service charge and tax rates) are read from the outlet's settings when a document is built, not from the
  time of sale: a rate change between sale and a late build (a refund note held for days) would misstate them. The order
  document has the bill amounts, not the rates; BillCalculator needs `Charges`.
- `poll_after` and batch limits await LHDN's published rate limits (B14b).
- An outlet's `supplier_id` change reaches devices only at their next `GET /device` (no feed or catalogue signal).
- The buyer's email goes once LHDN validates; a buyer correction after that sends nothing new (only invalid or
  requested invoices may be corrected, so it cannot happen today).
- `DeliverEinvoices` reads the 500 oldest due rows per action per pass; very large backlogs drain over several runs.

