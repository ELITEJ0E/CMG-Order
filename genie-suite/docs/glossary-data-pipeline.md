# Data Pipeline Glossary

Terms used across the Genie Suite metadata DB, warehouse, and dbt project.

**Status (2026-11-27):** the rows on tenancy, attribution and load state are updated for named warehouses and the runner (ADR-002, "Pools and silos"; ADR-003, "Sync"). The data pipeline's own glossary is [`data-pipeline/docs/CONTEXT.md`](../data-pipeline/docs/CONTEXT.md); the Dashboard's Sync, Watermark, Warehouse and Placement are in [`apps/dashboard/CONTEXT.md`](../apps/dashboard/CONTEXT.md).

| Term | Definition |
|------|------------|
| **OLTP** | The transactional workload: tenant-owned production source systems (e.g. EIOS MSSQL POS). Row-oriented, latency-sensitive. Accessed only by extract/load jobs, never by interactive dashboards. |
| **OLAP** | The analytical workload: the warehouse + dbt output (`raw_*`, `staging`, `core`, `marts` on Postgres). Serves dashboard metrics, drilldowns, and AI/mart queries. Spans the data plane and transform plane below. |
| **Control plane** | What answers *who*, *how to connect*, and *what is allowed*; not an OLTP or OLAP query path. Not one database: the Dashboard's `genie` schema (its Tenants, data sources, dashboard scope), each Tenant's file in `data-pipeline/tenants/` (its sources, `data_source_id`s and warehouse), dlt's secrets (connections), and each warehouse's run queue (schema `pipeline`: runs), which sits in the warehouse but no model reads. |
| **Data plane** | Warehouse storage under the OLAP role: raw landing + dbt output (`staging`, `core`, `marts`). Answers *what happened*. |
| **Transform plane** | dbt projects (`data-pipeline/dbt/`: `dashboard`, `cdp`, and the `shared` macro package) under the OLAP role. Answers *make it analytic-shaped*. |
| **Tenant** | A customer organization. Owns one or more data sources. Primary scope for refresh jobs. |
| **Data source** | A tenant's connection to one source system instance (e.g. one EIOS POS database). Identified by `data_source_id`. |
| **Raw landing** | `raw_{source}.*` tables. Tabular sources: native source columns plus `data_source_id` and `ingested_at`. Document sources (API, document DB): source document key, lineage columns, and a complete source document payload. No business transforms. |
| **Tenant attribution** | `tenant_id` and `data_source_id` on every raw row, stamped by dlt from the Tenant's file (`ingestion/lineage.py`). No join to `genie.data_sources`. |
| **Canonical schema** | The normalized column set in intermediate/core models, independent of source-system naming. |
| **Source grain** | The true business/natural key: the composite of source identifiers that uniquely identifies a row in the source system (e.g. `(business_date, source_outlet_id, source_order_id)` per data source). |
| **Surrogate key** | A hash key built from `data_source_id` + the source grain (e.g. `order_key`). `data_source_id` leads the hash (ADR-004). Ensures cross-source uniqueness and is the merge/unique key in `core`. |
| **Affected period** | A `(tenant_id, business_date)` pair recomputed in marts after core rows change. |
| **Dashboard scope** | The control-plane-authorized set of `tenant_id`, data sources, outlets, and other dimensions a request may see. Authorized in the control plane; enforced as filters against the OLAP warehouse. |
| **Freshness SLA** | The demand-side requirement: how fresh a given dashboard/report must be (e.g. daily, hourly, near-real-time). Drives extraction cadence, not the reverse. |
| **Source capability** | The supply-side property of a data source: whether it can satisfy a freshness SLA via batch, incremental lookback, or CDC. A dashboard SLA cannot exceed the capability of its underlying sources. |
| **Raw load state** | How far a source has been extracted/loaded into raw landing (e.g. loaded up to time X). dlt's state, per pipeline (`<tenant>_<source>`), in the raw dataset's `_dlt_pipeline_state` and the runner's local copy. |
| **Transform refresh state** | When dbt last rebuilt `core`/`marts` from loaded raw data (e.g. refreshed at time Y): the runner's runs in `pipeline.runs`, and the batch layer's watermark (`core.batch_watermark`). Tracked separately from raw load state so a dashboard can tell "loaded but not yet transformed" from "stale at source". |
| **Pool** | A warehouse database holding many Tenants in the shared schemas (`raw_*`, `staging`, `core`, `marts`), every row keyed by `tenant_id`. `pool_1` today (ADR-002). |
| **Silo** | A warehouse database for one Tenant, with the same schemas and models as a pool. Replaces the isolated tenant (dedicated schemas per Tenant, `isolated_tenants`), which was never built. |
| **Incremental filter** | `max(ingested_at)` of a model's own rows (per `data_source_id`: the `watermark` CTE in the core facts), used to limit incremental processing to new/changed raw rows. Not the Dashboard's Watermark, the last Closed Day (`apps/dashboard/CONTEXT.md`). |
| **Source document** | One logical record from an API or document-database source, landed as a complete unit in raw (see ADR-007). |
| **Latest document state** | For document sources, raw holds the most recently received version per source document key, not full history. |
| **Merge** | dbt incremental strategy: upsert on `unique_key`; latest row wins. Used in core. |
| **Delete+insert** | dbt incremental strategy: delete matching keys then insert. Used in marts for partition refresh. |

## Layer map

The same schemas in every warehouse, a pool or a silo.

| Layer | Schema | Materialization |
|-------|--------|-----------------|
| Raw | `raw_<tenant>_<source>` (e.g. `raw_mk_eios`) | table (ELT) |
| Staging | `staging` | view |
| Intermediate | — (ephemeral CTE) | ephemeral |
| Core | `core` | incremental table |
| Marts | `marts` | incremental table |
