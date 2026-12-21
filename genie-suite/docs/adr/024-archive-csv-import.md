# ADR-024: Archive the CSV import flow

**Status:** Accepted

**Date:** 2026-10-22

## Context

The dashboard had two ways for a Tenant's orders to reach the marts:

- dlt tenant-source tasks from the POS (ADR-003).
- A CSV upload on the Overview: five files, loaded by the `standard_csv` dlt loader into `raw_csv`, then a dbt run, all from a Laravel queue job.

The second path was an alternative, not a requirement. It added a raw schema, four staging models unioned into every canonical model, a queue connection, a storage disk and an API. Only test data ever went through it. The PHP image cannot run it in staging either, because the image has no Python. The Sync button (dlt, then dbt, for one Tenant) is the refresh path the product needs.

## Decision

1. **Remove the CSV import flow from every layer.**
   - Laravel: the Upload control, `/imports` page and API, job, services, models, `csv_import` config, `csv-imports` queue and disk.
   - data-pipeline: the `standard_csv` package.
   - dbt: `csv_source` and the `stg_csv_*` models, and their branches in `int_orders`, `int_order_items`, `int_products` and `int_outlets_canonical`.
2. **Keep it recoverable through the git tag `archive/csv-import`**, not an `archive/` folder.
3. **Drop its data.** A migration drops `import_runs` and `import_run_logs` and deletes the `csv` data sources.

## Considered options

| Option | Why rejected |
|---|---|
| Move the code into an `archive/` folder | Dead code that still shows up in search and review, and goes stale |
| Hide the Upload control and keep the rest | A second ingestion path, half-alive, still unioned into every canonical model |

## Consequences

- The Sync button cannot reuse `ImportCsvRun` directly. Its status-machine and polling pattern can be read from the tag.
- Rows already built from CSV stay in incremental `core` and `marts` until that Tenant's next full refresh. Drop `raw_csv` in each warehouse (`drop schema raw_csv cascade`).
- `routes/api.php` is gone; the next API endpoint brings it back.

## Related

- [ADR-003](003-dbt-refresh-orchestration.md)
