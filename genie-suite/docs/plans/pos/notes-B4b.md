# B4b notes: tender options in the catalogue

*Worker's notes for [slice-B4b.md](./slice-B4b.md). After a compaction, read this file and the map before any code.*

Brief from the coordinator (2026-12-14): build the map's default (decision option 2: per Tenant, outlets switch options
off); migration 000018; drop the map's training lines (B15r removed `training_orders`; practice cases live in
`apps/pos-terminal/packages/pos_rules/test/practice/cases/`, not touched); keep B14a's `tax_invoice: null` in the
case files. apps/pos only; no migrate, no servers, no staging.

## Progress

- [x] Domain: Tender::picksProvider/withProviders, CatalogTenderOption, OrderContext::tenderOption,
  PaymentTaken.providerName, Payment.providerName, OrderDocument, flags, reducer, receipt, PosEvents
- [x] Storage: migration 000018, models, DefaultTenderOptions, Outlet hook, DatabaseContext, OrderStore
- [x] Catalogue: terminal resource, admin API, per-outlet routes, import, seed file
- [x] Contracts and fixtures, new case file (15 cases), README
- [x] Tests
- [x] Checks: composer test 1736 (1735 passed, 1 skipped), pint clean, exports refreshed, ContractTest 21 passed

## Decisions (and calls that differ from the map)

