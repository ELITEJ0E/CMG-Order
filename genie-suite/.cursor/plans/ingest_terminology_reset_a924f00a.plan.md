---
name: ingest terminology reset
overview: Drop the obsolete PHP transform ("ingestion") feature now handled by dbt, and rename the surviving raw EL loader ("load") feature into "ingest" with a full App\Services\Ingest namespace reset, while keeping the ingestion_runs/ingestion_rejects persistence layer.
todos:
  - id: delete-transform
    content: "Delete transform feature: IngestCommand/IngestEiosData/IngestEiosProduct commands, all *Ingestor service classes + Contracts/Ingestor, MappingResolver/EntityMapping/SourceValue/RowValidationError, config/ingestion/eios.php + mp.php"
    status: pending
  - id: delete-legacy-load
    content: "Delete legacy load shims: LoadEiosRawProduct command, Loaders/ConfigProductRawLoader, Loaders/ConfigOutletRawLoader, EiosProductRawLoader, EiosOutletRawLoader"
    status: pending
  - id: rename-services
    content: "Create App\\Services\\Ingest namespace: Contracts/Ingestor, BaseIngestor, ConfigIngestor, IngestorFactory, IngestConfig (drop for()), IngestFilter, IngestRunRecorder, IngestSummary"
    status: pending
  - id: rename-commands
    content: Rename LoadRawCommand->IngestCommand (app:ingest signature) and AbstractIngestionCommand->AbstractIngestCommand (ingestFilter(), printSummary operation 'ingest')
    status: pending
  - id: update-tests
    content: Move tests/Unit/Ingestion->tests/Unit/Ingest; delete transform tests; retarget loader/type-mapping tests; update command-registration test to app:ingest only
    status: pending
  - id: verify
    content: Run php artisan test --compact and vendor/bin/pint --dirty --format agent; fix any fallout
    status: pending
isProject: false
---

# PRD: Ingest Terminology Reset & Cleanup

Service-layer code uses `Ingest`; durable artifacts the user chose to keep (`ingestion_runs`/`ingestion_rejects` tables/models, `config/ingestion/` dir + `ingestion.sources` key) retain `ingestion`. This is an explicit split, not an oversight.

## Problem Statement

The `App\Services\Ingestion` namespace holds two parallel pipelines that confuse everyone reading the code:

- A PHP transform pipeline (`*Ingestor` classes, `MappingResolver`, `app:ingest`) that mapped raw POS rows into canonical `genie.*` tables. This work moved to dbt (see [dbt_pipeline_rethink](.cursor/plans/dbt_pipeline_rethink_7fa7fee7.plan.md)) and the commands are already marked deprecated. The code is dead weight.
- A raw EL loader (`BaseRawLoader`/`ConfigRawLoader`/`LoaderFactory`, `app:load-raw`) that lands source tables verbatim into `raw_<source>.*`. This is the only PHP data job still needed, but it is named "load" and buried under "Ingestion" alongside the dead transform code.

The word "ingest" currently points at the deprecated transform path, which is backwards.

## Solution

Delete the PHP transform feature entirely, then rename the raw EL loader feature to be THE "ingest" feature: namespace `App\Services\Ingest`, command `app:ingest`, `Ingestor` vocabulary throughout the service layer. After this, "ingest" unambiguously means "land raw source data", and dbt owns transform.

## User Stories

