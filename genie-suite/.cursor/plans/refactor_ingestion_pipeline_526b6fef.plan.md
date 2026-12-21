---
name: Refactor Ingestion Pipeline
overview: "Refactor the Laravel ingestion subsystem in two phases: first clean up duplication and fix bugs in the Load/Ingest commands and services, then generalize to a source-pluggable ELT architecture so adding sources (MP, StoreHub) is mostly config. Includes orchestration/Airflow advice."
todos:
  - id: fix-bugs
    content: "Phase 1a: fix MpOrderIngestor class name, raw_mp connection/schema, remove hardcoded date/store filters (move to --from/--to/--outlets options), map or drop product_name/category_name, delete duplicate MappingResolverTest.mp.php, reconcile BaseRawLoaderTest type expectations"
    status: completed
  - id: dedupe-commands
    content: "Phase 1b: extract AbstractIngestionCommand / traits for shared resolveDataSource() + printSummary() + option set across the 3 commands"
    status: completed
  - id: perf-consistency
    content: "Phase 1c: move materialized-view refresh to post-run hook; unify dry-run reject handling across base ingestors"
    status: completed
  - id: config-reader
    content: "Phase 1d: add typed IngestionConfig reader wrapping config('ingestion.*')"
    status: completed
  - id: contracts
    content: "Phase 2a: define RawLoader + Ingestor interfaces and implement on base classes"
    status: completed
  - id: source-registry
    content: "Phase 2b: add config('ingestion.sources') registry + Ingestor/Loader factory; collapse near-identical Eios/Mp ingestors into a generic config-driven ingestor with thin driver overrides"
    status: completed
  - id: generic-commands
    content: "Phase 2c: add generic app:ingest {source} {entity} and app:load-raw {source} {entity} commands; keep old commands as deprecated aliases"
    status: completed
  - id: naming-cleanup
    content: "Phase 2d: per-entity mapping_version; standardize data_source_id terminology vs plan doc"
    status: completed
  - id: tests
    content: "Phase 2e: add ingestor mapping/reject tests, command resolution tests, factory resolution tests"
    status: completed
isProject: false
---

# Refactor Ingestion Pipeline (Load + Ingest Commands, Ingestion Services)

## Terminology (align the code to ELT)

This pipeline is **ELT**, not ETL: raw data lands first, transforms happen in Postgres.

- **Extract + Load (EL)**: source DB to raw landing schema. Today: `BaseRawLoader` to `raw_eios.*`.
- **Transform (T)**: raw to canonical, via `MappingResolver` + ingestors.
- **Layers**: `source` -> `raw` (landing/staging) -> `canonical` (core/normalized) -> `mart` (presentation views).

Rename intent in docs/class roles: a `Loader` does EL (source->raw); an `Ingestor` does T (raw->canonical). Keep names but make the boundary explicit.

```mermaid
flowchart LR
  src["Source DB"] -->|"EL: RawLoader"| raw["Raw landing (raw_eios)"]
  raw -->|"T: Ingestor + MappingResolver"| canon["Canonical (genie)"]
  canon --> mart["Mart views"]
```

## Phase 1 - Cleanup (do first)

### 1a. Fix critical bugs

- `MpOrderIngestor.php` declares `class EiosOrderIngestor` (duplicate class, fatal on autoload). Rename to `MpOrderIngestor`. See [backend-laravel/app/Services/Ingestion/MpOrderIngestor.php](backend-laravel/app/Services/Ingestion/MpOrderIngestor.php) line 10.
- `raw_mp` connection referenced but not defined. Add to [backend-laravel/config/database.php](backend-laravel/config/database.php), or temporarily make `MpOrderIngestor::sourceConnection()` return a valid connection. Also fix its `sourceSchema()` (returns `raw_eios` while connection is `raw_mp`).
- Remove hard-coded dev filters (date ranges, store IDs) from `sourceQuery()` in [backend-laravel/app/Services/Ingestion/EiosOrderIngestor.php](backend-laravel/app/Services/Ingestion/EiosOrderIngestor.php) (lines 57-64) and [backend-laravel/app/Services/Ingestion/EiosOrderItemIngestor.php](backend-laravel/app/Services/Ingestion/EiosOrderItemIngestor.php) (lines 68-75). Replace with command options `--from`, `--to`, `--outlets` (nullable; no filter when absent).
- `EiosProductIngestor::mapRow()` omits canonical `product_name` / `category_name` even though the upsert update-list includes them ([EiosProductIngestor.php](backend-laravel/app/Services/Ingestion/EiosProductIngestor.php) 62-77). Either map them from source or drop them from the upsert update columns in [BaseProductIngestor.php](backend-laravel/app/Services/Ingestion/BaseProductIngestor.php) (159-162).
- Delete duplicate `tests/Unit/Ingestion/MappingResolverTest.mp.php` (line-for-line copy of `MappingResolverTest.php`).
- Reconcile `BaseRawLoaderTest` type expectations (`varchar`) with `BaseRawLoader::mapColumnType()` (maps to `text`). Pick one mapping and fix the other.

