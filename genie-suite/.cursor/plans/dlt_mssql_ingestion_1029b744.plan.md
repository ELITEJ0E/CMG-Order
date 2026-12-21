---
name: dlt mssql ingestion
overview: Build a dlt pipeline that lands EIOS MSSQL source tables into the Postgres raw_eios schema with merge (incremental) write disposition, stamping each row with a per-run data_source_id (bigint) and ingested_at (timestamptz), replacing the Laravel PHP BaseRawLoader as the EL stage feeding the existing dbt project. dlt uses its default naming normalization; the dbt layer will be updated separately to match.
todos:
  - id: deps
    content: Add dlt[postgres,sql_database], sqlalchemy, pyodbc (MSSQL ODBC), psycopg2-binary, and pytest to data-pipeline/pyproject.toml
    status: completed
  - id: secrets-config
    content: Configure .dlt/secrets.toml (MSSQL source + Postgres destination creds) and .dlt/config.toml (data_source_id, lookback, dataset_name=raw_eios)
    status: completed
  - id: source-factory
    content: Implement build_eios_source(data_source_id, ...) using sql_database with per-table primary_key, write_disposition=merge, incremental cursor on ORT_DATE/ODT_DATE for fact tables, full extract for dims
    status: completed
  - id: add-columns
    content: Add an add_map that stamps data_source_id (run constant) and ingested_at (run timestamp), with bigint/timestamptz column hints
    status: completed
  - id: pipeline-script
    content: Write eios_pipeline.py wiring the source to a postgres destination with dataset_name=raw_eios
    status: completed
  - id: unit-tests
    content: "Unit-test the source factory: primary keys, merge write disposition, incremental cursor, injected columns"
    status: completed
  - id: integration-test
    content: "Integration test: run pipeline twice to a duckdb destination; assert data_source_id + ingested_at present and merge dedups on primary key"
    status: completed
  - id: dbt-reenable
    content: Deferred (dbt changes happen later) - hand off dlt's normalized table/column names so dbt staging can be repointed and data_source_id/ingested_at passthroughs + tests re-enabled in a follow-up
    status: completed
  - id: verify
    content: Run the pipeline against a real/sample MSSQL and confirm raw_eios tables land with data_source_id + ingested_at; capture dlt's normalized table/column names for the later dbt update
    status: completed
isProject: false
---

## PRD: dlt MSSQL -> Postgres Raw Ingestion

Supersedes the obsolete [ingest_terminology_reset](.cursor/plans/ingest_terminology_reset_a924f00a.plan.md) PRD and the `raw-loader` todo in [dbt_pipeline_rethink](.cursor/plans/dbt_pipeline_rethink_7fa7fee7.plan.md): the EL stage moves from Laravel PHP to dlt.

## Problem Statement

The EL (extract-load) stage that lands EIOS POS data from MSSQL into the Postgres `raw_eios` schema is currently a hand-rolled Laravel PHP loader ([BaseRawLoader.php](backend-laravel/app/Services/Ingestion/BaseRawLoader.php)): it introspects MSSQL columns, maps types, drops+recreates the target table every run, and appends `data_source_id` + `ingested_at` per row. This is bespoke code to maintain, does full reloads only (no incremental), and lives in the application backend rather than the data pipeline. The user is standardizing the EL stage on dlt, which already exists as a workspace ([data-pipeline/pyproject.toml](data-pipeline/pyproject.toml)) but has no pipeline yet.

## Solution

A dlt pipeline in `data-pipeline/` that uses the `sql_database` source to read the four EIOS tables from the `source_eios` MSSQL database and load them into the Postgres `raw_eios` schema, with:

- `write_disposition='merge'` keyed on each table's source primary key (incremental upsert, not full reload).
- An incremental cursor on the date column for the high-volume fact tables so only the recent window is re-extracted, keeping `ingested_at` a meaningful watermark for dbt.
- Two added columns per row: `data_source_id` (bigint, per-run constant from config) and `ingested_at` (timestamptz, stamped at extract time).
- dlt's default naming normalization is used (no special identifier handling); the dbt staging layer will be updated separately to match the normalized table/column names dlt produces.

dlt's built-in `_dlt_load_id` column + `_dlt_loads` table cover per-load lineage, so no separate `data_ingestion_id` column is added. `data_source_id` remains the tenant/source-system lineage key that dbt joins on ([int_orders_canonical.sql](data-pipeline/dbt/models/intermediate/int_orders_canonical.sql)).

