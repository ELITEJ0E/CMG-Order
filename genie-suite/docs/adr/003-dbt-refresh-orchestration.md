# ADR-003: dbt Refresh Orchestration

## Status

Accepted (2026-07-02). Revised 2026-10-14: source ingestion is dlt, not Laravel. Revised 2026-10-22: one Sync per Tenant (dlt, then dbt), run by a Laravel queue job; see "Sync" below. Revised 2026-10-22: batch and speed layers; a Sync refreshes only the Open Days and a nightly batch build closes the days that ended; see "Batch and speed layers" below. Revised 2026-10-27: the batch build has a second step, the CDP's, which loads `raw_cdp` and builds the CDP's marts; see "The CDP's step" below. Revised 2026-10-29: the Dashboard and the CDP are kept apart in dbt, with a test, and both CDP databases land in one `raw_cdp`; see "The CDP's step". Revised 2026-10-29 (CDP slice 11): `raw_cdp` adds what Campaign Results join, and loads every column as nullable; see "The CDP's step". Revised 2026-10-29 (CDP slice 12a): the CDP's step builds each Member's Lifecycle Stage history, and one intermediate model is a table; see "The CDP's step". Revised 2026-10-29 (CDP slice 12b): it also counts points and tier moves per Tenant and day; see "The CDP's step". Revised 2026-11-27 ([`docs/plans/data-pipeline/README.md`](../plans/data-pipeline/README.md)): a dbt project per product and the CDP's own warehouse; the pipeline's runner runs every load and build from run requests in `genie_pipeline`, in place of Laravel's jobs, and queues the nightly itself; each run works in one warehouse database, never for one Tenant (ADR-002); a deploy rebuilds a product whose fingerprint changed. See "Sync", "The CDP's step", "Rebuild on deploy" and "Scheduling". Revised 2026-11-30 (step 9 of the same plan): no `genie_pipeline`; each warehouse holds its own run queue, schema `pipeline`, and a Tenant's warehouse comes from its file; see "Run requests".

## Context

dbt transforms raw landing data through layered models:

```
staging (views) → intermediate (ephemeral) → core (incremental tables) → marts (incremental tables)
```

We need a refresh strategy that:

- Runs per **tenant**, not globally. *(Revised 2026-11-27: per warehouse database, ADR-002.)*
- Supports **daily mart freshness** (retroactive corrections to historical business dates are acceptable for now).
- Works with **dynamic `data_source_id`** from metadata.
- Aligns with ADR-002 schema topology (shared vs isolated).

## Decision

### Ingestion: dlt

Source extraction and raw landing are dlt tenant-source tasks in `data-pipeline` (`ingestion/run.py`, `--tenant <slug> --source <slug>`). dlt stamps `data_source_id` and `ingested_at` on every raw row. Raw load state is recorded when that task finishes.

Laravel does not extract, load, or schedule source ingestion. An earlier Artisan command loaded raw in a single PHP thread. It was too slow for the source volume, so it was replaced by dlt.

### Orchestration unit: tenant

Each dbt invocation is scoped to one tenant:

```bash
dbt build --vars '{"target_tenant_id": 42}'
```

The refresh orchestrator (Laravel scheduler / queue worker) does not load raw. After that tenant's dlt tasks have landed raw, it:

1. Invokes `dbt build` with `target_tenant_id=42`.
2. Records **transform refresh state** (`refreshed_at`) on the tenant sync record (see "Freshness state" below).

Tenants refresh independently. Tenant A's sync does not block Tenant B.

> **Not yet (2026-10-22):** dbt is not scoped per Tenant yet (see the checklist), so a Sync's transform builds the whole project. Until it is, see "Sync" for how Syncs are serialised.

*Superseded 2026-11-27:* a dbt run is scoped to a warehouse database, never to a Tenant (ADR-002, "Pools and silos"), so `target_tenant_id` will not be built. A Tenant is kept out of another's build by being in another database. Each run, not a Tenant's sync record, records its own state, in `pipeline.runs`.

### Sync

