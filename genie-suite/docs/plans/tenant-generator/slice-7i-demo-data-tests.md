# Slice 7i: Demo data tests

Part of [staging.md](staging.md) ("Data tests in the pipeline", :114-119; corrected here: per business date, not by
hour and channel, and yesterday, not today). Facts are in [staging-map-pipeline.md](staging-map-pipeline.md) §3. **The
user's decision (2026-12-10):** a failing Demo data test runs after the watermark moves and fails the run, so Hungry
House's days still close and a missed 02:30 run gets noticed. plan.md's slices table (7i) puts them in both dbt projects.
It comes after 7d and 7h (shares `runner/work.py`; per-date keys need no channel). `dp/` means `data-pipeline/`.

## What is there today

- **Batch build:** `dashboard_batch_build` (`dp/runner/work.py:178-187`) plans one step `build`, which calls
  `build_batch_layer` (`dp/sync/transform.py:103-113`): `dbt build --exclude batch_watermark`, then
  `dbt run --select batch_watermark tag:speed`. `run_dbt` (:51-83) raises `TransformFailed` naming the failed nodes.
  The CDP: `cdp_build` (work.py:190-201), steps `load`, `build` = `dbt build` (`dp/sync/cdp.py:43-46`); no watermark.
- **A failed step:** `Progress.step` (work.py:119-129) marks it failed and re-raises; `execute` (:552-564) returns the
  error; `child.py:42-45` calls `runs.fail` (runs.py:232). Done steps stay `succeeded`, later ones `pending`, and what
  dbt committed stays (the watermark is its own `dbt run`). So a last step that raises fails the run with the
  watermark moved. Test pattern: `test_a_failed_step_fails_the_run_with_its_error` (dp/tests/test_runner.py:356-367).
- **Selection:** no `selectors.yml`, no tagged tests; `tag:speed` (models) is the only tag. `indirect_selection:
  cautious` (dashboard/dbt_project.yml:24-25, cdp/:23-24). **Checked:** `dbt ls --resource-type test --exclude
  batch_watermark` lists all 8 singular tests, `assert_serving_grains_agree` too (it reads views over the watermark):
  a new test runs in the first build call unless excluded. `cdp build` selects everything.
- **The Demo range:** unknown to dbt. 9001 is `FIRST_DEMO_TENANT_ID` (runner/work.py:46), migration 0003's check and
  `Registry::FIRST_TENANT_ID` (core Registry.php:31); in dbt only literals in unit tests (genie.yml:32).
- **Time:** `dbt/shared/macros/current_business_date.sql`: `business_timezone()` (:7-9, Asia/Kuala_Lumpur),
  `current_business_date()` (:20-23, `run_started_at`), `cdp_as_of_date()` (:35-41, yesterday). `fct_orders` closes
  days `< current_business_date()` (models/core/fct_orders.sql:37); `batch_watermark` = its `max(business_date)` per
  Tenant (models/core/batch_watermark.sql:18-23).
- **Genie raw:** `ref('stg_genie_raw_orders')` (ephemeral: `tenant_id, …, business_date, payload`) unions every
  `raw\_%\_genie.orders`, or is a typed empty select (macros/genie_raw.sql:46-64). One row per order (merge on
  `pos_order_id`, dp/genie/source.py:159-170); voided = `voided_at` set (stg_genie_orders.sql:54); money in sen.

## Requirement

1. **The Demo range in dbt:** a macro `shared.first_demo_tenant_id()` in a new `dbt/shared/macros/demo_tenants.sql`,
   `var('first_demo_tenant_id', 9001)`, as `business_timezone()` holds its default (a package var never reaches the
   projects). Its comment names the three other places. A Demo Tenant is one found in the raw data with
   `tenant_id >= shared.first_demo_tenant_id()`: no list, no seed; no Demo found means every test passes (Hungry
   House-only warehouses, `silo_mk`, a reset Demo).
