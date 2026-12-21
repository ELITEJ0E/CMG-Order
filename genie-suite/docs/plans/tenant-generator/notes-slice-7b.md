# Slice 7b notes (builder): the `reset_tenant` run kinds' plumbing

Re-read this and slice-7b-run-kinds.md after a compaction, before any code. Worktree
/Users/bx.chiew/dev/work/genie-suite-tenant-sim; 7a's builder shares it (apps/cdp/Dockerfile, compose): not my files.
`dp/` = `data-pipeline/`. Line numbers below are HEAD `cc09f387`, before my edits.

## Status
- [x] Phase 1: plan.
- [x] Built (2026-12-10, on 83e6df9d): 0003, work.py, runs.py, service.py, __main__.py, README, tests. Not committed.
- Runner 68 passed; whole pipeline 418 passed / 5 failed, the same 5 as notes-slice-3.md; Dashboard
  tests/Feature/SyncTest.php 13 passed; CDP tests/Feature/Warehouse/SyncTest.php 9 passed. Output:
  notes-slice-7b-output.txt. Mutations (routing order, cdp placement skip, the 9001 constraint) each fail tests.
- Env fixes in this worktree (gitignored vendor only): `composer dump-autoload` in both apps (autoloaders predated
  packages/testing), `composer install --no-scripts` + `php artisan package:discover` in apps/dashboard (vendor lacked
  genie/export, genie/period).

## Line numbers after the build
- work.py: TENANT_KINDS :39, DEMO_KINDS :41, FIRST_DEMO_TENANT_ID :44, demo_tenant_refusal :47, demo_tenant :202,
  dashboard_reset_tenant :210, cdp_reset_tenant :216, KINDS :222, Plan :234, PLANS :236.
- service.py refusal :149 (demo check :155, cdp skips placement just after the installed check).
- runs.py request_run demo check :63. __main__.py demo check :93, routing :111-116, dry_run() :146.
- tests: reset queued :225; refusals :535, :549, :562; CLI :987; dry run :1011, :1038; work stubs :1174.

## Decisions
- `demo_tenant_refusal` text: "reset_tenant names a Demo Tenant only, ID 9001 or above, not Tenant N." (or
  "not no Tenant."). `demo_tenant(run)` raises WorkFailed with it.
