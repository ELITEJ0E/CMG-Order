# Slice 7b: the `reset_tenant` run kinds' plumbing

Part of [staging.md](staging.md) ("Reset, on databases shared with Hungry House" and "Why run kinds"). The facts and
line numbers are in [staging-map-pipeline.md](staging-map-pipeline.md) §1, at `cc09f387`. Read §1 before any code.
`dp/` below means `data-pipeline/`.

## Requirement

The runner accepts two new run kinds, `cdp reset_tenant` and `dashboard reset_tenant`, each naming a Tenant, end to end:
the queue's table, the CLI (`python -m runner request <product> reset_tenant --tenant-id N [--wait] [--dry-run]`), the
routing, the refusals and the dispatch. Their work is a stub in this slice; 7c and 7d fill it.

- A `reset_tenant` run always names a Tenant, and the Tenant is **9001 or above**. This holds in three places: the
  table's check constraint (the apps' readers can insert any run, so the table is the guard that can't be skipped), the
  CLI, and the runner's refusal when it picks the run up.
- `cdp reset_tenant` goes to `cdp_warehouse`, whatever the Tenant's placement. `dashboard reset_tenant` goes to the
  Tenant's placed warehouse, as `sync` does.
- The existing one-active-request and one-running rules apply unchanged, so a reset waits for any build or Sync in its
  warehouse, Hungry House's included.
- `request … --dry-run` prints the statements a kind's work would run, without queuing anything, for kinds that offer
  a plan. In this slice it's the mechanism only (a kind → plan lookup beside `KINDS`; a kind without a plan is refused
  with a clear message). 7c and 7d give their kinds a plan. The plan may read (to discover tables), never write.
- The apps keep showing only what they show today: check that `reset_tenant` doesn't appear as a Sync in the Dashboard
  (`apps/dashboard/app/Models/PipelineRun.php:34,58-63`) or the CDP (`apps/cdp/app/Warehouse/WarehouseSync.php:115`), and
  that `dp/runner/deploy.py:35-48` and the nightly (`dp/runner/nightly.py:57-64`) ignore it. Change nothing there unless
  a check fails.

## Files and what changes

| File | Change |
|---|---|
| `dp/runner/migrations/0003_reset_tenant.sql` (new) | Replace `runs_kind` and `runs_tenant` (0001 :41-46) to allow `reset_tenant` for both products, with a Tenant; add `check (kind <> 'reset_tenant' or tenant_id >= 9001)`. Check how `dp/runner/db.py` applies numbered files and that 0002 is the latest. |
| `dp/runner/work.py` | :32 the Tenant-kind rule (`reset_tenant` names a Tenant for both products); :180-185 `KINDS` gains both, with stub work raising `WorkFailed`; the plan lookup; the docstring table :3-8. A shared constant for 9001 (the Registry's `FIRST_TENANT_ID`; one Python constant, not repeated). |
| `dp/runner/__main__.py` | :85-97 the Tenant-kind checks; :100-103 routing (cdp always to `CDP_WAREHOUSE`, before the Tenant's placement); `--dry-run`; refuse `reset_tenant` below 9001 before queuing. |
| `dp/runner/runs.py` | :61-62 `request_run`'s Tenant-kind rule. |
| `dp/runner/service.py` | :149-162 `refusal`: a `cdp` Tenant run checks the Tenant is installed but not its placement; `reset_tenant` below 9001 is refused (the callback has the kind, :175-176). |
| `dp/README.md` | "The runner": the two kinds, what each will do (one line each, pointing at 7c/7d's work), the 9001 guard, `--dry-run`. |
| `dp/tests/test_runner.py` | Extend (map §1 "Tests"): :198 table refusals (`reset_tenant` with Tenant 42, and without a Tenant → `CheckViolation`); :1019 every kind has work; :854/:885 routing (cdp Tenant run to `cdp_warehouse`; dashboard to the placement); :468-513 the refusals (cdp placement; < 9001); :631/:715 a reader may queue a reset ≥ 9001 and not < 9001; `--dry-run` with and without a plan. |

## Tests and their database

`cd data-pipeline && uv run --extra dev pytest -q tests/test_runner.py`, then the whole `uv run --extra dev pytest -q`
(5 failures are known on HEAD, notes-slice-3.md: record which fail, and check they are the same 5).

The runner tests use fixed database names, `genie_runner_testing_{pool_1,silo_mk,cdp_warehouse}`, shared by every
checkout. Before each run, check that no other session is using them:
`docker compose -f infra/docker/docker-compose.dev.yml exec -T postgres psql -U postgres -c "select datname, count(*) from pg_stat_activity where datname like 'genie_runner_testing%' group by 1"`.
If another session is connected, wait and check again; don't drop or kill anything. Save each run's output to
`docs/plans/tenant-generator/notes-slice-7b-output.txt`.

Don't apply migration 0003 to the dev pipeline databases and don't start or restart the runner: the coordinator does
that with the user, at 7e.

## Notes

Keep `docs/plans/tenant-generator/notes-slice-7b.md`: the names and signatures 7c and 7d will call (the plan lookup,
the stubs, the constant), the line numbers after your edits, and decisions. After a compaction, read it and this map
before any code.
