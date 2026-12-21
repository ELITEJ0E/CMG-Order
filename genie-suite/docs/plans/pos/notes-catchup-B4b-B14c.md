# Notes: the Dart catch-up to B4b and B14c

*Worker's notes, 2026-12-15. Map: [slice-catchup-B4b-B14c.md](./slice-catchup-B4b-B14c.md).*

## State

- Done: terminal_api regenerated (HEAD's committed openapi.json; `swagger_parser --check` up to date); Hungry House
  fixture regenerated; pos_rules B4b and B14c; the app (tender options from the catalogue, drafts carry the option,
  Paid card shows `provider_name`, drift v5, TaxInvoiceStore's current invoice); the tests the map names.
- Final runs: see "Checks" below.

## Decisions and departures

- **terminal_api from HEAD's committed openapi.json, not the working tree's.** The main checkout's
  `apps/pos/resources/contracts/terminal/openapi.json` carries an uncommitted `image_url` on catalogue items (another
  agent's item-images work). The client is generated from `git show HEAD:…/openapi.json` so this catch-up follows
  committed B4b only; `tool/client.sh check` will note the difference until that work commits.

- **terminal_api jumps from T3's pin to HEAD**, not only B4b: the pinned copy was T3's, so the regeneration also
  brings availability, broadcast_auth, floor, members, table_lease, `DeviceIdentityResource.members/taxInvoices`,
  `CatalogResource.floorVersion`, the order show's `tax_invoices`. The app analyzes clean against it.
- **Fixture regenerated through CatalogFixtureTest** (`POS_WRITE_FIXTURES=1 vendor/bin/pest
  tests/Feature/Terminal/CatalogFixtureTest.php` in apps/pos, this worktree's test DB), then
  `image_url` stripped from items and `version` recomputed as `TerminalCatalog` does (sha256 of the rest), with the
  script at the scratchpad's `strip.php`: the working tree's uncommitted item-images work adds `image_url`. Modulo the
  random UUIDv7s (they change on every run by design), the only change from T5's fixture is `tender_options`.
- **PaymentTaken always writes `provider_name`** (null without a provider), like every other nullable field; the
  contract allows it absent while null. The case files leave it out when null, so `schemas_test.dart`'s two
  round-trip checks compare against `_asWritten(payload)` (adds the null).
- **Stored outbox envelope before B4b:** `PaymentTaken.fromPayload(stored: true)` skips the pairing rule when the
  key `provider_name` is absent (a provider read with `providerName` null); `SyncCommand.parse` passes `stored`.
  Not stored: a provider without its name is `invalid_command` at `payload.provider_name`, as the backend.
- **"The receipt's provider from the name":** no Dart code builds a receipt yet (T16 will, from
  `test/practice/cases/receipts.json`). The practice case files (`orders.json`, `receipts.json`) now carry the new
  payment shape (`provider` the code, `provider_name` the name; the expected receipt's `provider` stays "Visa").
- **Current invoice rule in pos_rules** (`TaxInvoiceDocument.current`), beside the backend's `scopeLive()`
  parallel (`TaxInvoiceStatus.stands`): the feed record names no invoice for a credit note, so "credited" is read as
  "a standing credit note (issued/submitted/valid/invalid) of the order issued at or after the invoice" (one stands
  at a time; re-issue only once none does). Standing beats not standing (declined `invoice_exists` + a re-issue shows
  the re-issue); then later `issued_at`; then later received.

- **Drift v5, data only.** The payment document's stored shape changed: `Payment.fromJson` requires
  `provider_name` (strict, as every other key), so an order stored before B4b (`orders.document` and
  `server_document`) would no longer read and would vanish from the screens. `from4To5` runs
  `PaymentNames.addToStoredOrders` (`lib/core/database/payment_names.dart`), which copies `provider` into
  `provider_name` where the key is missing, as the backend's own B4b migration did to stored orders and the feed. No
  table changes: `drift_schema_v5.json` equals v4's tables; the tax-invoice table needed nothing (kind/status text,
  order index, one row per invoice). Test: "v4 to v5" in `test/drift/app_database/migration_test.dart`.
- **`tax_invoices` read from the typed `DeviceIdentityResource.taxInvoices`** now that the client models it:
  `offersTaxInvoices(additionalProperties)` is gone, as its own comment asked; `pairedJson()` (fake_http) now carries
  `members: false, tax_invoices: false` as the contract requires (both required in the regenerated client), and the
  repository test's "absent means false" step went (the field is required).
- **Tender options:** `tenderOptionsProvider` watches `catalogProvider` (the stored catalogue, so offline too) and
  gives `TenderOptions.none` without one; an option of a tender the app does not know is skipped. The record stage
  hides the tile row when the tender has none, and the slip records with provider and name null. Drafts carry the
  `TenderOption` (code + label), so the payment's `provider_name` is the tile's label as shown. The Paid card reads
  `payment.providerName` only (never a lookup), so a provider since dropped still shows.
- **`Catalog.reducerTenderOptions()`** passes each served option as `active`/`offered` true: the device catalogue
  serves only those the outlet offers, so the flags fire only for a code it no longer serves (`provider_unknown`).
- Goldens: none regenerated (see Checks).

## Places and signatures

- pos_rules: `CatalogTenderOption({code, tender, name, active = true, offered = true})`, `maxName` 50
  (`context.dart`); `ReducerContext(tenderOptions:)`, `tenderOption(code)`; `FlagCode.providerUnknown/
  providerInactive/providerNotOffered`; `PaymentTaken.providerName` (required), `fromPayload(payload, {stored})`;
  `Payment.providerName` (required; `provider_name` after `provider` in toJson); `OrderReducer._providerFlag`
  (after rounding_differs, before the split flags, as PHP); `TaxInvoiceStatus.declined`, `.stands`;
  `TaxInvoiceDocument.current(Iterable)`.
- Case runner: `tender-options` last in `caseFileNames` and `runFiles`; `contextOf` reads `tender_options`
  (`offered` defaults to true); `test/sync/cases/tender_options_test.dart`.

- App: `TenderOptions.none`, `Catalog.tenderOptions`, `Catalog.reducerTenderOptions()`; `SlipForm.provider` and
  `pickProvider(TenderOption)`; `RecordedDraft/OfflineDraft.provider` is a `TenderOption?`;
  `TaxInvoiceStore.watchCurrentForOrder(orderId)`, `orderCurrentTaxInvoiceProvider(orderId)`;
  `PaymentNames.add(document)` / `addToStoredOrders(db)`; schemaVersion 5.
- Tests added: `test/features/checkout/tender_options_test.dart` (new); checkout_screen_test "the tiles are the
  catalogue's…" and "an outlet that offers no card types…"; checkout_flow_test "a payment waiting in the outbox from
  before B4b…"; tax_invoice_and_training_sync_test group "several invoices of one order (B14c)"; drift "v4 to v5";
  pos_rules payment_commands_test (pairing, pre-B4b envelope), tax_invoice_and_training_test (declined, current),
  `test/sync/cases/tender_options_test.dart`. `taxInvoiceJson` gained `kind` and `issuedAt`.

## For T8 / T17

- T17: show `orderCurrentTaxInvoiceProvider(orderId)` (backed by `TaxInvoiceDocument.current`); a declined request
  is `TaxInvoiceStatus.declined` with its `problem` code; all of an order's records are in
  `TaxInvoiceStore.watchForOrder`. No copy or screen was added here.
- T8: any `ReducerContext` built or copied must pass `tenderOptions` (local_context's `contextWithout/contextWith`
  and the fake server do).
- T16: the receipt's `provider` comes from the payment's `provider_name` (practice cases updated).

## Checks (final full runs, 2026-12-15)

- pos_rules in place (no `POS_CONTRACTS`): `fvm dart analyze` no issues; `fvm dart test` +2505, 12 skipped
  (was 2414 / 12).
- App: `fvm flutter analyze` no issues; `fvm flutter test` +546, all pass (was 534), goldens included.
- Goldens: none changed, none regenerated (the fixture's names match T6's built-in list).
- terminal_api: `fvm dart run swagger_parser --check` up to date. Its `generated_client_test.dart` hangs under
  `flutter test` (`Platform.resolvedExecutable` is flutter_tester there): run it with `fvm dart test` in the package.
- Outside `apps/pos-terminal/**` this slice wrote only this notes file; the other entries in `git status` were already
  there (other agents' work).

## Open at handoff

- Nothing for this slice.