```mermaid
flowchart LR
  mssql["source_eios (MSSQL): ort_odr_order, ort_odt_orderdtl, MasterStore, ORT_PRODUCT"]
  mssql -->|"dlt sql_database (merge + incremental)"| pipe["eios dlt pipeline (+ data_source_id, ingested_at)"]
  pipe -->|"raw_eios.* (dlt-normalized identifiers)"| raw["Postgres raw_eios schema"]
  raw -->|"dbt build (staging updated later)"| core["dbt core / marts -> dashboard"]
```

## User Stories

1. As a data engineer, I want one dlt pipeline that lands all four EIOS source tables, so that EL is a single reproducible command instead of bespoke PHP.
2. As a data engineer, I want raw tables loaded with `write_disposition='merge'` on the source primary key, so that re-runs upsert instead of full-reloading.
3. As a data engineer, I want incremental extraction on the date column for `ort_odr_order` and `ort_odt_orderdtl`, so that only the recent window is pulled from MSSQL each run.
4. As a data engineer, I want small dimension tables (`MasterStore`, `ORT_PRODUCT`) fully re-extracted and merged each run, so that dimension edits are always reflected without cursor complexity.
5. As a dbt developer, I want every raw row to carry `data_source_id` (bigint), so that dbt can join `genie.data_sources` to attach `tenant_id`.
6. As a dbt developer, I want every raw row to carry `ingested_at` (timestamptz) refreshed only for newly extracted rows, so that the dbt incremental watermark (`fct_orders` `where ingested_at > max(ingested_at)`) stays efficient.
7. As a dbt developer, I want dlt's normalized table/column names documented after the first load, so that I can repoint the staging models (`stg_eios_orders`, etc.) to them in a later dbt update.
8. As an operator, I want `data_source_id` supplied as a per-run config/CLI value, so that the same pipeline code serves any EIOS data source by changing one parameter.
9. As an operator, I want MSSQL and Postgres credentials in dlt secrets/config (not in code), so that connections are managed like the rest of the workspace.
10. As a maintainer, I want unit tests on the source-builder seam, so that primary keys, write disposition, incremental cursor, and the injected columns are verified without a live DB.
11. As a maintainer, I want one integration test running the pipeline to a local duckdb destination across two runs, so that merge dedup and the two added columns are verified end to end.
12. As a maintainer, I want the redundant Laravel PHP raw loader path identified as superseded, so that follow-up cleanup is tracked (deletion itself out of scope here).

## Implementation Decisions

### New module: dlt pipeline (in `data-pipeline/`)
- A pipeline script (e.g. `eios_pipeline.py`) plus a thin `build_eios_source(data_source_id, ...)` factory that returns a configured dlt `sql_database` source. The factory is the primary test seam.
- Source: dlt `sql_database` (SQLAlchemy-based) against the `source_eios` MSSQL connection. Tables and keys mirror [config/ingestion/sources.php](backend-laravel/config/ingestion/sources.php):
  - `MasterStore` - primary_key `StoreID`; full extract + merge.
  - `ORT_PRODUCT` - primary_key `PRODUCT_ID`; full extract + merge.
  - `ort_odr_order` - primary_key (`ORT_DATE`,`ORT_STORE_ID`,`ORT_ORDER_ID`); incremental cursor on `ORT_DATE` with configurable lookback.
  - `ort_odt_orderdtl` - primary_key (`ODT_DATE`,`ODT_STORE_ID`,`ODT_ORDERID`,`ODT_SEQ`,`ODT_SEQ_SUB`); incremental cursor on `ODT_DATE` with configurable lookback.
- Destination: dlt `postgres`, `dataset_name='raw_eios'` (dlt creates/uses the `raw_eios` schema).
- Added columns via an `add_map` applied to each resource: `data_source_id` (per-run constant from config) and `ingested_at = pendulum.now('UTC')` captured once per run. Both declared in the resource `columns` hint as `bigint` and `timestamp` (timezone-aware) so dlt emits `bigint` / `timestamptz`.
- Naming: use dlt's default naming normalization (no custom convention). Source identifiers will be snake_cased/lowercased by dlt (`MasterStore` -> `master_store`, `ORT_PRODUCT` -> `ort_product`, `PRODUCT_ID` -> `product_id`, etc.). Capture the exact normalized names from the first load so the dbt staging layer can be repointed later. Aligning dbt to these names is deferred (the dbt layer is being changed separately).

