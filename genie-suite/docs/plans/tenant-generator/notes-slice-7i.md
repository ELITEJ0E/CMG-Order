# Slice 7i notes: Demo data tests

Map: [slice-7i-demo-data-tests.md](slice-7i-demo-data-tests.md). After a compaction, read this and the map before any
code. `dp/` = `data-pipeline/`.

## Build status (coordinator's build message, 2026-12-10)

Calls: the rule (a run failed at `demo data` built its data) in one runner place, `runner/work.py` `DEMO_DATA_STEP` +
`BUILT_ITS_DATA` (SQL condition), used by `deploy.py`; the CDP's `WarehouseSync::DEMO_DATA_STEP` points at it; the
`requested_by` skip dropped (every CDP build runs `demo data`); renames `check_demo_data` / `check_cdp_demo_data`.
Constraints while 7h builds: no edits to 7h's files (dbt/README.md, staging.md, bin/demo-tenant, dbt/dashboard seeds,
macros, genie.yml, …) until the coordinator says 7h is committed; no pipeline suite, test_runner.py or
test_fingerprint.py (shared test DBs) until 7h is done; CDP PHP tests only with `--parallel`.

**Done:** macro; both dbt_project.yml; 4 tests; transform.py (`DEMO_SELECTOR`, `DEMO_FRESHNESS_TESTS`,
`DEMO_ROWS_LISTED`, `TransformFailed.failed`, `invoke_dbt`, `check_demo_data`, `run_demo_data_tests`,
`demo_failure_rows` via `dbt show --select tag:demo`, `demo_tenant_name`, `describe_demo_failures`); cdp.py
(`--exclude tag:demo`, `check_cdp_demo_data`); work.py (table, rule docstring, constants, both kinds' step); deploy.py;
tests: test_sync.py, test_cdp_source.py, test_fingerprint.py (deploy rule), test_runner.py (3 work tests + SQL rule test +
nightly patch + credentials test's pending step), new test_demo_data_tests.py; CDP WarehouseSync + SyncTest; Dashboard
PipelineRun docblock; dp/README.md; infra/staging/README.md. Results: notes-slice-7i-output.txt.
**Left:** nothing (held-back docs done after 7h commit ba38d93e: dbt/README.md, staging.md, bin/demo-tenant, plan.md log); after 7h:
ran: whole pipeline suite 5 failed (HEAD's), 450 passed; BUILT_ITS_DATA made null-safe.
**Blocked:** the Dashboard's demo tests can't run on dev: dev's genie_analytics has no `core` schema or serving views
(run 9 batch_build failed 2026-12-07). Compiles; raw side checked read-only.

## Phase 1 plan (kept for reference; the build status above wins where they differ)

Phase 1 ran only `dbt ls` (cdp, `--resource-type test`), target and logs in the scratchpad
(`/private/tmp/claude-502/s/710157051063/scratchpad/dbt7i`). No build, run, test or show against dev.

## App-side finding (the coordinator's question)

**The Dashboard never shows a batch build to its users.** It reads `pipeline.runs` only through
`PipelineRun::syncsOf` (apps/dashboard/app/Models/PipelineRun.php:58-63: product `dashboard`, kind `sync`/`full_sync`,
`forTenant`, so `tenant_id = <id>`): the pill's shared state (`TenantSync::state`, app/Services/Sync/TenantSync.php:54-66,
shared at app/Http/Middleware/HandleInertiaRequests.php:88), `refreshedAt` (succeeded Syncs only, :69-76), the poll
(`find`, :84-87; app/Http/Controllers/SyncController.php:25-28). A batch build has `tenant_id` null: never matched. What
else reads the build's results reads what it wrote, not its status: the Watermark (app/Services/Dashboard/Watermark.php:18-24)
and the AI roster's cache key (`batch_watermark.refreshed_at`, app/Services/AiData/TenantRoster.php:90). `demo data`
runs after the watermark moved, so both move as on a passing night. No banner, admin page or Today's Brief reads runs
(grep of app/, resources/js, routes for `batch_build`, `pipeline.runs`, `nightly`). **Dashboard: nothing reaches users.**

**The CDP's map covers only half its exposure.** The pill follows *any* active CDP build, not only one its user asked
for: `WarehouseSync::state()` shares `activeRun()` (apps/cdp/app/Warehouse/WarehouseSync.php:65-86, :108-116: product
`cdp`, kind `build`, whoever asked), and the shared `createDataSync` follows a shared run it didn't start
(packages/ui/src/lib/data-sync.ts:88-98) and toasts "Unable to refresh the data" when it ends `failed` (:173-175;
apps/cdp/resources/js/sync.ts:37-39). So a CDP page open during the nightly's, a deploy's (runner/deploy.py:1-15,
staging rebuilds `cdp` on deploy, in the day) or `bin/demo-tenant up`'s build (`requested_by` `cli`) would toast; and
Sync Now joining one of those follows it (the map's "known edge"). Skipping the step for `requested_by = 'cdp'` misses
all of these.

**One more reader:** `runner/deploy.py:35-48` takes the last `status = 'succeeded'` build's fingerprint, so a CDP build
failed at `demo data` would be queued again at every runner start (the build itself was fine).

### Plan: one rule, in the readers

**Rule: a run that failed at step `demo data` built its data.** `demo data` is always a run's last step, so failing
there (`runs.step = 'demo data'`, which `Progress.fail` and `fail_stuck` both leave set) means every earlier step
succeeded. The run stays `failed` in the queue (the user's decision: operators, `runner status`, `request --wait`,
`bin/demo-tenant up` see it); a reader that tells a person whether the data refreshed, or decides whether data was
built, treats it as succeeded.

- `runner/work.py`: `DEMO_DATA_STEP = "demo data"`, and the rule in the module docstring (after "A run raises out of
  its work to fail").
- **CDP** `app/Warehouse/WarehouseSync.php`: `public const DEMO_DATA_STEP = 'demo data';` (comment: the runner's step,
  runner/work.py), and `toClient` reports `status = 'failed' and step = DEMO_DATA_STEP` as `succeeded` (step kept). Pill,
  poll and `refreshedAt` (FactsAsOf, which the build moved) then agree. Test in
  `apps/cdp/tests/Feature/Warehouse/SyncTest.php`: `WarehouseMarts::run('failed', ['step' => 'demo data'])` is answered
  `succeeded` by `/sync/runs/{id}` (the poll, which decides the toast); a run failed at `build` stays `failed`.
- **Dashboard**: no code; one sentence in `PipelineRun`'s docblock: it reads Tenants' Syncs only, so a batch build
  failed at `demo data` never reaches its users (the rule lives in runner/work.py). If it ever reads batch builds, it
  follows the same rule.
- **`runner/deploy.py`** `last_built_fingerprint`: `and (status = 'succeeded' or (status = 'failed' and step = %s))`
  with `DEMO_DATA_STEP`; docstring line. Test in test_runner.py (deploy section): a build failed at `demo data` with the
  current fingerprint queues nothing.
- **Drop the map's `requested_by` skip** (recommended): with the rule, a CDP Sync Now that fails at `demo data` shows
  as a refresh, so the skip buys nothing users see; dropping it removes `requested_by` on `Run`, `load_run`'s column and
  a branch in `cdp_build`, and makes every CDP build the same. Cost: a Sync Now runs two more tests (seconds), and on a
  warehouse with a stale Demo (dev today) each Sync Now records a failed run in the queue, which says why.
  If the coordinator keeps the skip as well, it is as mapped (`Run.requested_by: str | None = None`, `load_run` selects
  it, `cdp_build` plans `["load", "build"]` for `'cdp'`).
- plan.md's call "The CDP's Sync Now never runs the Demo data tests" becomes the rule (coordinator's edit).

## Naming deviation from the map

`test_demo_data` / `test_cdp_demo_data` would be collected by pytest as tests wherever a test module imports them
(`from sync.transform import test_demo_data`), and called with no warehouse. Named **`check_demo_data(warehouse)`**
(transform.py) and **`check_cdp_demo_data()`** (cdp.py).

## Files and changes

### `dp/dbt/shared/macros/demo_tenants.sql` (new)
`{% macro first_demo_tenant_id() %}{{ var('first_demo_tenant_id', 9001) }}{% endmacro %}`. Comment: a Demo Tenant is
one found in a project's raw data with `tenant_id >=` this; the default held here as `business_timezone()` holds its
own (a package var never reaches the projects); `--vars '{first_demo_tenant_id: ...}'` overrides it for one run; the
same number in `runner/work.py` `FIRST_DEMO_TENANT_ID`, `runner/migrations/0003_reset_tenant.sql`'s check, and the
Registry's `FIRST_TENANT_ID` (tools/tenant-generator/core/src/Registry/Registry.php); the parse test holds it to the
runner's.

### `dbt_project.yml`, both projects
```yaml
# The Demo data tests (tests/demo/): the batch build and the CDP's build exclude them and run them after,
# as the run's step `demo data` (sync/transform.py DEMO_SELECTOR), so a failure never holds back a watermark.
data_tests:
  dashboard:          # cdp: in the CDP's
    demo:
      +tags: ['demo']
```
Confirm with `dbt ls --select tag:demo` (2 per project) and `dbt ls --resource-type test --exclude batch_watermark
tag:demo` (none of them).

### The four tests (`tests/demo/`)
Each returns one row per problem, with `tenant_id`, the facts, and a `problem` text (worded in SQL beside the check, so
`dbt show --select <test>` by hand reads the same). Every Demo filter is `tenant_id >= {{ shared.first_demo_tenant_id() }}`.

1. **`dashboard/tests/demo/assert_demo_orders_reach_the_daily_marts.sql`**
   - `raw`: from `ref('stg_genie_raw_orders')`, Demo, by `tenant_id, business_date`: `count(*) as orders`,
     `count(*) filter (where payload ->> 'voided_at' is null) as completed_orders`, `(coalesce(sum(gross) filter
     (completed), 0) - coalesce(sum(coalesce(promotion_discount,0) + coalesce(voucher_discount,0)) filter (completed),
     0)) / 100 as net_sales` (each `cast(payload -> 'totals' ->> … as numeric)`).
   - `sales`: `ref('mart_serving_daily_sales_by_outlet')`, Demo, by Tenant and date: `sum(total_orders)`,
     `sum(net_sales)`. `voided`: `ref('mart_serving_daily_order_cancellations_by_outlet')`, Demo: `sum(cancel_refund_orders)`.
     `marts` = `sales full join voided using (tenant_id, business_date)`: orders = completed + voided (coalesced 0).
   - `raw full outer join marts using (tenant_id, business_date)`; row where any of orders, completed orders, net sales
     `is distinct from` (each side `coalesce(…, 0)`). Columns: tenant_id, business_date, raw_/mart_ orders,
     completed_orders, net_sales, `problem` = `format('on %s, raw has %s orders (%s completed, net sales %s), the marts
     %s (%s, %s)', …)`.
2. **`dashboard/tests/demo/assert_demo_tenants_closed_yesterday.sql`**
   - `demo`: `stg_genie_raw_orders`, Demo, `max(business_date) as last_order_date` by Tenant.
   - left join `ref('batch_watermark')`; left join yesterday's `sum(total_orders)` from the serving sales view on
     `current_business_date() - 1`.
   - row where `closed_through_date is null or closed_through_date < yesterday or coalesce(orders, 0) = 0`. Columns:
     tenant_id, last_order_date, closed_through_date, yesterday, yesterday_orders, `problem` = `format('its orders end
     %s, closed through %s; yesterday, %s, has %s orders', …)`.
3. **`cdp/tests/demo/assert_demo_orders_reach_cdp_orders_daily.sql`**
   - `latest`: `source('cdp','pos_orders')`, `tenant_id::bigint >= first`, `row_number() over (partition by tenant_id,
     pos_order_id order by order_version desc, updated_at desc, id desc)` as stg_cdp__pos_orders.sql:38-44.
   - `raw`: latest = 1, `voided_at is null`, `business_date::date <= shared.cdp_as_of_date()`, by Tenant and date:
     `count(*)`, `coalesce(sum(gross::bigint), 0)`.
   - `mart`: `ref('cdp_orders_daily')`, Demo, `sum(orders)`, `sum(gross_sales)`. Full outer join; row where either
     differs (coalesced 0). `problem` = `format('on %s, raw has %s orders, gross %s sen; cdp_orders_daily %s, %s', …)`.
4. **`cdp/tests/demo/assert_demo_tenants_reach_the_as_of_date.sql`**
   - `demo`: raw `pos_orders`, Demo, `max(business_date::date) as last_order_date`; cross join `ref('cdp_refresh')`
     (`as_of_date`); left join `cdp_orders_daily` `sum(orders)` on that date. Row where it is 0 or missing. Columns:
     tenant_id, last_order_date, as_of_date, as_of_orders, `problem` = `format('its orders end %s; the CDP is as of %s,
     with %s of its orders that day', …)`.

No Demo found: every CTE is empty, no rows. A Demo's mart rows with no raw rows (a half-done reset) fail
source-to-target, rightly.

### `dp/sync/transform.py`
- `DEMO_SELECTOR = "tag:demo"` beside `SPEED_SELECTOR`, comment: the Demo data tests, run after the watermark.
- `TransformFailed` gains `failed: list[str]` (the failed nodes' unique IDs; `run_dbt` sets it); message unchanged.
- `build_batch_layer`: `build_warehouse(warehouse, ["--exclude", WATERMARK_MODEL, DEMO_SELECTOR])`; docstring names
  the step that follows.
- `check_demo_data(warehouse)` = `run_demo_data_tests("dashboard", warehouse)`.
- `run_demo_data_tests(project, target)`: `run_dbt(project, "test", ["--select", DEMO_SELECTOR], target=target)`; on
  TransformFailed with failed tests, `demo_failure_rows(project, target)` (one `dbt show --select tag:demo --limit 20`;
  `result.result.results[i].agate_table` per test name), then raises `TransformFailed(describe_demo_failures(...))
  from error`. If `show` itself fails, the first message plus "dbt show --select tag:demo for the rows".
- `describe_demo_failures(rows_by_test, target)`: one line per row, at most 5 per test then "and N more": `Demo Tenant
  9001 (kopitiam) in pool_1: <problem>.`; for the two freshness tests (by name, a frozenset) it ends `It is stale: run
  bin/demo-tenant up kopitiam (on staging, with --stack compose; infra/staging/README.md, "When a Demo data test
  failed").`; for source-to-target `A pipeline bug: the Demo's raw orders and its marts disagree.` Names: 
  `find_tenant_slug(id)` (ingestion/tenant_config.py:149), the Demo's name = slug with `-` for `_` (Registry names are
  `[a-z0-9-]`, RegistryEntry::slug); no file → `Demo Tenant 9001`.
  Dev's expected message (pool_1): `Demo Tenant 9001 (kopitiam) in pool_1: its orders end 2026-12-02, closed through
  2026-12-02; yesterday, 2026-12-09, has 0 orders. It is stale: run bin/demo-tenant up kopitiam (…)`.
  To confirm in the build: `dbt show --select <test>` runs a singular test's SQL (dbt 1.11's ShowTask is a CompileTask,
  any node), read-only.

### `dp/sync/cdp.py`
- `build_cdp_marts`: `run_dbt("cdp", "build", ["--exclude", DEMO_SELECTOR], target=WAREHOUSE)` (so `cdp reset_tenant`'s
  build and `python -m sync.cdp` skip them too; module docstring: the runner's run adds `demo data`).
- `check_cdp_demo_data()` = `run_demo_data_tests("cdp", WAREHOUSE)`.

### `dp/runner/work.py`
- Table (:7, :9): `build`, then `demo data` (the Demo data tests); `load`, `build`, then `demo data`.
- `DEMO_DATA_STEP = "demo data"`; the rule in the docstring.
- `dashboard_batch_build`: plan `["build", DEMO_DATA_STEP]`; `with progress.step(DEMO_DATA_STEP): check_demo_data(run.warehouse)`.
- `cdp_build`: plan `["load", "build", DEMO_DATA_STEP]`, then `check_cdp_demo_data()`.
- `cdp_reset_tenant`: unchanged (its build excludes them).
- `runs.py`: unchanged unless the skip is kept.

### `dp/runner/deploy.py`
As above (the rule); docstring sentence.

### Docs
- `dp/README.md`: rows :123, :125 (the step); "Batch build" :203: the exclude, then `demo data`
  (`dbt test --select tag:demo`), its failure fails the run with the watermark moved; the rule (apps treat it as built).
- `dp/dbt/README.md`: `first_demo_tenant_id()` in "What shared/ holds"; a "Demo data tests" paragraph: `tests/demo/`,
  `tag:demo`, excluded from both builds, run as `demo data`; by hand `dbt test --select tag:demo` / `dbt show --select
  <test>`; `--vars '{first_demo_tenant_id: 99999}'` to see them pass with no Demo.
- `bin/demo-tenant` :27, :617: "the pipeline's data tests (the nightly's `demo data` step)".
- `infra/staging/README.md`: :928 the 03:00 line names `demo data` after each build; :1042 "Check it" adds
  `docker compose exec runner python -m runner status` (the nightly's `demo data` passed); new "### When a Demo data
  test failed" after :1046's section: `runner status` shows the run failed at `demo data` with the tests' lines; Hungry
  House's days closed anyway and the apps show the refresh as done; stale → "When the 02:30 run failed", then
  `bin/demo-tenant up kopitiam --stack compose` (batch-builds when 9001 is behind yesterday, so the tests run again);
  a disagreement → a pipeline bug: the lines name the dates, `docker compose logs runner` has the rest.
- `staging.md` :114-119 as built (per business date, yesterday, the step, the rule).
- `apps/dashboard/app/Models/PipelineRun.php` docblock sentence; `apps/cdp/app/Warehouse/WarehouseSync.php` (code).

## Tests

- `dp/tests/test_sync.py`: the batch build's exact commands (`--exclude batch_watermark tag:demo`);
  `check_demo_data` runs `test --select tag:demo`; a failed demo test's message from stand-in rows (patch
  `demo_failure_rows` and the name lookup): names Tenant 9001 (kopitiam), 2026-12-02, `bin/demo-tenant up kopitiam`;
  a source-to-target row says pipeline bug; more than 5 rows → "and N more"; `show` failing → the first message.
- `dp/tests/test_cdp_source.py:159-168`: `build` with `["--exclude", "tag:demo"]`; `check_cdp_demo_data`'s command.
- `dp/tests/test_runner.py`: batch build with `build_batch_layer` stand-in and `check_demo_data` raising →
  `("failed", "demo data", <error>)`, steps build succeeded / demo data failed, build called; `cdp build` the same
  (`load_cdp_raw` True, `build_cdp_marts` and `check_cdp_demo_data` stand-ins); the nightly end-to-end (:878-888) also
  patches `check_demo_data` (and `check_cdp_demo_data` if it runs the real cdp work: it doesn't, `record` stands in);
  deploy: a build failed at `demo data` counts as built, one failed at `build` doesn't.
- New `dp/tests/test_demo_data_tests.py` (parse as test_speed_layer_tables.py:64-77, both projects, tmp target):
  every test under `tests/demo/` has tag `demo`, no other has; ≥ 2 per project; each depends on macro
  `macro.shared.first_demo_tenant_id`; the macro's `var('first_demo_tenant_id', N)` default == `FIRST_DEMO_TENANT_ID`.
- CDP: `SyncTest.php` (above). Dashboard: none (no code).
- dbt, read-only, scratchpad target/logs: `dbt ls --select tag:demo` (4); `dbt ls --resource-type test --exclude
  batch_watermark tag:demo`; `dbt test --select tag:demo` on dev's `pool_1` and `cdp_warehouse` (source-to-target
  passes, freshness fails, message checked through `check_demo_data`/`check_cdp_demo_data` from Python, read-only) and
  with `--vars '{first_demo_tenant_id: 99999}'` (all pass). These only read (tests are selects; `dbt show` too); no
  `--store-failures`. Coordinator to confirm running them against dev in the build phase.
- Whole pipeline suite as 7d (5 HEAD failures expected), on the test databases, pg_stat_activity check first,
  `dp/docs/*.json` restored after. CDP `composer test` for SyncTest. Output in `notes-slice-7i-output.txt`.

## Known edges (for plan.md)

- Freshness is per warehouse, not per Demo: a stale Demo fails every build's `demo data` in its warehouse, so
  `bin/demo-tenant up` of another Demo there stops at its run ("The run … failed"), the message naming the stale one.
- One night late for a missed 02:30 run (map's finding, accepted).
- Cost: source-to-target reads every raw genie order (jsonb) of every Demo each night; seconds for kopitiam, more for
  kopitiam-chain (~1.8M orders): measure in the build if it lands here.
