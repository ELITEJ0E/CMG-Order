# ADR-002: Multi-Tenant Warehouse Topology

## Status

Accepted (2026-07-02). Revised 2026-11-27: a Tenant's data lives in a named warehouse database, a pool or a silo; `genie_analytics` is the first pool, `pool_1`; a dbt run is scoped to a database, never to a Tenant; the CDP's warehouse is a database of its own. This replaces the isolated schemas per Tenant and the Tenant as the unit of a dbt run; see "Pools and silos" below. Revised 2026-12-03: the `genie` source (Genie POS) lands per Tenant, in `raw_<slug>_genie`, and the Dashboard's genie staging reads every `raw_%_genie` schema; see "Raw landing". Revised 2026-12-14: the `genie` source reads the Genie POS's API (`/api/pipeline/v1`, client `data-pipeline`); see "Raw landing".

## Context

Genie Suite is a multi-tenant SaaS analytics platform. A **metadata database** stores tenant records, data-source connection configs, and ingestion state. A **warehouse** holds raw landing data and dbt-produced analytics tables (`staging` → `core` → `marts`).

*(Revised 2026-11-27: the data pipeline keeps no metadata in the Dashboard's database. Each Tenant's sources, their `data_source_id`s and its warehouse are in its file, `data-pipeline/tenants/*.toml`; connection secrets in dlt's secrets; runs in each warehouse's run queue, schema `pipeline` (in `genie_pipeline`, with the placements, until step 9 of the data pipeline's plan); dlt's ingestion state in each raw dataset. See "Control plane vs data plane".)*

We need a tenancy model that:

- Supports metadata DB and warehouse on **separate Postgres instances** (not required to co-locate forever).
- Uses **tenant** as the unit of dbt refresh. *(Revised 2026-11-27: the unit is a warehouse database; see "Pools and silos".)*
- Resolves `data_source_id` **dynamically** from metadata (not hardcoded in `sources.yml`). *(Revised 2026-11-27: from the Tenant's file; dlt stamps it on every raw row.)*
- Allows multiple source systems per tenant with **unique-key merge** (latest ingestion wins).
- Provides an **isolation escape hatch** for tenants that need dedicated schemas. *(Revised 2026-11-27: a database of their own, a silo.)*

## Decision

### Control plane vs data plane

| Plane | Workload role | Contents | Location |
|-------|---------------|----------|----------|
| **Control plane** | neither OLTP nor OLAP | `tenants`, `data_sources`, credentials, ingestion runs | Metadata DB (`genie` schema). May live on a separate Postgres instance from the warehouse. |
| **Data plane** | OLAP | `raw_*`, `staging`, `core`, `marts` | Warehouse Postgres. dbt connects here via `profiles.yml`. |

The tenant production systems that feed `raw_*` are the **OLTP** side; they are external source databases, accessed only by extract/load jobs (see ADR-003), never by interactive dashboards.

> **Logical vs physical separation.** The control plane (metadata) and the OLAP warehouse are **distinct logical roles even when they share one Postgres instance today**. The `genie` metadata schema and the `core`/`marts` warehouse schemas are currently co-located, but nothing in this design depends on that: the control plane answers *who / how to connect / what is allowed*, while the OLAP warehouse answers *what happened*. Keep application code, connections, and migrations from assuming they are the same database so the two can be split onto separate instances without a rewrite.

dbt reads tenant attribution from the metadata DB using `source('genie_source', 'data_sources')`. When metadata moves to a separate instance, expose it to dbt via **FDW**, **replicated read replica**, or a **runtime var** (`tenant_data_sources`) passed by the orchestrator.

*Revised 2026-11-27:* dbt reads no metadata. dlt stamps `tenant_id` and `data_source_id` on every raw row, from the Tenant's file (`data-pipeline/ingestion/lineage.py`, `tenant_config.py`), so neither `source('genie_source', 'data_sources')` nor `tenant_data_sources` is used, and the warehouse never needs to reach the metadata. What the table calls the control plane is now in several places: the Dashboard's `genie` schema keeps its own Tenants and data sources; the pipeline's Tenants, sources and warehouses are its Tenant files, its connection secrets are dlt's, and its runs are in each warehouse's run queue, schema `pipeline` (ADR-003, "Sync"; in `genie_pipeline`, with the placements, until step 9).

### Default tenancy: shared schema + `tenant_id`

*(Revised 2026-11-27: this is a pool, in the terms of "Pools and silos" below.)*

For most tenants, all analytics layers share global schemas:

```
raw_{source}.*     -- raw landing (rows carry data_source_id + ingested_at)
staging.*          -- views (per source system)
core.*             -- incremental facts/dims (tenant_id on every row)
marts.*            -- incremental aggregates (tenant_id on every row)
```

Dashboard and AI queries **must** filter `WHERE tenant_id = ?`. Row-level security (RLS) on `core.*` and `marts.*` is recommended before production.

### Isolated tenancy: schema suffix per tenant

*Superseded 2026-11-27 by "Pools and silos" below, and never built: `generate_schema_name` has no Tenant suffix, and the `isolated_tenants` var it would have read is unused.*

Tenants listed in `isolated_tenants` dbt var get dedicated schemas per layer:

```
staging_t{tenant_id}.*
core_t{tenant_id}.*
marts_t{tenant_id}.*
```

Routing is handled by `generate_schema_name` macro reading `target_tenant_id` + `isolated_tenants`. Model SQL stays identical; only the destination schema changes.

**Use isolation when:** *(still when a Tenant gets a silo)*

- Contract tier requires dedicated storage (enterprise).
- Data residency mandates physical separation.
- A tenant's volume risks noisy-neighbor impact on shared incremental merges.

**Do not isolate by default** — schema proliferation increases migration, monitoring, and dbt run coordination cost.

### Raw landing

- Default: shared `raw_{source}` schema; rows carry `data_source_id` (dynamic, from metadata at ingest time). *(Revised 2026-11-27: from the Tenant's file, with `tenant_id`.)*
- Optional for isolated tenants: `raw_{source}_t{tenant_id}` if raw data must not share a namespace. *(Superseded 2026-11-27: a silo is a database, with the same schema names.)*
- Remove static `data_source_id` from `sources.yml` meta once raw rows always carry the column. YAML meta becomes a dev-only fallback.

*Revised 2026-12-03 (decided by the user for the tenant generator's slice 3, [`docs/plans/tenant-generator/plan.md`](../plans/tenant-generator/plan.md), decision 2):* **Genie POS lands per Tenant**, in `raw_<slug>_genie` (the default dataset name of the Tenant's file, `data-pipeline/tenants/<slug>.toml`), not in one shared `raw_genie_pos`. The Dashboard's genie staging (`stg_genie_raw_orders` and `stg_genie_raw_outlets`, ephemeral) reads every `raw_%_genie` schema the transform can read, found when a model compiles (`data-pipeline/dbt/dashboard/macros/genie_raw.sql`): a new Tenant needs no var or source, only the read grant on its schema before its first build. Rows still carry `tenant_id` and `data_source_id`. The other source types keep one raw schema per type.

*Revised 2026-12-14 (POS slice B13, [`docs/plans/pos/slice-B13.md`](../plans/pos/slice-B13.md)):* **the `genie` source reads the Genie POS** through its read API for the data pipeline, `/api/pipeline/v1` (apps/pos), signed in as one Keycloak client, `data-pipeline`, for every Tenant (ADR-044), into the same `raw_<slug>_genie`: `orders`, `refunds`, `outlets`, `categories` and `items`, orders and refunds read per outlet after the POS's exact cursor, kept in dlt's state. A Demo Tenant's files are still read where the Tenant's file names them (`demo_directory`).

### Multi-source per tenant

Intermediate layer unions source-specific staging models into canonical ephemeral models. Core uses **merge** on natural keys (`order_key` includes `data_source_id`). When the same business entity could appear from two sources, latest `ingested_at` wins (merge upsert semantics).

### Pools and silos (revised 2026-11-27)

Decided by the user on 2026-11-27 and built in steps 3, 7 and 9 of [`docs/plans/data-pipeline/README.md`](../plans/data-pipeline/README.md).

1. **A Tenant's data lives in one warehouse database, a pool or a silo.** A pool holds many Tenants in the shared schemas above, every row keyed by `tenant_id`, as before. A silo is a database for one Tenant that outgrows its pool, with the same schemas and models. Isolation is by database, not by schema: model SQL, schema names and dbt selection stay as they are in both.
2. **`genie_analytics` is the first pool, `pool_1`.** Every Tenant is in it today.
3. **Placement by warehouse name.** Each warehouse database has a name (`pool_1`, `silo_mk`). A Tenant's file in the data pipeline says which (`warehouse = "pool_1"`), and every tool resolves the name with its own settings: dlt as a named destination (`[destination.pool_1.credentials]`), dbt as a target (`--target pool_1`), the Dashboard as a connection (`warehouse_pool_1`). The files are the one placement: the runner and the Dashboard both read them (the Dashboard's image carries them), and the Dashboard reads each Tenant's figures from the warehouse its file names, failing for a Tenant with none. *(Revised 2026-11-30: until step 9, the runner published the placements to `pipeline.placements` and the Dashboard read them there.)* No table holds credentials (`data-pipeline/README.md`, "Warehouses and placement").
4. **A dbt run is scoped to a database, never to a Tenant.** A Sync's speed refresh and the nightly batch build each build one warehouse, for every Tenant in it. 423 of the nightly build's 706 nodes read several Tenants' sources at once, so a Tenant can be left out of a build only by a database without its rows, not by dbt selection or a `target_tenant_id` var.
5. **The CDP's warehouse is its own database,** `genie_cdp_warehouse` (`cdp_warehouse`): one shared database for every CDP Tenant, apart from the Dashboard's pools (ADR-003, "The CDP's step").
6. **Logins are per product and job, never per Tenant** ([ADR-044](044-one-database-login-per-job.md)). Every Dashboard warehouse has the same loader, transform and readers.

Not solved yet, before the first pool with real neighbours (the plan's "Follow-ups"):
- Two Tenants on one POS type can't share a warehouse: the Dashboard's dbt project reads one raw schema per source type. The runner logs a warning for each such pair. *(Revised 2026-12-03: `genie` is the exception: its staging reads every Tenant's `raw_%_genie` schema, so no warning; see "Raw landing".)*
- Moving a Tenant to another warehouse has no runbook yet: its raw datasets and dlt's tables are copied, its file changed, and both warehouses built. Its rows stay in the old pool's marts until a full refresh there.
- A Sync's speed refresh in a large pool rebuilds the open days of every Tenant in it.

## Consequences

### Positive

- Metadata and warehouse can scale independently.
- Tenant-scoped dbt runs do not rebuild unrelated tenants' marts. *(Revised 2026-11-27: a run rebuilds every Tenant in its warehouse; a silo keeps a Tenant out of its neighbours' runs.)*
- Isolation is a config change (`isolated_tenants` + `target_tenant_id`), not a model rewrite. *(Revised 2026-11-27: a silo is a database and a name in each tool's settings; still no model rewrite.)*
- Schema names clearly express the data layer (`staging`, `core`, `marts`) in both shared and isolated modes. *(Revised 2026-11-27: in pools and silos alike.)*

### Negative

- Shared-schema tenants rely on application-level `tenant_id` filtering (RLS strongly recommended).
- Cross-tenant analytics (internal BI) requires explicit union across schemas or a separate internal mart. *(Revised 2026-11-27: across databases, once there is a silo or a second pool.)*
- FDW/replica setup needed if metadata DB is on a different host than the warehouse. *(Revised 2026-11-27: not needed: dbt reads no metadata.)*

## Related

- ADR-003: dbt refresh orchestration
- [ADR-044](044-one-database-login-per-job.md): one database login per job
- `data-pipeline/dbt/shared/macros/generate_schema_name.sql`
- `data-pipeline/tenants/*.toml` (`warehouse =`), `data-pipeline/ingestion/tenant_config.py`, `data-pipeline/runner/warehouses.py`, `apps/dashboard/app/Services/Warehouse/TenantFilePlacements.php`
- `apps/dashboard/app/Services/Warehouse/Warehouses.php`
