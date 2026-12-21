# Staging map: the pipeline side (run kinds, reset, data tests, mini program channel)

Exploration for [staging.md](staging.md), read 2026-12-10 at `cc09f387` (branch `feature/demo-tenants-staging`). Read
only; line numbers are this commit's. Paths are from the repo root; `dp/` is `data-pipeline/`.

## 0. Facts in staging.md / plan.md checked against the tree

Hold: both Dockerfiles `composer install --no-dev` (apps/cdp/Dockerfile:40,47; apps/dashboard/Dockerfile:39,46), the
core in `require-dev` (apps/cdp/composer.json:41, apps/dashboard/composer.json:51); `demo-kopitiam` in
infra/keycloak/realm-genie.json (3 hits), none in infra/staging/keycloak/realm-genie.json; empty `PIPELINE_TENANTS` =
every tenants/*.toml (dp/runner/settings.py:85-86, compose :35); `REPO_ROOT` is `/` in the image
(dp/genie/demo.py:31 `Path(__file__).resolve().parent.parent.parent`, code at `/data-pipeline`), so
`demo_directory = ".demo-tenants/kopitiam"` (dp/tenants/kopitiam.toml) reads `/.demo-tenants/kopitiam`; staging's dlt
loads pool_1 as `dashboard_raw_loader` (infra/docker/docker-compose.yml:190-193); DayOrders fixes `pos`; the genie map
has only `pos`.

No longer hold, or need correcting:
- **raw_cdp gained `pos_order_payments`** (CDP v1.1 gaps W6, after b6beaa40; dp/cdp/source.py, README). The CDP's
  `DemoTenantSeeder::WAREHOUSE_TABLES` (apps/cdp/database/seeders/DemoTenantSeeder.php:62) still lists
  `members, member_consents, pos_orders, pos_order_lines, segment_memberships`: today's reset leaves Tenant 9001's
  `raw_cdp.pos_order_payments` rows behind.
- **The CDP now queues builds itself** (migration dp/runner/migrations/0002_cdp_reader_queues_builds.sql; Sync Now,
  apps/cdp/app/Warehouse/WarehouseSync.php:115 filters `kind = build`). `cdp_reader` and `dashboard_reader` may insert
  any `(product, kind, tenant_id, …)`: they could queue a `reset_tenant` too. Only the table's check constraint stops a
  kind the runner has no work for.
- **The display-alias seeds of c54db588 are not in this tree.** No `seed_display_*` seed or `dim_display_aliases` model
  exists in dp/dbt/dashboard (git has no history of them; int_outlet_display_aliases.sql is ephemeral and keyless).
  They are stale tables in the dev warehouse from another branch's build. The text compare is still the robust choice
  for information_schema discovery, which sees whatever tables a warehouse holds.
- **"One transaction" for the Dashboard warehouse reset can't hold under ADR-044.** The transform owns
  `core`/`marts`/`staging`/`pipeline`; the loader owns every `raw_*` (infra/postgres/grants/warehouse.sql:11-12,80-83;
  ADR-044 point 3: "The loader can't write what dbt builds, and the transform can't write raw"). Deleting core rows and
  dropping `raw_<slug>_genie` takes two logins, so two transactions (and a file delete). Today's dev SQL is one
  transaction only because it runs as the superuser (bin/demo-tenant:37-47).
- **The raw schema grant on staging is already there.** warehouse.sql:128-133 sets, for every schema the loader makes,
  `alter default privileges for role dashboard_raw_loader grant usage on schemas / select on tables to
  dashboard_transform` (not `in schema`), and :134-142 grants existing `raw_*` schemas. dlt creates
  `raw_kopitiam_genie` as the loader on the first full_sync, so the transform reads it with no extra SQL. The four lines
  staging.md proposes for warehouse.sql are redundant there (dev needs them only because its pool_1 loader is
  `postgres`: dp/.dlt/secrets.toml `[destination.pool_1.credentials] username = "postgres"`; bin/demo-tenant:440-448).
- **Archetype changes are not detected.** `RegistryEntry::differencesFrom()` (tools/tenant-generator/core/src/Registry/
  RegistryEntry.php:73-90) compares archetype name, seed, days and fixed anchor, not `archetype.sha256`, and
  bin/demo-tenant's `files()` compares the same. Editing kopitiam.yaml (e.g. its `channel_mix`) and running `up` would
  "extend" with differing shared days.

## 1. Runner run kinds

**Definition and dispatch.** dp/runner/work.py:
- :30 `PRODUCTS = ("dashboard", "cdp")`; :32 `TENANT_KINDS = frozenset({"sync", "full_sync"})` (kinds that name a
  Tenant).
- :180-185 `KINDS: dict[tuple[str, str], Work] = {("dashboard","sync"): dashboard_sync, ("dashboard","full_sync"): …,
  ("dashboard","batch_build"): dashboard_batch_build, ("cdp","build"): cdp_build}`; `Work = Callable[[Run, Progress],
  None]` (:120). `execute()` :188-200 looks up `(run.product, run.kind)`, returns the error text or None.
- A work function plans and wraps steps: `progress.plan(["load","build"])`, `with progress.step("load"): …` (cdp_build
  :166-177); raise `WorkFailed(msg)` for a message meant for the reader. `Run(id, product, kind, tenant_id,
  timeout_seconds, warehouse)` (:35-43). dlt/dbt are imported inside the work function only
  (test :1028 asserts the runner never imports them).
- The module docstring table (:3-8) and dp/README.md "The runner" list the kinds: update both.

**The queue.** One per warehouse, `pipeline.runs` (dp/runner/migrations/0001_runs.sql):
- :41-46 `runs_product check (product in ('dashboard','cdp'))`; `runs_kind check ((product='dashboard' and kind in
  ('sync','full_sync','batch_build')) or (product='cdp' and kind='build'))`; `runs_tenant check ((kind in
  ('sync','full_sync')) = (tenant_id is not null))`. New kinds need **migration 0003** replacing `runs_kind` and
  `runs_tenant`; it is also the one place to enforce the guard against a reader's insert:
  `check (kind <> 'reset_tenant' or tenant_id >= 9001)`. dp/runner/db.py applies new numbered files.
- :61-62 `runs_one_active_request` unique on `(product, kind, tenant_id) nulls not distinct where status in
  ('queued','running')`: a second request joins. :66 `runs_one_running` unique on `(product) where status='running'`:
  one run per warehouse at a time, so a reset waits for any build or Sync in its warehouse (Hungry House's included).
- Apps filter by kind, so new kinds don't show as Syncs: apps/dashboard/app/Models/PipelineRun.php:34,58-63
  (`TENANT_KINDS = [sync, full_sync]`), WarehouseSync.php:115; dp/runner/deploy.py:35-48 filters `kind`.

**CLI** `python -m runner request PRODUCT KIND [--tenant-id] [--warehouse] [--wait]` (dp/runner/__main__.py:80-130):
- :85-88 kind must be in KINDS; :89-91 `--tenant-id` iff kind in TENANT_KINDS; :92-94 Tenant must be in
  `PIPELINE_TENANTS`; :95-97 no `--warehouse` for Tenant kinds or cdp.
- :100-103 routes: `if args.tenant_id is not None: name = placements[args.tenant_id]` **before** `elif product ==
  "cdp"`. A `cdp reset_tenant --tenant-id 9001` would go to pool_1: reorder so cdp always goes to `CDP_WAREHOUSE`.
- :114-118 `runs.request_run(cursor, product, kind, tenant_id=…, requested_by="cli", …)`; :120-128 `--wait` polls every
  5 s, prints `run N in W failed at step S: error`, exit 1 on failure. `argparse` choices come from KINDS (:154-155).
- dp/runner/runs.py:61-62 `request_run` raises `RequestRefused` on the same TENANT_KINDS rule.

**Refusals and settings.** dp/runner/service.py:149-162 `refusal(warehouse, product, tenant_id)`: a run with a Tenant
is refused unless the Tenant is installed and `placements[tenant_id] == warehouse.name`, so every Tenant run in
`cdp_warehouse` would be refused ("Tenant 9001 is in warehouse pool_1"): special-case product `cdp`. The callback
already receives the kind (:175-176 `reason(product, _kind, tenant_id)`), so a `< 9001` refusal fits there too.
dp/runner/settings.py:116-124 `parse_timeouts` accepts any kind in KINDS (so `PIPELINE_TIMEOUTS=reset_tenant=…`
works); default 1800 s (:38).

**Logins per job (ADR-044).** The run's process (dp/runner/child.py:29) signs in to the queue as the transform via the
dbt target (dp/runner/warehouses.py:94-126 `credentials(warehouse)`: DBT_<NAME>_* or dbt/.env; profiles.yml targets
`pool_1` → `dashboard_transform`, `cdp_warehouse` → `cdp_transform`). The loader is dlt's named destination:
dp/ingestion/destination.py:49-51 `warehouse_credentials(warehouse)` resolves `[destination.<name>.credentials]` /
`DESTINATION__<NAME>__CREDENTIALS__*`, :54-58 `warehouse_engine(warehouse)` "signed in as its loader". Staging sets
both in compose :190-200 (`dashboard_raw_loader`, `cdp_raw_loader`). So a run already holds both logins.

**dlt state.** In two places: the raw dataset (`_dlt_pipeline_state`, `_dlt_loads`, destination.py:40-41) and the local
pipelines dir. Pipeline name `<slug>_<source>` (dp/ingestion/tenant_config.py:77-81) → `kopitiam_genie`; CDP's is
`cdp_pipeline`. Local dir: `get_dlt_pipelines_dir()` (dlt 1.28.1) = `$DLT_DATA_DIR/pipelines`; staging
`DLT_DATA_DIR=/var/lib/dlt` on volume `dlt_state` (compose :185, :206-208, :655-657; Dockerfile :43-47, owned by user
`runner`); dev `~/.dlt/pipelines`. dlt offers `Pipeline.drop()` (dlt/pipeline/pipeline.py:382) to delete a local
pipeline's working dir; `shutil.rmtree` of `<pipelines>/kopitiam_genie` is the same.

**Run history.** The child records the fingerprint (child.py:35), each step via `Progress` → `runs.save_steps`
(runs.py:193-204), then `succeed`/`fail` (:217-239). Its row has `tenant_id`, so a reset that deletes "the Tenant's
runs" must say `and id <> %(run_id)s` (and refuse while another of the Tenant's runs is queued, as bin/demo-tenant:234-239
does). Nightly (dp/runner/nightly.py:57-64) queues `full_sync` per installed Tenant, then `batch_build`; CDP `build`.

**What `cdp reset_tenant` needs** (warehouse `cdp_warehouse`):
1. Step `delete`: as `cdp_raw_loader` (`warehouse_engine("cdp_warehouse")` or psycopg2 from
   `warehouse_credentials`), one transaction, `delete from raw_cdp.<t> where tenant_id = %s` for the tables the CDP's
   reset empties: members, member_consents, pos_orders, pos_order_lines, **pos_order_payments**, segment_memberships.
   Not every raw_cdp table: all 25 CdpTables carry `tenant_id`, but segment_runs, broadcasts and cost_settings are
   Tenant rows the CDP keeps, and their cursors would never reload them. The list moves from PHP (seeder :62) to Python;
   keep it beside `CDP_TABLES` in dp/cdp/source.py so a test can check every name is a CdpTable.
2. Step `build`: `sync.cdp.build_cdp_marts()` (dp/sync/cdp.py:43-46, `run_dbt("cdp","build",target=WAREHOUSE)`). No
   load step needed (the CDP's rows are already gone; a load would re-read nothing).

**What `dashboard reset_tenant` needs** (the Tenant's placed warehouse):
1. Step `delete` as the transform, one transaction: refuse if another run of the Tenant is queued/running; for every
   base table in `core`, `marts`, `staging` with a `tenant_id` column, `delete … where tenant_id::text = %s`
   (bin/demo-tenant:241-260, verbatim logic incl. `core.batch_watermark`, `core.fct_speed_orders`, the seed
   `staging.seed_performance_targets`); `delete from pipeline.runs where tenant_id = %s and id <> run.id`.
2. Step `raw` as the loader (`warehouse_engine(placement)`), one transaction: `drop schema if exists
   raw_<slug>_genie, raw_<slug>_genie_staging cascade` (dataset name from tenants/<slug>.toml `dataset_name`).
3. Step `dlt state`: remove `<pipelines dir>/<slug>_genie` (path checked to end in `/<slug>_genie`, as
   bin/demo-tenant:306).
Each step is idempotent, so a run that fails part-way is fixed by requesting it again. Guards: tenant_id ≥ 9001
(constraint, refusal, and in the work), and worth adding: every source in the Tenant's file is type `genie`
(tenant_config `DISCOVERED_SOURCE_TYPES`, :42-44), so no real Tenant can be reset even with a high ID.

**Tests.** dp/tests/test_runner.py (1046 lines) with helpers in dp/tests/queues.py (`connect_to`, `request`,
`run_row`, `statuses`, `target_env`; test DBs `genie_runner_testing_{pool_1,silo_mk,cdp_warehouse}` as the superuser)
and fixtures in dp/tests/conftest.py (`queues`, `pool`, `cdp`: schema `pipeline` dropped and migrated per test).
Extend: :198 `test_the_table_refuses_what_no_runner_can_run` (add `reset_tenant` with tenant 42 → CheckViolation),
:1019 `test_every_kind_the_table_allows_has_work` (the KINDS set), :854 `command_line` fixture + :885
(request routing: cdp Tenant run to cdp_warehouse), :468-513 refusal tests, :631 `as_reader` / :715 (a reader may
queue a reset ≥ 9001: decide whether to allow), :949-1017 work tests via monkeypatched `sync.*` and
`Progress(lambda …: True)`. The reset SQL itself can run against `genie_runner_testing_pool_1` with `core`/`marts`/raw
schemas made in the test. Caution: these test DB names are fixed, not per worktree (bin/test-databases does not cover
them), so two checkouts' pipeline tests collide. Run: `cd data-pipeline && uv run --extra dev pytest -q
tests/test_runner.py` (5 known HEAD failures elsewhere, notes-slice-3.md).

## 2. Today's reset (bin/demo-tenant, 527 lines)

Helpers: `psql_query` :37 and `psql_run` :40-48 (`docker exec genie-postgres psql -U postgres … -1`; dry run prints);
`run_in` :50-59; `request` :61-63 (`uv run python -m runner request "$@" --wait`). `preflight` :111-126 sets
`RAW=raw_${SLUG}_genie` (:122). Guard 3 `guard_no_active_run` :167-182 reads both queues as the superuser.

`reset_steps` :286-315, in order:
1. `php artisan demo-tenant:reset "$NAME"` in apps/cdp (:290).
2. `php artisan demo-tenant:reset "$NAME" --sql` (:294), checked to be only `^delete from raw_cdp\.[a-z_]+ where
   tenant_id = [0-9]+;$` (:295), run by `psql_run genie_cdp_warehouse` as the superuser (:298), then `request cdp
   build` (:299).
3. `psql_run genie_analytics "$(dashboard_reset_sql)"` (:302). `dashboard_reset_sql` :231-265: a `do` block raising if
   `pipeline.runs` has the Tenant queued/running (:234-239); a `do` loop over `information_schema.columns` join
   `.tables` where `column_name='tenant_id'`, `table_type='BASE TABLE'`, schema in core/marts/staging, `execute
   format('delete from %I.%I where tenant_id::text = %L', …)` with a notice per table (:243-260; the text compare is
   c54db588, for the display-alias tables); `delete from pipeline.runs where tenant_id = $TENANT_ID;` (:261); `drop
   schema if exists $RAW, ${RAW}_staging cascade;` (:263).
4. dlt's local folder: `dlt_state_dir` :268-273 asks dlt for `get_dlt_pipelines_dir()` and appends `${SLUG}_genie`;
   :305-314 checks the path and `rm -rf`.

The CDP's command: apps/cdp/app/DemoTenants/ResetDemoTenant.php: signature :20-23 (`{name}`, `--registry=`, `--sql`);
`--sql` prints `DemoTenantSeeder::warehouseResetStatements()` and resets nothing (:33-37); otherwise
`$seeder->resetTenant()` and a closing message telling the user to run the SQL as the superuser (:53-54). The seeder
(apps/cdp/database/seeders/DemoTenantSeeder.php): `APPEND_ONLY` :52 (point_entries, point_lot_spends,
member_moments: any 9001 row refuses the reset); `DEMO_TABLES` :55-60 deleted in one `CustomerDatabase::transaction`
(:118-121); then `segment_memberships` via `CurrentTenant::run` (:126), outside that transaction (genie_cdp, another
database); `warehouseResetSql`/`Statements` :130-143; `refuseUnlessAvailable` :150-158 (production, no core);
`refuseRealTenant` :160-165 (`< Registry::FIRST_TENANT_ID`).

**What moves.** Step 2's SQL and `request cdp build` → `request cdp reset_tenant --tenant-id $TENANT_ID`. Steps 3 and 4
→ `request dashboard reset_tenant --tenant-id $TENANT_ID`. Step 1 stays (in the `demo` container on staging).
Then removable: `--sql`, `warehouseResetSql`, `warehouseResetStatements`, `WAREHOUSE_TABLES` and the closing message
(:53-54) in the CDP; `dashboard_reset_sql`, `dlt_state_dir` in bin/demo-tenant; `reset_plan` :275-284 rewords items
2-4 as runs. **Dry run:** staging.md promises `--dry-run` prints every statement; a queued run can't be dry-run, so
either the runner exposes the statements (e.g. a `plan`/`--dry-run` on `request` that prints the work's SQL without
queuing) or the dry run prints only the request lines.

## 3. Data tests

**How tests run today.**
- Dashboard (dp/dbt/dashboard): singular tests in `tests/` (8 files, e.g. tests/assert_serving_grains_agree.sql, plain
  SQL returning failing rows, Jinja `ref()`s); generic tests under `tests:` in models/*/schema.yml (dbt_utils, e.g.
  models/marts/serving/schema.yml:18-31 `unique_combination_of_columns` on the hourly serving view); unit tests in
  model YAML (models/staging/genie.yml `unit_tests:`, inputs `format: sql`). dbt-core 1.11.11;
  `flags: indirect_selection: cautious` (dbt_project.yml).