A **Sync** refreshes one Tenant end to end: each source's dlt task, in `tenants/<slug>.toml` order, into the Tenant's warehouse, then the speed layer refresh there (`dbt run --target <warehouse> -s tag:speed`, seconds; see "Batch and speed layers"). A manual Sync ingests only the tables the speed layer reads (for HH, 9 of 33); the nightly one, a `full_sync`, passes `--all-tables`, so the batch build sees every table. It is one Python process, `python -m sync --tenant-id <id>` in `data-pipeline/`, which reports `step_started`, `step_finished` and `failed` events as JSON lines on stdout (see `data-pipeline/README.md`).

*Revised 2026-11-27:* the data pipeline's own service, the **runner** (`data-pipeline/runner/`), runs it, and every other load and build. Until then the Dashboard did: its Sync button and nightly `sync:tenants` created a `sync_runs` row and queued `RunSync` on its `data-sync` queue, and `BuildBatchLayer` ran the batch build. Those are gone.

- **Run requests.** Anyone who wants a load or a build inserts a request into `pipeline.runs` in the warehouse it is for: each warehouse holds its own run queue, schema `pipeline`, which its transform owns. A Tenant's run goes to the warehouse its file names (ADR-002), the CDP's to `genie_cdp_warehouse`. The Dashboard's Sync button (`POST /sync`) inserts one over its warehouse connection, as `dashboard_reader`, which may name only the product, kind, Tenant and who asked, and read the runs ([ADR-044](044-one-database-login-per-job.md), point 5). The runner's own nightly and its rebuild on deploy are requesters too. *(Revised 2026-11-30: until step 9 of the data pipeline's plan, every run was in one database, `genie_pipeline`, with a trigger giving a Tenant's run its warehouse.)*
- **The runner** signs in to each warehouse it serves as that warehouse's transform and claims the requests one at a time, the oldest across the warehouses first (`select … for update skip locked`), runs each in a process of its own with the steps above, and records each step, the progress and any error on the run. The page polls `GET /sync/runs/{id}`, which reads the run, and reloads when it succeeds.
- **Installed products are configuration** (`PIPELINE_PRODUCTS`, `PIPELINE_TENANTS`): a run for a product or Tenant not installed is refused. So a CDP-only install runs the CDP's build with no Dashboard, which wasn't possible while the Dashboard ran the pipeline, and the Dashboard's image no longer carries the pipeline.

Concurrency:

| Rule | Enforced by | Why |
|------|-------------|-----|
| The same work is queued or running once: product, kind, Tenant and warehouse. A second request joins the first, and the Sync button follows a Tenant's nightly `full_sync` rather than queue beside it | Partial unique index `runs_one_active_request` | Two Syncs of one Tenant would race on the same dlt state and marts |
| One run at a time per product and warehouse | Partial unique index `runs_one_running_per_warehouse` | A warehouse's runs share its dbt target and raw datasets, so a Tenant's Sync waits for its warehouse's batch build. Two warehouses share nothing, and may run at once on two runners |

The global cap of one Sync at a time is lifted: dlt pipelines are named per Tenant (`<tenant>_<source>`, such as `hh_eios_hh`), and dbt runs per warehouse.

Failure handling: each run has a timeout (`PIPELINE_TIMEOUTS`, 1800 s unless set), past which the runner stops its process and fails it. A run whose heartbeat stops for 2 minutes (its runner died) is failed by the next runner to look. A queued run is given up after 6 hours. Stopping the runner fails the run in progress, which is not retried. The error text stays on the server; the page shows a generic toast.

The orchestrator choice (a job shelling out vs Dagster, Prefect and others) is compared in `docs/data-orchestrator-comparison.md`, written while the Dashboard still ran the Syncs.

### Freshness state: raw load vs transform refresh

Freshness is **two separate facts**, and the control plane must track both:

