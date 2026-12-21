# Notes: slice B14c (the consolidated month and corrections)

*The worker's notes. Map: [slice-B14c.md](./slice-B14c.md). After a compaction, read these and the map before any code.*

## State

- **Done 2026-12-15, ready for the coordinator's commit** (`feat(pos): B14c, consolidated e-invoices and corrections`;
  item 0 apart as `fix(pos)`: `apps/pos/tests/TestCase.php`, `apps/pos/tests/Feature/SchemaTest.php`'s `beforeEach`).
  `composer test` 1790 passed, 1 skipped; `pint --test` clean; terminal export unchanged, admin export regenerated
  (4 new paths; `/outlets/{outlet}/orders/{order}`, `/suppliers*`, `/tax-invoices` changed), pipeline export unchanged;
  ContractTest green. The migration has not reached the dev database (coordinator, after telling the user).
- User decisions unanswered: building each default (1: a late till request after consolidation is declined; 2: a sale
  above RM 10,000 gets its General Public invoice once its business day closes or 24 hours after `closed_at`).
- Order of work: domain (entries, lines, document builders) → golden cases → migration 000019 + models + config →
  TaxInvoices / ConsolidatedEntries / Consolidations / ConsolidateSupplier / console → MyInvois cancel and state →
  DeliverEinvoices → admin → feed filter → contracts → tests → exports.

## State at handoff (stopped by the coordinator: the user is out of usage)

- **Built (domain only, uncommitted, nothing staged):**
  - `apps/pos/app/Domain/Einvoice/ConsolidatedEntry.php` (new): `::sale(Order)`, `::refund(Order, Refund)`.
  - `apps/pos/app/Domain/Einvoice/ConsolidatedLine.php` (new): adds `businessDate` (for the size split on day
    boundaries), `taxable` (net + service charge of receipts with tax) and `untaxed` (of receipts with none) to the
    map's fields.
  - `apps/pos/app/Domain/Einvoice/Consolidation.php` (new): `lines(entries, label)`, `MAX_DESCRIPTION` 300, labels
    `SALES` "Receipts" / `REFUNDS` "Refunds of receipts"; counters ordered by first display number.
  - `apps/pos/app/Domain/Einvoice/EinvoiceDocument.php` (changed): `?Buyer` on `invoice()` / `refundNote()` (null =
    General Public party, `GENERAL_PUBLIC_TIN`, `GENERAL_PUBLIC_NAME`); `CONSOLIDATED` '004', `MONTHLY`;
    `creditNote(order, noted, charges, supplier, ?buyer, number, issuedAt, invoiceNumber, invoiceUuid)`;
    `creditable(order, noted)` public (units, bill and rounding left: for the credit note's total and
    `nothing_to_credit`); `consolidated(...)`, `consolidatedRefundNote(...)`; `salePayments()` / `saleRounding()` now
    public static; `document()` takes per-line `tax`/`taxable`/`untaxed`/`classification` and an optional `period`
    (`InvoicePeriod` after `TaxCurrencyCode`).
