# Slice B4b: tender options in the catalogue

*The map for B4b's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos` only. Plan: [plan.md](./plan.md), the Log's line "Decided by the user (2026-12-14)" (the card types and e-wallet providers are owned by the Back Office and served in the catalogue, T6 option b), C2 (the POS keeps the catalogue with an import and an admin API until the Back Office publishes it), C6 (card and QR recorded, not integrated). Read first:*
- *ADR-050 §1 (catalogue down), §5 (refuse only what cannot be applied; flag the rest), Conflicts ("A payment is never refused for the order's state");*
- *`notes-B4.md` (the catalogue document, the import, "Per Tenant or per outlet", "Cache and version", "API conventions"), `notes-B6.md` (PaymentTaken's payload, "A payment is never refused", the receipt document), `notes-B15.md` (training orders keep their flags in their document);*
- *`slice-T6.md` calls 5–8 and decision 2, and `apps/pos-terminal/lib/features/checkout/domain/tender_options.dart` (read only: the codes T6 sends);*
- *genie-backoffice `packages/genie-shared/src/Enums/PaymentChannel.php` (read only: the Mini Program's payment channel codes, `tng_ewallet`, `grabpay`, `boost`, `shopeepay`, per business narrowed per store).*

*Keep notes in `notes-B4b.md`. After a compaction, read your notes and this map before any code.*

## Goal

The card types (Visa, Mastercard, MyDebit, Amex) and e-wallet providers (Touch 'n Go eWallet, GrabPay, Boost, ShopeePay, Maybank QR) that the till offers as tiles when a card or e-wallet payment is recorded become catalogue records. The Back Office sets them through the admin API or the import, each outlet's devices get them in `GET /catalog`, and the server checks every payment's `provider` against them: it flags what it doesn't know and never refuses. Every Tenant starts with today's lists.

## Calls already made (with why)

1. **Their own catalogue record, `tender_options`, not a reason kind.** A reason is free text with no code. An option needs a stable `code` (what the payment stores), a `tender` and a display `name`: the shape of a discount, not a reason. As every B4 record, it gets an admin resource and an import section (C2).
2. **Shape: `code`, `tender`, `name`, `sort`, `active`.** `tender` is `card` or `ewallet` only (`Tender::picksProvider()`). **DuitNow QR gets no list:** it is one national scheme, the customer pays from any bank or e-wallet app, and the outlet's QR stand is fixed. So the cashier has nothing to pick: the prototype's DuitNow pane has no tiles, and T6 sends `provider: null` for DuitNow. If T14's acquirer ever needs one, adding `duitnow` to the option tenders is additive. Offline card and offline e-wallet use the card and e-wallet lists (the payment's `tender` is `card` or `ewallet` whether it is offline or not).
3. **Codes are lowercase snake case, `^[a-z0-9][a-z0-9_]*$`, at most 30 characters, unique per Tenant across both tenders.** This is not B4's upper-case menu code rule. These are payment-method identifiers, not the Tenant's SKUs. The Back Office's `PaymentChannel` already names the same e-wallets `tng_ewallet`, `grabpay`, `boost` and `shopeepay`, and the CDP's method names are lower snake case too. T6 already sends `visa`, `mastercard`, `mydebit`, `amex`, `tng_ewallet`, `grabpay`, `boost`, `shopeepay` and `maybank_qr`, so the app keeps its codes. One code per Tenant (not per tender) means a payment's `provider` names one option on its own.
4. **`code` and `tender` are fixed once created.** Payments store the code, and a changed code would orphan them. To replace an option, deactivate it and add another. The admin API's PATCH takes `name`, `sort` and `active` only. The import refuses an existing code listed under another tender. Records are never deleted (B4).
5. **`name` is one string, at most 50 characters, and is not translated.** These are brand names, the same in EN, MS and ZH. 50 fits a tile; the CDP takes up to 100.
6. **A payment keeps the name as sold: `PaymentTaken` gains `provider_name`.** This follows ADR-050 §6: lines keep the names they were sold at, and DiscountApplied carries the code and name the device's catalogue had. `provider` is the option's code and `provider_name` is its name as the tile showed it. Each is null exactly when the other is. A payload with one and not the other is malformed (`invalid_command`, the device's own bug, like cash with a provider today). Receipts, the CDP's `OrderCompleted` and the pipeline's documents show **`provider_name`**. The CDP's contract describes `provider` as "who carried the payment" with names as examples ("TNG eWallet", "VISA"), and the pipeline's document is shaped like `OrderCompleted` (B13). A rename later changes no receipt.
7. **The server flags and never refuses (ADR-050 §5 and B6's payment rule).** The money has moved, so dropping a payment over its label would lose a real tender from the order, its receipt and the drawer. In `takePayment`, when `provider` is not null:
   - no option has the code, or the option is of another tender (a card type on an e-wallet payment, or any provider on DuitNow): **`provider_unknown`** `{payment_id, tender, provider}`;
   - the option is deactivated (a device with an older catalogue): **`provider_inactive`** `{payment_id, provider}`;
   - the option is switched off at the device's outlet (call 9): **`provider_not_offered`** `{payment_id, provider}`.

   This mirrors `discount_inactive` and `item_inactive` / `item_unavailable`. A `provider_name` that differs from the catalogue's name is not flagged: names are for display, and the name as sold stands. A null provider is never checked, since the slip fields are optional (T6 decision 1). A training order is checked the same way, and its flags stay in its document (B15 call 16).
8. **The terminal catalogue serves `tender_options` `[{id, code, tender, name}]`**: active options not switched off at the outlet, ordered by tender (`card`, then `ewallet`), then `sort`, then `code`. `TenderOption` uses `ChangesCatalog` (a Tenant-wide record, so it raises every outlet's revision), and a switch at an outlet raises that outlet's revision. `TerminalCatalog::SHAPE` goes 2 → 3, which drops every stored document. `version` is the content hash, so it moves by itself, and the feed's answers carry it (ADR-050 §1). An empty list is allowed: the till then shows no tiles and sends `provider: null`.
9. **Per Tenant, switched off per outlet: the decision's default (see "Decisions").** The Tenant has one list. An outlet may switch an option off (no row means offered), as item availability works in the POS and as the Back Office's own Payment Channels work per store ("a store can only narrow the business list"). The terminal document is per outlet already, so every option of the decision has the same terminal contract.
10. **Every Tenant starts with today's lists.** There is no Tenants table, and a Tenant reaches the POS when its first outlet is made (admin `POST /outlets`, `pos:demo`, test factories). So an `Outlet` `created` event calls `DefaultTenderOptions::seed($tenantId)`. When the Tenant has no tender options at all, active or not, it inserts the nine (`insertOrIgnore` on (`tenant_id`, `code`), so two first outlets made at once do not race) and calls `CatalogRevision::touchTenant()`, since an insert goes around the model events. A Tenant that has deactivated Amex keeps it deactivated when it opens an outlet. Existing Tenants are filled by the migration (Storage).

## Domain (pure PHP)

- `App\Domain\Payment\Tender::picksProvider(): bool`, true for `Card` and `EWallet`. Keep it apart from `canBeOffline()`, which is the same set today but means something else.
- `App\Domain\Payment\CatalogTenderOption` (readonly): `code`, `tender` (`Tender`), `name`, `active`, `offered` (at the device's outlet).
- `App\Domain\Order\OrderContext` gains `tenderOption(string $code): ?CatalogTenderOption`: "The Tenant's tender option with the code, active or not, with whether the device's outlet offers it; null when there is none".
- `PaymentTaken` (`fromPayload`, 69–): `providerName` after `provider`, an optional field (absent is null), 1–50 characters. Add problems for "a provider gives its name" and "a name is for a provider". `Payment` gains `?string $providerName` after `provider`. `OrderDocument` writes and reads `provider_name` after `provider` (85, 227).
- `OrderReducer::takePayment` (752–): call 7's three flags, after the rounding check. `FlagCode` gains `ProviderUnknown`, `ProviderInactive` and `ProviderNotOffered`, each with its docblock.
- `ReceiptDocument::of` (115): `'provider' => $payment->providerName`. The receipt's field keeps its name and now means "the name as sold". `PosEvents::order()` (129): `providerName` likewise.

## Storage

Migration **`2026_12_10_0000NN_create_tender_options.php`**, the next free number when built (B14a takes 000016 and B14c 000017: check what is committed):
- **`tender_options`**: `id` uuid pk, `tenant_id`, `code` string(30), `tender` string (CHECK `card`/`ewallet`), `name` string(50), `sort` int, `active` bool, timestamps; unique (`tenant_id`, `code`); index (`tenant_id`, `tender`, `sort`).
- **`tender_option_outlets`**: `tenant_id`, `outlet_id`, `tender_option_id`, `offered` bool, `updated_at`; primary key (`outlet_id`, `tender_option_id`); keys to outlets and `tender_options`. A row exists only for an option someone switched; no row means offered.
- **`payments.provider_name`** string(50), nullable, after `provider`.
- **Backfill:**
  - the nine defaults for every distinct `tenant_id` in `outlets`. The migration keeps its own copy of the list: a migration must not change when `DefaultTenderOptions` does;
  - `payments.provider_name = provider`;
  - `"provider_name"` (the payment's `provider`) after `"provider"` in every payment of `orders.document`, `training_orders.document`, and `changes.document` where `record_type = 'order'` (as 000012 did `member`).
  - `down` removes all of it. Stored `commands.payload` rows stay as they were: they are history and are never parsed again.
- Models: `App\Models\TenderOption` (`BelongsToTenant`, `ChangesCatalog`, `HasUuids`; casts `tender` to `Tender`) and `App\Models\TenderOptionOutlet` (`ChangesCatalog` with `catalogOutletId()` = `outlet_id`; written only through `TenderOptionOutlet::set(Outlet, TenderOption, bool)`, as `ItemAvailability::set`). `Payment` model: `provider_name` and its `@property`. `OrderStore::save` (275) writes it.
- `App\Catalog\DefaultTenderOptions`: `OPTIONS` (code, tender, name, in order: `visa` Visa, `mastercard` Mastercard, `mydebit` MyDebit, `amex` Amex; `tng_ewallet` Touch 'n Go eWallet, `grabpay` GrabPay, `boost` Boost, `shopeepay` ShopeePay, `maybank_qr` Maybank QR), and `seed(int $tenantId)` (call 10). `Outlet::booted()` registers the `created` hook.
- `DatabaseContext::tenderOption()`: by code within the Tenant, with `offered` read from `tender_option_outlets` at the device's outlet (no row means true).

## Catalogue, admin API, import

- **Terminal:** `App\Http\Terminal\Catalog\CatalogTenderOptionResource` (`id`, `code`, `tender`, `name`, each documented). `CatalogContents` gains `tenderOptions`. `TerminalCatalog::contents()` loads them as call 8 says. `CatalogResource` adds `'tender_options'` after `'reasons'`, documented as "The card types and e-wallets the record forms offer as tiles, by tender and then in order: a payment's `provider` is one's `code`".
- **Admin** (`routes/admin.php`, beside reasons, 117–120). `App\Http\Admin\TenderOptionController` reads the Tenant at call time (B4's convention):
  - `GET tender-options` (`?tender=`): every option, deactivated ones too, by tender then sort;
  - `POST tender-options` (`code`, `tender` in `card`/`ewallet`, `name`, `sort?`, which defaults to the end of its tender's list; `Idempotency-Key`). Code unique per Tenant, with the pattern from call 3;
  - `PATCH tender-options/{option}` (`name`, `sort`, `active` only; a `code` or `tender` in the body is a 422 with "fixed once created");
  - `DELETE tender-options/{option}` deactivates.

  `TenderOptionResource`: `id`, `code`, `tender`, `name`, `sort`, `active`, `created_at`, `updated_at`.
- **Per outlet**, beside availability (62–63): `GET outlets/{outlet}/tender-options` lists every active option with `offered` (`OutletTenderOptionResource`: `option {id, code, tender, name}`, `offered`). `PATCH outlets/{outlet}/tender-options/{option}` takes `{offered}`.
- **Import** (`CatalogImport`): `SECTIONS` gains `tender_options` after `reasons` (43), a list of `{code, tender, name, active?}`, upserted by code as `writeDiscounts` does (622). `sort` is the place in the list, the result is keyed by code, and missing ones are reported, never deactivated. Checks beyond the schema: a code listed twice; an existing code under another tender ("`maybank_qr` is an ewallet option: its tender is fixed"). `outlets[]` gains `tender_options: [{option, offered}]`, written by `TenderOptionOutlet::set`, keyed `OUTLET/code`; an option not in the document or on record is refused at its path. Laravel rules in `rules()` (103–) so Scramble documents the body.
- **Seed:** `database/seeders/catalogs/hungry-house.json` gains `tender_options` with the nine, so the seed file shows the section. `pos:demo` makes the outlet first, which seeds them, so the import answers them `unchanged`.

## Contracts

- `catalog-import.schema.json`: the `tender_options` section and `outlets[].tender_options`. Add the code pattern and tenders to the description's list of what the server checks.
- `sync/commands/PaymentTaken.schema.json`:
  - `provider` described as "a tender option's code (the catalogue's `tender_options`)";
  - `provider_name` (string 1–50 or null), with `if` provider is a string `then` `provider_name` is required and a string, `else` `provider_name` is null or absent;
  - the description's "beyond this schema" sentence unchanged.
- `sync/definitions.schema.json`: the payment's `provider_name`, required, string or null, after `provider` (133, 196).
- `receipts/receipt.schema.json` and `pipeline/order.schema.json`: `provider` described as the name as sold.
- **Fixtures widened** by a one-off scratchpad script that keeps the files' layout (as B11 and B15 did):
  - every payment in every order document gets `"provider_name"` after `"provider"`, in all of `sync/cases/*.json`, `receipts/cases/receipts.json`, `tests/Unit/Domain/Cdp/cases.json` and `tests/Unit/Domain/Pipeline/cases.json`;
  - every `PaymentTaken` payload with a provider gets `provider_name`;
  - old providers map to codes and names: "Visa"/"VISA" → `visa`/Visa, "Mastercard" → `mastercard`/Mastercard, "GrabPay" → `grabpay`/GrabPay, "TNG eWallet" → `tng_ewallet`/Touch 'n Go eWallet;
  - each file whose cases take a provider gets the nine in its file-level `context.tender_options`;
  - `pipeline/examples/orders.json` shows names.
- **`sync/cases/tender-options.json`** (new, `record: order`):
  - a known card code and a known e-wallet code, online and offline: no flag, and the name is kept;
  - an unknown code, a card code on an e-wallet payment, and a provider on DuitNow: `provider_unknown`;
  - a deactivated option: `provider_inactive`;
  - an option switched off at the outlet: `provider_not_offered`;
  - a name that differs from the catalogue's: no flag, the sold name kept;
  - a null provider with an empty `tender_options`: no flag;
  - a provider without a name, and a name without a provider: refused `invalid_command`;
  - a training order with an unknown code: flagged in its document;
  - a receipt case in `receipts/cases/receipts.json` showing the name.
- **Context key** (README's list): `tender_options`: `code`, `tender`, `name`, `active`, `offered` (true when absent). An absent key is `[]`. `CaseContext` implements `tenderOption()` (as `discount()`, 82).
- `sync/README.md`:
  - the PaymentTaken row: `provider` is an option's code, plus `provider_name`;
  - the three flags and their detail in "Refused, or applied and flagged";
  - the context key and the case file's row.
- OpenAPI exports refreshed: terminal (`CatalogResource.tender_options`) and admin (the routes and the import body). The pipeline's export is unchanged in shape: refresh it only if its descriptions moved.

## Tests

- **`tests/Feature/Admin/TenderOptionsTest.php`:**
  - add one at the end of its tender's list, and list by tender;
  - a code unique per Tenant across tenders;
  - the code pattern; `cash` and `duitnow` refused as tenders;
  - code and tender fixed (PATCH 422); name at most 50;
  - DELETE deactivates;
  - `Idempotency-Key`;
  - per outlet: list with `offered`, switch off and back on, another Tenant's outlet 404;
  - Tenant isolation.
- **`CatalogImportTest`:**
  - the Hungry House file with the section (`unchanged` after seeding);
  - the same document again raises no revision;
  - a tender changed and a code listed twice, refused at their paths;
  - `outlets[].tender_options` with an unknown option refused;
  - missing ones reported and kept;
  - the schema test (273–) gains the section's name and tenders.
- **`CatalogTest`:**
  - the catalogue holds `tender_options` in order, active ones only, offered at the outlet only;
  - a rename or deactivation changes every outlet's version;
  - a switch at one outlet changes only that outlet's version.
- **Seeding:**
  - a new Tenant's first outlet brings the nine and a second outlet adds none;
  - a Tenant that deactivated `amex` keeps it deactivated after a new outlet;
  - `SchemaTest`: the migration down and up, the defaults for existing Tenants, the document and `payments` backfill.
- **`tests/Feature/Terminal/SaleTest.php`** (or a new `TenderOptionsTest.php` beside it):
  - a card payment with `visa`/Visa: no flag, and the `payments` row has both;
  - `alipay`: accepted and flagged `provider_unknown`, the payment kept;
  - the receipt document and `/r/{token}` show "Card (Visa)";
  - a `cdp` Tenant's outbox event carries `provider: "Visa"`;
  - the pipeline read serves the name.
- **Unit:** `ReducerCasesTest` and `SyncContractsTest` run the new and widened files. `ReceiptDocumentTest`, `PosEventsTest` and `PipelineDocumentsTest` read `provider_name`.
- **`ContractTest`:** the refreshed exports.

## What the Back Office must build (genie-backoffice)

- **A POS settings screen, "Payment options at the till":** two lists, Card types and E-wallets. Add (code, name), rename, reorder, deactivate. Each outlet gets its switches, as Settings → Payment Channels does per store. It calls `/api/admin/v1/tender-options` and `/outlets/{outlet}/tender-options` with its `backoffice` service token and `Genie-Tenant-Id` (B3a). For a bulk set-up it uses the import's `tender_options` section.
- **Codes:** offer known brands from a list in `genie-shared`, reusing `PaymentChannel`'s values where the brand is the same (`tng_ewallet`, `grabpay`, `boost`, `shopeepay`), so the Mini Program and the till name an e-wallet alike in reports. Allow free entry for others, under the pattern from call 3. Never edit a code.
- **Later, with B13's review list:** show the three provider flags among an order's flags. Nothing changes in the Mini Program's `PaymentChannel`.

## The Dart side (after T6 commits, in the catch-up; not this worker)

- Regenerate `terminal_api` from the new `terminal/openapi.json` (`CatalogResource.tenderOptions`, `CatalogTenderOptionResource`). Regenerate `test/fixtures/hungry_house_catalog.json` through `CatalogFixtureTest`, which writes only when asked.
- `Catalog.tenderOptions`: a `TenderOptions` grouped by tender in catalogue order (`label` from `name`). `tenderOptionsProvider` watches `catalogProvider` (`catalog_repository.dart:107`) and gives `TenderOptions(cardTypes: [], eWalletProviders: [])` while there is none. Delete `_fixed`. An empty list hides the tiles row and leaves the slip fields. T6's codes are the seed's, so nothing else changes.
- The payment drafts carry `providerName` (the picked option's label). `PaymentTaken` and the payment document gain `provider_name`. The Paid card shows the payment's `provider_name`, not `labelOf(code)`.
- `pos_rules`:
  - `PaymentTaken.providerName` and its pairing rule;
  - the three flags in the reducer through `ReducerContext.tenderOption(code)`;
  - the case context's `tender_options`;
  - `tender-options.json` in the case runner, and every widened case file re-read;
  - the receipt's `provider` is the name.
- An outbox envelope stored before the change (dev tablets only) reads with `stored: true` and a missing name as null.

## Not in B4b

- Brand logos on the tiles: the Back Office's channels use generic icons, and so does T6.
- A `provider_code` in the pipeline's documents for analytics: that is B13c's call if wanted.
- Mapping dev payments stored before B4b to codes: their free text stays as both `provider` and `provider_name`.
- The integrated terminal (T14), which may later report the card scheme itself.

## Decisions for the user

**1. Per Tenant, or narrowed per outlet?**
- **Options:**
  - **(1)** One list per Tenant, the same at every outlet.
  - **(2)** One list per Tenant, and each outlet can switch options off (Amex not taken at one outlet), as the Back Office's Payment Channels work per store.
  - **(3)** A list of its own for each outlet.
- **Recommendation:** (2). Outlets of one brand often have different acquirers or terminals (a mall outlet on the mall's terminal), and the Back Office already narrows payment channels per store for the Mini Program, so one screen pattern serves both. (3) repeats the same list at every outlet for no gain.
- **If you don't answer:** (2), as this map builds it. Under (1) the per-outlet table, the two outlet routes, `outlets[].tender_options` and `provider_not_offered` are left out. The till's contract is the same under all three.

## Checks before handing back

- `composer test` passes in `apps/pos`; `vendor/bin/pint --test` is clean. The exports are refreshed (`php artisan scramble:export` for terminal and admin) and `ContractTest` passes.
- `git status` lists only `apps/pos/**` and `docs/plans/pos/notes-B4b.md`.
- Don't touch `apps/pos-terminal`: T6 is being built there, and the catalogue fixture is written only when asked. Don't touch `docs/plans/pos/plan.md` or ADR-050 (the coordinator adds the lines), or the untracked `apps/pos/CONTEXT.md`. Stage nothing.
- **B14a is being built in `apps/pos`:** start after it commits, or with the coordinator's go-ahead, and take the next free migration number. If the coordinator says a T-slice worker is running the backend on the test database, message the coordinator before your first test run and wait.
- **The migration reaches the dev stack only through the coordinator**, after telling the user.
- **ADR lines for the coordinator:**
  - ADR-050 §1's list gains "tender options (card types and e-wallets)";
  - §5's flagged list gains "a card type or e-wallet the catalogue does not offer";
  - the plan's "Who owns what" gains a row: "Card types and e-wallets offered at the till: POS backend (admin API, import), set by the Back Office".
- Commit message for the coordinator: `feat(pos): B4b, tender options in the catalogue`.
