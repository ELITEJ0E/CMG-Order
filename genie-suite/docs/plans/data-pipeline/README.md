# Data pipeline: product split, runner, tenancy and database roles

Branch `feat/pipeline-split`, one branch for the whole build, a commit (or a few) per step. Started 2026-11-27.

Design pages (read before building a step):
- [What the Dashboard and the CDP share](https://claude.ai/artifact/LvxuJSngqvFmp4CjZ2nEwJ): the product split, tenancy (pools and silos), scheduling, placement.
- [Who runs the pipeline](https://claude.ai/artifact/3PYWAtns4PYfJNYvHCB2zR): the runner. Written before the tenancy design, so it still shows one shared warehouse and run requests without a warehouse name.

## Decided (by the user, 2026-11-27)

- **Product split.** A dbt project each for the Dashboard and the CDP, and a shared macro package. Model and schema names don't change. Neither product reads a table the other builds.
- **Runner.** The pipeline's own service runs every load and build, from run requests in each warehouse's run queue (`genie_pipeline` until step 9). The installed products are configuration, so a CDP-only install needs no Dashboard.
- **Rebuild on deploy by fingerprint**, not by commit diff: a hash of a product's dbt project, the shared package, its load code and the lockfile. The Dashboard has no rebuild on deploy for now (its marts are incremental).
- **Tenancy.** Pooled databases with `tenant_id` kept; a silo for a Tenant that outgrows its pool; a dbt run is scoped to a database, never to a Tenant. `genie_analytics` is the first pool. The CDP's warehouse is one shared database.
- **Scheduling.** One global nightly trigger. Per-Tenant closing hours later.
- **Placement by warehouse name.** Each warehouse database has a name (`pool_1`, `silo_mk`). A Tenant's file says `warehouse = "pool_1"`. dlt resolves the name as a named destination (`[destination.<name>.credentials]`), dbt as a target. The Dashboard reads each Tenant's warehouse from the same files (the runner published it to `genie_pipeline` until step 9). No credentials in any table.
- **The CDP's warehouse moves** to its own database on the warehouse's server (not `cdp-postgres`, which holds personal data), before roles step 4. No `cdp_staging` schema.
- **Database roles**: one login per job, split by product, never per Tenant; owner and runtime logins for each app's own database; separate loader and transform logins per product; a read-only login for the AI gateway until it is removed. One password per server. Scripts by kind of database, re-run on every deploy in one transaction.
- **Benchmarking dropped.** No before-and-after timings.
- **No pipeline database, no pipeline logins** (2026-11-27, after step 8). Each warehouse holds its own run queue, in a schema `pipeline` (`pool_1`, `genie_cdp_warehouse`), and each Tenant's file (`warehouse = "pool_1"`) is the only placement: the Dashboard reads the files, as the runner does. `genie_pipeline` and `pipeline.placements` go. The runner signs in to each warehouse as its transform, and the Dashboard queues a Sync as `dashboard_reader`; `pipeline_runner` and `pipeline_requester` go (step 9, ADR-044 point 5).

## Steps

| # | Step | Depends on | Status |
|---|---|---|---|
| 1 | **Product split**: `data-pipeline/dbt/{dashboard,cdp,shared}`, `run_dbt(project, …)`, each project its own `target/` | none | done |
| 2 | **Roles, part 1**: `infra/postgres/` scripts (logins per server, grants per kind of database), `cdp_loader` renamed `cdp_source_reader`, Keycloak's own role, the CDP back on `cdp_reader`, owner and runtime logins for the apps' own databases, the deploy re-runs grants with `psql -1` | none | done |
| 3 | **The CDP's warehouse move** to `genie_cdp_warehouse`, with `cdp_raw_loader` and `cdp_transform` | 1 | done |
| 4 | **Roles, part 2**: `dashboard_reader` (and the AI gateway's login) through dbt `grants:`; `dashboard_raw_loader` and `dashboard_transform` take over `genie_analytics`' schemas | 1, 3 | done |
| 5 | **The runner**: `genie_pipeline` (`runs`), the runner service and image, the nightly trigger, a timeout per run and a stuck-run check; the Dashboard's Sync inserts a run and reads progress; `RunSync`, `BuildBatchLayer`, the `data-sync` queue and `sync:tenants` go | 1 | done |
| 6 | **Rebuild on deploy by fingerprint**: the runner hashes each installed product's dbt project, the shared dbt package, its load code and the lockfiles at start (`runner/fingerprint.py`), records the hash on each run, and queues a rebuild of each product in `PIPELINE_REBUILD_ON_DEPLOY` (staging: `cdp`) whose hash differs from its last successful build's; the raw indexes the speed models read by are made by the load as the loader (`ingestion/raw_indexes.py`), and `public.create_raw_index` goes | 5 | done |
| 7 | **Named warehouses and placement**: `warehouse = "pool_1"` in each Tenant's file, every file checked before any load (`ingestion/tenant_config.py`); dlt named destinations (`[destination.pool_1.credentials]`) and pipeline names per Tenant (`hh_eios_hh`), the old names' state carried over once (`ingestion/destination.py`); dbt targets per name (`pool_1`, `cdp_warehouse`); `runs.warehouse`, both unique indexes by warehouse, a batch build per warehouse (nightly and deploy), `pipeline.placements` published at each start and nightly (`runner/placement.py`, migration `0003_warehouses`); the Dashboard's connection per warehouse (`warehouse_pool_1`), chosen by the Tenant's placement; staging runbook in `infra/staging/README.md` | 5, 6 | done |
| 8 | **Records**: ADR-002 (tenancy), ADR-003 ("Kept apart", "The CDP's step", Sync), a note against ADR-019, a new ADR for database roles (superseding `docs/plans/staging/db-roles-handoff.md`), `data-pipeline/README.md`, `infra/staging/README.md` | each step updates its own docs; this closes them | done |
| 9 | **The queue in each warehouse, placement from the files, no pipeline logins**: see "Step 9" below | 5, 6, 7 | done |

### Step 9: the queue in each warehouse, placement from the files

`genie_pipeline` never reached staging, so its migrations were rewritten, not migrated. As built:

- **Queue.** Each warehouse the runner serves has a schema `pipeline` (`runs`, `nightlies`, `schema_migrations`), owned by that warehouse's transform: `pool_1` (`dashboard_transform`) for the Dashboard's loads and batch builds, `genie_cdp_warehouse` (`cdp_transform`) for the CDP's builds. A run's warehouse is the database it is in: no `runs.warehouse`, no `placements`, no trigger. `runner/migrations/` starts again at `0001_runs`, with today's columns (`fingerprint` included). Same rules per warehouse: one active request per product, kind and Tenant, one run at a time. dbt never touches `pipeline`.
- **Which warehouses, and how the runner signs in.** The Dashboard's: those of the installed Tenants (`PIPELINE_TENANTS`, by their files); the CDP's: `cdp_warehouse` (`runner/warehouses.py`). The runner signs in to each as its transform, with the warehouse's dbt target (`DBT_POOL_1_*`, `DBT_CDP_WAREHOUSE_*`), which it renders from `dbt/profiles.yml` itself (jinja2; it still never imports dbt or dlt). `PIPELINE_DB_*` go.
- **The runner.** It migrates every warehouse it serves at start (and in `python -m runner migrate`, which was `prepare`), claims the oldest queued run across them, keeps each warehouse's housekeeping and nightly apart, and carries on when one warehouse can't be reached. It refuses a run for a product not installed, in a warehouse of another product, for a Tenant not installed, or for a Tenant whose file names another warehouse. The fingerprint check reads each warehouse's own runs. `request` puts a Tenant's run in its warehouse, the CDP's in its own, and a batch build in the `--warehouse` named; `status` merges the warehouses. It reads the Tenants' files once, at start.
- **Placement.** The Tenants' files are the one placement. The Dashboard reads `tenant_id` and `warehouse` from `data-pipeline/tenants/*.toml` (`TenantFilePlacements`, devium/toml; `TENANT_FILES_PATH`, by default the checkout's folder), in place of `PipelinePlacements`. Its image carries the folder (`/data-pipeline/tenants`), so a change of placement is a deploy. Checking the files stays the runner's (`ingestion/tenant_config.py`).
- **The Dashboard's Sync.** It queues and reads a Tenant's runs in the Tenant's warehouse over its existing connection (`warehouse_<name>`), as `dashboard_reader`: the insert runs in a `set transaction read write` transaction (the login is read-only by default) with a 5-second statement timeout. The `pipeline` connection and `PIPELINE_DB_*` go.
- **Logins and grants** (ADR-044 point 5). No pipeline logins: `roles/genie-postgres.sql` drops `pipeline_runner` and `pipeline_requester` where they exist. `warehouse.sql` makes `pipeline` the transform's like its other built schemas, gives `dashboard_reader` usage, `select` on `runs` and `insert` on its five columns (`product`, `kind`, `tenant_id`, `requested_by`, `requested_by_user`), and strips anything else any reader holds there; `0001_runs` grants the same when it runs after. `grants/pipeline.sql` and `app.sql` on `genie_pipeline` go.
- **Deploy.** `pipeline-prepare` is `pipeline-migrate` (`["migrate"]`, the runner's env from `x-pipeline-env`); `dashboard-migrate` and the runner wait for it. `dashboard-db-init` no longer creates `genie_pipeline`. Staging runbook: `infra/staging/README.md`, "Once: the deploy that adds the pipeline's runner…", rewritten for the state after !23's failed deploy (new keys in a file of their own, every compose command through `dc()`, the deploy is re-running the failed job).
- **Dev.** `bin/setup` creates `genie_analytics`, drops `genie_pipeline` and `genie_pipeline_testing`, grants the warehouses, migrates the queues and grants again. The runner's tests use databases of their own (`genie_runner_testing_{pool_1,silo_mk,cdp_warehouse}`); the Dashboard's migrate `pipeline` into its test database.

Verified (2026-11-30):

- Runner tests: 106 passed (`test_runner`, `test_fingerprint`, `test_destination`, across three test warehouses). Dashboard: `WarehousesTest`, `SyncTest`, `DataHorizonTest`, 23 passed.
- Dev: `genie_pipeline` and `genie_pipeline_testing` dropped. `roles/genie-postgres.sql` dropped both logins; its second run changed nothing (`pg_dumpall --globals-only`). `warehouse.sql` on `genie_analytics` and `genie_cdp_warehouse`, then `python -m runner migrate` (0001 in each), then `warehouse.sql` again, which moved the queue's tables to `dashboard_transform` (the dev pool_1 target signs in as `postgres`); a third run changed nothing (`pg_dump -s` of both).
- Logins: `dashboard_reader` selects `runs` and inserts the five columns; it can't insert `status`, update, delete, read `nightlies` or `schema_migrations`, create in `pipeline`, or connect to `genie_cdp_warehouse`. `ai_gateway_reader`, `cdp_reader` and both loaders: nothing in `pipeline`. Each transform owns its warehouse's `pipeline` (no object owned by anyone else) and can't connect to the other product's warehouse.
- An HH Sync (Tenant 3) through the runner, queued in `genie_analytics`' `pipeline.runs`: succeeded in 14 s; one new dlt load; `raw_hh_eios` 596,071 rows before and after, 0 rows sharing a primary key across its 33 tables; `core.fct_speed_orders` 701 rows for Tenant 3, 0 duplicate `order_key`. The Dashboard's `TenantSync::state(3)` read its finish time. A CDP build, queued in `genie_cdp_warehouse`' `pipeline.runs`: succeeded in 10 s. No MK run, no full Dashboard build.
- `docker compose config` on a scratch copy with every `.env.example` key stubbed: valid; no `PIPELINE_DB_*`, pipeline password, `genie_pipeline` or `pipeline-prepare` left; `pipeline-migrate` runs `migrate` with the DBT targets.
- Images: the Dashboard's carries `/data-pipeline/tenants/*.toml` at `TENANT_FILES_PATH`, devium/toml installed without dev packages, and places Tenants 1, 2, 3 in `pool_1` (404: none). The runner's runs as uid 10001 with no `dbt/.env`; its `migrate`, signed in as the transforms, found both dev warehouses' queues already at `0001` (migrated from the checkout just before), and created `pipeline` at `0001` in two databases without one. Both images removed.

Steps 2 to 8 reached main in !23; its staging deploy stopped at `docker compose config` (a pipeline password missing) with the old containers untouched. Step 9 goes to main in an MR of its own, and one runbook deploys both: `infra/staging/README.md`, "Once: the deploy that adds the pipeline's runner, the logins and the named warehouses". ADR-044 records the logins; ADR-002, ADR-003 and ADR-019 are revised for the rest.

## Follow-ups

One line each, with where it lives. Nothing here blocks the merge.

Before the first pool with real neighbours:
- **Two Tenants of one POS type in one warehouse**: the Dashboard's dbt project reads one raw schema per source type (`eios_raw_schema`), so only one Tenant's rows reach the marts; today MK and SB (`eios`, `mp_api`: SB's mock data never does). The runner logs a warning for each pair at every start. `data-pipeline/dbt/dashboard/dbt_project.yml`, `ingestion/tenant_config.py` (`same_source_type_warnings`).
- **No runbook for moving a Tenant**: copy its raw datasets with dlt's tables (`_dlt_pipeline_state`, `_dlt_loads`, `_dlt_version`), change its file, build both warehouses; its rows stay in the old pool's marts until a full refresh there. `data-pipeline/README.md`, "Warehouses and placement".
- **A warehouse's speed refresh covers every Tenant in it** (by decision: a dbt run is scoped to a database), so a Sync in a large pool rebuilds the open days of all of its Tenants. `sync/transform.py`, `refresh_speed_layer`.

Cleanup on staging, after the merge's runbook:
- **Remove the legacy dlt state carry-over** once every Tenant's sources have loaded under the new names on staging (the next morning's `carried dlt state` lines). `ingestion/destination.py`, `LEGACY_PIPELINE_NAMES` and `carry_over_state`.
- **Drop the old `ADB_USERNAME` login**, which owns nothing after the deploy (unless it is the server's superuser). `infra/staging/README.md`, the runbook's step 17; ADR-044, "Consequences".
- **The first staging deploy queues one CDP build** (no build has a fingerprint yet), a full load of the CDP into its new warehouse: the CDP has no marts until it ends. Expected, and in the runbook (step 10); nothing to change.

The build:
- **A CDP migration that only changes data doesn't rebuild the CDP's marts on deploy.** The fingerprint hashes what the load reads (`cdp/`), not the CDP's migrations, so a backfill or a change of what a column means leaves the marts stale until the nightly. After such a deploy, run `python -m runner request cdp build` on the runner. Adding `apps/cdp/database/` to the fingerprint would cover it, at the cost of a full CDP rebuild on every CDP migration. `runner/fingerprint.py`. (The parked `draft/sync-cdp` rebuilt on any `apps/cdp/database/` change; it and `chore/cdp-loader-grants` were deleted on 2026-11-27, with `b716c845` folded into step 2 and the trigger replaced by step 6.)
- **The AI gateway reads `pool_1` only**, through `DBT_*` set by the compose file; it is being retired (ADR-042), so it gets no routing. `ai-gateway/app/db.py`.
- **Until step 9 is on main, main's tests need `genie_pipeline_testing`**, which this branch's `bin/setup` drops (main's creates it again). Every checkout shares `genie_testing`, whose `pipeline` schema this branch's Dashboard tests migrate. `bin/setup`, `apps/dashboard/tests/Support/Pipeline.php`.
- **Old dev test databases `genie_testing_runner` and `genie_testing_warehouses`** (from steps 5 and 7) are unused; step 9 only revoked the dropped logins' grants there. Drop them when no checkout runs that code.
- **5 data-pipeline tests fail, on `main` (3bc72899) too**, so not from this build: `test_eios_fake_source::test_ort_product_rows_use_upper_snake_columns`, `test_eios_source::test_dimension_table_configs_use_boh_database_keys` (an extra `SupplierInventory: boh`), and three in `test_reshape_hh_order_members` (`test_golden_identified_share_for_fixture_seed`, `test_golden_visit_band_mix_for_fixture_seed`, `test_returning_members_can_land_in_silver_spend_band`). `data-pipeline/tests/`.
- **The dbt var `isolated_tenants` is unused** (ADR-002's isolated schemas, never built and now superseded by silos). `data-pipeline/dbt/dashboard/dbt_project.yml`.

Docs for the user to decide:
- **`docs/glossary-data-pipeline.md`**: its tenancy and state rows are updated, but it overlaps `data-pipeline/docs/CONTEXT.md` (the pipeline's glossary) and `apps/dashboard/CONTEXT.md`. Recommendation: move its live terms (OLTP and OLAP, the planes, Source grain, Surrogate key, Affected period, Freshness SLA, Source capability, Pool, Silo, Merge, Delete+insert) into `data-pipeline/docs/CONTEXT.md`, point ADR-004's link there, and archive the file.
- **`docs/data-orchestrator-comparison.md`**: history now (its Baseline A was built, then replaced by the runner), linked from ADR-003. Recommendation: keep it, as the only record of why there is no orchestrator and when to adopt one (its §5); move it to `docs/research/` or similar if the repo has a place for history.
- **Root docs outside this branch's reach** (`CLAUDE.md`, `AGENTS.md`, `CONTEXT-MAP.md`, the apps' `CONTEXT.md`): their data-pipeline lines predate the runner and the dbt split; suggested text is in step 8's report.

## Facts checked before the build

- dbt: 47 CDP models, 170 Dashboard models. Nothing upstream of `tag:cdp` lies outside it; no Dashboard model reads a CDP one. 59 of 301 dbt files are the CDP's (`models/cdp`, `tests/cdp`).
- The Dashboard writes nothing to the warehouse: `BatchWatermark` and `DimPerformanceTarget` are dbt models; the app's raw `analytics` queries only select.
- 423 of the nightly build's 706 nodes read both MK's and Hungry House's sources (`fct_orders` and the like), so a Tenant can't be left out of today's build by dbt selection, only by a database without its rows.
- dlt named destinations resolve on the installed dlt 1.28.1.
- On this Mac, Homebrew made OpenSSL 4 the default (4 Nov), which ODBC Driver 18 can't load: a local Sync from SQL Server fails until the process gets `DYLD_LIBRARY_PATH=/opt/homebrew/opt/openssl@3/lib`. Staging (Debian) is unaffected.