2. **Tagging:** the tests live in `tests/demo/` of each project, tagged by folder in each `dbt_project.yml`
   (`data_tests: <project>: demo: +tags: ['demo']`), with a comment that the batch build excludes them and runs them
   after the watermark. Name a constant `DEMO_SELECTOR = "tag:demo"` in transform.py beside `SPEED_SELECTOR` (:20).
3. **Dashboard, source-to-target** (`dbt/dashboard/tests/demo/assert_demo_orders_reach_the_daily_marts.sql`): per
   Demo Tenant and `business_date`, from `stg_genie_raw_orders`: orders `count(*)`, completed orders (`voided_at` null),
   net sales of completed orders `(sum(gross) - sum(coalesce(promotion_discount,0) + coalesce(voucher_discount,0)))
   / 100` (exact numeric: sen are integers); full outer join the marts the Dashboard's headline figures read, the
   serving views (batch ≤ watermark ∪ speed after it):
   - `marts.mart_serving_daily_sales_by_outlet` (`sum(total_orders)`, `sum(net_sales)`): the Sales KPIs' Net Sales and
     Orders (`apps/dashboard/app/Services/Sales/SalesKpis.php:43-48`, `Models/Marts/DailySalesByOutlet.php:13`);
     `total_orders` counts completed orders only (macros/mart_rows/sales_rows.sql:21, macros/sales_measures.sql:9-10).
   - `marts.mart_serving_daily_order_cancellations_by_outlet` (`sum(cancel_refund_orders)`, the voided ones; genie has
     no other status): orders = completed + voided (macros/mart_rows/order_cancellation_rows.sql:19,25).
   Return a row per Tenant and date where any of the three differs (`is distinct from`, missing side as 0), with both
   sides' values. No period filter: raw keeps every loaded day, as the marts do. The test runs inside the batch build
   run, so no Sync can land raw rows between the speed refresh and it (one run per warehouse at a time).
4. **Dashboard, freshness** (`…/tests/demo/assert_demo_tenants_closed_yesterday.sql`): for each Demo Tenant in
   `stg_genie_raw_orders`, fail unless `batch_watermark.closed_through_date >= current_business_date() - 1` and
   `mart_serving_daily_sales_by_outlet` has `sum(total_orders) > 0` on `current_business_date() - 1`. Row: Tenant,
   its watermark, yesterday, yesterday's orders. Not "today": at 03:00 the genie load takes only orders completed by
   then (dp/genie/source.py:178-194) and the kopitiam opens at 08:00.
5. **CDP, source-to-target** (`dbt/cdp/tests/demo/assert_demo_orders_reach_cdp_orders_daily.sql`): from
   `source('cdp','pos_orders')` (raw, not staging), the latest `order_version` per `(tenant_id, pos_order_id)` (as
   `stg_cdp__pos_orders.sql:38-44`), Demo Tenants, `voided_at` null, `business_date <= shared.cdp_as_of_date()`:
   per Tenant and date `count(*)` and `sum(gross)`, against `cdp_orders_daily` `sum(orders)`, `sum(gross_sales)`
   (models/marts/cdp_orders_daily.sql:7-35; Member Trends, `apps/cdp/app/Warehouse/LifecycleHistory.php:24`). The CDP
   has no net sales mart: gross only.
6. **CDP, freshness** (`…/assert_demo_tenants_reach_the_as_of_date.sql`): each Demo Tenant in raw `pos_orders` has
   `cdp_orders_daily` rows on `cdp_refresh.as_of_date` (models/marts/cdp_refresh.sql:4, the date the CDP shows).
7. **The Dashboard's run:** `build_batch_layer` excludes them (`--exclude batch_watermark tag:demo`, one flag, two
   values; confirm with `dbt ls`), unchanged otherwise; a new `test_demo_data(warehouse)` runs
   `dbt test --select tag:demo`. `dashboard_batch_build` plans `["build", "demo data"]` and runs it in step
   `demo data` after `build`. In every warehouse (passes where there is no Demo).