- The import's per-outlet switches answer under their own section, **`outlet_tender_options`**, keyed `OUTLET/code`
  (like `availability`'s `OUTLET/ITEM`). Missing reports only rows that switch an option **off** and the document
  leaves out: an option never switched off has no row to miss.
- **`sort` is the place in the whole list**, not in its tender: the defaults are 0..8 in the seed, the migration and
  the import, so importing hungry-house.json after an outlet seeded the Tenant answers 9 `unchanged`, and a second run
  raises no revision. The till's order is tender, then sort, then code, so a tie (after a partial import) goes by code.
- PATCH with `code` or `tender` in the body answers 422 at that field ("is fixed once created: deactivate the option
  and add another."), even when unchanged: `ValidationException::withMessages`, not a `prohibited` rule (whose
  message says nothing useful).
- `Tender::withProviders()` (card, ewallet) added beside `picksProvider()`, used by the controller, the import's rules
  and CatalogImportTest's schema check.
- `DefaultTenderOptions::seed()` uses `DB::table` (no current Tenant at `Outlet::created`), returns early once the
  Tenant has any row (a Tenant that deactivated amex keeps it so), and raises the Tenant's catalogue revision when it
  inserted.
- The migration keeps its own copy of the nine defaults, raises every outlet's `catalog_revision` on the way up and
  down, and copies `provider` into `provider_name` (rows and order documents in `orders` and the `changes` feed).
  Dev payments before B4b keep their free text as both, as the map says.
- The einvoice case files (all ten) and `tests/Unit/Domain/Cdp/cases.json` were widened too: their order documents'
  payments now carry `provider_name`, and old free-text providers became codes (Visa/VISA → visa, Mastercard →
  mastercard, GrabPay → grabpay, TNG eWallet → tng_ewallet named "Touch 'n Go eWallet").
- The map's training lines dropped (B15r). No practice case touched.
- `OutletTenderOptionResource` wraps `['option' => TenderOption, 'offered' => bool]`; Scramble warns JR001 (cannot
  infer the model) but documents it right; `offered` needed `@var bool` and a cast to export as boolean.
- Admin tests: Tenants without an outlet have no options (the admin tests that need defaults create an outlet).

## Signatures

- `App\Domain\Payment\CatalogTenderOption(string $code, Tender $tender, string $name, bool $active, bool $offered)`;
  `CODE = '/^[a-z0-9][a-z0-9_]*$/D'`, `MAX_CODE = 30`, `MAX_NAME = 50`.
- `OrderContext::tenderOption(string $code): ?CatalogTenderOption` (OrderContext.php:43); DatabaseContext.php:134.
- `OrderReducer::takePayment` :750, `providerFlag(PaymentTaken, OrderContext): ?array{FlagCode, array}` :846.
- `FlagCode::ProviderUnknown` `{payment_id, tender, provider}` (no such code, or one of the other tender);
  `ProviderInactive` `{payment_id, provider}`; `ProviderNotOffered` `{payment_id, provider}`.
- `TenderOption` (BelongsToTenant, ChangesCatalog, HasUuids): scope `inTillOrder()` :51, `nextSort(Tender): int` :57.
- `TenderOptionOutlet::set(Outlet, TenderOption, bool $offered): void` :46 (writes nothing for on-without-row or
  unchanged), `offAt(string $outletId): array<string, true>` :69.
- `DefaultTenderOptions::OPTIONS` :25, `seed(int $tenantId): void` :42; `Outlet::booted()` calls it on `created`.
- CatalogImport: `checkTenderOptions` :380, `writeTenderOptions` :728, `writeOutletTenderOptions` :784.
- Routes (routes/admin.php): `GET|POST tender-options`, `PATCH|DELETE tender-options/{option}` (admin.tender-options.*);
  `GET outlets/{outlet}/tender-options`, `PATCH outlets/{outlet}/tender-options/{option}` body `{offered: bool}`
  (admin.outlet-tender-options.index/.update).
- `TerminalCatalog::SHAPE` 3; `CatalogContents` gains `Collection $tenderOptions` after reasons.

## Contract changes

- Terminal `GET /catalog`: `tender_options: [{id, code, tender: 'card'|'ewallet', name}]` after `reasons`.
- Admin: the four tender-option paths and the two outlet paths; import description and answer keys.
- `sync/commands/PaymentTaken.schema.json`: `provider_name` (string 1–50 or null); null for cash; required and a
  string exactly when `provider` is a string, else null. Missing while `provider` is null is accepted.
- `sync/definitions.schema.json`: payment requires `provider_name`; flag enum gains the three codes.
- `receipt.schema.json`, `pipeline/order.schema.json`: `provider` is the name as sold. `pipeline/examples/orders.json`
  renamed to the defaults' names.
- `catalog-import.schema.json`: `tender_options` section; `outlets[].tender_options: [{option, offered}]`.
- `sync/README.md`: PaymentTaken row, three flag rows, `tender_options` context key, `cases/tender-options.json` row.
- New `sync/cases/tender-options.json` (15 cases); a receipts case for the name as sold.

## For the Dart side

- **pos_rules reads the sync cases in place** (`test/sync/support/sync_cases.dart`, `../../../pos/resources/contracts`):
  until it catches up, its sync case tests fail on the widened files (`provider_name` in every payment document;
  PaymentTaken with a provider now needs `provider_name`; codes instead of names) and its schema test on the new
  definitions. The einvoice cases also carry `provider_name` now.
- Everything in the map's "The Dart side": regenerate `terminal_api` from terminal/openapi.json
  (`CatalogTenderOptionResource`, `CatalogResource.tenderOptions`) and the Hungry House catalogue fixture;
  `Catalog.tenderOptions` → `TenderOptions` (drop `_fixed`); drafts carry `providerName`; `PaymentTaken` and the
  payment document gain `provider_name`; the Paid card shows `provider_name`; pos_rules gets
  `PaymentTaken.providerName` and its pairing rule (`invalid_command` at `payload.provider_name`), the three flags via
  `ReducerContext.tenderOption(code)` (option has `active` and `offered`), the case context's `tender_options`
  (`offered` defaults to true), `tender-options.json` in the runner (`SyncCases` FILES order: after the existing
  files), and the receipt's `provider` from the name. An outbox envelope stored before the change reads a missing
  name as null.

## For the coordinator (ADR-050, plan)

- ADR-050 §1's list gains "tender options (card types and e-wallets)".
- §5's flagged list gains "a card type or e-wallet the catalogue does not offer".
- plan "Who owns what": "Card types and e-wallets offered at the till: POS backend (admin API, import), set by the
  Back Office".
- Commit: `feat(pos): B4b, tender options in the catalogue`.
- The dev stack needs migration 000018 (through the coordinator, after telling the user): it seeds each Tenant with
  an outlet and raises every outlet's catalogue revision.

## State at handoff

All built and green: `composer test` 1736 tests (1735 passed, 1 skipped, 96947 assertions); `vendor/bin/pint --test`
passed; terminal and admin exports refreshed (pipeline unchanged); ContractTest 21 passed. Nothing staged. Files
outside apps/pos in `git status` (AGENTS.md, data-pipeline/*, apps/pos-terminal/*, apps/pos/CONTEXT.md) are not B4b's.