1. As a developer, I want one pipeline in the ingest namespace, so that I am not misled by a dead parallel transform path.
2. As a developer, I want the surviving raw-load feature called "ingest", so that the name matches what it does (land raw data) and frees no confusion with dbt's transform stage.
3. As a developer, I want `app:ingest <source> <entity>` to land raw rows, so that there is a single obvious command for EL.
4. As an operator, I want the deprecated `app:ingest`, `app:ingest-eios-data`, `app:ingest-eios-product`, and `app:load-eios-raw-product` commands gone, so that `php artisan list` shows only the supported command.
5. As a developer, I want the transform classes (`*Ingestor`, `MappingResolver`, `EntityMapping`, `SourceValue`, `RowValidationError`) removed, so that no one extends or copies dead code.
6. As a developer, I want the legacy per-entity raw loaders (`ConfigProductRawLoader`, `ConfigOutletRawLoader`) and `@deprecated` `Eios*RawLoader` shims removed, so that only the generic `ConfigIngestor` remains.
7. As a developer, I want the transform mapping config (`config/ingestion/eios.php`, `config/ingestion/mp.php`) deleted, so that only the still-used `sources.php` raw-landing config remains.
8. As a developer, I want shared helpers renamed (`IngestionConfig`->`IngestConfig`, `IngestionFilter`->`IngestFilter`, `IngestionRunRecorder`->`IngestRunRecorder`, `IngestionSummary`->`IngestSummary`, `AbstractIngestionCommand`->`AbstractIngestCommand`), so that the service vocabulary is consistent.
9. As a developer, I want the run-tracking tables/models (`ingestion_runs`, `ingestion_rejects`, `IngestionRun`, `IngestionReject`) untouched, so that no migration or data risk is introduced by a pure code rename.
10. As a developer, I want `IngestConfig::for()` and `EntityMapping` removed but `source()/entity()/rawConnection()/rawSchema()/sourceConnection()` kept, so that the config object only exposes what the loader needs.
11. As a maintainer, I want the test suite updated to cover `app:ingest` and the renamed loader/factory, and the transform tests deleted, so that the suite stays green and only tests live behavior.
12. As a developer, I want `composer test`/Pest and `vendor/bin/pint` to pass after the change, so that the cleanup is verified.

## Implementation Decisions

### Delete (dead transform feature)
- Commands: [IngestCommand.php](backend-laravel/app/Console/Commands/IngestCommand.php) (`app:ingest`, deprecated), [IngestEiosData.php](backend-laravel/app/Console/Commands/IngestEiosData.php), [IngestEiosProduct.php](backend-laravel/app/Console/Commands/IngestEiosProduct.php).
- Services: `Contracts/Ingestor.php`, `IngestorFactory.php`, `BaseOrderIngestor.php`, `BaseOrderItemIngestor.php`, `BaseProductIngestor.php`, `BaseOutletIngestor.php`, `EiosOrderIngestor.php`, `EiosOrderItemIngestor.php`, `EiosProductIngestor.php`, `MpOrderIngestor.php`, `Ingestors/ConfigOrderIngestor.php`, `Ingestors/ConfigOrderItemIngestor.php`, `Ingestors/ConfigProductIngestor.php`, `Ingestors/ConfigOutletIngestor.php`, `MappingResolver.php`, `EntityMapping.php`, `SourceValue.php`, `RowValidationError.php` (all under `backend-laravel/app/Services/Ingestion/`).
- Config: [config/ingestion/eios.php](backend-laravel/config/ingestion/eios.php), [config/ingestion/mp.php](backend-laravel/config/ingestion/mp.php).
- Tests: [MappingResolverTest.php](backend-laravel/tests/Unit/Ingestion/MappingResolverTest.php); transform/ingestor-factory cases in [IngestionPipelineTest.php](backend-laravel/tests/Unit/Ingestion/IngestionPipelineTest.php).

### Delete (legacy/unused load shims)
- Command: [LoadEiosRawProduct.php](backend-laravel/app/Console/Commands/LoadEiosRawProduct.php) (`app:load-eios-raw-product`, deprecated).
- Services: `Loaders/ConfigProductRawLoader.php`, `Loaders/ConfigOutletRawLoader.php`, `EiosProductRawLoader.php`, `EiosOutletRawLoader.php` (the live path is the generic `ConfigRawLoader` via `LoaderFactory`; these per-entity classes are only referenced by the deprecated shims/tests).

### Rename (load -> ingest, full reset)
New namespace `App\Services\Ingest`:
- `Contracts/RawLoader` -> `Contracts/Ingestor` (interface `run(): IngestSummary`).
- [BaseRawLoader.php](backend-laravel/app/Services/Ingestion/BaseRawLoader.php) -> `BaseIngestor`.
- [Loaders/ConfigRawLoader.php](backend-laravel/app/Services/Ingestion/Loaders/ConfigRawLoader.php) -> `ConfigIngestor` (flatten; single concrete ingestor, drop the `Loaders/` subfolder).
- [LoaderFactory.php](backend-laravel/app/Services/Ingestion/LoaderFactory.php) -> `IngestorFactory` (reuses the freed name; returns `ConfigIngestor`).
- [IngestionConfig.php](backend-laravel/app/Services/Ingestion/IngestionConfig.php) -> `IngestConfig`; delete `for()` method (only `source`/`entity`/`rawConnection`/`rawSchema`/`sourceConnection` remain).
- [IngestionFilter.php](backend-laravel/app/Services/Ingestion/IngestionFilter.php) -> `IngestFilter`.
- [IngestionRunRecorder.php](backend-laravel/app/Services/Ingestion/IngestionRunRecorder.php) -> `IngestRunRecorder` (keeps writing to `IngestionRun`/`IngestionReject` models unchanged).
- [IngestionSummary.php](backend-laravel/app/Services/Ingestion/IngestionSummary.php) -> `IngestSummary` (property `ingestionRunId` stays; it maps to the kept `ingestion_runs.id`).