### Config / secrets
- [data-pipeline/.dlt/secrets.toml](data-pipeline/.dlt/secrets.toml): source MSSQL credentials and destination Postgres credentials (keyed by pipeline/source/destination sections).
- [data-pipeline/.dlt/config.toml](data-pipeline/.dlt/config.toml): `data_source_id`, incremental lookback window, and dataset name.
- MSSQL connection string uses pyodbc with the Microsoft ODBC Driver (matching the Laravel `sqlsrv`/`source_eios` setup, [config/database.php](backend-laravel/config/database.php) lines 150-162).

### Dependencies ([data-pipeline/pyproject.toml](data-pipeline/pyproject.toml))
- Add postgres + sql_database support and an MSSQL driver: `dlt[postgres,sql_database]` (or equivalent), `sqlalchemy`, `pyodbc` (requires Microsoft ODBC Driver 18), and `psycopg2-binary` for the destination. Add `pytest` for tests.

### dbt (deferred)
- No dbt edits in this PRD. The dbt staging layer is being changed separately; that follow-up will repoint `stg_eios_*` to dlt's normalized identifiers and re-enable the `data_source_id` / `ingested_at` passthroughs + tests (currently commented out in [eios_sources.yml](data-pipeline/dbt/models/staging/eios_sources.yml) and [stg_eios_orders.sql](data-pipeline/dbt/models/staging/stg_eios_orders.sql)). This PRD's deliverable is the list of normalized table/column names from the first load.

## Testing Decisions

- A good test asserts external behavior, not dlt internals: the configured resources expose the right `primary_key`, `write_disposition='merge'`, incremental cursor, and the loaded rows contain `data_source_id` + `ingested_at`. No assertions on dlt's private state.
- Highest seam = the `build_eios_source(...)` factory (pure, no DB) for configuration, plus one end-to-end run against a local `duckdb` destination (already a dependency) for behavior.
- Modules tested: the source factory (primary keys / write disposition / incremental cursor / column hints) and the `add_map` column injection.
- Integration test: feed a small fixed in-memory resource (or a sqlite source) through the same `add_map` + merge config into duckdb; run twice with overlapping keys and assert (a) `data_source_id` and `ingested_at` columns exist and are populated, (b) merge dedups on the primary key (no duplicate rows), (c) only re-extracted rows get a refreshed `ingested_at`.
- Prior art: no existing Python tests in the repo; this establishes the pattern using `pytest` + dlt's `duckdb` destination. The existing dbt `schema.yml` tests remain the contract check on the loaded output.

## Out of Scope

- Deleting/renaming the Laravel PHP loader (`App\Services\Ingestion`, `app:load-raw`, BaseRawLoader) and the `ingestion_runs`/`ingestion_rejects` tables - flagged as superseded, cleanup tracked separately.
- The `mp` / `raw_mp` source (no entities defined in [sources.php](backend-laravel/config/ingestion/sources.php)).
- All dbt changes (repointing `stg_eios_*` to dlt's normalized identifiers, re-enabling the `data_source_id` / `ingested_at` passthroughs and tests) - deferred to a separate dbt update.
- Orchestration/scheduling (manual `python eios_pipeline.py` then `dbt build` for now).
- Backfill strategy and the per-run lookback tuning beyond exposing it as config.
- Publishing to an external issue tracker (no tracker vocabulary configured in this session).

## Further Notes

- Per-load lineage is provided by dlt automatically (`_dlt_load_id` on every row, `_dlt_loads` table), so no `data_ingestion_id` column is added; `data_source_id` is the durable tenant/source key dbt joins on.
- Watermark caveat: `merge` only keeps `ingested_at` efficient if extraction is limited - hence the incremental cursor on the fact tables. Dimensions are small, so full extract + merge (refreshing their `ingested_at` each run) is acceptable.
- MSSQL date columns (`ORT_DATE`/`ODT_DATE`) are business dates, not change-tracking timestamps; the configurable lookback window covers late edits. If the source later exposes a reliable modified-timestamp column, switch the cursor to it.
- dlt normalizes identifiers (snake_case/lowercase) by default, so raw table/column names will differ from the verbatim MSSQL names the current dbt staging expects. Capturing the actual normalized names after the first load is a deliverable for the deferred dbt update.
- dlt infers Postgres column types from the source/data; record the resulting types alongside the names so the deferred dbt staging casts (`cast(... as date)`, `cast(... as numeric)`, etc.) can be aligned.