- A Sync runs `dbt run --select tag:speed` (dp/sync/transform.py:95-100): **no tests**. The batch build
  (`dashboard batch_build`) runs `dbt build --exclude batch_watermark` then `dbt run --select batch_watermark
  tag:speed` (transform.py:103-113): every data and unit test runs in the first call, and any failure raises
  `TransformFailed`, so **the watermark does not advance for any Tenant in pool_1**. A Demo test failing there would
  hold back Hungry House's closed days.
- CDP (dp/dbt/cdp): 13 singular tests in `tests/`, unit tests in models/_cdp__unit_tests.yml, contracts enforced on
  marts; `cdp build` = `dbt build` (dp/sync/cdp.py:43-46). A failing test fails the run (marts built before it stay).
- No selectors.yml in either project.

**The hourly mart.** `marts.mart_hourly_sales_by_outlet` (models/marts/mart_hourly_sales_by_outlet.sql: incremental,
`delete+insert`, unique key `tenant_id, business_date, hour, outlet_id, channel, order_type`;
`sales_rows(batch_orders('hour'), 'hour')`). Columns (macros/mart_rows/sales_rows.sql:5-31, macros/layers.sql:24-33):
`business_date`, `hour` (`extract(hour from ordered_at)`), `tenant_id`, `outlet_id` (= `source_outlet_id`),
`outlet_name`, `channel`, `channel_display`, `order_type`, `order_type_display`, `gross_sales`, `amount_collected`,
`total_orders` (`count(*)` of completed orders only, `is_complete_order`), `net_sales`, `avg_order_value`,
`total_discounts`, `service_charge_amount`, `tax_amount`, `refreshed_at`. The Dashboard reads, and the check compares,
the view `marts.mart_serving_hourly_sales_by_outlet` (batch rows ≤ the watermark ∪ speed rows after it,
macros/layers.sql:148-159; apps/dashboard/app/Models/Marts/HourlySalesByOutlet.php:13).
Genie's hour: `ordered_at = business_date + time(local coalesce(placed_at, completed_at))`
(models/staging/stg_genie_orders.sql:43); status voided when `voided_at` is set (:54); channel and order type through
`map_genie_value` (:55-56).

