# Notes for B13a: the pipeline's read API

Worker notes. Map: [slice-B13.md](./slice-B13.md), Part A. After a compaction read this and the map before any code.

## State at handoff

- Built and checked; nothing staged. `composer test`: 1516 tests, 1515 passed, 1 skipped (baseline before B13a: 1459 /
  1458 / 1). `vendor/bin/pint --test` clean. Terminal and admin openapi.json unchanged; pipeline's generated.
- Migration 000014 has **not** run on the dev database `genie_pos`, and the `data-pipeline` client has **not** reached
  the live Keycloak (`ensure_clients.py`): both are the coordinator's, after telling the user.
- One `composer test` run after adding 000014 failed 229 tests, all on worker 2's copy (`relation "outlets" does not
  exist`): a stale copy left by an earlier run, it seems. The three runs since all passed.

## Decisions (where the map was silent or the code said otherwise)

1. **`opened_on`** is the outlet's first business day (`min(business_days.business_date)`), null before it. The map
   named no source; the POS keeps no opening date.
2. **A list starts after the nil UUID** (`PipelineReads::FIRST_ID`); a list cursor's position must be a lowercase UUID.
3. **Refunds are ordered `change_number`, `order_id`, `id`.** A command makes at most one refund, so one per change; the
   tie-breakers only make the order total.
4. **`SetAdminTenant` became `App\Http\Api\SetServiceTenant`** (moved, as the map asked), used by both groups.
5. **The shared docs are an abstract `DocumentServiceApi`** (the `Genie-Tenant-Id` header and the sign-in's problems,
   worded by `caller()`), with `DocumentAdminApi` and `DocumentPipelineApi` as one-method subclasses. The admin export
   is byte-for-byte unchanged.
6. **`PosEvents::order()` throws `LogicException` unless the order is sold or voided** and closed with a business date
   (the map said "any order closed with a business date"; cancelled and merged orders also close, and have no document).
7. **`PipelineReads::orders()` / `refunds()` take the cursor as `?string`** and decode it themselves (the map had
   `?PipelineCursor`): decoding needs the resource and outlet, which the read already has, and keeps the 422 in one place.
8. **The unit test reads B11's `cases.json` with its own helpers** (`pipelineCases()`, `pipelineCharges()`), not
   `posEventCases()` / `posEventCharges()`: those live in `PosEventsTest.php`, which must stay unchanged, are not loaded
   when another file runs alone, and redefining them is fatal.
9. **A refund's payment `amount` is the part's `paidBack()`** (with its cash rounding), so `payments` sum to
   `refund_total`.
10. **Every served document is held to its schema in the read helper** (`pipelinePage()` → `PipelineContract::assertPage`)
    rather than an `afterEach`: same effect, and a failure names the read.
11. **The personal-data key check is for orders and refunds only.** An outlet has a (business) `phone` key, always null.
12. **The schemas' string lengths are the columns'** (code 20, name 100, group/subcategory 50, size 30, station 50).
    `channel` is the enum `["pos"]`, `currency` `["MYR"]`; the order schema's `oneOf` makes a document a sale
    (`completed_at` set, `voided_at` null) or a void (the reverse).
13. **The example pages use Hungry House-like IDs in the sync cases' style** (`0193a000-…`, `0193b000-…`) and real
    encoded cursors; their figures were worked by a scratchpad generator and cross-checked by `ContractTest`.

## Signatures and places

- `app/Domain/Pipeline/PipelineDocuments.php`: `order(Order, Charges): array` (31), `refund(Order, Refund): array` (60).
- `app/Domain/Cdp/PosEvents.php`: `orderCompleted()` (40) = sold check + `order()` with `member` put back after
  `order_type`; `order(Order, Charges)` (69); `orderRefunded()` (136) unchanged.
- `app/Pipeline/PipelineReads.php`: `servedOrders(): Builder` (56), `outlets/categories/items(?string, int)` (66, 92,
  109), `orders/refunds(Outlet, ?string, int)` (131, 155), all returning `PipelinePage`; 409 `cursor_ahead` and 422
  `invalid_cursor` in `changeCursor()` / `decode()`.
- `app/Pipeline/PipelineCursor.php`: `decode(string, resource, scope): ?self`, `afterChange(resource, outletId, int)`,
  `afterId(resource, id)`, `number()`, `encode()`; `LIST = '-'`.
- `app/Pipeline/PipelinePage.php`: `toArray(string $resource)` → `{<resource>, cursor, has_more}`.
- `app/Http/Pipeline/{Outlet,Category,Item,Order,Refund}Controller.php`; `routes/pipeline.php` (names
  `pipeline.{outlets,categories,items,orders,refunds}.index`).
- `bootstrap/app.php`: mount (35), group `pipeline` (58–63), priority list (66–67).
- `app/Providers/AppServiceProvider.php`: limiter `pipeline` (58–59), Scramble `pipeline` API (76–80),
  `serviceToken(string $client, string $whose)` (87…).
- `config/pos.php` `pipeline_api.requests_per_minute` (24, env `POS_PIPELINE_API_REQUESTS_PER_MINUTE`, 600);
  `config/genie-auth.php` clients (24); `config/scramble-pipeline.php`.
- `app/Sync/OrderStore.php` writes `last_change` (93); `app/Models/Order.php` casts it.
- Migration `2026_12_10_000014_create_pipeline_reads.php`.
- Contract: `resources/contracts/pipeline/` (`openapi.json`, five `*.schema.json`, `examples/*.json`, `README.md`).
- Tests: `tests/Support/PipelineContract.php` (`errors()`, `assertPage()`, `assertDocument()`, `personalKeys()`,
  `example()`, `RESOURCES`), `tests/Unit/Domain/Pipeline/PipelineDocumentsTest.php` + `cases.json` (one void),
  `tests/Feature/Pipeline/PipelineReadTest.php` (helpers `pipelineKeycloak()`, `pipelineToken()`, `pipelineGet()`,
  `pipelinePage()`, `outletPage()`, `pipelineSale()`, `sentAccepted()`), additions to `tests/Feature/Api/ContractTest.php`
  and `tests/Feature/SchemaTest.php`.
- Keycloak: client `data-pipeline` in `infra/keycloak/realm-genie.json` (secret `dev-data-pipeline-secret`, audience
  mapper `pos-api`, token lifespan 3600 as `backoffice`), README Clients row (27) and staging bullet (56).

## For later slices

- **B13b (the loader):** the fake POS API serves `resources/contracts/pipeline/examples/*.json`; the schemas are the
  contract. Cursors are opaque strings, one per outlet per resource (orders, refunds); lists are read whole each run.
  409 `cursor_ahead` → drop that outlet's cursor and read it again from the start. 403 `pos_not_entitled` when the
  Tenant lost `pos`. Settings `[sources.genie.pos]` `base_url = "http://localhost:8004/api/pipeline/v1"`,
  `token_url = "http://localhost:8180/realms/genie/protocol/openid-connect/token"`, `client_id = "data-pipeline"`.
- **B15:** add the training condition to `PipelineReads::servedOrders()` (56), with a `PipelineReadTest` case, as in
  `CdpOutbox::record`.
- **B12b:** its channel group can take `App\Http\Api\SetServiceTenant` as is; its docs can subclass `DocumentServiceApi`.
- **B13c / the Dashboard:** refunds keyed by (`pos_order_id`, `refund_id`); lines by (`pos_order_id`, `line_id`); IDs
  are UUIDs for POS Tenants and readable for Demos; `outlet_status` from `active` (the POS has no `closed_on`); a void's
  `collected` is 0 and its `gross` the write-off; `stg_genie_refunds` and refunds in the day's net sales (ADR-039).
- **Staging, by hand:** create `data-pipeline` in the staging realm as `backoffice` (README's staging steps), its secret
  in the runner's dlt secrets, `SOURCES__GENIE__POS__BASE_URL` and `__TOKEN_URL` for staging.
- **Operations:** a Tenant that loses `pos` makes its genie load fail with 403 at every Sync until its `[sources.genie]`
  is removed.

## ADR lines for the coordinator

- **ADR-050** (the outlet change feed): "`orders.last_change` (B13) is the number of the change that last wrote the
  order; with the numbers committed in order, it is the pipeline's exact per-outlet cursor, as `refunds.change_number`
  is for refunds."
- **ADR-044** (one login per product and job): "The data pipeline reads the POS as one Keycloak client,
  `data-pipeline` (audience `pos-api`), for every Tenant, naming the Tenant in `Genie-Tenant-Id`; it opens only
  `/api/pipeline/v1`, as `backoffice` opens only `/api/admin/v1`."
