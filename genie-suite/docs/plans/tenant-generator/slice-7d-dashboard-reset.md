# Slice 7d: `dashboard reset_tenant`

Part of [staging.md](staging.md) ("Reset, on databases shared with Hungry House", the Dashboard warehouse row), as
corrected in plan.md's "Calls the build made (staging)" ("two transactions, not one"). Facts are in
[staging-map-pipeline.md](staging-map-pipeline.md) §1 ("What `dashboard reset_tenant` needs", "dlt state", "Run
history") and §2. It builds on 7b and 7c: read [notes-slice-7b.md](notes-slice-7b.md) ("Names 7c and 7d will call") and
[notes-slice-7c.md](notes-slice-7c.md) (how 7c shaped its work, plan and tests: follow the same shape). `dp/` means
`data-pipeline/`.

## Requirement

`python -m runner request dashboard reset_tenant --tenant-id 9001 --wait` empties Demo Tenant 9001 from its warehouse
(`pool_1`, its placement), as one run in that warehouse's queue, which waits for any build or Sync there, Hungry House's
included. Today's SQL is `dashboard_reset_sql` in `bin/demo-tenant` (about :231-265), run as the Postgres superuser; the
run kind replaces it, under ADR-044's logins:

1. **Guards, before anything is written:** `demo_tenant(run)` (≥ 9001). Every source in the Tenant's file
   (`tenants/<slug>.toml`) is of type `genie` (`ingestion/tenant_config.py`; the discovered types are
   `DISCOVERED_SOURCE_TYPES`), so no Tenant with a real source can be reset, whatever its ID. No other run of this Tenant
   is queued or running (the one-running rule already holds for this warehouse; this covers a queued Sync that would
   run right after on half-reset data).
2. **Step `delete`, as the transform** (the run's own queue connection signs in as it; ADR-044: it owns `core`, `marts`,
   `staging` and `pipeline`), **one transaction:** for every base table with a `tenant_id` column in `core`, `marts` and
   `staging`, found in `information_schema` (today's query, verbatim in intent), `delete … where tenant_id::text = %s`
   (text: some tables hold it as text); then `delete from pipeline.runs where tenant_id = %s and id <> <this run>`. Log
   each table's count when above 0.
3. **Step `raw`, as the loader** (dlt's named destination for the Tenant's warehouse: `warehouse_credentials` /
   `warehouse_engine` in `dp/ingestion/destination.py`, as 7c uses for the CDP), **one transaction:**
   `drop schema if exists <dataset>, <dataset>_staging cascade`, the dataset from the Tenant's file (`dataset_name`, or
   `default_dataset_name`). dlt's destination state (`_dlt_pipeline_state`, `_dlt_loads`) goes with it.
4. **Step `dlt state`:** remove dlt's local working folder for the pipeline `<slug>_genie`
   (`ingestion/tenant_config.py` `pipeline_name`) under dlt's pipelines dir (`get_dlt_pipelines_dir()`: on staging
   `$DLT_DATA_DIR/pipelines` on the `dlt_state` volume; on dev `~/.dlt/pipelines`). Check the path ends in
   `/<slug>_genie` before removing; a missing folder is fine.

Each step can be rerun safely: a run that fails part-way is finished by requesting it again. Say so in the work's
docstring and the README, with why it is two transactions (ADR-044: the loader can't write what dbt builds, and the
transform can't write raw).

**Its plan** (`PLANS[("dashboard", "reset_tenant")]`), read-only on the transform's cursor: the guards' outcome, every
delete statement for the tables discovered now (inlined), the runs delete, the `drop schema` and the folder it would
remove. `--dry-run` prints it.

The bin/demo-tenant side is 7e's: leave `dashboard_reset_sql` and `dlt_state_dir` there.

## Files

| File | Change |
|---|---|
| `dp/runner/work.py` (or a module of its own, e.g. `dp/sync/reset.py`, if work.py grows past reading) | `dashboard_reset_tenant`'s body replaces 7b's stub; its plan; the discovery and the deletes as functions taking a connection, so tests run them on the test database. Imports of dlt/SQLAlchemy/dbt inside functions (the test at about :1028). |
| `dp/README.md`, "The runner" | The kind's row and a short paragraph: steps, logins, rerun to finish, the genie-only guard. |
| `dp/tests/test_runner.py` (or a test file of its own) | On `genie_runner_testing_pool_1`: make `core`, `marts`, `staging` tables with Tenant 9001's and Tenant 1's rows (one with `tenant_id` as text, one view over a table), a raw schema and its `_staging`, and `pipeline.runs` rows of 9001 (queued and finished) and of 1; check only 9001's rows go, this run's row stays, both raw schemas go, views follow their tables. A failure in the delete step leaves every table as it was. Refusals: a Tenant with a non-genie source; another run of the Tenant queued. The dlt folder: removed under a temporary pipelines dir (monkeypatch dlt's dir), refusing a path not ending in `/<slug>_genie`. The plan's text and `--dry-run`. |

## Tests and their database

As 7c: `tests/test_runner.py`, then the whole pipeline suite (5 known HEAD failures; compare with 7c's
`notes-slice-7c-output.txt`), with the `pg_stat_activity` check in [slice-7b-run-kinds.md](slice-7b-run-kinds.md) before
each run. Save output to `notes-slice-7d-output.txt`. No migrations on dev, no runner started, no run requested on dev.

## Notes

Keep `docs/plans/tenant-generator/notes-slice-7d.md`: the names 7e will call and print, and decisions. After a
compaction, read it and this map before any code.