8. **The CDP's run:** `build_cdp_marts` runs `dbt build --exclude tag:demo`; `cdp_build` plans
   `["load", "build", "demo data"]` with a `test_cdp_demo_data()` in `sync/cdp.py`. **Except a run the CDP app
   requested** (`requested_by = 'cdp'`, `apps/cdp/app/Warehouse/WarehouseSync.php:27`): Sync Now toasts "Unable to
   refresh the data" on a failed run (`apps/cdp/resources/js/sync.ts:37-39`), which a Hungry House user must not see
   for the Demo. That needs `requested_by` on `Run` (work.py:60-67) and in `load_run` (runs.py:172-183); such a run
   plans `["load", "build"]`. Known edge: Sync Now joining a queued nightly build follows that run. `cdp reset_tenant`
   (work.py:261-283) gets no step. `python -m sync.cdp` (cdp.py:57-64) stays build only.
9. **Docs:** work.py's table (:7, :9), dp/README.md's rows (:123, :125) and "Batch build" (:203); dbt/README.md
   (`tag:demo`); staging.md :114-119 as built; `bin/demo-tenant` :27, :617 name the nightly's `demo data` step.
   `infra/staging/README.md` "Demo Tenants": the 03:00 line (:927) and "Check it" (:1042) name the step; a new "When a
   Demo data test failed": `docker compose exec runner python -m runner status` shows the run failed at `demo data`,
   naming the tests; Hungry House's days closed anyway; freshness → "When the 02:30 run failed" (:1046), then `up`
   (it batch-builds when 9001 is behind yesterday, so the tests rerun); source-to-target → a pipeline bug, rows in
   `docker compose logs runner`.

## Finding for the coordinator (plan.md "Calls the build made")

A single missed 02:30 run is caught **one night late**: the files written the day before hold that whole day (anchor
today), so the next nightly still closes yesterday in both projects; the night after fails. Same-night detection needs
"the Demo has today's orders in `raw_cdp`" (the CDP holds today in full), which fails any CDP build before 02:30.

## Tests

- `dp/tests/test_sync.py` (:160-196): the exclude; `test_demo_data`'s command. `test_cdp_source.py:159-168`: new args.
- `test_runner.py`: `demo data` failing fails the run at that step with `build` succeeded and `build_batch_layer`
  called (stand-ins, as :1164-1173); `cdp build` the same, and a `cdp`-requested build without the step. The nightly
  end-to-end (:878-888) monkeypatches `build_batch_layer` only: patch `test_demo_data` too, or it runs dbt.
- A parse test (`dbt parse` as `test_speed_layer_tables.py:64-77`, both projects): every `tests/demo/` test has tag
  `demo` and no other test has; each project has at least two; the macro's default equals `FIRST_DEMO_TENANT_ID`.
- dbt, read-only, target and log paths in the scratchpad (dbt/AGENTS.md): `dbt ls --select tag:demo` (4 tests);
  `dbt ls --resource-type test --exclude batch_watermark tag:demo` (none of them); `dbt test --select tag:demo` on
  dev's `pool_1` and `cdp_warehouse` (dev's Demo ends 2026-12-02: source-to-target passes, freshness fails) and with
  `--vars '{first_demo_tenant_id: 99999}'` (all pass). Reads only; say so in the notes. Whole suite as 7d (5 HEAD
  failures). Output to `notes-slice-7i-output.txt`. No runs requested on dev.

## Out of scope

Hourly or channel keys (the PHP checks keep them on dev); Members' figures; dbt source freshness (genie raw is
discovered); a same-night check; any app change; `bin/demo-tenant check --stack compose` reading the step's outcome.

## Files

`dbt/shared/macros/demo_tenants.sql` (new); `dbt/{dashboard,cdp}/dbt_project.yml` and `tests/demo/*` (4 new);
`dp/sync/{transform,cdp}.py`; `dp/runner/{work,runs}.py`; `dp/tests/` (test_sync, test_cdp_source, test_runner, a
parse test); `dp/README.md`, `dbt/README.md`; `bin/demo-tenant` (comments); `infra/staging/README.md`; staging.md.

Keep `notes-slice-7i.md` beside this map. After a compaction, read it and this map before any code.