- **Tests:** only `php artisan test tests/Unit/Domain/Einvoice` was run, after the `EinvoiceDocument` change: 34
  passed (B14a's ten golden cases unchanged). The whole suite has not been run.
- **Half-done:** the golden-case generator
  `docs/plans/pos/b14c-gen-cases.php` (run: `php <it> apps/pos`) is written but
  has **never been run**; no new case files exist yet. Once it runs: review the output, give
  `EinvoiceDocumentTest` the `kind` dispatch (no `kind` = B14a's way), and sum every line `TaxSubtotal` rather than
  the first.
- **Next, in the map's order:** README rows and items 13–27; migration `2026_12_10_000019_consolidate_einvoices.php`;
  models (`ConsolidatedOrder`, `ConsolidatedRefund`, `TaxInvoice::scopeLive`, pruning of declined rows), enums (`InvoiceKind`
  new kinds + `isNote()`, `InvoiceStatus::Declined`, `OutboxAction` Cancel/Watch), `config/myinvois.php`;
  `TaxInvoices` changes; `ConsolidatedEntries`, `Consolidations`, `ConsolidateSupplier`, `pos:einvoice-consolidate` +
  schedule; MyInvois cancel/state (client, local, fake); `DeliverEinvoices` cancel/watch passes; admin endpoints and
  suppliers `einvoicing_from`; feed/snapshot/OrderHistory filter; sync schema + README; tests and Pest helpers;
  Scramble exports.

## Resumed 2026-12-15 (second worker)

- **Item 0 (separate `fix(pos)` commit):** SchemaTest's migration tests sync through the terminal API, whose device
  sign-in checks the Tenant in genie-auth's `TenantDirectory` (`PosTenants::entitled`): SchemaTest had no
  `fakeBackOffice()`, so it reached live Keycloak (passed only while Keycloak ran). Fix: `tests/Feature/SchemaTest.php`
  `beforeEach(fn () => fakeBackOffice())`; `tests/TestCase.php` `setUp()` calls `Http::preventStrayRequests()` for every
  Laravel test, so no test can reach the network again.
- Golden cases generated (7 files, pretty-printed like B14a's; the generator now writes `JSON_PRETTY_PRINT` + newline)
  and reviewed: sums hold, 300-char split at 298, General Public party, 02/06 subtotals, credit note has no
  PaymentMeans. `EinvoiceDocumentTest`: `kind` dispatch (`einvoiceOf`, `einvoiceEntry`, `einvoiceBill`), every line
  subtotal summed; new `tests/Unit/Domain/Einvoice/ConsolidationTest.php`. Unit Einvoice: 56 pass.

- **Built 2026-12-15 (server side, uncommitted):** migration 000019; models `ConsolidatedOrder`, `ConsolidatedRefund`,
  `TaxInvoice` (`scopeLive`, `scopeOnFeed`, `notes()`, `consolidatedOrders()`, `consolidatedRefunds()`,
  `isCorrected()`, declined pruned); enums; `config/myinvois.php`; `TaxInvoices` (follow with lock + decline, refunds
  by `live()`, `lockSupplier`, `onFeed`, `requestCancel`, `cancelled`, `creditNote`, `reissue`, `issueGeneralPublic`,
  `consolidatedIn`, `issue` public, `compose` by kind, `queue(giveUpAt)`, `STANDING`); `ConsolidatedEntries`,
  `Consolidations`, `ConsolidateSupplier`, `pos:einvoice-consolidate` + schedule; `DocumentState`, MyInvois
  `cancel`/`state` (client, local, FakeMyInvois); DeliverEinvoices cancel + watch passes; admin cancel / credit-note /
  reissue / orders, `period` filter, resource fields, suppliers `einvoicing_from`, admin order detail `books`; feed
  snapshot + terminal history filtered `onFeed()`. SchemaTest 000016 runs 000019's down first.
- Then: sync schema + README, einvoice README (rows, two sections, items 13–28), Pest helpers, feature tests, exports,
  full run (see State).

## Decisions

- **Departure from the map's call 3 (accepted by the coordinator 2026-12-15):** the re-issue grace
  (`reissue_grace_hours`) applies to the month's build as well as to the general-public invoice: an order with an
  invoice cancelled or credited in the last 24 hours is not consolidated yet. Otherwise an invoice cancelled in the
  first week is consolidated within the hour and can't be re-issued.
- User decisions 1 and 2 unanswered: building the defaults (coordinator, 2026-12-15).
- A consolidated line splits its tax subtotal into 02 (receipts with tax) and 06 (receipts without), rather than one
  category per line.
- **Found: `orders.closed_at` (and every timestamp `OrderStore` writes from the domain: `opened_at`, `held_at`,
  `seated_at`, `bill_printed_at`, `changed_at`; likely `BusinessDayStore`, `DrawerStore` too) holds the device's wall
  time as if UTC**: the query builder formats a `DateTimeImmutable` with `Y-m-d H:i:s`, dropping its `+08:00`. Not
  fixed here (pre-existing, wide). The general-public 24-hour rule reads `(document->>'closed_at')::timestamptz`
  instead. For the coordinator: a fix slice (convert to UTC in the stores, a data migration shifting stored rows by
  each outlet's offset) and a check of every reader. (fixed in B16)
- Tests placed where the setup fits: the till's declined requests, the general-public refund note and the feed
  filter are in `tests/Feature/Einvoice/ConsolidationTest.php` (it has the two outlets and the run), not in
  `Terminal/TaxInvoiceTest.php`; the declined-prune test there too. `closeBusinessDay()` moved from BusinessDayTest to
  Pest.php with its own signature `(token, date, staffId, more, idempotencyKey)` rather than the map's.
- Pest helpers send from the device's `last_sequence + 1` (`nextSequence()`), not a `test()->sequence` counter, so
  `invoicedSale`, `refundWedge`, `saleOn` and inline commands mix freely.
- Admin tests that travel more than an hour queue Keycloak's discovery and keys again (`travelOn()` in
  `Admin/TaxInvoicesTest.php`): FakeKeycloak queues them once and the cache expires.
- Cancel: a refusal leaves the invoice valid with `problem` `cancel_refused` (errors carry LHDN's code); unreachable
  until the 72 hours end: `cancel_window_passed`. A watch row past its time fails with a warning only.
- A consolidated refund note is never split by size. `consolidated_refunds.released_at` is unused in B14c: an invoice
  with a note standing cannot be cancelled.
- The admin order detail (`OrderHistory::detail($order, books: true)`) lists every document of the order (the
  feed's filter off) and `consolidated_in`; the terminal's stays the feed's.

## Signatures and places

- `App\Einvoice\TaxInvoices` (apps/pos/app/Einvoice/TaxInvoices.php): `STANDING`; `follow()`; `lockSupplier(string)`;
  `static onFeed(TaxInvoice)`; `requestCancel(TaxInvoice, reason)`; `cancelled(TaxInvoice)`;
  `creditNote(TaxInvoice, reason): TaxInvoice`; `reissue(Order $row, Buyer): TaxInvoice`;
  `issueGeneralPublic(Order $row, supplierId): TaxInvoice`; `static consolidatedIn(orderId): ?TaxInvoice`;
  `issue(TaxInvoice, int $total, ?commandId, ?Order)`; `queue(..., delaySeconds, ?giveUpAt)`. Problems are ApiProblem 409.
- `App\Einvoice\Consolidations`: `generalPublic(Supplier)`, `month(Supplier, Outlet, 'Y-m', force)`,
  `refunds(Supplier, Outlet, 'Y-m')`, `ready(Outlet, month, now)`, `static period(month)`; private `sales()` holds the
  shared filters. `ConsolidateSupplier(supplierId, ?month, force)`; `pos:einvoice-consolidate {--supplier} {--month}
  {--force}`, scheduled hourly at :20 KL (routes/console.php).
- `App\Einvoice\ConsolidatedEntries::for(TaxInvoice)`; `DocumentState`; `MyInvois::cancel()` / `state()`.
- `DeliverEinvoices`: `cancel()` and `watch()` passes after submit and poll.
- `TaxInvoice` scopes `live()`, `onFeed()`; `isCorrected()`; relations `notes()`, `consolidatedOrders()`,
  `consolidatedRefunds()`. Models `ConsolidatedOrder`, `ConsolidatedRefund`.
- Admin: `TaxInvoiceController::cancel`, `creditNote`, `reissue`, `orders`; routes in `routes/admin.php`.
- Test helpers (tests/Pest.php): `invoicedSale`, `refundWedge`, `invoice`, `einvoiceRows`, `deliverEinvoices`,
  `saleOn(date, number, quantity, price, buyer, device, token, late)`, `nextSequence(?Device)`, `closeBusinessDay`,
  `consolidate(?supplierId, ?month, force)`; `supplier()` defaults `einvoicing_from` to 2026-01-01. FakeMyInvois:
  `refuseCancel`, `rejectionRequested`, `cancelledInPortal`, `then('cancel', …)`, `calls('cancel'|'details')`.
- Tests: `tests/Feature/Einvoice/ConsolidationTest.php` (17), additions to `Admin/TaxInvoicesTest.php` (8),
  `Einvoice/DeliverEinvoicesTest.php` (5), `SchemaTest` (000019), `SuppliersTest`, `SyncContractsTest`, `ContractTest`,
  `OrderHistoryTest` (admin detail adds `consolidated_in`).

## Contract changes

- `resources/contracts/sync/tax-invoice.schema.json`: `status` gains `declined`; descriptions of the record, `id`,
  `kind`, `status`, `problem.code` (POS codes listed). `kind` enum unchanged (invoice, refund_note, credit_note).
- `resources/contracts/sync/README.md` "Tax invoices": Declined, Corrections, The supplier's books.
- `resources/contracts/einvoice/README.md`: 7 case rows, the B14c case shape, "Consolidated and general-public
  e-invoices", "Corrections", [LHDN: check] items 13–28 (28: decision 1's confirmation).
- `resources/contracts/admin/openapi.json` regenerated: `POST tax-invoices/{invoice}/cancel` (202),
  `POST tax-invoices/{invoice}/credit-note` (201), `POST outlets/{outlet}/orders/{order}/tax-invoices` (201),
  `GET tax-invoices/{invoice}/orders`; `GET tax-invoices?period=`; TaxInvoiceResource `period_start`, `period_end`,
  `reason`, `rejection_requested_at`, `cancelled_at`, `orders_count`, `refunds_count`; SupplierResource
  `einvoicing_from`; admin order detail `consolidated_in`.

## For later slices

- **T17 (the Dart catch-up):** `tax_invoice` records may now carry `status: "declined"` (never numbered; `problem.code`
  `already_consolidated`, `general_public_invoice_issued` or `invoice_exists`, `errors: []`): show "Not issued" and
  why. A request is still accepted (the device cannot know). `problem.code` may also be `cancel_refused` (invoice still
  valid) or `cancel_window_passed`. Statuses `cancelled` now happen (Back Office cancel or LHDN's portal). A
  `credit_note` record (`CN-…`, `refund_id` null) references an invoice: that invoice is credited. A re-issued
  invoice is a new record with a server-made ID under the same `order_id`: key an order's invoices by `order_id`, show
  the newest neither cancelled nor credited. General-public and consolidated documents never reach the feed or the
  snapshot. The RM 10,000 hint (a sale above it gets a General Public invoice after the day closes) is T17's to offer.
  No new commands, no reducer change; `pos_rules` case files unchanged.
- **ADR-050 lines (coordinator):** as the map's "For later slices" lists (declined; re-issued records under the same
  `order_id`; the supplier's books never on the feed; one `INV` series under the supplier lock; no buyer on
  consolidated or general-public documents, a declined request's buyer kept 30 days).
- **B14b:** items 13–28 of the einvoice README; the cancel `PUT` and details `GET` shapes against the sandbox; the
  signature's size against `consolidated_max_bytes` (250,000).
- **Back Office:** screens for cancel, credit note, re-issue, consolidated documents and their orders, rejection
  requests (`rejection_requested_at`).
- **Coordinator:** the `orders.closed_at` offset bug (Decisions); migration 000019 to the dev stack after telling the
  user (the schedule's command needs it).