### 1b. Dedupe commands

The 3 commands duplicate `resolveDataSource()` + `printSummary()` (~40 lines x3):
- [IngestEiosData.php](backend-laravel/app/Console/Commands/IngestEiosData.php), [IngestEiosProduct.php](backend-laravel/app/Console/Commands/IngestEiosProduct.php), [LoadEiosRawProduct.php](backend-laravel/app/Console/Commands/LoadEiosRawProduct.php).

Extract an `AbstractIngestionCommand` (or a `ResolvesDataSource` + `PrintsIngestionSummary` trait pair) holding the shared option set (`--tenant`, `--data-source`, `--dry-run`), `resolveDataSource(int $tenantId)`, and `printSummary()`. Commands become thin: resolve -> instantiate service -> print.

### 1c. Perf + consistency

- Move materialized-view refresh out of per-chunk loops into a single post-run hook. Currently refreshes every chunk in [BaseOrderIngestor.php](backend-laravel/app/Services/Ingestion/BaseOrderIngestor.php) (143-144) and [BaseOrderItemIngestor.php](backend-laravel/app/Services/Ingestion/BaseOrderItemIngestor.php) (176-177).
- Unify dry-run reject handling: `BaseOrderItemIngestor` records rejects unconditionally while the other bases guard with `if (! $this->dryRun ...)`. Pick one policy.

### 1d. Config reader

Wrap raw `config('ingestion.*')` access in a small typed reader (e.g. `IngestionConfig::for(string $source, string $entity): EntityMapping`) returning `columns`, `defaults`, `value_maps`, `mapping_version`. Removes scattered `?? []` fallbacks (e.g. products section with no `defaults`/`value_maps`) and gives one validation point.

## Phase 2 - Generalize (source-pluggable ELT)

Goal: adding MP/StoreHub = a config file + a connection, with a thin driver only when custom SQL is needed.

### 2a. Contracts

Define interfaces in `app/Services/Ingestion/Contracts`:
- `RawLoader { run(): IngestionSummary; }`
- `Ingestor { run(): IngestionSummary; }`

Make existing base classes implement them. Lets commands and any future orchestrator depend on abstractions, not concretes.

### 2b. Source registry / driver resolution

`EiosOrderIngestor` and `MpOrderIngestor` are ~95% identical; the only diffs are connection, schema, config prefix, and (now-removed) filters - all config-able. Introduce:
- `config('ingestion.sources')` listing each source: connection, schema, entities supported, driver overrides.
- A `IngestorFactory` / `LoaderFactory` resolving `(source, entity)` to a concrete class, defaulting to a generic config-driven ingestor and only using a subclass when the source needs custom `sourceQuery()` / aggregates.

### 2c. Generic commands

Replace per-source commands with parameterized ones (keep old signatures as deprecated thin aliases for one release):
- `app:ingest {source} {entity} {--tenant=} {--data-source=} {--from=} {--to=} {--outlets=} {--dry-run}`
- `app:load-raw {source} {entity} {--tenant=} {--data-source=} {--dry-run}`

### 2d. Naming cleanup

- Per-entity `mapping_version` (e.g. `eios.products.v1`), stop reusing `eios.orders.v1` for products. See [config/ingestion/eios.php](backend-laravel/config/ingestion/eios.php) line 4.
- Document `data_source_id` as the canonical lineage key (plan doc uses `source_connection_id`; code/migrations use `data_source_id`). Pick one term, update the older raw_to_canonical plan note.

### 2e. Tests

Add coverage that currently does not exist: ingestor row-mapping happy path + reject paths (missing canonical order, validation failures), command resolution, and factory resolution. Reuse the existing `MappingResolverTest` patterns.

## Orchestration / Airflow advice (ELT tooling)

Short answer: **not yet on Airflow.** Recommendation:

- **Now**: keep orchestration in Laravel - the scheduler for cadence and queued jobs for retry/backoff. The Phase 1/2 refactor (idempotent, parameterized, single-responsibility commands) is the real prerequisite and makes any future orchestrator trivial to bolt on. Airflow brings a scheduler, workers, metadata DB, and real ops overhead that a single-source, early-stage pipeline does not justify.
- **The bigger lever is the T layer, not the orchestrator**: since raw already lands in Postgres, `dbt` is a more natural fit than Airflow for the raw->canonical transforms and would eventually replace much of the custom `MappingResolver`/ingestor mapping with versioned, testable SQL models + lineage. Bigger rewrite though - treat as a later option, not part of this refactor.
- **Revisit a real orchestrator when** any of: source count > ~3, cross-source DAG dependencies, scheduled backfills, multi-tenant fan-out, or you need lineage/observability UI and SLAs. At that point evaluate **Dagster** (asset/lineage-first, pairs well with dbt) alongside Airflow rather than defaulting to Airflow.
- **Design hooks to stay orchestrator-ready** (already covered above): contracts/interfaces (2a), parameterized date windows (1a), idempotent upserts (already present), and `ingestion_runs`/`ingestion_rejects` audit (already present) are exactly what a DAG task needs.