**Discovery.** macros/genie_raw.sql: pattern `raw\_%\_genie` (:18-20, so `_staging` twins don't match);
`genie_raw_relations(table)` queries information_schema only `if execute` (:23-38); `genie_raw_union` falls back to a
typed `where false` select (:46-64). Ephemeral `stg_genie_raw_orders` / `_outlets` call it, so anything that refs them
(a singular test included) rediscovers at its own compile. With no genie schema, a test over them sees no rows.

**Where the two Dashboard tests go.** dp/dbt/dashboard/tests/, as singular tests over `ref('stg_genie_raw_orders')`
(columns `tenant_id, data_source_id, ingested_at, pos_order_id, business_date, payload`) and
`ref('mart_serving_hourly_sales_by_outlet')`:
- Source-to-target: from raw, `voided_at` null, key `(tenant_id, payload->>'outlet_id', business_date, extract(hour
  from (coalesce(placed_at, completed_at))::timestamptz at time zone shared.business_timezone()),
  map_genie_value(payload->>'channel','channel'))`, `count(*)`, full outer join the serving view's
  `sum(total_orders)` on the same key for the genie Tenants; fail rows where they differ. No period filter is needed
  (raw keeps every day it ever loaded, as the marts do); no cutoff either (raw holds exactly what was loaded).
- Freshness: every genie Tenant (or `tenant_id >= 9001`) has completed orders in raw with `business_date =
  shared.current_business_date() - 1`. **Not "today":** the nightly runs at 03:00, the genie load takes only orders
  completed by its run (dp/genie/source.py:178-194), and the kopitiam trades 08:00–22:00, so no Demo has today's
  orders at 03:00. Yesterday's are complete only if the 02:30 timer wrote files ending today.
- To keep a Demo failure from blocking pool_1's watermark: tag them `demo`, add `--exclude tag:demo` to the build in
  `build_batch_layer`, and a last step `dbt test --select tag:demo` after the watermark (the run still fails, visibly).
  Or `severity: warn` (never fails). Either is a change to dp/sync/transform.py:103-113 and `dashboard_batch_build`.

**How the PHP checks compare** (so the dbt tests match): core `Check\HourlyOrderCounts`
(tools/tenant-generator/core/src/Check/HourlyOrderCounts.php): completed orders only (:103), key
`"{outlet_id}|{business_date}|{hour}"` (:26-29) with outlet ID `GenieIds::outletId(name)` (:96-99), hour `G` of the
timestamp in its own offset (:109, :117-125); `byPlacedHour` = placed else completed, with an optional
`completedThrough` cutoff (:51-54); `byCompletedHour(reader, customersOnly, throughDate)` (:62-65). The Dashboard's
`demo-tenant:check` (apps/dashboard/app/Console/Commands/CheckDemoTenant.php:71-89): the serving view, `whereBetween
business_date` the manifest period, `sum(total_orders)` by outlet/date/hour (channels summed), cutoff = latest
`completed_at` in `core.fct_orders` ∪ `core.fct_speed_orders` (:114-122). The CDP's (apps/cdp/app/DemoTenants/
CheckDemoTenant.php:58-80): `pos_orders` not voided, hour of `completed_at at time zone BusinessDay::TIMEZONE`, period
filter; Ordering Habits: `cdp_member_orders_hourly.sum(member_orders)` against customers-only through
`FactsAsOf::latest()`.

