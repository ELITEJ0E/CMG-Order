# Slice 7e notes (builder): `bin/demo-tenant reset` through the run kinds

Re-read this and slice-7e-reset-through-runs.md after a compaction, before any code. Worktree
/Users/bx.chiew/dev/work/genie-suite-tenant-sim. 7d (`dashboard reset_tenant`) is built, uncommitted, under
verification: this slice edits none of its files (data-pipeline/), only calls its kind. **If 7d's plan output changes
before the build, re-read notes-slice-7d.md "Line numbers after the build".**

## Status
- [x] Phase 1: plan (this file). Nothing else edited, nothing written.
- [x] Built 2026-12-10 on 28eba16c (7d committed), as planned below. Not committed. Output:
  notes-slice-7e-output.txt.
- CDP DemoTenant filter 13 passed (14 before: the `--sql` test went). Whole CDP suite 1760 passed, 2 failed (the
  known `CheckDemoTenant` arch tests), 1 skipped, after `composer install` in apps/cdp: this worktree's vendor lacked
  genie/period and genie/export (201 failures before it; no lock or json change).
- Dry runs as expected below (reset: the runner and migration guards; up: runner and Keycloak, no migration guard).
- **Found, for the coordinator (7d's, not changed here):** on dev's genie_analytics, 13 tables with a `tenant_id` in
  marts/staging are owned by `postgres` (`mart_members`, `mart_customer_cohorts`, `mart_customer_rfm`,
  `mart_member_stages`, `mart_daily_*members*/points*` (5), `staging.int_member_*` (4)), all current dbt models;
  `dashboard_transform` has no privilege on them, so they're invisible to its information_schema query and absent
  from the dry run's deletes (45 marts + 4 staging listed; the superuser sees 54 + 8). A real reset would leave
  Tenant 9001's rows there until a rebuild replaces those tables. Also no `core` table exists on dev's warehouse now.
- After the build: `request` :68-86, `guard_no_active_run` :191-206, `guard_queue_migrations` :210-226, `guards`
  :252-260, `reset_plan` :275-289, `reset_steps` :291-300; bin/demo-tenant is 512 lines.

## What I read (facts the plan rests on)
- bin/demo-tenant (527 lines): header :2-15, `usage` :31 prints `sed -n '2,13p'` (cuts the header mid-sentence today);
  `psql_query` :37, `psql_run` :40-48, `run_in` :50-59, `request` :61-63, `ask` :66-75, `guard_fail` :78-83,
  `preflight` :111-126 (`RAW` :122), guards :128-214 (`guard_no_active_run` :167-182, `guards` :207-214),
  `dry_run_end` :217-225, `dashboard_reset_sql` :231-265, `dlt_state_dir` :268-273, `reset_plan` :275-284,
  `reset_steps` :286-315, `reset_command` :317-328. `psql_run` stays (up's `raw_schema` :438-448 uses it).
- **`up` never resets.** It stops with "bin/demo-tenant reset $NAME, then up" (:360, :435, :485); nothing in it calls
  `reset_steps`. So "the reset that a stale up offers" doesn't exist in this tree: the new guard runs for `reset` only
  (`up` requests no reset_tenant, and sync/build/batch_build need no migration past 0001/0002).
- runner/db.py records each applied migration's file stem in `pipeline.schema_migrations (version, applied_at)`,
  applied to every warehouse served when the runner starts (`migrate`). 0003 is `0003_reset_tenant`: it rewrites
  `runs_kind`/`runs_tenant` and adds `runs_reset_demo_tenant`. Without it, queuing a reset_tenant violates `runs_kind`.
- **Dev today (read-only check, 2026-12-10):** both `genie_analytics` and `genie_cdp_warehouse` have
  `schema_migrations` with 0001, 0002 only; no `runs_reset_demo_tenant`; no runner running. So the dry run will report
  the runner guard and the new guard.
- `python -m runner request P K --tenant-id N --dry-run` (__main__.py :81-161): refuses `--dry-run` with `--wait`, and
  a kind with no plan ("offers no --dry-run", exit 2); otherwise prints `dry run: <p> <k> of Tenant N in <warehouse>
  would run these; nothing queued`, then the plan's lines, exit 0, in a read-only transaction as the transform. It
  reads only, needs no runner running, and needs no 0003. Dev's data-pipeline/.env: `PIPELINE_TENANTS=` (empty: every
  tenants/*.toml, so 9001 is installed).
- 7c's plan: `delete from raw_cdp.<t> where tenant_id = 9001;` or `-- raw_cdp.<t>: no such table yet, skipped`, then
  `-- then the CDP's dbt build (dbt/cdp, target cdp_warehouse)`.
- 7d's plan: `-- checks passed: …`, `-- step delete, as the transform, in one transaction:`, the deletes, the runs
  delete, `-- step raw, as the loader, in one transaction:`, the drop, `-- step dlt state: remove <dir>` / `none at`.
  **A refused reset prints only `-- refused: <message>` and exits 0.**
- `guard_no_active_run`: the Dashboard query already matches every run with `tenant_id = $TENANT_ID` (so a
  `dashboard reset_tenant` of the Tenant too); the CDP query matches `kind = 'build'` only.
- data-pipeline/README.md kinds rows :124, :126 and "A Dashboard reset" :130: the words `reset_plan` reuses.
- apps/cdp ResetDemoTenant.php (58 lines): docblock :12-18, signature :20-23 (`--sql`), `--sql` branch :33-37, catch
  :38-45 (stderr under `--sql`), closing message :53-54 (superuser psql). DemoTenantSeeder.php: `WAREHOUSE_TABLES`
  :61-62, `warehouseResetSql` :129-133, `warehouseResetStatements` :135-143. Its own messages (:196, :210-216, :234,
  :240) have no SQL or superuser advice: unchanged.
- CDP tests: tests/Feature/DemoTenants/DemoTenantSeederTest.php: reset test :198-214 asserts
  `delete from raw_cdp.members …` in the output; `--sql` test :246-268. Known failures elsewhere (multi-agent plan
  :8, :98): `CheckDemoTenant` arch tests and the extend test under `--parallel`: take a baseline first.
- AGENTS.md :17 (bin/demo-tenant) doesn't mention superuser deletes: **not touched**.
- No shellcheck installed: `bash -n` only (say so in the output file).

## Decisions
- **Migration guard checks every migration of this checkout**, not 0003 by name: each stem in
  `data-pipeline/runner/migrations/*.sql` must be in both queues' `pipeline.schema_migrations` (db.py's own record, not
  the constraint, which is one of 0003's three changes). It covers 0003 today and whatever the next reset change
  needs, with no constant to keep in step. Missing table (`to_regclass('pipeline.schema_migrations')` null) = none
  applied. If the coordinator wants 0003 only: a `RESET_MIGRATION=0003_reset_tenant` constant, same query.
- **`request` gets a `--planned` first argument** for kinds with a plan (runner/work.py `PLANS`): in a dry run it
  first runs `request … --dry-run` in data-pipeline (outside `run_in`, since it reads), prints it indented, and turns
  each `-- refused: …` line into `guard_fail`; a non-zero exit is a `guard_fail` too (dry run: reported at the end).
  Then, as before, `run_in … request … --wait`. Not a separate helper, so 7f swaps the insides of one function; not
  keyed on the kind name, so the script doesn't hard-code which kinds have plans. Without `--planned`, `request` is
  unchanged (sync, build and batch_build have no plan: their `--dry-run` would exit 2).
- **The CDP keeps no copy of the warehouse's table list**: the closing message names the run kind and its request
  line instead (the list lives once, in `CDP_RESET_TABLES`).
- A part-way failure: `reset_plan` says "A reset that stops part-way is finished by running it again" (each step is
  idempotent: the CDP's reset deletes 0 rows the second time, 7c's deletes and 7d's steps are safe to rerun).
  `request`'s failure message stays as is (shared with up).

## Changes, file by file

### bin/demo-tenant
- **Header** (:2-15):
  - reset line: `delete its data from the CDP, then from both warehouses through the runner (a cdp and a dashboard
    reset_tenant run); its login, Tenant rows and files stay`.
  - `--dry-run runs only the checks that read, and prints every other step and SQL statement without running it; a
    reset's runs print their own statements (the runner's request --dry-run, which only reads).` and `reset also needs
    both run queues migrated by this checkout's runner (it migrates them when it starts).`
  - `usage`: print the whole header (`sed -n '2,/^set -euo/p' "$0" | sed '$d; s/^# \{0,1\}//'`, or the fixed new last
    line), so it no longer stops mid-sentence.
- **`request`** :61-63:
```bash
# Queues a run with this checkout's runner and waits for it; the runner prints how it ended, and its error. A kind
# with a plan (runner/work.py PLANS: the resets) is named after --planned: a dry run then prints the run's own plan,
# from the runner's request --dry-run, which only reads, so it runs then too; a plan that refuses (-- refused: …) is
# a check that would stop a real run.
request() {
    local planned=0 plan line
    if [[ $1 == --planned ]]; then planned=1; shift; fi
    if [[ $DRY == 1 && $planned == 1 ]]; then
        printf "  [dry run] the runner's plan for this run (request --dry-run, which only reads):\n"
        if plan=$(cd data-pipeline && uv run python -m runner request "$@" --dry-run); then
            sed 's/^/    /' <<<"$plan"
            while IFS= read -r line; do guard_fail "${line#-- refused: }"; done < <(grep '^-- refused: ' <<<"$plan" || true)
        else
            guard_fail "The runner couldn't plan $1 $2 of Tenant $TENANT_ID (its error is above)."
        fi
    fi
    run_in data-pipeline uv run python -m runner request "$@" --wait || fail "That run failed (its error is above): stopped here."
}
```
  (The "of Tenant" wording uses `$*` if a planned kind ever takes no Tenant: write it from `$*`.)
- **`guard_no_active_run`** :167-182: CDP query `kind = 'build'` → `(kind = 'build' or tenant_id = $TENANT_ID)`, with
  `' of Tenant ' || tenant_id` in its format, as the Dashboard's; comment "3. None of the runs the Demo would request
  (its Syncs, resets, batch builds, CDP builds)…"; ok line: `no run of Tenant $TENANT_ID (a Sync or a reset), batch
  build or CDP build is queued or running.`
- **New guard** after it, `guard_queue_migrations` (comment "4. (reset) Both run queues have this checkout's
  migrations: a reset_tenant run needs 0003_reset_tenant's. Its runner applies them when it starts."):
```bash
guard_queue_migrations() {
    local database applied version missing=()
    for database in "$ANALYTICS" "$CDP_WAREHOUSE"; do
        applied=
        [[ $(psql_query "$database" "select to_regclass('pipeline.schema_migrations') is not null") != t ]] \
            || applied=$(psql_query "$database" "select version from pipeline.schema_migrations")
        for version in data-pipeline/runner/migrations/*.sql; do
            version=$(basename "$version" .sql)
            grep -qxF "$version" <<<"$applied" || missing+=("$version in $database")
        done
    done
    if [[ ${#missing[@]} -gt 0 ]]; then
        guard_fail "The run queues lack this checkout's migrations ($(printf '%s; ' "${missing[@]}" | sed 's/; $//')), which a reset's runs need. Restart bin/dev in this checkout: its runner applies the queue's migrations when it starts."
    else
        ok "both run queues ($ANALYTICS, $CDP_WAREHOUSE) have this checkout's migrations."
    fi
}
```
  `guards`: `[[ $1 != reset ]] || guard_queue_migrations` after `guard_no_active_run`; login becomes guard 5.
- **Removed**: `dashboard_reset_sql` :229-265 (with its comment) and `dlt_state_dir` :267-273.
- **`reset_plan`** :275-284:
```
This deletes Demo Tenant '$NAME' (Tenant $TENANT_ID)'s data from the shared dev databases, which every checkout uses:
  1. the CDP ($CDP_CUSTOMER): its Members, orders and Segment memberships (refused if it has points or Moments);
  2. $CDP_WAREHOUSE, a run of cdp reset_tenant: its rows in the raw_cdp tables the CDP's own reset empties (Members,
     their consents, POS Orders with their lines and payments, Segment memberships), as cdp_raw_loader; then a CDP
     build, which drops it from every mart;
  3. $ANALYTICS, a run of dashboard reset_tenant: its rows in every core, marts and staging table with a tenant_id,
     and its finished runs, as dashboard_transform; its raw datasets $RAW and ${RAW}_staging, as the loader; and dlt's
     local folder for its pipeline ${SLUG}_genie, on the runner's machine.
Each run refuses a Tenant below 9001; the second also one with a run queued or running. A reset that stops part-way
is finished by running it again.
Kept: the Keycloak login, the Tenant rows in both apps and the Dashboard's user, the CDP's Segments, and $DIRECTORY.
```
  ("as the loader" for the Dashboard: on dev that is `postgres`, so not named `dashboard_raw_loader`.)
- **`reset_steps`** :286-315:
```bash
reset_steps() {
    step "CDP: emptying Tenant $TENANT_ID"
    run_in apps/cdp php artisan demo-tenant:reset "$NAME" || fail "The CDP refused the reset (above): stopped, nothing else changed."

    step "CDP warehouse: a run of cdp reset_tenant (Tenant $TENANT_ID's raw_cdp rows, then a CDP build)"
    request --planned cdp reset_tenant --tenant-id "$TENANT_ID"

    step "Dashboard warehouse: a run of dashboard reset_tenant (Tenant $TENANT_ID's rows and runs, its raw datasets, dlt's local state)"
    request --planned dashboard reset_tenant --tenant-id "$TENANT_ID"
}
```

### apps/cdp/app/DemoTenants/ResetDemoTenant.php
- Docblock: drop the `--sql` sentences; "The warehouse's raw_cdp keeps its copies of these rows until the data
  pipeline runner's `cdp reset_tenant` empties them, which bin/demo-tenant reset requests next."
- Signature: drop `{--sql …}`.
- `handle`: drop the `--sql` branch; the catch becomes `$this->components->error($e->getMessage())` only.
- Closing message (:52-54):
  `The warehouse's raw_cdp still holds its copies, and the next CDP build would bring them back into the marts. The
  runner's cdp reset_tenant empties them, then builds (bin/demo-tenant reset requests it). By hand, from
  data-pipeline/:` then `  uv run python -m runner request cdp reset_tenant --tenant-id {id} --wait`.

### apps/cdp/database/seeders/DemoTenantSeeder.php
- Remove `WAREHOUSE_TABLES` (:61-62), `warehouseResetSql` and `warehouseResetStatements` (:129-143). Closing
  messages unchanged (no SQL or superuser advice).

### apps/cdp/tests/Feature/DemoTenants/DemoTenantSeederTest.php
- Reset test :198: rename to `demo-tenant:reset deletes the Demo's Members and orders and keeps the Tenant, so it seeds
  afresh, and leaves raw_cdp to the runner's cdp reset_tenant`; replace the SQL assertion with
  `->expectsOutputToContain('uv run python -m runner request cdp reset_tenant --tenant-id 9001 --wait')`,
  `->doesntExpectOutputToContain('delete from')`, `->doesntExpectOutputToContain('psql')`.
- Delete the `--sql` test :246-268.

### tools/tenant-generator/README.md, "Running a Demo"
- Requirements list: add **For `reset`, both run queues migrated** by this checkout's runner (bin/dev's runner
  applies them when it starts: restart it after pulling a new migration). The active-run item: "a Sync or reset of
  its Tenant, a batch build, or a CDP build".
- **`reset`** paragraph: the CDP's own reset in the app, then two runs through the runner: `cdp reset_tenant`
  (its `raw_cdp` rows as the loader, then a CDP build) and `dashboard reset_tenant` (its rows in every core, marts and
  staging table and its finished runs as the transform; its raw datasets as the loader; dlt's local folder). No
  superuser deletes. A reset that stops part-way is finished by running it again: each step is safe to repeat. Kept
  list unchanged.
- `--dry-run` paragraph: "…and every other step, and for each of a reset's runs the statements it would run (the
  runner's `request --dry-run`, which only reads)".

### AGENTS.md: not touched (its bin/demo-tenant line names no superuser delete).

## Expected `bin/demo-tenant reset kopitiam --dry-run` on dev today (no runner, queues at 0002)
```
==> Checking this checkout's stack
  No runner is running: start bin/dev in this checkout (…). …              (red, guard)
  ok: apps/dashboard/.env and apps/cdp/.env exist.
  ok: no run of Tenant 9001 (a Sync or a reset), batch build or CDP build is queued or running.
  The run queues lack this checkout's migrations (0003_reset_tenant in genie_analytics; 0003_reset_tenant in
  genie_cdp_warehouse), which a reset's runs need. Restart bin/dev in this checkout: …   (red, guard)
==> Reset
This deletes Demo Tenant 'kopitiam' (Tenant 9001)'s data … (the plan above)
  [dry run] would ask: Reset Demo Tenant 'kopitiam'? [y/N] (answering yes)
==> CDP: emptying Tenant 9001
  [dry run] in apps/cdp: php artisan demo-tenant:reset kopitiam
==> CDP warehouse: a run of cdp reset_tenant (…)
  [dry run] the runner's plan for this run (request --dry-run, which only reads):
    dry run: cdp reset_tenant of Tenant 9001 in cdp_warehouse would run these; nothing queued
    delete from raw_cdp.members where tenant_id = 9001;   … one per CDP_RESET_TABLES table (or "-- … skipped")
    -- then the CDP's dbt build (dbt/cdp, target cdp_warehouse)
  [dry run] in data-pipeline: uv run python -m runner request cdp reset_tenant --tenant-id 9001 --wait
==> Dashboard warehouse: a run of dashboard reset_tenant (…)
  [dry run] the runner's plan for this run (request --dry-run, which only reads):
    dry run: dashboard reset_tenant of Tenant 9001 in pool_1 would run these; nothing queued
    -- checks passed: Tenant 9001 (tenants/kopitiam.toml) loads only genie, …
    -- step delete, as the transform, in one transaction:
    delete from "core"."…" where tenant_id::text = '9001';   … per table
    delete from pipeline.runs where tenant_id = 9001 and status in ('succeeded', 'failed');
    -- step raw, as the loader, in one transaction:
    drop schema if exists "raw_kopitiam_genie", "raw_kopitiam_genie_staging" cascade;
    -- step dlt state: remove /Users/…/.dlt/pipelines/kopitiam_genie   (the folder exists on this machine)
  [dry run] in data-pipeline: uv run python -m runner request dashboard reset_tenant --tenant-id 9001 --wait
==> Done
Kept: … / Bring it back with: bin/demo-tenant up kopitiam
Dry run: nothing was changed, and a real run would stop at:   (stderr, exit 1)
  - No runner is running: …
  - The run queues lack this checkout's migrations (…) …
```
`up kopitiam --dry-run`: as today, except the active-run ok line's new wording; no migration guard.

## Tests (build phase)
- Baseline first: `cd apps/cdp && php artisan test --filter=DemoTenant` before any edit (note known failures).
- After: the same filter, then `composer test` (the CDP's whole suite, parallel, this worktree's test DBs). Output to
  notes-slice-7e-output.txt, with the baseline's failures for comparison.
- `bash -n bin/demo-tenant`; shellcheck isn't installed (say so). `bin/demo-tenant reset kopitiam --dry-run` and
  `bin/demo-tenant up kopitiam --dry-run`: record what each prints (exit 1 expected from the guards on today's dev).
- Mutation checks (temporary, reverted): `request` without `--planned` in reset_steps → the dry run prints no plan;
  the migration guard with a bogus migration name → it fails naming it; a `-- refused:` line fed to the loop (e.g.
  a queued 9001 Sync is not possible without writing, so test the loop by a stub `plan` in a scratch copy of the
  function only, not on dev).
- grep afterwards: no `--sql`, `warehouseReset`, `WAREHOUSE_TABLES`, `dashboard_reset_sql`, `dlt_state_dir`,
  `superuser` left in bin/demo-tenant, apps/cdp, tools/tenant-generator/README.md.
- Never: `up`/`reset` for real, restarting bin/dev or the runner, `runner migrate`, any write to dev.
