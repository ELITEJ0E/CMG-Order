# Slice 5: `bin/demo-tenant up | reset | check <name>`

**Status:** mapped 2026-12-03, not built. Exploration: [slice-4-5-map.md](slice-4-5-map.md) (§ references below). Needs slices 3 and 4.

**User's decisions:** the Demo runs on this worktree's stack, with its `bin/dev` and runner (the main checkout's is stopped). The Keycloak login comes from `realm-genie.json`; the script only checks it exists.

**Calls made for this slice:**
- **Runs go through the runner's queue**, not around it.
  - `python -m runner request … --wait` writes `pipeline.runs` rows. So the Dashboard shows "Updated", `DataHorizon`'s key moves (§2), and the queue's one-running-build guard holds.
  - The script refuses when the running runner isn't this checkout's: another checkout's runner refuses Tenant 9001, and a `batch_build` would run that checkout's dbt project (§9).
  - It also refuses when no runner is running. It never starts or stops one.
- **The raw schema is created, with its grants, before the first load.** Dev's dlt loads as `postgres`, and dbt runs as `dashboard_transform` (§8). Without the grant, slice 3's schema discovery quietly finds no `raw_%_genie` relation, and the build succeeds with no Demo rows.
- **No cache work.** `DataHorizon`'s key holds the last succeeded Sync's time, and `TenantRoster`'s the watermark's (§2). A reset deletes 9001's runs and `up` always ends in a new Sync and batch build, so stale keys go unread.
- **Reset is data only.** Kept: the Keycloak login, the `tenants` rows and the Dashboard user, the CDP's Tenant and Segments, and the generated files. This matches slice 2b and the CDP's reset.
- **The script stays thin.** All logic it needs lives in tested commands (slice 4): `registry`, both seeders, both checks, `demo-tenant:reset --sql`. The script orders them, guards them and asks before shared writes.

## The script

`bin/demo-tenant`, bash, in the house style (§6):
- `#!/usr/bin/env bash`, a usage header, `set -euo pipefail`, then `ROOT=…; cd "$ROOT"`;
- `step` and `fail`, `psql_file`, `docker exec genie-postgres psql -U postgres`;
- `usage()` from the header lines.
- `-y` skips the prompts; `--dry-run` prints every step and SQL statement without running any.

```
bin/demo-tenant up <name> [-y] [--dry-run]
bin/demo-tenant reset <name> [-y] [--dry-run]
bin/demo-tenant check <name>
```

**Every command first:**
- loads the entry: `eval "$(php tools/tenant-generator/tenant-generator registry "$name")"`. An unknown name fails with the list.
- checks `genie-postgres` is running.

`up` and `reset` also check the following.

**Guards (`up`, `reset`):**
1. **Runner:**
   - `pid=$(pgrep -f -- '-m runner( serve)?$')`. None: fail "Start bin/dev in this checkout".
   - Its cwd (`lsof -a -p $pid -d cwd -Fn`) must be `$ROOT/data-pipeline`. Otherwise, fail naming the other checkout.
   - Its start time (`ps -o lstart=`) must be later than the mtime of `data-pipeline/tenants/$SLUG.toml`. Otherwise, fail "Restart bin/dev: the runner started before the Tenant's file existed" (it reads Tenants once, at start, §9).
2. **The apps' config:** `apps/dashboard/.env` and `apps/cdp/.env` exist. Otherwise, fail "Copy your own .env into this checkout": the script never writes one.
3. **No active run:** no `pipeline.runs` row with `status in ('queued','running')` in `genie_analytics` for `(dashboard, tenant 9001)` or `(dashboard, batch_build)`, nor in `genie_cdp_warehouse` for `(cdp, build)`. Otherwise, fail with the run's id, kind and step.
4. **`up` only, Keycloak:**
   - the user `$EMAIL` exists in realm `genie` and belongs to an Organization whose `tenant_id` is `$TENANT_ID`;
   - read with `kcadm.sh get` as `admin` in `genie-keycloak`, GETs only (§7, §10).
   - Otherwise, fail: "This machine's realm predates the Demo login: see infra/keycloak/README.md". The script never creates it (decision C).

**`up <name>`:**
1. **Files:**
   - If `$DIRECTORY` is missing, run `generate` (`registry --generate-command`). If it exists, run `verify`.
   - If its manifest's anchor is earlier than `$RESOLVED_ANCHOR`, the Demo is stale. Prompt "The Demo ends on X; yesterday was Y. Reset and regenerate? [y/N]". Yes: run `reset`'s steps (without its own prompt), then `generate` with `--force` into the same directory. No: carry on with the old files.
2. **Prompt** (skipped with `-y`). Lists every shared write:
   - the CDP's databases `genie_cdp` and `genie_cdp_customer` (Tenant, Members, orders);
   - the Dashboard's app database (Tenant row, user);
   - `genie_analytics`: schema `raw_$SLUG_genie` and its grants; a Sync of Tenant $TENANT_ID; a **`batch_build` of `pool_1`, which rebuilds every Tenant in that warehouse**;
   - `genie_cdp_warehouse`: a CDP build (all Tenants' marts).
   - `[y/N]`; no: "Nothing changed."
3. **CDP:**
   - With no orders for the Tenant in `cdp_customer.pos_orders` (psql count): `php artisan db:seed --class=DemoTenantSeeder --force` in `apps/cdp`.
   - With orders: skip, and rely on step 7's check. A mismatch there tells you to `reset`.
   - Then `uv run python -m runner request cdp build --wait`, in `data-pipeline/`.
4. **Dashboard app:** `php artisan db:seed --class=DemoTenantSeeder --force` in `apps/dashboard` (idempotent).
5. **Raw schema and grants**, as superuser in `genie_analytics`, one transaction:
   ```sql
   create schema if not exists raw_<slug>_genie authorization dashboard_raw_loader;
   grant usage on schema raw_<slug>_genie to dashboard_transform;
   alter default privileges for role postgres in schema raw_<slug>_genie grant select on tables to dashboard_transform;
   grant select on all tables in schema raw_<slug>_genie to dashboard_transform;
   ```
   Same end state as `warehouse.sql` for a raw schema (§8), plus a default privilege for the tables dev's dlt creates as `postgres`. Rerunning `warehouse.sql` later is compatible.
6. **Dashboard pipeline**, in `data-pipeline/`:
   - `uv run python -m runner request dashboard sync --tenant-id $TENANT_ID --wait`: the genie load and the speed layer.
   - `uv run python -m runner request dashboard batch_build --warehouse pool_1 --wait`: makes the rows durable (§3).
   - Either failing stops the script, with the run's `error` from `pipeline.runs`.
7. **Checks:** `check`'s steps. Exit non-zero if either fails.
8. **Prints:**
   - Dashboard: `http://localhost:8000`, `$EMAIL` / `password`, Overview → sales by hour;
   - CDP: `http://localhost:8002`, the same login through Keycloak, Ordering Habits.
   - Plus the period: the Dashboard's default Last 28 Days ends today, and the Demo ends on the manifest's anchor.

**`check <name>`** (read-only, no prompt):
- `php artisan demo-tenant:check $NAME` in `apps/dashboard`, then in `apps/cdp`.
- Prints both summaries; exits 1 if either fails.

**`reset <name>`** (guards 1–3; a prompt listing every step; `-y` skips it):
1. **CDP app:** `php artisan demo-tenant:reset $NAME` in `apps/cdp` (it has no prompt). It refuses if points or Moments exist, and the script stops.
2. **CDP warehouse:** `php artisan demo-tenant:reset $NAME --sql | docker exec -i genie-postgres psql -U postgres -d genie_cdp_warehouse -1 -v ON_ERROR_STOP=1`. Then `runner request cdp build --wait`: the marts are full tables, so the build drops 9001 (§7).
3. **Dashboard warehouse**, one transaction in `genie_analytics`:
   - a `do` block deletes `where tenant_id = $TENANT_ID` from every base table in `core`, `marts` and `staging` that has a `tenant_id` column (from `information_schema.columns` joined to `tables` with `table_type = 'BASE TABLE'`, §7);
   - `delete from pipeline.runs where tenant_id = $TENANT_ID` (guard 3 ensured none is active);
   - `drop schema if exists raw_<slug>_genie, raw_<slug>_genie_staging cascade`. dlt's state lives inside them (§7).
   - Core, marts and raw go together, or the next build re-adds core rows that no mart rebuilds (§7).
4. **dlt's local working directory** for pipeline `<slug>_genie`, at the pipelines dir the loader uses (dlt's default `~/.dlt/pipelines/` unless slice 3 sets `pipelines_dir`): `rm -rf` that one folder only, after checking that the path ends in `/<slug>_genie`.
5. **Prints** what was kept: the Keycloak login, the Tenant rows and the Dashboard user, the generated files.

## Carry-overs from slices 3 and 4 (coordinator, 2026-12-03)

- **`registry <name>` prints** `NAME`, `TENANT_ID`, `ARCHETYPE`, `SEED`, `DAYS`, `ANCHOR`, `RESOLVED_ANCHOR`, `DIRECTORY` (relative to the repo root), `SLUG` and `EMAIL`, shell-quoted where needed. `--generate-command` prints the `generate … --force` line. Unknown name: exit 1 on stderr.
- **`demo-tenant:reset --sql`** (CDP) prints the `raw_cdp` deletes only, one per line, and resets nothing. So `reset` runs the plain command first, then pipes `--sql` into psql.
- **The CDP seeder's closing message** (`apps/cdp/database/seeders/DemoTenantSeeder.php:207`) still says to run the Portal's seeder for the login. Point it at the realm login (`infra/keycloak/README.md`) and at `bin/demo-tenant up <name>`.
- **The CDP's `symfony/yaml` (8.1.9) misreads two bundled Archetypes** (`{ Milk Tea: 6 }` becomes `Milk`). Run `composer update symfony/yaml` in `apps/cdp` (lock only), then the CDP's DemoTenants tests. If the CDP's slug test lists brand names as literals only because of this bug, read them from the Archetypes instead.
- **A Demo that isn't generated** fails its Sync (risk 4 in notes-slice-3.md). `up` generates before it requests anything. Note it in the README: a checkout with `tenants/kopitiam.toml` but no `.demo-tenants/kopitiam` can't Sync Tenant 9001.

## Docs

- `tools/tenant-generator/README.md`: a "Running a Demo" section: what `bin/demo-tenant` needs (this checkout's `bin/dev`, your `.env`s, the realm login), the three commands, what reset keeps, and that the batch build rebuilds every Tenant in `pool_1`.
- The root `CLAUDE.md` project list: one line for `bin/demo-tenant` beside `bin/setup` and `bin/dev`.

## Tests

- **No bash test framework is in the repo**, and none is added. The logic lives in slice 4's tested commands.
- **The script's own checks** are run by the verifier with `--dry-run`, on this machine:
  - `up` and `reset` print the steps and SQL above, in order;
  - an unknown name, a missing `.env`, no runner, another checkout's runner, and an active run each fail with their message;
  - `check` needs no prompt.
- `bash -n bin/demo-tenant`, and `shellcheck` if installed.

## The end-to-end run (coordinator, with the user)

Not delegated, because it writes to shared databases. The coordinator tells the user first, then:
1. Confirm the worktree's `bin/dev` is running, and `apps/dashboard/.env` exists (the user's copy).
2. `bin/demo-tenant up kopitiam`. Both checks pass: the Dashboard on 25,605 completed orders by placed hour, the CDP on its `pos_orders` and its 7,682 Members' orders.
3. Sign in: Dashboard sales by hour, CDP Ordering Habits; screenshots for the user.
4. `bin/demo-tenant reset kopitiam -y`, then `check` fails (empty). Then `up` again, and the checks pass. This proves the reset is complete.

## Done when

- `bin/demo-tenant` exists and is executable; `bash -n` is clean.
- The dry-run checks pass under the verifier.
- The README section is written.
- The end-to-end run passes with the user, and the log records the counts.
