---
name: dbt pipeline rethink
overview: Move all transform logic out of Laravel PHP into a layered dbt project (staging -> intermediate -> core -> marts) on the existing Postgres warehouse, with shared-schema multi-tenancy (tenant_id), incremental marts, and transaction-level drill-down served from dbt core tables.
todos:
  - id: dbt-setup
    content: "Configure dbt for Postgres: add profiles.yml/env, set core+marts schemas, restructure models into staging/intermediate/core/marts folders in dbt_project.yml"
    status: completed
  - id: raw-loader
    content: Refactor Laravel ingestion into a thin raw EL loader writing raw_<source>.* with data_source_id + ingested_at; ensure tenant attribution is resolvable via data_sources
    status: completed
  - id: staging-seeds
    content: Build staging views per source (eios orders/order_items/products/outlets); port value_maps from eios.php into dbt seeds + casting/rename logic
    status: completed
  - id: intermediate
    content: Build ephemeral intermediate models unioning sources into canonical schema and joining tenant_id via data_sources
    status: completed
  - id: core-models
    content: Build incremental core fct/dim models (fct_orders, fct_order_items, dim_outlets, dim_products) with tenant_id, mirroring current orders/order_items columns; add tests
    status: completed
  - id: marts
    content: Build incremental marts keyed by tenant_id+period (monthly/daily sales, menu performance) porting SQL from existing view migrations; delete+insert strategy
    status: completed
  - id: tenancy-hook
    content: Add generate_schema_name macro + isolated_tenants var to support routing specific tenants to their own schema later
    status: completed
  - id: dashboard-repoint
    content: Repoint Laravel dashboard Eloquent models/queries to dbt core+marts schemas; deprecate mart materialized-view migrations
    status: completed
  - id: drilldown
    content: Add read-only transaction drill-down endpoint/models reading fct_orders/fct_order_items filtered by tenant_id
    status: completed
isProject: false
---

# dbt Data Pipeline Rethink

## Goal

Replace Laravel PHP transforms ([config/ingestion/eios.php](backend-laravel/config/ingestion/eios.php) + materialized-view migrations) with a layered dbt project. Laravel keeps two jobs only: **land raw** into the warehouse, and **serve the dashboard** (incl. transaction drill-down) by reading dbt-produced tables.

## Target architecture

```mermaid
flowchart LR
  src["Source POS (EIOS, ...)"] -->|"Laravel EL loader"| raw["raw_eios.* (+ data_source_id, ingested_at)"]
  raw -->|"dbt views"| stg["staging: stg_eios_orders ..."]
  stg -->|"dbt ephemeral union + tenant join"| inter["intermediate: int_orders_canonical"]
  inter -->|"dbt incremental tables"| core["core: fct_orders / fct_order_items / dim_outlets / dim_products"]
  core -->|"dbt incremental, key tenant_id+date"| marts["marts: mart_monthly_sales_by_outlet ..."]
  core -->|"drill-down"| dash["Laravel dashboard"]
  marts --> dash
```

- **raw**: Laravel lands source tables into `raw_<source>` schema. Each raw row must carry `data_source_id` (and `ingested_at`) so dbt can resolve `tenant_id` via the existing `data_sources` -> `tenants` tables.
- **staging** (views, 1:1 source): rename/cast/value-map. Port the `value_maps` (order_status, channel, order_type) from [eios.php](backend-laravel/config/ingestion/eios.php) into dbt seeds + staging logic. Per source system, e.g. `stg_eios_orders`, `stg_eios_order_items`, `stg_eios_products`, `stg_eios_outlets`.
- **intermediate** (ephemeral): union all source-system staging into the canonical schema; join `data_sources` to attach `tenant_id`. e.g. `int_orders_canonical`, `int_order_items_canonical`.
- **core** (incremental tables, drill-down grain): `fct_orders`, `fct_order_items`, `dim_outlets`, `dim_products`. Carry `tenant_id`, `data_source_id`. Mirror the columns currently in [orders migration](backend-laravel/database/migrations/2026_06_09_000005_create_orders_table.php). Incremental on `ingested_at` watermark.
- **marts** (incremental, key `tenant_id`+period): `mart_monthly_sales_by_outlet`, `mart_daily_sales_by_outlet`, `mart_monthly_menu_performance_by_outlet`. Port SQL from existing view migrations (e.g. [mart_monthly_sales_by_outlet](backend-laravel/database/migrations/2026_06_10_032942_create_monthly_sales_by_outlet_view.php)).

## Multi-tenancy (shared + isolation hook)

- Default: every model carries `tenant_id`; all dashboard queries filter on it (matches current [MonthlyMartQuery](backend-laravel/app/Services/Dashboard/MonthlyMartQuery.php)).
- Isolation hook for later: a `generate_schema_name` macro + dbt var `isolated_tenants` so specific tenants can be routed to their own schema/DB without restructuring models.

## Incremental refresh (solves "rebuild all tenants")

- core models: `materialized='incremental'`, `unique_key` on natural key, `is_incremental()` filter `ingested_at > (select max(ingested_at) ...)`.
- marts: `incremental_strategy='delete+insert'`, `unique_key=['tenant_id','outlet_id','period', ...]`. Recompute only the `(tenant_id, period)` partitions touched by new core rows -> other tenants untouched.

## Drill-down

- Dashboard reads `fct_orders` / `fct_order_items` directly (same Postgres). Add Laravel read-only Eloquent models / endpoint for single-transaction detail, filtered by `tenant_id`.

## Laravel-side changes

- Refactor ingestion to a thin EL loader: write source rows verbatim into `raw_<source>` with `data_source_id` + `ingested_at`. Retire the PHP mapping/transform in [eios.php](backend-laravel/config/ingestion/eios.php) (mappings move to dbt).
- Deprecate the mart materialized-view migrations; dashboard models repoint to dbt `core`/`marts` schemas.
- Orchestration: manual `dbt build` for now; leave a seam to trigger from the Laravel scheduler post-load later.

## Open follow-ups (defer)

- Per-tenant custom/"unstandardized" fields (parked by you).
- Concrete isolated-tenant routing + which warehouse/DB for isolation.
- Automated orchestration trigger.