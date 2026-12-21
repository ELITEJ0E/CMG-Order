# Slice 7c: `cdp reset_tenant`

Part of [staging.md](staging.md) ("Reset, on databases shared with Hungry House", the CDP warehouse row). Facts are in
[staging-map-pipeline.md](staging-map-pipeline.md) §1 ("What `cdp reset_tenant` needs") and §2. It builds on slice 7b:
read [notes-slice-7b.md](notes-slice-7b.md), "Names 7c and 7d will call", for the stub, `demo_tenant(run)`, `PLANS` and
`Plan`. `dp/` means `data-pipeline/`.

## Requirement

`python -m runner request cdp reset_tenant --tenant-id 9001 --wait` empties Tenant 9001's rows from the CDP warehouse's
`raw_cdp`, then builds the CDP's marts, as one run in `cdp_warehouse`'s queue:
- **Step `delete`**: signed in as the CDP warehouse's **loader** (`cdp_raw_loader` on staging; dlt's named destination
  `cdp_warehouse`, `dp/ingestion/destination.py` `warehouse_credentials` / `warehouse_engine`), in **one transaction**,
  `delete from raw_cdp.<table> where tenant_id = %s` for exactly the tables the CDP's own reset empties: `members`,
  `member_consents`, `pos_orders`, `pos_order_lines`, `pos_order_payments`, `segment_memberships`. Not every `raw_cdp`
  table: the Tenant rows the CDP keeps (`segment_runs`, `broadcasts`, `cost_settings`, …) stay, since their cursors would
  never reload them. A table that doesn't exist yet (a warehouse that has never loaded it) is skipped, not an error;
  print each table's deleted count in the step's log.
- **Step `build`**: `sync.cdp.build_cdp_marts()` (`dp/sync/cdp.py:43-46`). No load step.
- First, `demo_tenant(run)` (refuses below 9001).
- **Its plan** (`PLANS[("cdp", "reset_tenant")]`): the delete statements with the Tenant inlined, in order, then a line
  saying the CDP's dbt build follows. `--dry-run` prints them (7b's mechanism).
- The list lives beside `CDP_TABLES` in `dp/cdp/source.py` as `CDP_RESET_TABLES` (or a better name), with a comment on why
  these and not the rest. Each name must be a `CdpTable` with a `tenant_id` column: a test checks it.

The CDP app's side (`DemoTenantSeeder::WAREHOUSE_TABLES`, `--sql`, the closing message) is 7e's: leave it.

## Files

| File | Change |
|---|---|
| `dp/cdp/source.py` (`CDP_TABLES` at :87) | The reset's table list, with its comment. |
| `dp/runner/work.py` | `cdp_reset_tenant`'s body replaces 7b's stub; its plan in `PLANS`. Keep dlt, SQLAlchemy and dbt imports inside the functions (the test at about :1028 asserts the runner never imports them at module level). Put the delete in a function that takes a connection and a Tenant ID, so a test can run it on the test database. |
| `dp/README.md`, "The runner" | The kind's row: its steps and its table list (or a pointer to it). |
| `dp/tests/test_runner.py` (and `tests/test_cdp_source.py` or wherever `CDP_TABLES` is tested) | The list's test; the work's steps (`delete` then `build`, `build` monkeypatched as the existing work tests do); the delete on `genie_runner_testing_cdp_warehouse`: make `raw_cdp` with two of the tables holding Tenant 9001's and Tenant 1's rows, and one table absent; after the delete only 9001's rows are gone, and a failure mid-way (e.g. a table whose delete fails) leaves every table as it was; the plan's text; `--dry-run` for `cdp reset_tenant` prints it and queues nothing. |

## Tests and their database

`cd data-pipeline && uv run --extra dev pytest -q tests/test_runner.py` and the CDP source's tests, then the whole
`uv run --extra dev pytest -q` (5 failures known on HEAD, notes-slice-3.md; compare against 7b's
notes-slice-7b-output.txt). The runner's test databases are shared by every checkout: run the `pg_stat_activity` check in
[slice-7b-run-kinds.md](slice-7b-run-kinds.md) before each run. Save output to `notes-slice-7c-output.txt`.

Don't apply migrations to the dev databases, start the runner, or request a run on dev: the end-to-end run is the
coordinator's, with the user, at 7e.

## Notes

Keep `docs/plans/tenant-generator/notes-slice-7c.md`: the function names and line numbers 7d and 7e will need, and
decisions. After a compaction, read it and this map before any code.