**CDP side.** `raw_cdp.pos_orders` → `stg_cdp__pos_orders` (latest `order_version` per order) → `int_cdp_visits`
(Members' orders: `member_id` not null, `voided_at` null, `business_date <= shared.cdp_as_of_date()`, Member exists)
→ `cdp_member_orders_hourly` (tenant, business_date, outlet_id, `extract(hour from completed_at at time zone
business_timezone())::smallint as hour`, `member_orders`). Ordering Habits reads `cdp_member_orders_hourly`,
`cdp_member_order_gaps`, `cdp_order_items` (apps/cdp/app/Warehouse/OrderHabits.php:15-19) and `cdp_member_daily`
(MemberFacts::DAILY, app/Analytics/OrderingHabits.php:198-202,426). Tests go in dp/dbt/cdp/tests/: raw `pos_orders`
(latest version, Members', not voided, ≤ as-of) by tenant/outlet/date/hour against `cdp_member_orders_hourly`, and
optionally all orders by channel against `cdp_orders_daily`; freshness: `tenant_id >= 9001` has orders on
`cdp_as_of_date()`. Same `demo` tag and a step after `build` in `cdp_build` if they must not fail the marts build.

## 4. Mini program channel

**Generator core.**
- tools/tenant-generator/core/src/Generation/DayOrders.php:19 `private const CHANNEL = 'pos';` written at :114
  `'channel' => self::CHANNEL`. Per order (:70-77) the draws, in the stream `orders:{outlet_ref}:{date}`, are:
  `Draw::weighted(orderTypeMix)`, the basket, `Draw::chance(voidRate)`, `Draw::weighted(paymentMix)`,
  `numberBetween(completion)`. `COMPLETION` (:25) has only `dine_in` and `takeaway`.
- src/Archetype/Archetype.php:206 `channelMix: $business->mix('channel_mix', ['pos'])`: the only allowed key is
  `pos`; `channelMix()` :278-281 is read by nothing. Order types allowed: `['dine_in','takeaway']` (:123).
  `Node::mix()` (src/Archetype/Node.php:160-177): keys limited to the allowed list, each 0–1, sum 1.
- Draws available (src/Generation/Draw.php): `chance` :20-23, `weighted` :33-50 (skips weight ≤ 0), `biased`,
  `date`. Streams: src/Generation/RandomStreams.php:29-31 (`sha256("{seed}|{key}")`); Generator.php:57-59 draws
  `orders:{o}:{d}` then `customers:{o}:{d}`.
- **Byte safety.** A `Draw::weighted` on channel inside `order()` only when the mix has more than one channel above 0
  keeps every pos-only Archetype byte-identical (all five today: resources/archetypes/*.yaml:10 `channel_mix: { pos:
  1.0 }`). But inside the orders stream it shifts every later draw of the day, so turning the kopitiam multi-channel
  changes every order, and the Demo must be reset (the Registry check won't notice, §0). A separate stream
  `channels:{outlet_ref}:{date}` drawn in order sequence after the day is generated (as `customers:` is, Generator.php:59)
  changes only the `channel` field: no other byte moves, for any Archetype.
- Format: `channel` is any non-empty string (src/Format/Verification.php:293-297), format stays 0.1.
- Mini program and app orders in the fakes are `order_type: "pickup"` (infra/fake-pos/fake_mini_program.py:108-109,
  fake_mobile_app.py:96-97); the Archetype allows no `pickup`, and the genie map has none (`unknown`). Keeping the
  Demo's to dine_in/takeaway avoids both.

**CDP.** The seeder copies the file's channel: DemoTenantSeeder.php:357 `'channel' => $order['channel']`;
`pos_orders.channel` is `string(30)` (database/migrations/customer/2026_10_21_000001_create_pos_tables.php:63), no
enum. The CDP's values: `App\Customer\Loyalty\LoyaltyChannel` `pos`, `mini_program`, `app` (:14-16), `ofOrder()` maps
any other to `pos`; `DocumentPosEvents.php:104`, `Producer.php:22,36` (only the Mini Program Backend may send
`mini_program`). The CDP's dbt passes `channel` through as text (stg_cdp__pos_orders.sql:28).

**Dashboard.** dp/dbt/dashboard/macros/map_genie_value.sql:10-21: `channel: {'pos': 'pos'}`, order types `dine_in →
dinein`, `takeaway`, `delivery`; anything else `'unknown'` (:23-30). Canonical channel aliases are the EIOS seeds:
seeds/seed_eios_value_maps.csv (`MOBILE → mobile`, `POS → pos`, `KIOSK`, `QR`, `WEB`, …) and
seed_eios_hh_value_maps.csv (`Mini Program → mobile`); displays in seeds/seed_eios_value_displays.csv
(`mobile, Mini Program`; `pos, POS`; `web, Website`; no `app`). The Dashboard app names `mobile` the Mini Program
(apps/dashboard/app/Services/Members/MemberFunnel.php:28 `MINI_PROGRAM_CHANNEL = 'mobile'`). So `mini_program →
mobile` is a real value; **`app` has no canonical alias**: it needs a new alias (`app`) plus a display row
("Mobile App") in seed_eios_value_displays.csv (a seed, loaded by the batch build's `dbt build`; until then
`channel_display` is 'Unknown', int_orders_canonical.sql:174), or a mapping onto an existing one. The unit test
`genie_orders_unknown_values_and_voids` (models/staging/genie.yml:74-105) uses `mini_program` as its unmapped
example: change it to another value. Unknown channels still count in `total_orders` (sales_rows has no channel filter).

## Suggested slices

| # | Slice | Touches | Needs |
|---|---|---|---|
| A | Run-kind plumbing: migration 0003 (`runs_kind`, `runs_tenant`, `reset_tenant ⇒ tenant_id >= 9001`), Tenant-kind rule split from TENANT_KINDS, CLI routing of cdp Tenant runs, `Runner.refusal` for cdp and < 9001, stub works, tests | dp/runner/{work,__main__,service,runs}.py, migrations, test_runner.py | – |
| B | `cdp reset_tenant`: the raw_cdp table list beside CDP_TABLES (with pos_order_payments), delete as `cdp_raw_loader`, then `build_cdp_marts`; tests | dp/runner/work.py, dp/cdp/source.py, tests | A |
| C | `dashboard reset_tenant`: transform transaction (discovery, text compare, other runs), loader transaction (drop both raw schemas), dlt local state, genie-only guard; tests on the test DB | dp/runner/work.py (or dp/sync/reset.py), tests | A |
| D | bin/demo-tenant reset through the two runs; dry-run output; drop the CDP's `--sql`, `WAREHOUSE_TABLES`, closing message; README | bin/demo-tenant, apps/cdp ResetDemoTenant + seeder + DemoTenants tests | B, C |
| E | Mini program channel: Archetype allows `pos`/`mini_program`/`app`, a `channels:` stream, kopitiam's mix (user's call), core Pest (pos-only byte-identical, channel-only diff); Registry compares `archetype.sha256` | tools/tenant-generator/core | – |
| F | Dashboard map: `mini_program → mobile`, `app` per the user's call (+ display seed row), unit tests | dp/dbt/dashboard macros, seeds, genie.yml | – (lands with or before E's Demo) |
| G | Dashboard data tests (source-to-target, yesterday's freshness), tagged, and the batch build's after-watermark test step | dp/dbt/dashboard/tests, dp/sync/transform.py, work.py | – (F if channel keys) |
| H | CDP data tests and the same step in `cdp build` | dp/dbt/cdp/tests, work.py | – |

Parallel: A, E, F, G, H at once (A and G/H both touch work.py: G/H only `dashboard_batch_build`/`cdp_build`); then B ∥ C;
then D. Decisions for the user before E/F/G: the kopitiam's channel mix and a reset of the Demo; `app`'s canonical
alias; whether Demo tests may fail the nightly run (after the watermark) or only warn.
