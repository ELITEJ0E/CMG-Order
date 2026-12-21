# Slice B13: the pipeline reads the POS

*The map for B13's workers. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`: `apps/pos` (B13a), then `data-pipeline/` (B13b). Plan: [plan.md](./plan.md), the B13 and B15 rows, "Who owns what" and C7. Read first:*
- *`repo-context.md` §4 (the `genie` source as built, its precedents) and constraint 10; ADR-002 ("Raw landing", revised 2026-12-03: `raw_<slug>_genie` per Tenant, staging discovers every schema), ADR-004 (keys lead with `data_source_id`), ADR-007 (documents: key, lineage, `payload jsonb`, latest only, no deletion reconciliation), ADR-044 (one login per product and job, never per Tenant), ADR-022 and `docs/PRODUCT.md` ("personal data stays in the CDP"), ADR-050 (the outlet change feed, numbered under a lock);*
- *`notes-B11.md` (`App\Domain\Cdp\PosEvents`: the mapping this slice reuses; what a payment "holds"; refunds by line), `notes-B8.md` (voids are of unpaid orders; refunds `sale` and `payment`; "What later slices need": B13), `notes-B9.md` (a merged-away order), `notes-B10.md` (splits are one order), `notes-B12a.md`, `notes-B3a.md` (service tokens, `SetAdminTenant`, `FakeOrganizations`, the staging steps), `notes-B4.md` (items, categories, outlets);*
- *B13b also: `data-pipeline/AGENTS.md`, `data-pipeline/README.md` (the `genie` paragraph, Sync, logins), `data-pipeline/genie/*.py`, `tests/test_genie_source.py`, `tests/test_speed_layer_tables.py`, `tests/test_raw_indexes.py`, `dbt/dashboard/models/staging/stg_genie_*.sql` and `genie.yml`, `dbt/dashboard/macros/genie_raw.sql`.*

*Keep notes in `notes-B13a.md` and `notes-B13b.md`. After a compaction, read your notes and this map before any code.*

## The split: B13a, then B13b

| | What | Where | Depends on |
|---|---|---|---|
| **B13a** | **The read API.** `/api/pipeline/v1` for the Keycloak client `data-pipeline`: outlets, categories, items (whole lists, paged), and per outlet the orders and refunds after a cursor, as documents built by `PosEvents`; the contract (OpenAPI, JSON Schemas, example pages); the Keycloak client | `apps/pos`, `infra/keycloak` | Nothing new |
| **B13b** | **The loader.** The `genie` source reads the POS when a Tenant's file has no `demo_directory`: per-outlet cursors in dlt's state, five raw tables, a fake POS API in the tests built from B13a's example pages | `data-pipeline/`, `bin/setup`, ADR-002 | B13a committed (its contract files are the fake's input) |

**Why split.** Two stacks with their own suites and reviews (Pest against PHP, pytest against Python), and B13b's tests read B13a's contract in place, so it must exist first. Neither half changes the Dashboard's dbt models; what dbt still has to do is "Left for a later slice" below.

## Goal

The data pipeline loads each POS Tenant's sales into its `raw_<slug>_genie` without anyone exporting anything: every completed order, every void, every refund of lines, and the outlets and menu they name. A change after the sale (a refund days later, a payment paid back, a member linked) reaches the warehouse on the next load. The POS's own code says what each order was, through the mapping it already uses for the CDP, so the CDP and the warehouse can never disagree on a sale. No personal data leaves the POS on this path.

## Calls already made (with why)