Commands:
- [LoadRawCommand.php](backend-laravel/app/Console/Commands/LoadRawCommand.php) -> `IngestCommand` with `#[Signature('app:ingest {source} {entity} {--tenant=} {--data-source=} {--from=} {--to=} {--outlets=} {--dry-run}')]` and a non-deprecated description. (Old deprecated `IngestCommand` is deleted first, freeing the class name and the `app:ingest` signature.)
- [AbstractIngestionCommand.php](backend-laravel/app/Console/Commands/AbstractIngestionCommand.php) -> `AbstractIngestCommand`; `ingestionFilter()` -> `ingestFilter()`; `printSummary` default `$operation` from `'ingestion'` to `'ingest'`.

### Keep unchanged
- DB tables `ingestion_runs`, `ingestion_rejects`; models `App\Models\IngestionRun`, `App\Models\IngestionReject`. No migrations.
- [config/ingestion/sources.php](backend-laravel/config/ingestion/sources.php) and the `ingestion.sources.*` config key (durable config, aligned with the kept tables).

### Data flow after change

```mermaid
flowchart LR
  src["Source POS (source_eios)"] -->|"app:ingest eios <entity>"| ingestor["App\\Services\\Ingest: IngestorFactory -> ConfigIngestor (BaseIngestor)"]
  ingestor -->|"verbatim rows + data_source_id, ingested_at"| raw["raw_eios.* landing tables"]
  ingestor -->|"run + reject rows"| runs["ingestion_runs / ingestion_rejects (unchanged)"]
  raw -->|"dbt build (transform)"| core["dbt core/marts"]
```

## Testing Decisions

- Good tests assert external behavior, not internals: the `app:ingest` command is registered with `source`+`entity` args; `IngestorFactory::make()` returns a `ConfigIngestor`; `IngestFilter` applies date-range/outlet `where` clauses; `BaseIngestor` SQL-Server->Postgres type mapping is correct. No assertions on deleted transform internals.
- Highest seam = the Artisan command (`app:ingest`) and the `IngestorFactory`/`ConfigIngestor` unit seam. Prefer these existing seams over new ones.
- Modules tested: `IngestorFactory`, `ConfigIngestor`/`BaseIngestor`, `IngestFilter`, the `app:ingest` registration.
- Prior art: the kept cases in [IngestionPipelineTest.php](backend-laravel/tests/Unit/Ingestion/IngestionPipelineTest.php) (loader-factory + command-registration tests) and [BaseRawLoaderTest.php](backend-laravel/tests/Unit/Ingestion/BaseRawLoaderTest.php) (type-mapping via anonymous subclass).
- Updates: rename `tests/Unit/Ingestion/` -> `tests/Unit/Ingest/`; retarget `BaseRawLoaderTest` (`EiosProductRawLoader`) onto an anonymous `ConfigIngestor`/`BaseIngestor` subclass; update the registration test to assert `app:ingest` present and `app:load-raw` absent; drop ingestor-factory + mapping-version + `mapRow` cases.
- Verify with `php artisan test --compact` and `vendor/bin/pint --dirty --format agent`.

## Out of Scope

- Any dbt model, seed, or `data-pipeline/` change.
- Renaming or migrating `ingestion_runs`/`ingestion_rejects` tables or their models.
- Dashboard, transaction drill-down, or marts code.
- Adding new ingest sources/entities or new EL behavior; this is rename + delete only.
- Publishing to an external issue tracker (no tracker vocabulary configured in this session).

## Further Notes

- Laravel 13 auto-discovers `app/Console/Commands`, so no kernel/provider registration edits are needed; deleting/renaming command files is sufficient.
- `routes/` contains no references to these classes/commands (grep clean), so the blast radius is the `Ingestion` service dir, the four console commands, the two transform config files, and the `tests/Unit/Ingestion` dir.
- The `IngestRunRecorder` still persists a `mapping_version` (e.g. `eios.raw.product.v1`) from `sources.php`; that column and behavior stay.