- Stub errors: "<product> reset_tenant has no work yet." (tests pin them: 7c/7d replace that test's assertion).
- Dry-run output: first line `dry run: <product> <kind> of Tenant N in <warehouse> would run these; nothing queued`,
  then one line per statement as the plan returns it. `--dry-run --wait` refused. A plan that writes raises
  ReadOnlySqlTransaction out of the CLI (a bug in the plan, not handled).
- test_a_dry_run_needs_a_plan_and_can_t_write deletes `("dashboard","reset_tenant")` from PLANS first, so it holds
  after 7d adds that plan.
- work.py docstring: "the Dashboard's Sync button" shortened to "the Dashboard's Sync" to keep the table narrow.

## Names 7c and 7d will call (runner/work.py)
- `FIRST_DEMO_TENANT_ID = 9001`: the one Python constant (mirrors the Registry's `FIRST_TENANT_ID`,
  tools/tenant-generator/core/src/Registry/Registry.php:31; the SQL in 0003 repeats it, as SQL must).
- `DEMO_KINDS = frozenset({"reset_tenant"})`: kinds that only ever name a Demo Tenant.
- `demo_tenant_refusal(kind: str, tenant_id: int | None) -> str | None`: why the kind can't run for that Tenant
  (a `DEMO_KINDS` kind below 9001), else None. Used by the CLI, `runs.request_run`, `Runner.refusal`.
- `demo_tenant(run: Run) -> int`: the run's Tenant, raising `WorkFailed` unless it is ≥ 9001: each reset's work calls it
  first (the guard "in the work").
- `cdp_reset_tenant(run, progress)` / `dashboard_reset_tenant(run, progress)`: stubs; call `demo_tenant(run)`, then
  `raise WorkFailed("<product> reset_tenant has no work yet.")`. 7c / 7d replace their bodies.
- `Plan = Callable[[Run, Cursor], list[str]]`; `PLANS: dict[tuple[str, str], Plan] = {}` beside `KINDS`. A plan returns
  the statements the kind's work would run, as text to print (values inlined, e.g. `cursor.mogrify`). The cursor is
  the CLI's, on the run's warehouse signed in as its transform, **in a read-only transaction** (so a plan may read,
  e.g. information_schema, and can't write). The dry run's `Run` has `id=0` (not queued; identity ids start at 1) and
  `warehouse` set. 7c/7d register `PLANS[("cdp","reset_tenant")]` / `PLANS[("dashboard","reset_tenant")]`. Imports of
  dlt/dbt stay inside functions (test :1028).

## Changes, file by file

### dp/runner/migrations/0003_reset_tenant.sql (new)
db.py applies `migrations/*.sql` in name order, once each, in one transaction under the advisory lock; 0002 is the
latest. The Dashboard's and the CDP's test helpers apply the same files with `unprepared` (multi-statement is fine):
apps/dashboard/tests/Support/Pipeline.php:36, apps/cdp/tests/Support/WarehouseMarts.php:487; the CDP UI database's
fingerprint hashes them (apps/cdp/tests/ui/database.php:175), so that test DB rebuilds once.

```sql
-- The reset_tenant run kinds (runner/work.py): `dashboard reset_tenant` empties a Demo Tenant's rows in its
-- warehouse, `cdp reset_tenant` its raw_cdp rows in the CDP's (docs: data-pipeline/README.md, "The runner"). A reset
-- names its Tenant, and only a Demo Tenant: IDs 9001 and up (the Demo Tenant Registry's, runner/work.py
-- FIRST_DEMO_TENANT_ID). dashboard_reader and cdp_reader may insert any run (0001, 0002), so this table is the guard
-- that no requester can skip; the CLI and the runner refuse the same.
alter table pipeline.runs
    drop constraint runs_kind,
    add constraint runs_kind check (
        (product = 'dashboard' and kind in ('sync', 'full_sync', 'batch_build', 'reset_tenant'))
        or (product = 'cdp' and kind in ('build', 'reset_tenant'))
    ),
    drop constraint runs_tenant,
    add constraint runs_tenant check ((kind in ('sync', 'full_sync', 'reset_tenant')) = (tenant_id is not null)),
    add constraint runs_reset_demo_tenant check (kind <> 'reset_tenant' or tenant_id >= 9001);
```
Every existing row satisfies the new checks (they only widen, plus one about a kind no row has).

### dp/runner/work.py
- :3-8 docstring table: two rows, `dashboard reset_tenant` (Tenant ≥ 9001, its warehouse; "empties the Demo Tenant's
  rows there: slice 7d") and `cdp reset_tenant` (Tenant ≥ 9001, `cdp_warehouse`; "its raw_cdp rows, then the CDP's
  build: 7c"), asked by bin/demo-tenant. :10-11: the CDP's runs, a Tenant's included, are in `cdp_warehouse`.
- :31-32 `TENANT_KINDS = frozenset({"sync", "full_sync", "reset_tenant"})` (comment: kinds that name a Tenant).
- New `FIRST_DEMO_TENANT_ID`, `DEMO_KINDS`, `demo_tenant_refusal`, `demo_tenant`, the two stubs, `Plan`, `PLANS`
  (above). `Cursor` from `psycopg2.extensions` under `TYPE_CHECKING` (psycopg2 is already a runner dependency).
- :180-185 `KINDS` gains `("dashboard","reset_tenant")` and `("cdp","reset_tenant")`.

### dp/runner/runs.py
- :61-62 keep the Tenant-kind rule (TENANT_KINDS now holds reset_tenant), then
  `if (refusal := demo_tenant_refusal(kind, tenant_id)): raise RequestRefused(refusal)`, so a caller gets a clear
  refusal rather than the table's CheckViolation.

### dp/runner/service.py
- :149 `refusal(self, warehouse, product, kind, tenant_id)` (gains `kind`; its one caller :175-176 passes it).
  Order: product installed; product matches the warehouse; `demo_tenant_refusal(kind, tenant_id)`; no Tenant → None;
  Tenant installed; **`product == "cdp"` → None** (the CDP's Tenant runs work in its one warehouse, whatever the
  Tenant's placement); placement must be this warehouse.
- :7-8 module docstring: add "a reset of a Tenant below 9001".

### dp/runner/__main__.py
- :8-11 usage: `request PRODUCT KIND [--tenant-id ID] [--warehouse NAME] [--wait] [--dry-run]`, and that a CDP run with
  a Tenant goes to the CDP's warehouse; `--dry-run` prints the statements, queues nothing.
- :89-91 unchanged text (TENANT_KINDS covers the new kinds); add after it:
  `refusal = demo_tenant_refusal(args.kind, args.tenant_id)` → print, exit 2 (before the installed check, so
  `--tenant-id 42` says "Demo Tenant only", not "not installed").
- `--dry-run`: refuse `--dry-run --wait` (nothing to wait for) and a kind not in `PLANS`
  ("{product} {kind} offers no --dry-run: it has no plan."), both exit 2, before any connection.
- :100-103 routing: `if args.product == "cdp": CDP_WAREHOUSE` first, then `elif args.tenant_id is not None:
  placements[...]`, else `--warehouse`.
- After the warehouse is chosen: if `--dry-run`, connect, `with connection, connection.cursor() as cursor:
  cursor.execute("set transaction read only"); statements = plan(Run(0, product, kind, tenant_id, warehouse=name),
  cursor)`, close; print `dry run: {product} {kind} of Tenant {id} in {name}, nothing queued:` then each statement;
  exit 0. A plan that writes raises `ReadOnlySqlTransaction` (a bug in the plan: left to propagate).
- :154-158 parser: `--dry-run` (`action="store_true"`, help "print the statements its work would run; queue nothing").
- Import `DEMO_KINDS`? not needed; import `PLANS`, `Run`, `demo_tenant_refusal`.

### dp/README.md, "The runner"
- The commands block: `request cdp reset_tenant --tenant-id 9001 --dry-run` and the dashboard one, with a comment.
- Kinds table: two rows (Tenant "yes, 9001 and up"; warehouse: the Tenant's / `cdp_warehouse`; steps: 7c/7d's, one
  line each; asked by `bin/demo-tenant`).
- After the table: the 9001 guard (the table's `runs_reset_demo_tenant`, the CLI, the runner's refusal, the work), and
  `--dry-run` (kinds with a plan; read-only transaction; prints, queues nothing).
- Refusals sentence: add "a reset of a Tenant below 9001"; a CDP run's Tenant is not checked for placement.
- Migrations sentence lists `0001_runs`, `0002_…`: leave (it is about the grants).

## Tests (dp/tests/test_runner.py)
- :198 table refusals: add `("dashboard","reset_tenant",42)`, `("cdp","reset_tenant",42)`,
  `("dashboard","reset_tenant",None)`, `("cdp","reset_tenant",None)` → CheckViolation; `request(pool, "dashboard",
  "reset_tenant", 42)` → RequestRefused match "9001".
- New `test_a_reset_names_a_demo_tenant` (pool + cdp): both kinds with 9001 queue in their warehouses; join on repeat.
- :616/:867 **map omission**: `test_migrate_migrates_each_warehouse_served` :878-879 lists the versions: add
  `0003_reset_tenant`.
- :667/:715 readers: dashboard_reader inserts `('dashboard','reset_tenant',9001)` (allowed: the slice map asks it),
  and 42 → CheckViolation; cdp_reader the same with `cdp`.
- :468-513 refusals: new `test_a_cdp_run_of_a_tenant_is_not_refused_for_the_tenant_s_placement` (cdp reset 9001 in
  cdp_warehouse, tenants {9001}, placement pool_1 → still queued; and with tenants {2,3} → "not installed");
  `test_a_reset_below_the_demo_tenants_is_refused`: `make_runner().refusal(CDP, "cdp", "reset_tenant", 42)` and the
  dashboard's give the 9001 message (the table can't hold such a row, so a direct call, no insert).
- :885 CLI: new `test_a_reset_goes_to_the_cdp_s_warehouse_or_the_tenant_s` with `PIPELINE_TENANTS=2,3,9001`:
  cdp → cdp_warehouse (9001's file says pool_1), dashboard → pool_1; `--tenant-id 3` → 2 with the 9001 message;
  no `--tenant-id` → 2; `--warehouse pool_1` → 2.
- Dry run: `test_a_dry_run_prints_the_plan_and_queues_nothing` (monkeypatch.setitem(work.PLANS, ("cdp",
  "reset_tenant"), plan) where plan reads `select count(*) from pipeline.runs` and records its Run; out has the
  statements; no run in any warehouse; Run is (0, cdp, reset_tenant, 9001, warehouse cdp_warehouse));
  `test_a_dry_run_needs_a_plan` (dashboard reset_tenant → 2, message, nothing queued; `--dry-run --wait` → 2);
  `test_a_plan_can_t_write` (plan inserts → ReadOnlySqlTransaction, nothing queued).
- :949-1017 work: `test_a_reset_s_work_is_a_stub_that_refuses_below_9001` via `execute`: 9001 → "has no work yet",
  42 → the 9001 message (WorkFailed text).
- :1019 every kind has work: add both; also `assert set(PLANS) <= set(KINDS)`.
- Settings: `parse_timeouts("reset_tenant=600")` accepted (one assert in :927's test).

## Checks (no code change expected)
- Apps show no reset as a Sync: Dashboard `PipelineRun::syncsOf` (kind in TENANT_KINDS = sync, full_sync) is the only
  reader (TenantSync); CDP `WarehouseSync::builds()` filters `kind = build`. deploy.py:35-48 filters
  `REBUILD_KINDS[product]`; nightly.py:57-64 queues only its own kinds. Confirmed by reading; nothing to change.
- Run the Dashboard's Sync tests and the CDP's WarehouseSync tests in this worktree (own test DBs) so 0003 applies
  through their helpers: `composer test -- --filter=Sync` style, in apps/dashboard and apps/cdp. Coordinator: cleared
  (7a runs no app tests here; these test DBs are this worktree's own). Name the test files run in the output file.
- Build starts only on the coordinator's message, after 7a is committed.

## Test runs
Before each pipeline run: the pg_stat_activity check on `genie_runner_testing%` (slice map). Output to
notes-slice-7b-output.txt. Known: 5 failures on HEAD (notes-slice-3.md): record and compare.

## Where the map is wrong or incomplete
- `test_migrate_migrates_each_warehouse_served` (:878-879) pins the migration list: must gain 0003.
- The runner's `< 9001` refusal can't be reached through an insert once 0003 holds: tested by calling `refusal`.
- The apps' tests apply the runner's migrations too (paths above): not in the map's file list; no edit needed there,
  but their suites must still pass with 0003.
- Line numbers in the map hold at cc09f387 (checked).
