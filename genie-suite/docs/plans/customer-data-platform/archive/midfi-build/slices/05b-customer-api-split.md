# Slice 5b — The Customer API split

**Outcome:**
- The **Customer API** keeps its data in its own database, `genie_cdp_customer`. It holds Members, consent, POS Orders (Walk-ins included) and Visits, and the POS integration; points, Vouchers and app orders join it when they are built.
- **The rest of the CDP** (Segments, Campaigns, Automations, Sends, Audience Snapshots as they are built) stays in `genie_cdp`, with the app's own tables.
- The Customer API's code is a set of modules under `app/Customer/`. Architecture tests enforce the boundary, and no query joins the two databases.
- Staff, POS and the fake POS see no change.

## Decisions (with the user, 2026-10-23)

| # | Question | Decision |
|---|---|---|
| D1 | How to split | **One app (`apps/cdp`), and only the Customer API gets its own database** ([ADR-025](../../../../../adr/025-cdp-customer-api.md)). The rest of the CDP never writes Customer API data, and reads it only through the Customer API's own PHP classes (the first comes with slice 8), never with a query across the two databases. The checkout API gets its own web processes and queue workers. Not two apps now: names and contact details would need an HTTP API or a copy of personal data (ADR-022), and staff would see two apps for one purchase. With the data and the code apart, extracting an app later is mechanical. |
| D2 | What the Customer API is made of | **Modules, not services of their own:** Members, Orders (POS Orders and Visits) and the POS integration now; Loyalty, Vouchers and app ordering later. POS owns orders (ADR-018), and one database gives one transaction for checkout: holding a Voucher and spending points, and crediting points once per order. This changes if Vouchers are needed without a Member, or sold without the CDP. |
| D3 | When | **Its own slice, before slice 8.** Slice 8 then reads the Customer API's data for `raw_cdp` and for the preview's names. |
| D4 | Names | **Customer API** (not *Operational Data*, *Customer Data* or *Customer Core*). Its database is `genie_cdp_customer`, its Laravel connection `customer`, its code `app/Customer/`. The rest has no name of its own: it is the CDP, in `genie_cdp`. The app's own tables (Tenant and user copies, sessions, cache) stay in `genie_cdp`: only the Customer API is split out. |
| D5 | Walk-ins | **Every POS Order is still stored, Walk-ins included**, for identity resolution later (slice 5's D7 stands). |
| D6 | Orders from the app | **An order placed in the mini program or app goes through the Customer API, which sends it on to the POS backend for the kitchen.** An order taken at a POS goes to the POS backend only. Every order, from every channel, passes through the POS backend, so the full picture of orders is POS's (the warehouse reads it from `raw_genie_pos`). This matches ADR-018's refinement of 2026-10-23 (POS owns orders from every channel; the CDP, not the app, calls its remote ordering API). K5 changes with it; app ordering is built in a later slice. |

## Design

| # | Question | Choice |
|---|---|---|
| C1 | References across the databases | Customer API tables keep `tenant_id`, but **without a foreign key to `tenants`**, which is a copy in `genie_cdp`. `BelongsToTenant` still scopes every query, and the `(tenant_id, member_id)` foreign keys still stop a row from crossing Tenants. `member_audits.user_id` loses its foreign key the same way. The relations still work: Eloquent loads each side with its own query. |
| C2 | Queue and transactions | The Customer API has **its own queue connection** (`customer`: the database driver on `genie_cdp_customer`, with its own `jobs` table). Storing a POS event and queueing its job then commit together, so a crash between the two can no longer lose a job, and `afterCommit` goes. Customer API code opens transactions on its own connection, never through the `DB` facade's default. Each database has its own migrations table. |
| C3 | Moving slices 4–5's tables | **The migrations move as they are** into `database/migrations/customer`, as slice 5 edited slice 4's in place (D6). Nothing is on `main` or in production, so no rows move. A dev database needs `migrate:fresh` on both connections and the seeder again. |
| C4 | Code layout | <ul><li>`app/Customer/Members`, `app/Customer/Orders` and `app/Customer/Pos`. Each module holds its models, actions, HTTP controllers, requests, resources, jobs and commands.</li><li>Everything else is the CDP and the app shell (Tenancy, sign-in, the Tenant and user copies, locale, the problem responses, the providers). They may use the Customer API only through its read classes; the providers register its routes, bindings and docs.</li></ul> |

## Pieces

| Piece | What |
|---|---|
| Connection | <ul><li>`config/database.php`: `customer`, a copy of `pgsql` whose `DB_CUSTOMER_*` settings default to `DB_*`, with `DB_CUSTOMER_DATABASE=genie_cdp_customer`, so it can move to another server by configuration alone.</li><li>`config/queue.php`: the `customer` connection (database driver, `customer`, `jobs`).</li><li>`.env.example` and `phpunit.xml` (`genie_cdp_customer_testing`).</li></ul> |
| Migrations | <ul><li>`database/migrations/customer/`: the member and POS tables on `customer`, without the `tenants` and `users` foreign keys (C1), plus that database's `jobs` table.</li><li>`database/migrations/` keeps the app's tables.</li><li>Migrating: `php artisan migrate`, then `php artisan migrate --database=customer --path=database/migrations/customer`. A Composer script (`composer run migrate`) runs both, and `bin/setup` uses it.</li></ul> |
| `app/Customer` | <ul><li>**`CustomerModel`:** the base of every Customer API model, on the `customer` connection. `CustomerDatabase::transaction()` opens a transaction on it.</li><li>**`Members`:** `Member`, `MemberConsent`, `MemberAudit`, sign-up, edit, PDPA export, phone, gender, channel, sources, and the Member list and profile (controller and request).</li><li>**`Orders`:** `PosOrder` and Visits.</li><li>**`Pos`:** the events inbox (`PosEvent`, accept, apply, the job, retry, schemas), the checkout API (controllers, requests, the Member resource, `SetPosTenant`), idempotency (`IdempotencyKey`, `RequireIdempotencyKey`), and the OpenAPI operation transformer.</li><li>Factories name their model, and the models point back with `#[UseFactory]`.</li></ul> |
| Architecture tests (`tests/Arch`) | <ul><li>`App\Customer` is used only inside `App\Customer` and by the providers. Slice 8 allows its first read class.</li><li>`App\Customer` does not use the `DB` facade.</li><li>Every Eloquent model under `App\Customer` extends `CustomerModel`, and no model outside it does.</li></ul> |
| Tests | `TestCase` migrates both databases fresh and wraps each test in a transaction on both connections. Existing tests move with their code where needed and assert the same things. |
| Dev and setup | <ul><li>`bin/setup` creates `genie_cdp_customer` and `genie_cdp_customer_testing`, adds `DB_CUSTOMER_DATABASE` to an existing `.env`, and migrates both.</li><li>`composer run dev` starts a worker for each queue connection.</li><li>`MemberSeeder` writes to `genie_cdp_customer`.</li></ul> |
| Docs | <ul><li>**ADR-025** (D1–D4), and refinements to ADR-018 (the Customer API's records, D6) and ADR-019 (the runtime roles).</li><li>`01-product.md`: K5 (D6).</li><li>`02-architecture.md`: the *Data* table.</li><li>`04-slices.md` and `00-status.md`: slice 5b, and app ordering for slice 13.</li><li>`apps/cdp/CONTEXT.md`: *Customer API*.</li><li>The handoff: the two migrate commands and the second queue worker.</li></ul> |

## Verification

- **CDP (Pest):** every existing test passes and asserts the same things. The new architecture tests. Each Customer API model's connection is `customer`, and no Customer API table exists in `genie_cdp`.
- **Transactions:** a POS event whose processing fails leaves no POS Order, Member or consent behind (the transaction is on `customer`); accepting a batch stores each event and its job together.
- **End to end:** `infra/fake-pos/fake_pos.py` passes every step against :8002 with both queue workers, and its rows land in `genie_cdp_customer`.
- **Browser (Playwright, Tenant 3):** the Member list, a profile with Visits, an edit and the PDPA export still work.
- **Setup:** `bin/setup` on an existing checkout creates the new databases and migrates both. On a dev database from before this slice, `migrate:fresh` on both and the seeder bring it back.
- **Baseline:** every count in the handoff's table is unchanged or better.

## Not in this slice

- The read classes the rest of the CDP uses (slice 8 adds the first: Member names for the preview).
- App ordering through the Customer API (D6; slice 13 or its own slice).
- Separate database credentials per runtime role, and deploying the `api` role on its own (ADR-019's roles; there is no deployment yet).
- Kafka, ClickHouse and an event collector (later phases; see [`handoff.md`](../handoff.md), *Later phases*).
- `raw_cdp` (slice 8 reads both databases).

## Result (2026-10-27)

Built as designed. Staff, POS and the fake POS see no change.

| Check | Result |
|---|---|
| CDP (Pest) | **160 pass** (154 before, plus 6 new): the architecture tests, which database each table is in and each model's connection, a failed POS event leaving nothing behind, and an accepted event and its job committing or rolling back together. That last test fails with `afterCommit` back in. Pint, `types:check` and `lint:check` clean. |
| End to end | `fake_pos.py` passes every step (run against :8012, because :8002 was the main checkout's CDP), with both queue workers. Its six events are processed, its rows are in `genie_cdp_customer`, and both `jobs` tables end empty. |
| Browser (Playwright, Tenant 3) | The Member list (202 Members and the consent counts), a profile with its Visit and consent history, an edit of Notes and the PDPA export all work, with no console errors. Both audit entries are in `genie_cdp_customer` with their user. |
| Setup | `bin/setup` on an existing checkout creates `genie_cdp_customer` and `genie_cdp_customer_testing`, adds `DB_CUSTOMER_DATABASE` to `.env` and migrates both; a second run changes nothing. `composer run migrate-fresh` and `MemberSeeder` rebuild a dev database from before the slice. |
| Baseline | genie-auth 73 and the portal 51 pass. Nothing in `packages/` changed. |

**How it came out:**
- **`CustomerModel` and `CustomerDatabase`** are the only ways into the `customer` connection. The architecture tests allow the `DB` facade in `App\Customer` only inside `CustomerDatabase`.
- **`Tenant` and `User` use `InCdpDatabase`.** Eloquent gives a related model without a connection of its own its parent's connection, so `$member->tenant` would otherwise query `genie_cdp_customer`.
- **Tests use `Tests\RefreshDatabases`,** which migrates both databases fresh and wraps each test in a transaction on both connections.
- **Two Composer scripts:** `composer run migrate` (both connections, `--force`) and `composer run migrate-fresh`. `composer run dev` starts a worker for each queue connection.

**Follow-ups:**
- **Every checkout shares the dev databases.** A checkout from before this slice (such as `feature/dashboard`'s copy of `apps/cdp`) cannot run against a `genie_cdp` migrated after it, and the reverse. Run the CDP from one checkout at a time, or give a worktree its own `DB_DATABASE` and `DB_CUSTOMER_DATABASE`.