- **An API, not a database login.** repo-context §4 lists three precedents (a pull API like `mp_api`, a read login like `eios`, documents). A login would make Python or dbt redo what an order means (sale payments, what each holds, rounding in `collected`, refunds shared by line): a second mapping, against the brief. The API serves the documents `PosEvents` builds, and keeps the POS's tables private to it.
- **Its own API, `/api/pipeline/v1`, with its own client `data-pipeline`.** Not under `/api/admin/v1`: the pipeline only reads, and the Back Office should not hold a bulk export, nor the pipeline any write. The admin group already takes one client by middleware parameter (`AuthenticateServiceClient:backoffice`); the pipeline group takes `data-pipeline`, so each token opens one API. Audience `pos-api`, the POS's one audience, as the CDP has one (`cdp-api`) for three clients. One client for every Tenant (ADR-044), naming its Tenant in `Genie-Tenant-Id` as the Back Office does. Name: the system is "the data pipeline" across the repo (`data-pipeline/`, CONTEXT-MAP).
- **The Tenant must have `pos`**, checked as the admin API checks it (`PosTenants::entitled`, 403 `pos_not_entitled`). A Tenant that leaves the POS stops loading; its raw stays. One rule for both service APIs, and the pipeline's Tenant file is what decides who is loaded.
- **`SetAdminTenant` becomes `App\Http\Api\SetServiceTenant`**, used by both groups (and B12b's channel group later). A pipeline group running "SetAdminTenant" would mislead. Move it, keep `HEADER`, update its references (`AppServiceProvider`, `CurrentTenant` and `RequireIdempotencyKey` docblocks, `DocumentAdminApi`, `bootstrap/app.php`, tests).
- **Cursors per outlet, over the outlet's change numbers, read from `orders` and `refunds`, not from `changes`.** ADR-050 numbers each outlet's changes from its `change_counters` row under a lock (`ChangeFeed::append`, 48–68), so the numbers commit in order: a reader past n never later finds a change below n. Every order write goes through `OrderStore::save` with its change number (`CommandProcessor::order()` 213–216, `merged()` 252–256), and nothing else writes `orders`. So a new column `orders.last_change` (the change that last wrote the order) is an exact, gap-free cursor per outlet, with no lookback and no duplicates. `refunds.change_number` already is one (refunds are only inserted). Not `changes` itself: it is pruned after `Change::KEEP_DAYS` (14), and a pipeline down longer would lose updates. Not a timestamp: neither `changed_at` (the device's clock) nor a server time is commit-ordered, so it needs a lookback window and still guesses. Not one Tenant-wide sequence: every outlet's commands would queue on one counter row.
- **What is served, and when it comes back.** Orders whose status is `completed`, `partially_refunded`, `refunded` or `voided`. An order is served again whenever a command writes it, since `last_change` moves: a refund, a payment paid back after completion, a member linked, a kitchen status. ADR-007's latest-only merge keeps the newest; `order_version` (the revision) says which. Open and held orders are not facts yet; they are served once they close. **Cancelled** orders (dropped at the counter before payment) are left out: they are no sale and no write-off, and today's `stg_genie_orders` would count any order without `voided_at` as completed. **Merged-away** orders are never served: a merge needs both orders open and unpaid (`order_not_open`, `order_has_payment`), so the source was never served, and its lines reach the warehouse on the target.
- **Deletions: none to carry.** The POS never deletes an order, a refund, an outlet, a category or an item; records are deactivated, and `active` is in their documents. A sold order never leaves the served statuses. ADR-007 leaves deletion reconciliation out, and nothing here needs it.
- **Documents are built when read, from `orders.document`, not stored a second time.** The totals are the device's bill, already in the document; a line's `promotion_discount` and `net` come from `BillCalculator`, and do not depend on the outlet's rates (only the service charge and tax do, and those come from the bill). So building with the outlet's charges now gives the figures the CDP got at the sale. A unit test pins this (same order, two sets of charges, same lines). No second copy to backfill or keep in step; a mapping fix reaches every order on the next full reload.
- **One mapping.** `PosEvents` gains a public `order(Order $order, Charges $charges): array`: today's `orderCompleted` body without the sold check and without `member`, for any order closed with a business date (sold or voided). `orderCompleted()` is the sold check, then `order()` with `member` put back after `order_type`, **keys in today's order** (`PosEventsTest` compares with `toBe`, and must pass unchanged). The pipeline's documents are `PosEvents::order()` and `PosEvents::orderRefunded()` plus a few fields, never a field computed a second way.
- **PDPA by construction.** The pipeline's builder never calls the code that makes `member`. No phone, name, email, consent, staff ID, staff name, order note, line note, table or receipt email is served. Each document's JSON Schema has `additionalProperties: false`, so any new field is added on purpose and reviewed. `captured_offline` stays (part of the shape the staging reads; it says only that the till could not reach the CDP).
- **Refunds are their own resource.** A refund is filed under the business day it was made on (B8), not the sale's, so it needs its own promoted `business_date` in raw; the CDP gets them apart too (`OrderRefunded`). Only refunds of kind `sale`: a `payment` refund (an overpayment, a split part paid back) changes what the payments hold, so it shows in the order's `collected` and `payments`, as for the CDP.
- **IDs are the POS's UUIDs** (orders, lines, outlets, items, categories, refunds), the same the CDP receives (B11 sends `order.outletId`). A Demo Tenant's readable IDs (`genie/ids.py`) stay the Demo's; staging treats both as opaque text.
- **Training orders (B15) are not served.** B15 adds the flag; this slice keeps the read's filter in one method (`PipelineReads::servedOrders()`), so B15 adds one condition there and a test.

# Part A: B13a, the read API

## Routes and sign-in

New `routes/pipeline.php`, mounted in `bootstrap/app.php`'s `then:` (31–35): `Route::middleware('pipeline')->prefix('api/pipeline/v1')`. Group `pipeline` (beside `admin`, 47–53): `AuthenticateServiceClient::class.':data-pipeline'`, `SetServiceTenant::class`, `'throttle:pipeline'`, `SubstituteBindings::class`. No `RequireIdempotencyKey`: every route is a GET. The priority list (56–59) already orders the sign-in before the limiter once `SetAdminTenant` is renamed.

| Route | Query | Answer (200) |
|---|---|---|
| `GET /outlets` | `cursor?`, `limit?` | `{outlets: [outlet], cursor, has_more}`: every outlet of the Tenant, active or not, by `id` |
| `GET /categories` | `cursor?`, `limit?` | `{categories: [category], cursor, has_more}`, by `id` |
| `GET /items` | `cursor?`, `limit?` | `{items: [item], cursor, has_more}`, by `id` |
| `GET /outlets/{outlet}/orders` | `cursor?`, `limit?` | `{orders: [order], cursor, has_more}`: served orders with `last_change` after the cursor, by `last_change` |
| `GET /outlets/{outlet}/refunds` | `cursor?`, `limit?` | `{refunds: [refund], cursor, has_more}`: `sale` refunds with `change_number` after the cursor, by `change_number` |

- `limit` 1–500, default 100 (as `ChangeFeed::MAX_LIMIT`); read `limit + 1` rows for `has_more`. `cursor` is the position after the page's last row, or the one sent when the page is empty; with none sent, the start.
- **`App\Pipeline\PipelineCursor`** (readonly): `resource`, `scope` (the outlet ID, or `-` for a list), `position` (a change number, or the last `id`). Opaque: base64url of `v1:{resource}:{scope}:{position}`, as `App\Sync\Cursor` (33 lines) does. `decode(string, string $resource, string $scope): ?self` refuses another resource's or outlet's cursor.
- **Errors** (`ApiProblem`, documented with `#[RespondsWithProblem]` as `SyncController` 73–74 does): 422 `invalid_cursor` (malformed, or another resource's or outlet's); 409 `cursor_ahead` on orders and refunds when the position is past `ChangeFeed::head($outlet)` (71–74), as after a database restore: the loader starts that outlet again; 404 `not_found` for an outlet not the Tenant's (the route binding under the Tenant scope); 422 `validation_failed` for a bad `limit`; and the group's 400 `invalid_request`, 401 `invalid_token`, 403 `pos_not_entitled`, 503 `service_unavailable`, 429.
- **Rate limit** `pipeline` in `AppServiceProvider` (47–58): per Tenant, `config('pos.pipeline_api.requests_per_minute')` (env `POS_PIPELINE_API_REQUESTS_PER_MINUTE`, 600), beside `admin_api` in `config/pos.php` (20–22).
- **`config/genie-auth.php`** `service_tokens.clients` (19–24) lists `data-pipeline` too (the groups' parameters still restrict each API to its client).
- **Reads:** `App\Pipeline\PipelineReads` (Laravel, not Domain): `outlets()`, `categories()`, `items()` (keyset by `id`), `orders(Outlet, ?PipelineCursor, int)`, `refunds(Outlet, ?PipelineCursor, int)`, and `servedOrders(): Builder` (the status filter, the one place B15 extends). The orders page loads the outlet's `settings` once (`Outlet::settings()` 86, `OutletSettings::charges()` 93–101), reads each row's `document` through `OrderDocument::fromArray`, and maps it with `App\Domain\Pipeline\PipelineDocuments`. Controllers in `app/Http/Pipeline/` (`OutletController`, `CategoryController`, `ItemController`, `OrderController`, `RefundController`), reading the Tenant at call time (plan's B4 convention), validating inline (the codebase has no FormRequests).

## Documents

`App\Domain\Pipeline\PipelineDocuments` (pure PHP, no Laravel: the ArchTest holds `App\Domain`). Money in sen, times UTC through `OrderDocument::time()`, dates local.

**order** (`order(Order $order, Charges $charges): array`), keys in this order, as the Demo's documents have them (`genie/source.py` 95–144):

| Field | From |
|---|---|
| `pos_order_id`, `order_version`, `outlet_id`, `business_date` | `PosEvents::order()` (the closing business date) |
| `placed_at` | `order.openedAt` |
| `completed_at` | `PosEvents::order()`'s, or `null` for a voided order (it never completed) |
| `voided_at` | `order.closedAt` for a voided order, else `null` |
| `captured_offline`, `channel`, `order_type`, `lines`, `totals`, `payments` | `PosEvents::order()` unchanged (a void has no payments, so `collected` is 0 and `payments` empty) |

**refund** (`refund(Order $order, Refund $refund): array`, `sale` only): `pos_order_id`, `refund_id`, `outlet_id` (the order's), `business_date` (the refund's), `refunded_at` (UTC), `lines` and `refund_total` from `PosEvents::orderRefunded()`, and `payments` `[{method, amount}]`, one per part (`tender`, `paidBack()`). No `order_version`: `orderRefunded` takes the order's current revision, which is not the refund's, and a refund never changes.

**outlet:** `outlet_id`, `code`, `name`, `address`, `city`, `state`, `postcode`, `country`, `phone` (all null: the POS keeps none yet), `timezone`, `opened_on`, `closed_on` (null), `active`. The Demo's keys (`genie/source.py` 70–86) plus `active`, so `stg_genie_outlets` reads it unchanged.

**category:** `category_id`, `code`, `name`, `group`, `sort`, `active`. **item:** `item_id`, `code`, `name`, `category_id`, `subcategory`, `price`, `size`, `station`, `combo` (has `combo_contents`), `active`. Modifier groups and options, discounts and dayparts are not served (see "Not in B13").

## Storage

Migration **`2026_12_10_000014_create_pipeline_reads.php`** (the next free number; B12b, not built yet, takes the one after whatever is committed when it's built):
- `orders.last_change` bigint, not null after the backfill; index (`outlet_id`, `last_change`). Backfill: the highest `changes.number` with `record_type = 'order'` and `record_id = orders.id`, else `closed_change`, else 0 (any number at or below the head is right: a loader starts at 0).
- Index `refunds` (`outlet_id`, `change_number`).
- `down` drops both.

`OrderStore::save` (47–93) writes `'last_change' => $change`.

## Contracts

`resources/contracts/pipeline/`:
- `openapi.json`: Scramble's `pipeline` API (`config/scramble-pipeline.php` from `scramble-admin.php`: `api_path` `api/pipeline/v1`, export path, description naming the client, the header, the cursors and the PDPA rule, server `http://localhost:8004/api/pipeline/v1`), registered in `AppServiceProvider` (63–75) at `docs/api/pipeline`, with a client-credentials scheme as `backOfficeToken()` (77–88) for `data-pipeline`, and an operation extension for the header and the sign-in's problems. Share the header and problem list with `DocumentAdminApi` (extract them) rather than copy it.
- `order.schema.json`, `refund.schema.json`, `outlet.schema.json`, `category.schema.json`, `item.schema.json`: every field required (nullable where it may be null), `additionalProperties: false`, money integers ≥ 0, IDs strings.
- `examples/`: one page per route (`outlets.json`, `categories.json`, `items.json`, `orders.json`, `refunds.json`), hand-written, Hungry House-like, with at least a takeaway paid in cash with rounding, a dine-in with service charge and an item discount, a split paid by two tenders, a voided order, and a line refund. B13b's fake API serves these.
- `README.md`: the five resources; the cursors (per outlet, exact, what `cursor_ahead` means, start again with no cursor); what is served and when an order comes back; no deletions; PDPA; the IDs; that documents are `PosEvents`' mapping; the version rule (a field added is a new schema property and a test; a field removed or changed is `/api/pipeline/v2`).

## Tests

- **`tests/Unit/Domain/Pipeline/PipelineDocumentsTest.php`:**
  - every case in B11's `tests/Unit/Domain/Cdp/cases.json` (reuse `posEventCases()`, `posEventCharges()`): `PipelineDocuments::order()` is the case's `completed` without `member`, with `placed_at` = the order's `opened_at` and `voided_at` null, keys in the order above (`toBe`). Each `refunded` entry: `refund()` is its `data` without `order_version`, with the added fields;
  - a voided order (a small `tests/Unit/Domain/Pipeline/cases.json`, figures by hand): `completed_at` null, `voided_at` its `closed_at`, its charged lines, `collected` 0, no payments;
  - the same order under two different `Charges`: identical `lines`;
  - every document valid against its schema; no key named `member`, `phone`, `email`, `first_name`, `note` at any depth.
- **`tests/Feature/Pipeline/PipelineReadTest.php`** (`hungryHouse()`, `sendCommands`, the B5–B12a helpers; new Pest helpers `pipelineToken()` = `backOfficeToken('pos-api', 'data-pipeline')`, `pipelineGet(string $uri, int $tenantId = 3, array $query = [])`; `fakeBackOffice()` for the keys and Organizations):
  - a takeaway sale, a dine-in, a voided order, a cancelled order, a held order: the first page serves the sale, the dine-in and the void, not the cancelled or held ones; the held one, completed later, comes on the next page after the cursor;
  - a line refund: one refund document (its own `business_date`), and the order served again; a `payment` refund after completion: no refund document, the order served again with less `collected`;
  - a member linked after completion (with `fakeCdp()`): the order served again, and no `member`, phone or `member_id` anywhere in the response body;
  - B9's merge: the source never served, the target served once sold with both tables' lines;
  - paging with `limit=1` walks every served order once, in `last_change` order; an empty page keeps the cursor;
  - `invalid_cursor` (garbage; an orders cursor on refunds; another outlet's), `cursor_ahead`, a bad `limit` (422), another Tenant's outlet (404);
  - Tenant isolation: Space Burger given `pos` sees none of Hungry House's outlets, items or orders;
  - lists: an inactive outlet and an inactive item are listed with `active: false`; paging by `id`;
  - every document served in this file is valid against its schema (an `afterEach`, as `CdpOutboxTest` checks events);
  - sign-in: no token, a `backoffice` token, a token without `pos-api` → 401; a `data-pipeline` token on `/api/admin/v1/tenant` → 401; no `Genie-Tenant-Id` → 400; a Tenant without `pos` → 403.
- **`tests/Feature/Api/ContractTest.php`:** the `pipeline` row in the export dataset (8–20) and its paths in "only its own API's paths" (22–87); a test like 99–109 for the pipeline document's security scheme and header; the docs page `/docs/api/pipeline` in the Scalar and local-only datasets; every example page valid against the schemas (opis/json-schema, as `tests/Support/CdpContract.php` loads schemas).
- **`tests/Feature/SchemaTest.php`:** 000014 down and up; `last_change` backfilled for an order saved before it; `OrderStore::save` writes it.
- `AdminAccessTest` and `TenancyTest` pass after the rename.

## Keycloak

- `infra/keycloak/realm-genie.json`: client `data-pipeline` as `backoffice` is (confidential, service account only, `basic` scope, audience mapper `pos-api`, `access.token.lifespan` 3600, web origin `http://localhost:8004` for its docs page), secret `dev-data-pipeline-secret`, description naming the pipeline's read API. `ensure_clients.py` already creates a client the realm lacks (its docstring); no change to it.
- `infra/keycloak/README.md`: the client in the Clients row (27), and step 2's twin in the staging steps (around 55).

# Part B: B13b, the loader

## Configuration

- A Tenant's `[sources.genie]` **without** `demo_directory` reads the POS; with it, the Demo as today. `_resolve_genie_task` (`genie/pipeline.py` 34–60) makes `demo_directory` optional. Its docstring shows the POS form:
  ```toml
  [sources.genie]
  data_source_id = 403              # a real genie source: 400 + the Tenant ID, clear of 101–301 and the Demos' 9xxx
  dataset_name = "raw_hh_genie"
  ```
- The POS is one service for every Tenant, and its client one login (ADR-044), so its settings are global, not per Tenant: `.dlt/config.toml` `[sources.genie.pos]` `base_url = "http://localhost:8004/api/pipeline/v1"`, `token_url = "http://localhost:8180/realms/genie/protocol/openid-connect/token"`; `.dlt/secrets.toml.example` `[sources.genie.pos]` `client_id = "data-pipeline"`, `client_secret = "changeme"`. A missing setting fails before anything loads, naming the key (as `mp_api.source.resolve_client_config` does).
- `bin/setup` adds the dev block (`dev-data-pipeline-secret`) to `data-pipeline/.dlt/secrets.toml` when missing, in the style of `add_cdp_credentials` (around 240–256).

## The source

- **`genie/pos_api.py`** (new): `PosApiSettings.resolve() -> PosApiSettings`; `pos_client(settings, tenant_id) -> RESTClient` (dlt's `dlt.sources.helpers.rest_client`: `OAuth2ClientCredentials` with the token URL, client ID and secret; headers `Genie-Tenant-Id`, `Accept: application/json`; dlt's client retries 429, 5xx and connection errors); `pages(client, path, cursor, limit=500) -> Iterator[PosPage]` (`PosPage`: `documents`, `cursor`), following `has_more`, sending a fresh `Genie-Request-Id` per request; a 409 `cursor_ahead` raises `CursorAhead`; any other 4xx fails the load with the problem's `code` and `detail`.
- **`genie/source.py`:**
  - `GenieTableConfig.document_key` becomes `tuple[str, ...]` (`_resource`, 159–170, passes the list as `primary_key`; the promoted key columns not nullable). Tables: `outlets` (`outlet_id`), `orders` (`pos_order_id`; `business_date` promoted, its raw index as today), `refunds` (`pos_order_id`, `refund_id`: refund IDs are made by devices and unique only within their order, as the POS's own key (`order_id`, `id`) says; `business_date` promoted, no raw index until a speed model reads it, since `test_raw_indexes.py` 113 refuses an index none reads), `categories` (`category_id`), `items` (`item_id`). Every payload as served.
  - `SPEED_LAYER_TABLES` = `("outlets", "orders")` stated, not derived: what the speed layer reads. `refunds`, `categories` and `items` load in the nightly Sync (`--all-tables`); the slice that gives refunds a speed model adds `refunds` here.
  - `build_genie_pos_source(tenant_id, data_source_id, *, settings, ingested_at=None, full_reload=False)`: reads `GET /outlets` once (all pages), yields `outlets`, then `orders` and `refunds` per outlet, and `categories`, `items` (whole lists), each through `configure_resource` (lineage). The Demo's `build_genie_source` is unchanged.
  - **Cursors** in `dlt.current.resource_state()` of `orders` and of `refunds`: `{"cursors": {outlet_id: cursor}}`. Not `dlt.sources.incremental`: the position is the server's, not a value in the rows. Set after each page; dlt commits state with the load package, so a failed load leaves the old cursors and the next run reads again (the merge makes that harmless). A new outlet starts with none. `CursorAhead` drops that outlet's cursor and reads it from the start. `full_reload` ignores the stored cursors and writes new ones.
- **`genie/pipeline.py`:** `load_genie(..., full_reload: bool = False)` builds the POS source when no `demo_directory` resolves; `only_tables` as today (63–102). **`ingestion/run.py`** (57–58): for `genie`, `full_reload=incremental_start_date is not None`, with a comment: the POS's cursors are change numbers, not dates, so a backfill from any date reads from the start.

## Tests

- **`tests/fake_pos_api.py`** (new; not `infra/fake-pos`, which plays the POS to the CDP): a `ThreadingHTTPServer` on `127.0.0.1:0`, standard library only, with a token endpoint (client credentials form, checks the client and secret, `expires_in`) and the five routes over in-memory documents per Tenant and outlet, each order and refund with a change number. It checks the bearer and `Genie-Tenant-Id`, keeps cursors opaque, serves `has_more` pages, records each request, and can answer a status once (429, 503, 409 `cursor_ahead`, 500 on one route). Its documents start from B13a's `apps/pos/resources/contracts/pipeline/examples/*.json`, read in place.
- **`tests/test_genie_pos_source.py`** (duckdb, `insert_values`, `DLT_DATA_DIR` in tmp, as `test_genie_source.py` 64–70):
  - one row per key in each of the five tables, with lineage; the payload is the document as served;
  - every served page is valid against the POS's schemas, read in place (`jsonschema`, added to the dev dependencies; it already arrives with dlt), so the fake cannot drift;
  - a second load sends each outlet's stored cursor and adds only what came after; an order served again with a higher `order_version` replaces its row; a new outlet starts from the start;
  - refunds: two refunds of one order, and one refund ID on two orders, are each their own row;
  - paging with a small limit walks every page;
  - 429 and 503 retried; 409 `cursor_ahead` re-reads that outlet; a load failing on `refunds` keeps every cursor, and the next load reads again from them;
  - the token requested with the client's ID and secret; `Genie-Tenant-Id` is the Tenant's ID;
  - `only_tables=SPEED_LAYER_TABLES` loads outlets and orders and leaves the other cursors alone; `full_reload` sends no cursor;
  - a missing `base_url` or `client_secret` fails naming the key; a Tenant file with `demo_directory` still reads the Demo;
  - no key `member`, `phone`, `email`, `first_name`, `note` at any depth of any payload loaded;
  - **staging still reads it:** every payload key `stg_genie_orders.sql` and `stg_genie_outlets.sql` read (`payload ->> '…'`, `totals ->> '…'`, the payment's `method` and `amount`, found by regex in the SQL) is in the example order and outlet.
- `tests/test_genie_source.py` passes unchanged but for the tables test (145), which now names five tables and the stated `SPEED_LAYER_TABLES`; `test_speed_layer_tables.py` and `test_raw_indexes.py` pass.

## Docs

- `genie/source.py` and `genie/pipeline.py` docstrings: the POS read beside the Demo's ("undecided" goes).
- `data-pipeline/README.md`, the `genie` paragraph (47): the POS read, its settings, the per-outlet cursors, a backfill as a full read, what is served, the five tables.
- ADR-002, a revision line under "Raw landing": the genie source reads the POS's `/api/pipeline/v1` with the `data-pipeline` client; a Demo Tenant's files are still read where the Tenant's file names them.
- **Do not edit** `data-pipeline/AGENTS.md`, `data-pipeline/CLAUDE.md`, `data-pipeline/dbt/README.md` or `data-pipeline/docs/customer-marts.md`: another session has uncommitted changes there.

## What the warehouse gets, and what is left for a later slice

**Fed now, unchanged:** `stg_genie_raw_orders` → `stg_genie_orders` → `int_orders_canonical`'s genie branch, and `stg_genie_raw_outlets` → `stg_genie_outlets` → `int_outlets_canonical`. The order and outlet documents keep every key they read. A POS void has `voided_at` and no `completed_at`; `ordered_at` takes `placed_at`, so its hour is right.

**Landed, read by nothing yet:** `refunds`, `categories`, `items`, and the order documents' `lines`.

**Left for a later slice** (the Dashboard's dbt; call it B13c, or a slice in the Dashboard's plan), each with its unit tests:
- `stg_genie_order_items` from `lines` (keyed by order and `line_id`: line IDs are unique only within their order) into `int_order_items_canonical`; `stg_genie_items` and `stg_genie_categories` into `int_products_canonical`, so menu marts see Genie POS items;
- `stg_genie_refunds` and how a refund shows in the Dashboard (its day's net sales, ADR-039; an order's status once refunded; partial refunds), with `refunds` in `SPEED_LAYER_TABLES` and a raw index;
- a void's value in the cancellation mart (`collected` is 0 for an unpaid void; the bill's `gross` is the write-off);
- `stg_genie_outlets`' `outlet_status` from `active` (an inactive POS outlet reads ACTIVE until then: the POS has no `closed_on`);
- Demo Tenant files gaining items and categories (tools/tenant-generator), so Demo dashboards show them too.

Until then a refunded POS order counts at its full `collected` in the Dashboard. No real POS Tenant is loaded yet (see the decision), so nothing shows wrong meanwhile.

## Not in B13

- **Cancelled and open orders**, and merged-away ones (see "Calls").
- **Sold options and modifiers, discounts by name, rounds and kitchen times, drawers, business days, Z-reports, staff, clock entries, tables.** Each is a later field or resource, added to the contract on purpose.
- **Member data of any kind**, `orders.member_id` included: orders by member are the CDP's (it receives every `OrderCompleted`), not the Dashboard's.
- **Mini Program orders** (B12b): the Mini Program Backend's, never in `orders` (ADR-029).
- **Training orders** (B15).
- **The Dashboard's dbt work** above, and any Tenant file (the decision).
- **A staging deploy** of the POS (no staging compose yet) and its Keycloak client there (the steps go in `infra/keycloak/README.md`).

## For later slices (put in `notes-B13a.md` / `notes-B13b.md`)

- **B15:** add the training condition to `PipelineReads::servedOrders()`, with a `PipelineReadTest` case, as in `CdpOutbox::record`.
- **B12b:** its channel group can take `SetServiceTenant` as is.
- **B13c / the Dashboard:** the list above; refunds keyed by (`pos_order_id`, `refund_id`); lines by (`pos_order_id`, `line_id`); IDs are UUIDs for POS Tenants and readable for Demos.
- **Staging, by hand** (for plan.md's list): create `data-pipeline` in the staging realm as `backoffice` (audience `pos-api`, 5-minute tokens), its secret in the runner's dlt secrets, `SOURCES__GENIE__POS__BASE_URL` and `__TOKEN_URL` for staging.
- **Operations:** a Tenant that loses `pos` makes its genie load fail with 403 at every Sync until its `[sources.genie]` is removed.

## Decision for the user

- **Decision:** which dev Tenant, if any, should load the real POS into the shared warehouse once B13b lands?
- **Options:**
  - **(1)** None yet. B13b is proven against the fake API, and the coordinator runs one load from the dev POS into a throwaway duckdb file to check the real thing end to end. A Tenant file waits for the first real POS Tenant, or for B13c.
  - **(2)** Hungry House (`tenants/hh.toml` gains `[sources.genie]`, `data_source_id = 403`). The POS's dev data is Hungry House's, but its Dashboard already shows the EIOS HH stand-in, so every Sync would add the emulator's test sales to the same Tenant's figures.
  - **(3)** A new dev Tenant for the POS (a Keycloak Organization with `dashboard` and `pos`, `pos:demo` for it, its own Tenant file), so its Dashboard shows only POS sales.
- **Recommendation:** (1) now, then (3) with B13c, when someone needs to see POS sales in the Dashboard: it keeps Hungry House's figures clean and gives the Dashboard's dbt work a Tenant to look at.
- **If you don't answer:** (1). No Tenant file changes; the end-to-end check writes nothing to the shared warehouse.
- **Details:** this map, Part B "Configuration" and "What the warehouse gets".

## Checks before handing back

**B13a:**
- `composer test` passes in `apps/pos`; `vendor/bin/pint --test` is clean; `PosEventsTest` and `CdpOutboxTest` pass unchanged.
- The OpenAPI exports are refreshed: the new `pipeline` document (`php artisan scramble:export --api=pipeline`); terminal and admin unchanged (the rename moves no route).
- `git status` lists only `apps/pos/**`, `infra/keycloak/realm-genie.json`, `infra/keycloak/README.md` and `docs/plans/pos/notes-B13a.md`.
- **The test database may be shared.** If the coordinator says a T-slice worker is running the backend on the test database, message the coordinator before your **first** test run ("B13a: ready to run tests") and wait for the go-ahead.
- **Migration 000014 and the Keycloak client reach the dev stack only through the coordinator**, after telling the user (`ensure_clients.py` on the shared Keycloak).
- Commit message for the coordinator: `feat(pos): B13a, the pipeline's read API`.

**B13b:**
- `uv run pytest` passes in `data-pipeline` (the genie tests skip without PHP, as today; run them with it).
- No dbt model changes, so no dbt run is needed. Run nothing against the shared warehouse or the dev POS; the end-to-end load is the coordinator's, after telling the user.
- `git status` lists only `data-pipeline/genie/**`, `data-pipeline/ingestion/run.py`, `data-pipeline/tests/**`, `data-pipeline/.dlt/config.toml`, `data-pipeline/.dlt/secrets.toml.example`, `data-pipeline/pyproject.toml` and `uv.lock`, `data-pipeline/README.md`, `bin/setup`, `docs/adr/002-*.md` and `docs/plans/pos/notes-B13b.md`, beside the other session's four files, which you leave as they are.
- Don't touch `apps/pos`, `apps/pos-terminal` or `docs/plans/pos/plan.md`. Leave the untracked `apps/pos/CONTEXT.md` alone. Stage nothing.
- Commit message for the coordinator: `feat(pipeline): B13b, the genie source reads the POS`.
