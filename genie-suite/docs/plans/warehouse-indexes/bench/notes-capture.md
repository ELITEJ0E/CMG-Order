# Capture Dashboard SQL: notes

Task: capture the warehouse SQL each Dashboard data page sends (script capture_dashboard_sql.php -> dashboard-sql-<tenant>.jsonl),
and replay it (replay.py). Read-only on shared Postgres (localhost:54321, container genie-postgres). No commits.

## Facts found
- Warehouse connection: `warehouse_<name>` from WAREHOUSES + WAREHOUSE_<NAME>_* (config/database.php); only `pool_1` locally
  -> `warehouse_pool_1`, search_path core,marts. Tenant -> warehouse from data-pipeline/tenants/*.toml (TenantFilePlacements);
  9001 kopitiam and 3 hh both pool_1. ADB_* in .env is legacy.
- App DB: DB_CONNECTION=genie (postgres db `postgres`, schema genie). SESSION/CACHE/QUEUE drivers are `database` in .env:
  override to array/sync in the script so nothing is written.
- Tenant: DashboardFilters::resolveTenantId() = Auth::user()->tenant_id (local mode). An unsaved User with tenant_id works.
  CDP pages need dashboard.local_cdp (default true) in local mode (TenantPlan).
- Default period: last 28 days to BusinessDay::today() (Asia/KL), compare = previous 28 days. Long-form query
  startDate/endDate/compareStartDate/compareEndDate still accepted.
- My Dashboard (/) defers card figures: one Inertia::defer group per Area -> need partial reloads
  (X-Inertia, X-Inertia-Partial-Component, X-Inertia-Partial-Data).
- Inertia version: HandleInertiaRequests::version() -> manifest hash, null without a build.
- /api/ai/v1: AuthorizeAiDataGrant reads a DB grant by bearer -> bind a stand-in middleware setting an unsaved AiDataGrant.
  Cards go through the same CardResolver as My Dashboard. MaskToken is HMAC only (no writes).
- Measure pages: /sales/{SalesMeasure}, /operations/{OperationsMeasure}, /menu/{MenuMeasure}, /members/{MemberMeasure},
  /rewards/{RewardMeasure}; mixes /sales/{SalesMixLens->path()}.

## Done (2026-12-07)
- apps/dashboard: `composer install`, `.env` copied from the main checkout (gitignored). Nothing committed.
- capture_dashboard_sql.php: boots the app, read-only sessions (checked: `transaction_read_only` = on, else exit),
  SESSION/CACHE array, debug bar off, an unsaved User (id 0) of the Tenant, cold per request (Cache::flush, Once::flush,
  forgetScopedInstances). Inertia JSON visits + deferred groups + `preview` partials; /api/ai/v1 with a stand-in grant
  middleware (container binding of AuthorizeAiDataGrant). Variants default / 30d / month; `--today` freezes Carbon.
  Gotcha: bind a `request` before `$kernel->bootstrap()` (debug bar reads it) and before resolving the guard.
- replay.py: psycopg2 (the venv has no psycopg 3; both supported). Password from PGPASSWORD or data-pipeline/dbt/.env.
  Dedupes (SQL+bindings) by default; explain mode = EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) Execution Time.
- Captures: 9001 (today real, 2026-12-07): 7171 statements, 431 page captures, 0 failed.
  3 (`--today=2026-10-23`, its data ends then): 7328 statements, 437 captures, 0 failed.

## Findings
- Pages read `marts.mart_serving_*` VIEWS (batch mart JOIN core.batch_watermark UNION ALL a live aggregate of
  core.fct_speed_orders / fct_speed_order_items + dim_outlets/dim_products), never core.fct_orders/fct_order_items.
- Every page and every AI card request: `select distinct channel|order_type from mart_serving_monthly_sales_by_outlet
  where tenant_id = ?` (filter options, no date filter) -> tenant-wide read of the monthly mart + speed layer.
- Only SQL with no tenant_id: `core.dim_eios_value_aliases where map_type = ?` (global table, tiny).
- kopitiam 9001 has orders only in genie_analytics (no items/products/members/inventory): menu, members, rewards and
  inventory read empty, and its menu reads still seq-scan mart_daily_menu_performance_by_outlet (~60-130 ms each).
  No product -> no item detail / item preview for 9001.
- My Dashboard for a user without a saved layout = standard board: today, sales, outlets, menu areas only.
- Not covered: Excel export (POST, queues a job that writes), Sync (POST), Ask Beely chat (AI Engine; /ask redirects),
  Same-Store trend's `metric` partial reload, non-default filters (outlets/channels/order types), compare=year.