| State | Question it answers | Recorded when |
|-------|---------------------|---------------|
| **Raw load state** | How far has this source been extracted/loaded into raw landing? (e.g. loaded up to time X per `data_source_id`) | After the dlt tenant-source task completes (the run's `ingest:<source>` steps in `pipeline.runs`, each with its finish time) |
| **Transform refresh state** | When did dbt last rebuild `core`/`marts` from the loaded raw data? (e.g. refreshed at time Y) | Open Days: after the speed layer refresh (`finished_at` of the Tenant's latest succeeded Sync in `pipeline.runs`; the dashboard's "Updated" time). Closed Days: `batch_watermark` (the last Closed Day, and when it was built) |

Tracking a single "ingestion run succeeded" timestamp is not enough: it cannot distinguish *"loaded at source but not yet transformed"* from *"stale because the source itself has not been extracted recently."* A dashboard's freshness indicator needs both — source data is current up to X, and marts reflect that data as of Y.

This split also underpins the demand-vs-supply freshness model: a **Freshness SLA** (how fresh a dashboard must be) is only achievable if the underlying **source capability** (batch / incremental lookback / CDC) can keep raw load state current enough. Default to batch/incremental lookback; reserve CDC for the specific sources or tenants whose SLA justifies it.

### Incremental watermarks (core)

Core models (`fct_orders`, `fct_order_items`, `dim_*`) use `incremental_strategy: merge` on natural keys.

*The Tenant filters below were never built, and won't be (2026-11-27): a run is per warehouse database.*

Incremental filter scopes to the **target tenant's data sources**:

```sql
{% if is_incremental() %}
where ingested_at > (
    select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
    from {{ this }} as existing
    where existing.tenant_id = {{ var('target_tenant_id') }}
      and existing.data_source_id = orders.data_source_id
)
and orders.data_source_id in ({{ tenant_data_source_ids() }})
{% endif %}
```

(`tenant_data_source_ids()` is a macro that resolves IDs from metadata or a runtime var.)

### Batch and speed layers

Today's figures and history are kept apart, because an open business day keeps changing (refunds, voids, unvoids) and must not be summed into history until it ends. Decided in `docs/plans/dashboard/handoff-batch-speed-layers.md`.

| Layer | Holds | Refreshed | Models |
|---|---|---|---|
| Batch | Closed Days: `business_date <=` the Tenant's watermark | Nightly batch build | `fct_orders`, `fct_order_items` and every mart built from them (incremental, unchanged) |
| Speed | Open Days: `business_date >` the watermark | Every Sync | `fct_speed_orders`, `fct_speed_order_items` (tables, `tag:speed`) |
| Serving | Both, for "period to now" reads | On read | `mart_serving_<mart>`: one view per sales, payment method, cancellation, order lifecycle and menu mart (12, `UNION ALL`) |

- **Business date.** `current_business_date()` is the date in `var('business_timezone')` (Asia/Kuala_Lumpur) when the dbt invocation started, not Postgres `current_date` (UTC). `fct_orders` and `fct_order_items` keep only `business_date < current_business_date()`, so every mart built from them holds Closed Days only.
- **Watermark.** `batch_watermark` is each Tenant's newest day in `fct_orders`, not the wall clock: between midnight and the nightly build, yesterday stays an Open Day. The batch build (`sync/transform.py` `build_batch_layer`, the runner's `dashboard batch_build`, one per warehouse) runs `dbt build --target <warehouse> --exclude batch_watermark+`, the batch layer, and only if that passed, `dbt build -s batch_watermark+`: the watermark and all that reads it, the speed tables and the serving views, with their tests (*revised 2026-11-27*: the CDP's models are another project, so nothing excludes them). A failed batch model or test leaves the watermark, and the speed layer keeps covering the days not closed. *Revised 2026-12-14*: the first build used to exclude only `batch_watermark`, so it built the speed tables and serving views too, which read the watermark; a warehouse without one (a new one, or a dev warehouse whose `core` was dropped) failed there every night and never reached the step that makes it. The speed and serving tests now run after the watermark moved, on what readers will see; their failure fails the run but cannot hold back closed days, which the serving views keep disjoint either way.
- **One definition per mart.** Each mart's select is a macro (`macros/mart_rows/`) called twice: by the batch mart over `fct_orders` / `fct_order_items` (`batch_orders`, `batch_order_items` in `macros/layers.sql`), and by its serving view over the speed tables. A serving view is the batch mart's rows plus those speed rows, matched by column name (`serving_rows`), so the two cannot drift apart. `assert_serving_grains_agree` checks that each family's daily, hourly and monthly views add up the same per Tenant and month.
- **Disjoint by construction.** The serving views apply the watermark when read, so batch and speed rows never overlap, even between the watermark advancing and the speed tables' refresh. Monthly marts can't be cut by day, so they carry `built_through_date` (the newest day their build read) and the monthly serving views take speed days only after the Tenant's latest one. A month still open then has a batch row and a speed row per key: readers sum.
- **Closing a day.** The fact tables pick up orders ingested after their newest row, or on a day newer than any they hold. Marts rebuild the days whose `fct_orders.ingested_at` is after their last refresh; dlt's lookback ingests the last days' orders again on every run, so the nightly ingest stamps the closing day. `assert_daily_sales_closes_every_fct_orders_day` fails the build if a closed day did not reach the daily sales mart (and so holds the watermark). Moving the `txn_order` cursor to `updated_at` must revisit this.
- **No view over a rebuilt relation.** dbt replaces a table or view by dropping the old one with `CASCADE`, which drops every view reading it. So the serving views read only tables updated in place: incremental marts, and the speed tables and `batch_watermark`, which are recomputed in full but replaced in place (`replace_rows_in_place`). A view over a staging view or over another of these views would disappear during the nightly build.
- **Why the speed layer is tables.** Views straight over raw took 2.9 s per query for one Tenant and two days (MK's 2.2M raw orders are scanned for every Tenant, and HH aggregates every line ever sold before filtering by day). The tables cost two small dbt models per Sync (about 1 s together), and reads over them take milliseconds.
- **Keeping the speed refresh fast.** The speed models read raw from a literal floor (`speed_floor()`, the earliest watermark), which Postgres matches to date indexes on the raw tables. dlt doesn't make them: the load does, as the loader that owns the tables, right after each load (`ingestion/raw_indexes.py`; *changed 2026-11-27*, they were the speed models' pre-hooks). They switch JIT off: raw views' row estimates run to millions, and compiling for them cost 2-3 s on a query that reads a few thousand rows. A per-Tenant watermark join alone can't be pushed into the raw scans.

Accepted trade-off: a late change to a Closed Day (a refund or unvoid of a past day's order) reaches the batch layer at the next nightly build, not on Sync.

### The CDP's step

The CDP's marts are built by a step of their own, apart from the Dashboard's batch build (CDP slice 8a, [`slices/08-segments.md`](../plans/customer-data-platform/archive/midfi-build/slices/08-segments.md)). *Revised 2026-11-27:* it is a run of its own, `cdp build`, in the CDP's own warehouse database, `genie_cdp_warehouse` (`cdp_warehouse`), and no longer a step of `python -m sync.batch`, which is gone:

| Run | Warehouse | Steps | Queued by |
|---|---|---|---|
| `dashboard batch_build` | each Dashboard warehouse with Tenants | `build`: the batch layer and watermark, above | the nightly |
| `cdp build` | `cdp_warehouse` | `load`: dlt loads `raw_cdp` from the CDP's databases; then `build`: `dbt build` over the CDP's project (`dbt/cdp`) | the nightly, after the Dashboard's; a deploy that changed its fingerprint |

`cdp build` fails at `load` without `[sources.cdp.<database>.credentials]` in `.dlt/secrets.toml`, and the runner refuses it where `cdp` is not an installed product (a Dashboard deployed without the CDP).

- **Independent.** A CDP failure never holds back the Dashboard's watermark, and the reverse: they are separate runs, in separate databases.
- **Every Tenant at once.** `raw_cdp` is one load for every CDP Tenant, with `tenant_id` on each row; CDP Tenants are not Dashboard data sources, so it is not an entry in a `tenants/<slug>.toml`. Its pipeline is `cdp_pipeline`: `members` and `pos_orders` merge on `id` with `updated_at` as the cursor and a one-hour lookback; `member_consents`, `point_entries` and `member_tier_changes` append on `id`; the open `point_lots` are replaced at each load (they have no `updated_at`). *Added 2026-10-27 (CDP slice 8c):* the Segment membership history comes from the CDP's own database (`genie_cdp`): `segment_runs` append on `id`, and `segment_memberships` merge on `id` with `updated_at`. Both databases need credentials; with only one, the step fails rather than skipping the CDP's marts. *Added 2026-10-29 (CDP slice 11):* for Campaign Results, `voucher_issues`, `sms_messages` (Broadcasts' only), `broadcasts` and `automation_runs` append on `id`; `member_vouchers` merge with `issued_at` as the cursor; `reservations` (Vouchers' only), `sms_deliveries` (Members' only) and `cost_settings` merge on `updated_at`, which a trigger keeps on `sms_deliveries`, since Deliveries change in bulk. Every column loads as nullable (`_nullable_columns`), because a `NOT NULL` column added to a table already loaded could not be added to `raw_cdp` as `NOT NULL`; the CDP's own constraints still hold its data.
- **Rebuilt in full.** The CDP's marts (schema `cdp`) are tables built from `raw_cdp` alone, as of the last Closed Day (`current_business_date() - 1`, or the var `cdp_as_of_date`). They are small next to the Dashboard's marts, so they need no incremental logic, and dbt swaps each table in one transaction. Their columns are enforced dbt contracts, because the CDP's saved Segment rules name them. *Added 2026-10-29 (CDP slice 12a):* the customer analytics' marts replay each Member's Lifecycle Stage over time from their days visited (`cdp_member_stages`), and count from it per Tenant (`cdp_lifecycle_daily`, `cdp_stage_moves`, `cdp_join_cohorts`, from `cdp_tenant_history`'s first POS Order). The days visited, with the Usual Gap as of each, are `staging.int_cdp_visit_days`, the one intermediate model built as a table with an index: as a view, the planner re-ran the running median for every period. A scratch Tenant of 200,000 Members and 2,000,000 orders over two years built the whole step in 28 s. *Added 2026-10-29 (CDP slice 12b):* the loyalty analytics' `cdp_points_daily` (points earned, spent, expired and adjusted per Tenant and day, with the running outstanding, held to the profiles' balances by a data test) and `cdp_tier_moves` (Members by from-tier, to-tier and reason per day). With 2.18M points entries added to that scratch Tenant, the step took 36 s, most of it `cdp_member_profile` summing the ledger. *Added 2026-10-29 (CDP slice 12c):* `cdp_member_daily` has the Day Part (`day_part`, macro `cdp_day_part`, in `business_timezone`) in its grain, for Segment Compare. The figures each Segment run records for Compare stay in the CDP's database: `segment_runs` loads its listed columns only, and they aren't among them. *Added 2026-12-09 (CDP v1.1 gaps W20a):* `cdp_member_stages` is split in two. `cdp_member_stage_spans` holds the stage spans before they are merged, one per stage between two days visited, each with the day visited it follows (`visited_on`), and `cdp_member_stages` merges them as before, its rows unchanged. Recency's band drawer reads the spans for each Member's days quiet on any day; the merged stays have no last Visit, since a Visit while Active continues the same stay. It is a table like the other marts, up to four rows per day visited plus one per Member who never visited, rebuilt in full; reading the last Visit from `cdp_member_daily` at read time would scan every Visit of a band's Members, against `cdp_reader`'s 5-second timeout. *Added 2026-12-09 (CDP v1.1 gaps W20a2):* `cdp_member_tier_spans` holds each Member's spans on a tier, from `member_tier_changes`, which the CDP writes on every tier move, so a Member's tier on any day is the span covering it (Recency's band drawer counts a band's Members by tier on the period's last day). A day's last change gives its tier, in the order `cdp_member_profile` takes the latest, and a data test holds the spans on the as-of date to the profile's tier. One row per Member per day their tier changed, rebuilt in full like the other marts.
- **Its own roles** (*revised 2026-11-27*, [ADR-044](044-one-database-login-per-job.md)). dlt reads the CDP's databases as `cdp_source_reader` (it was `cdp_loader`), which has `select` on the listed columns only, so no personal column can be loaded by accident (ADR-022). It loads `raw_cdp` as `cdp_raw_loader`, and dbt builds as `cdp_transform`. The CDP reads the marts as `cdp_reader`: read-only, a 5-second statement timeout, and schema `cdp` only: `infra/postgres/grants/warehouse.sql` grants `usage` on the schema once (grants from models built in parallel collide), and dbt grants `select` on each mart at each build. The logins and grants are in `infra/postgres/`.
- **Kept apart** (*added 2026-10-29; revised 2026-11-27*). The Dashboard and the CDP are sold separately (CDP plan, P1). Each has its own dbt project, `data-pipeline/dbt/dashboard` and `data-pipeline/dbt/cdp`, with a shared macro package, `dbt/shared`, so neither can `ref` a model the other builds: the split enforces what the `cdp` tag and `test_dashboard_cdp_separation.py` did before, and both are gone. Each builds in its own warehouse with its own logins, and the runner, not the Dashboard, runs both. A Sync builds the Dashboard's `tag:speed` only.
- **Both CDP databases in one `raw_cdp`** (*added 2026-10-29*). The Customer API's (`genie_cdp_customer`) and the rest of the CDP's (`genie_cdp`) land together, because they are one product and the CDP's facts join them, such as a Campaign's audience with its deliveries, Vouchers and orders. ADR-025 keeps that join out of the CDP's code; the warehouse is where it belongs. Revisit with a `raw_cdp_customer` only if the Customer API becomes its own deployable.
- `python -m sync.cdp` runs the CDP's step alone, for development.

The CDP's build is one run for every CDP Tenant: its marts are not per Tenant, and its warehouse is one shared database (ADR-002).

### Rebuild on deploy (added 2026-11-27)

A deploy recreates the runner, and at each start it computes each installed product's **fingerprint**: a sha256 of the files its build is made from (its dbt project with `package-lock.yml`, the shared dbt package, its load code and `uv.lock`), by path relative to `data-pipeline/` and contents (`runner/fingerprint.py`). Each run records the fingerprint it ran with. For each product in `PIPELINE_REBUILD_ON_DEPLOY` whose fingerprint differs from its last successful build's, the start queues that build, `requested_by` `deploy`: the CDP's in `cdp_warehouse`, the Dashboard's `batch_build` in each warehouse. It merges with a build already queued or running.

- **By fingerprint, not by commit diff.** The runner's image holds the very files its runs use, so it hashes those, with no git history, and gets the same answer on any host or checkout. A deploy that changes nothing a build reads queues nothing, and a build that failed is queued again at the next start.
- **Staging rebuilds the CDP only.** Its marts are rebuilt in full, so a changed model shows at once. The Dashboard's marts are incremental: a batch build wouldn't rebuild them, so a change to one needs a full refresh by hand, or waits for the nightly to reach the days it covers.

### Mart refresh (daily)

Marts use `incremental_strategy: delete+insert` keyed on `(tenant_id, period, dimensions…)`.

For daily freshness:

- Recompute **affected periods** — `(tenant_id, business_date)` pairs where `fct_orders.ingested_at` exceeds the mart's `max(refreshed_at)`.
- Scope `affected_periods` CTE to `target_tenant_id`. *(Dropped 2026-11-27: a run is per warehouse database.)*
- Late-arriving rows (e.g. a VOID correction from 3 months ago) will retroactively update that day's mart row. This is acceptable at current maturity.

A full daily schedule per tenant is also valid at low scale:

```sql
-- alternative: recompute all dates for tenant in last N days
where business_date >= current_date - interval '7 days'
  and tenant_id = {{ var('target_tenant_id') }}
```

### Staging layer

Staging models are **views** — they require no incremental logic. On each `dbt run`, they reflect current raw data automatically. Tenant scoping happens upstream (raw load only writes that tenant's data sources) or via staging `WHERE data_source_id IN (...)` when raw is shared.

### Scheduling

*Revised 2026-11-27:* the runner queues the nightly, not the Dashboard's scheduler.

| Trigger | Action |
|---------|--------|
| Nightly | At `PIPELINE_NIGHTLY_AT` (03:00 Asia/Kuala_Lumpur), the runner queues, in each warehouse, a `full_sync` per installed Tenant there and its `batch_build` after them (runs go oldest first), and the CDP's `build` in the CDP's. Each night is queued once per warehouse, by one runner (each warehouse's `pipeline.nightlies`); a runner down at 03:00 queues it if back within 3 hours |
| Manual backfill | dlt backfill for the tenant-source (`tenant_pipeline.py --backfill-start …`), then a Sync or `python -m runner request dashboard batch_build --warehouse <name>` |
| On-demand (dashboard Sync button) | Queue a Sync for the signed-in Tenant: ingest, then the speed layer, in its warehouse |
| Deploy | The runner's start queues the builds of the products whose fingerprint changed (above) |

Batch marts refresh nightly; Open Days refresh on every Sync.

### Dynamic `data_source_id`

- **Ingest:** dlt stamps `data_source_id` on every raw row from metadata.
- **dbt sources.yml:** Remove hardcoded `meta.data_source_id`. `eios_metadata_columns` macro reads from the row column.
- **Intermediate:** Join `genie.data_sources` to resolve `tenant_id` (unchanged). *(Revised 2026-11-27: no join: dlt stamps `tenant_id` too, from the Tenant's file, `data-pipeline/ingestion/lineage.py`.)*

## Consequences

### Positive

- Tenant isolation at the job level — failures and runtime are per-tenant. *(Revised 2026-11-27: per warehouse database; a Tenant's Sync still fails alone, but its speed refresh covers its warehouse.)*
- Incremental core + partition-scoped marts avoid full rebuilds.
- Daily mart SLA is simple to reason about and monitor.

### Negative

- Requires `target_tenant_id` var plumbing in all incremental models (one-time macro refactor). *(Dropped 2026-11-27.)*
- Per-tenant dbt runs mean N invocations per schedule tick (mitigate with a job queue and concurrency limit). *(Revised 2026-11-27: one batch build per warehouse a night, and a speed refresh per Sync, each over every Tenant in the warehouse.)*
- Retroactive mart changes may surprise users until "as-of" snapshots are needed (defer).

## Implementation checklist

- [ ] ~~Add `target_tenant_id` var and `tenant_data_source_ids()` macro~~ (dropped 2026-11-27: a dbt run is scoped to a database)
- [ ] ~~Update core incremental filters to scope by tenant~~ (dropped 2026-11-27, as above)
- [ ] ~~Update mart `affected_periods` to scope by tenant~~ (dropped 2026-11-27, as above)
- [ ] ~~Wire `generate_schema_name` for `isolated_tenants` (ADR-002)~~ (dropped 2026-11-27: a silo is a database)
- [x] Laravel queue job runs a Tenant's Sync (dlt, then dbt): `RunSync`, on the `data-sync` connection (replaced 2026-11-27 by the runner)
- [x] Batch and speed layers: Sync refreshes Open Days only; the nightly batch build closes days
- [x] The CDP's step of the batch build: `raw_cdp` and the CDP's marts (CDP slice 8a); its own run and warehouse since 2026-11-27
- [ ] ~~Pass `target_tenant_id` from `python -m sync` to `dbt build` once the models read it~~ (dropped 2026-11-27)
- [x] Name dlt pipelines per Tenant, then lift the global one-Sync cap (2026-11-27: one run at a time per product and warehouse)
- [x] The runner runs every load and build from run requests, and queues the nightly (2026-11-27); the requests are in each warehouse's `pipeline` schema (2026-11-30)
- [x] Each warehouse holds its own run queue; no pipeline database or logins (2026-11-30)
- [x] Rebuild on deploy by fingerprint (2026-11-27)
- [ ] Remove static `data_source_id` from `eios_sources.yml`

## Related

- ADR-002: Multi-tenant warehouse topology
- ADR-024: Archive the CSV import flow
- [ADR-044](044-one-database-login-per-job.md): one database login per job
- `docs/data-orchestrator-comparison.md` (written before the runner; its Baseline A, a Sync run owned by Laravel, is what the runner replaced)
- `data-pipeline/runner/` (the runner, its migrations, the nightly, the fingerprint), `apps/dashboard/app/Services/Sync/` (the Sync button's requests)
- `data-pipeline/sync/transform.py`, `data-pipeline/sync/cdp.py`, `data-pipeline/cdp/`, `data-pipeline/dbt/dashboard/models/core/batch_watermark.sql`, `data-pipeline/dbt/dashboard/models/core/fct_speed_orders.sql`
- `data-pipeline/dbt/dashboard/models/core/fct_orders.sql`
- `data-pipeline/dbt/dashboard/models/marts/mart_daily_sales_by_outlet.sql`
