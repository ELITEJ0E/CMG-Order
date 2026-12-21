# Map: slices 8e (the Hungry House Demo, Tenant 9003) and 8f (every Demo on staging)

2026-12-16, branch `feature/hungry-house-demo`, with 8c uncommitted and 8d not built. Nothing was built, loaded, started
or written but this file. Each claim is **queried** (dev's databases, Docker, a measured run of the generator), **read**
(code, with its line) or **inferred**.

## In short

1. **8e is two slices.** `apps/cdp/database/seeders/DemoTenantSeeder.php:64-71` seeds *every* Registry entry and throws when
   one's files are missing (:149-156), so the moment the Registry has two Demos, each `up` depends on the other's files.
   Fix that, the checks' memory and the login first (**8e-1**); then add the entry and load it (**8e-2**).
2. **Start at `days: 90`.** The files and the batch build fit at 182 too, but the CDP's check runs out of PHP memory there,
   and dev's Docker VM has too little disk while Tenant 9002 is still loaded.
3. **The 1,800 s limit is no longer the danger.** pool_1, with 9002's 915,402 orders in it, built in 5 min 41 s at one
   thread on 2026-12-14. The old 29 min 35 s was before the loyalty fix (79aa98ab).
4. **A Demo's night is never incremental:** each load re-stamps every order, so dbt rebuilds all of that Demo's rows.
5. **8f:** `bin/demo-tenant up --all`, each Demo in its own process, at 02:00 instead of 02:30.

Settled, not reopened: 9003, `hungry-house`, "Hungry House", `demo-hungry-house@genie.test`, `tenant-9003`, source `genie`,
78 stores, about 10,000 orders a day, 40,000 customers, seven channels. 8d lands before 9003's first load: `dim_outlets`
is incremental, so stores loaded earlier would read "Unassigned" until their next load.

## 1. Every place a new Demo Tenant needs an entry

Copied from 9001. `7j-kopitiam-chain-9002.patch` did the same for 9002 and still applies (queried: `git apply --check`),
but is older than staging's realm file, so it misses that one.

| File | What | Caught today if missing? |
|---|---|---|
| `demo-tenants.yaml:2-7` | `hungry-house`: archetype, tenant 9003, seed, `days`, anchor `today` | It is the source |
| `data-pipeline/tenants/hungry_house.toml` (new) | As `kopitiam.toml`: dataset `raw_hungry_house_genie`, `demo_directory = ".demo-tenants/hungry-house"`, `data_source_id = 9003` | **No test.** Only `bin/demo-tenant`'s guard, at run time |
| `data-pipeline/tests/test_tenant_config.py:145-155` | Add to the first pool's list | Yes: fails |
| same, `:275-302` | Add to `== ["kopitiam"]` (:288) | Yes: fails |
| `infra/keycloak/realm-genie.json` | User (9001's at :297), Organization (:416-434) | Yes: `RegistryRealmTest` |
| `infra/staging/keycloak/realm-genie.json` | User (:52-70, password `${DEMO_TENANT_PASSWORD}`, `cdp/admin` only), Organization (:288) | Yes: `RegistryRealmTest` |
| `infra/keycloak/README.md:29,40` | Organizations row, Dev users table | No |
| `infra/docker/.env.example:57`, `docker-compose.yml:209-212,596-598` | Comments that name Kopi Lane: say "the Demo Tenants" | No |
| `tools/tenant-generator/README.md` | The Registry's example and list | No |
| staging `.env` `PIPELINE_TENANTS` | Add 9003, on the host | Only at run time (`runner/service.py:160-161`) |

- **The toml's name has an underscore.** `RegistryEntry::slug()` turns `-` into `_`. The plan's row 8e says
  `hungry-house.toml`: wrong.
- **Gap to close:** the test at :275-302 goes from toml to Registry only. Add the reverse: every entry has its toml, with
  its dataset, directory and `data_source_id`.
- **No entry needed** (read): both seeders, both `demo-tenant:check`, `:reset`, the dbt models and demo data tests, the
  runner. They read the Registry or work by ID from 9001 up. `DemoTenantTest`, `DemoTenantSeederTest`,
  `test_genie_source`, `test_runner`, `test_sync` and core's `RegistryTest` use fixtures of their own.
- **Names repeat, harmlessly** (queried): the dev Dashboard already has Tenants 3 and 4 called "Hungry House", and neither
  app has a unique constraint on the name. In Keycloak the Organization is `Hungry House (#9003)`.

### What breaks with a second entry: the CDP's seeder

`bin/demo-tenant:651` runs `db:seed --class=DemoTenantSeeder` with no name, and the seeder loops over the Registry. So:

- `up hungry-house` fails at the CDP when `.demo-tenants/kopitiam` is missing. It is missing in this checkout (queried).
- On staging, `up kopitiam` would fail from 8e's deploy until 9003's files exist there.
- Each `up` also verifies and extends the other Demo, and one Demo's failure stops the other.

**Build:** `php artisan demo-tenant:seed {name} {--registry=}`, beside `demo-tenant:check` and `:reset`, called by
`bin/demo-tenant`; the seeder class keeps the work and takes the entry. The Dashboard's seeder
(`apps/dashboard/database/seeders/DemoTenantSeeder.php:35-42`) loops too, but reads no files and is idempotent: leave it.

## 2. The login on a running Keycloak

- The realm file is read only when the realm doesn't exist (`infra/keycloak/README.md:9`). Dev's has `tenant-9001` and
  `tenant-9002`, **no 9003** (queried). Staging's has only what the runbook's step 4 made by hand (read).
- **Don't re-import.** It gives every user a new subject (README:19), which means deleting the Dashboard's SSO users and
  `migrate-fresh` on the CDP: every Demo's data goes.
- `ensure_clients.py` (run by `bin/setup:324`) adds missing *clients*, not users or Organizations.

**Build:** `bin/demo-tenant login <name> [--stack dev|compose] [--dry-run]`. It reads the user and Organization from that
stack's realm file and creates what is missing: user, password, client roles, Organization, attributes, membership. Run
again, it changes nothing. One command then serves both stacks, any Demo, and the README's "reports it missing" case.

- It reuses `kcadm()` (`bin/demo-tenant:410`) and ends with `guard_login` (:423), which already checks the result.
- On compose the password must not pass through the host's argument list: expand `$DEMO_TENANT_PASSWORD` inside the Keycloak
  container. `kcadm()` runs a fixed `bash -c`, so this needs a variant of it.
- On compose it also makes the Dashboard's Tenant and user (section 6), since the seeder can't run in that image.
- The alternative, extending `ensure_clients.py`, covers dev only.

**`infra/keycloak/themes/` doesn't overlap today** (read): `run.sh` only reads `../realm-genie.json` and runs its own
container on :8181. Its planned next slice sets `loginTheme` in both realm files, a different line from 8e's: whichever
lands second rebases. 8e stages its files by path and leaves `themes/` alone.

## 3. `bin/demo-tenant up hungry-house` on dev, step by step

Times are for 90 days, inferred from 9002 (919,758 orders, 25 stores) and the generator runs below, unless marked.

| # | Step | Writes to | Time | Blocks or slows |
|---|---|---|---|---|
| 1 | Preflight and guards (:237-440) | nothing | seconds | |
| 2 | Plan, then asks (:577, :604) | nothing | seconds | |
| 3 | Generate (:633) | `.demo-tenants/hungry-house`, 698 MB | 20 s (measured) | one CPU |
| 4 | CDP seed (:645) | `genie_cdp.cdp_app.tenants`, Segments; `genie_cdp_customer.cdp_customer.*` | 4-6 min | One transaction: the CDP stays usable |
| 5 | `cdp build` | `genie_cdp_warehouse`: `raw_cdp` and marts, all Tenants | 1-2 min (61 s with 9002 on 12-08) | CDP marts swap at the end |
| 6 | Dashboard seed (:698) | database `postgres`, schema `genie`: Tenant, user | seconds | |
| 7 | `raw_schema` (:657) | `genie_analytics`: schema `raw_hungry_house_genie`, grants | seconds | |
| 8 | `dashboard sync` (:705) | raw tables, then the speed layer | about 2.5 min (9002: 2 min 25 s) | The queue |
| 9 | `dashboard batch_build` (:707) | pool_1's `core` and `marts`, all Tenants | 7-9 min | The queue; the Dashboard's queries slow down |
| 10 | Both checks (:667) | nothing | about 45 s | |

About 16 to 22 minutes in all. The runner runs one job at a time across all warehouses, so a Sync someone presses meanwhile waits.

**Restart first:** the runner reads tenant files at start (`runner/service.py:11-12`); start it after the toml is added
(`guard_runner`, :307, refuses otherwise). None runs now, and nothing listens on :8000 or :8002 (queried). Restart a
Dashboard that started before the toml too (`placementProblem`, its seeder :114-126). The app's queue workers: no.

**Undo:** `bin/demo-tenant reset hungry-house`, *before* removing the toml (`runner/work.py:330-338` refuses a Tenant with
none). It clears the CDP's rows, `raw_cdp`, the raw schemas, `core` and `marts` rows, finished runs and the dlt state. It
keeps, for removal by hand: the Keycloak user and Organization, the Tenant rows and Dashboard user, the CDP's Segments, the
files. Space from deleted rows is reused, not given back to the disk.

### What 9001 and 9002 left: it matters

All queried.

- **9002 is still fully loaded** (915,402 warehouse orders, 919,758 CDP orders, 40,000 members, its raw schemas at 3.9 GB),
  with no toml or Registry entry. It is about 8 GB (inferred from its share of each table).
- **Every dev build ends with a failed `demo data` step**, because 9002 stops at 12-07 and 9001 at 12-10. CDP runs 16 and 17
  failed for 9002 alone. `up` reports this as a warning (exit 3), but it would hide a real failure of 9003's.
- 9001 is fixed by `bin/demo-tenant up kopitiam`. 9002 can be neither extended nor reset without its patch.
- The VM's disk has **18.2 GB free of 97.9**. Docker's build cache holds 24.6 GB that can be reclaimed.

**Superseded: the user keeps 9002 (section 8, A).** The proposal was to clear it first: apply the patch, start the runner, `bin/demo-tenant reset kopitiam-chain`, reverse the patch. Do it
before 8e's edits: both touch the same lines. This deletes data, so it is the user's call (decision A).

## 4. Measuring, and the `days` to start with

### Already measured

The generator, queried on 8c's uncommitted tree (seed 42, PHP's 128 MB limit, machine busy):

| `days` | Orders | Files | Generate | Verify | Peak RSS |
|---|---|---|---|---|---|
| 90 | 907,420 | 698 MB | 19.7 s | 12.1 s | 134 MB |
| 182 | 1,834,291 | 1.4 GB | 38.6 s | 24.7 s | 134 MB |

The generator streams: `days` doesn't change its memory. A Hungry House order is bigger than 9002's: 3.36 lines against
2.57, 1,148 payload bytes against 997 (60,000 orders of each).

What 9002 says about the rest (its 90 days, 25 stores):

| | 9002 | 9003 at 90 | 9003 at 182 |
|---|---|---|---|
| dlt load | 77-98 s | about 100 s | about 200 s |
| pool_1 build, one thread | 5 min 41 s with 9002 in it, but not reloaded (12-14); 9002 alone, full, 53-57 s | 7-9 min | 8-11 min |
| CDP seed | not recorded; 9001's 26k orders took 6 s | 4-6 min | 7-10 min |
| Disk, all databases | about 8 GB | 8-9 GB | 16-18 GB |

Every 9003 figure there is inferred. More stores mean more mart rows per order (78 against 25), which 9002 can't show.

### What the limits mean

- **1,800 s per run** (`runner/settings.py:15`): 9002's first build took 29 min 35 s and an earlier one was stopped at the
  limit. Of that, 629 s was five tests on one loyalty table, since fixed: the whole loyalty table now builds in 6.6 s
  (queried, 12-14). `PIPELINE_TIMEOUTS=batch_build=3600` (:116-124) is there if it is needed. Don't raise it in advance.
- **A night is a rebuild of the Demo.** The `genie` source has no cursor (`genie/source.py:173-213`): each load merges all
  orders and stamps them with the run's `ingested_at`, and `fct_orders.sql` takes every order newer than the watermark. It
  also rewrites every raw row, which doubled 9002's raw table (1.2 GB live, 2.5 GB on disk). The cure is a load of only the
  orders completed since the last one, from dlt state. That's its own slice, worth it if staging's nights are slow.
- **Staging's 3.8 GiB:** swap is nearly full already, the runner and Postgres are each capped at 1 GB, and `demo` has no cap
  (`docker-compose.yml:217,331,487-508`). Load 9003 there only after the upgrade to 8 GB. Then keep the two caps, and give
  `demo` a `mem_limit` of 768m once its peak is known: the checks need 512 MB of PHP (section 5).
- Dev's Postgres container has no memory limit, so compare its peak with 1 GB yourself.

### How to measure

Run `up` with `time`; it prints each step. Around it:

```sh
S=/private/tmp/claude-502/s/451156139277/scratchpad
# memory, in a second shell; Ctrl-C, then the peak per container
while sleep 2; do docker stats --no-stream --format '{{.Name}} {{.MemUsage}}'; done > $S/mem.txt
# the runner and PHP run on the Mac, not in a container
while sleep 2; do ps -axo rss=,command= | grep -E 'runner|dbt|artisan' | grep -v grep | cut -c1-120; done > $S/rss.txt
# disk, before and after each step
docker exec genie-postgres psql -U postgres -tAc "select datname, pg_size_pretty(pg_database_size(datname)) from pg_database order by pg_database_size(datname) desc limit 6"
docker exec genie-postgres df -h /var/lib/postgresql
# how long each run took
docker exec genie-postgres psql -U postgres -d genie_analytics -tAc "select id, kind, status, finished_at - started_at from pipeline.runs order by id desc limit 5"
```

- **Generation alone:** `/usr/bin/time -l php tools/tenant-generator/tenant-generator generate --archetype=hungry-house --seed=42 --anchor=<today> --days=90 --out=$S/hh90`.
- **The slowest models:** `data-pipeline/dbt/dashboard/target/pool_1/run_results.json`, sorted by `execution_time`. The
  watermark step overwrites it, so use `dbt/dashboard/logs/pool_1/dbt.log` for the main build.
- **A night:** the next day, `up hungry-house` again (extends the files, Syncs, builds). That is the real nightly figure.
- **182:** `reset`, set `days: 182`, `up`. Without the reset, `up` refuses: the files differ from the Registry (`files()`, :535).
- Staging runs dbt on one thread; set `DBT_THREADS=1` for the dev runner, or the figures flatter it.

### Which `days`

**90 first.** Go to 182, which gives the CDP's comparisons a full "before" period, only if all of these hold at 90:

| Measure, at 90 | Stay at 90 if over |
|---|---|
| `batch_build`, one thread | 900 s (staging is slower, and the limit is 1,800) |
| Sync | 180 s |
| CDP seed | 6 min |
| Postgres peak during the build | 900 MB |
| Runner's peak | 800 MB |
| VM disk free afterwards | under 20 GB (182 needs about 9 more, plus room for reloads): likely, unless 9002 goes and the build cache is pruned |
| `demo-tenant:check`, either app | 256 MB |

If 90 itself breaks the runner's limit, find the slow model before lowering `days`.

## 5. Do the checks work at this size?

Simulated outside Laravel with the core's own classes on the generated files (queried):

| `days` | Cells filled (outlet × date × hour) | Time | Peak memory | At PHP's 128 MB |
|---|---|---|---|---|
| 90 | 95,404 of 101,283 | 12.3 s verify + 7.2 s | 103 MB | Passes here; with Laravel loaded, borderline (inferred) |
| 182 | 193,642 of 204,787 | 24.8 s + 14.8 s | 196 MB | **Fatal error** |

- The databases aren't the problem: grouping 9002's orders by outlet and hour takes 22 ms on the Dashboard's and 600 ms on
  the CDP's (queried). The memory is `HourlyOrderCounts` and both `CheckDemoTenant` classes holding every cell.
- **Build in 8e-1:** run both checks with `php -d memory_limit=512M` in `bin/demo-tenant:667-676` (and `check`, :735).
  Comparing one outlet at a time would be flat in memory, but is a rewrite of three classes to save 100 MB: not now.
- The seeder streams (chunks of 500, :301-316). Measure it anyway: nobody has at this size.
- The dbt demo tests are fine: the Dashboard's raw side reads 9001 and 9002 in 1.8 s (queried).

## 6. 8f: staging

### Where Kopi Lane is named

| Place | Lines | Becomes |
|---|---|---|
| `infra/staging/host/systemd/demo-tenant.service` | 1, 7, 18 (`ExecStart … up kopitiam`) | `up --all -y --stack compose --no-batch-build` |
| `demo-tenant.timer` | 1-3, 6-8, 10, 13 | "the Demo Tenants"; 02:00 |
| `infra/docker/docker-compose.yml` | 210, 596 | comments |
| `infra/staging/README.md`, Demo Tenants | 1019-1155 | steps that start with `name=hungry-house` |

The Demo image names no Tenant (`apps/cdp/Dockerfile:83-89`): it carries the whole Registry. A new Registry entry does need
it rebuilt, which `up` on compose does.

### The loop

- `registry --names` in `RegistryCommand.php`, which today requires a name. Registry order, so Kopi Lane, the small one,
  goes first.
- `bin/demo-tenant up --all`: one `"$0" up <name> …` process per Demo. A failure is noted, the next Demo still runs, and the
  end lists `ok` and `failed` per Demo and exits 1 if any failed, so `systemctl` shows the unit failed and the journal says
  which. Not a systemd template unit per Demo: two timers would race for one queue, and a new Demo would need host work.
- Refuse `--all` with a name, with `reset`, and without `-y` unless it is a dry run.

### Do two Demos fit between 02:30 and 03:00?

**Not safely.** Kopi Lane takes 1-2 minutes. Hungry House at 90 days is probably 8-13 minutes on staging, and at 182 days
15-25 (both inferred). An overrun matters: from 03:00 the nightly's runs are queued, so `guard_no_active_run` (:367) fails
the next Demo, or files are rewritten while the nightly's load reads them. Two changes:

1. **Start at 02:00.** `TimeoutStartSec=1h` then ends a stuck run at 03:00, as the nightly starts.
2. **Don't load twice.** The 02:30 Sync and the 03:00 `full_sync` load the same orders and both refresh the speed layer
   (`sync/run.py`). Let the timer's flag skip the Sync as well as the batch build, and rename it `--before-nightly`. On
   compose no check reads the Dashboard, so nothing in `up` misses the Sync. A hand-run `up` still Syncs.

### Heredocs in the Demo steps

One (read): **step 5, README:1073**, `docker compose exec -T php php artisan tinker <<PHP`. The raw file indents the closing
`PHP`, so pasted from it the shell waits forever. It also escapes every `$` and names Tenant 9001 and Kopi Lane throughout. (Three more, at 555,
710 and 750, are outside the Demo steps.)

**Replacement:** a Dashboard command, `php artisan demo-tenant:user {tenant} {name} {email}`, password on stdin, doing what
the tinker block does (ID reserved, sequence untouched, refuses a Tenant of another name or a user of another Tenant). It
must not use the generator's core, which that image lacks; the seeder then calls the same class, so there is one version,
with tests. `bin/demo-tenant login --stack compose` runs it, and steps 4 and 5 become:

```sh
name=hungry-house
bin/demo-tenant login $name --stack compose --dry-run
bin/demo-tenant login $name --stack compose
```

Every other step takes `$name`, with the Tenant's number from `registry $name`. No step has a heredoc or a line that
depends on its indentation.

**One password for every Demo on staging** (`DEMO_TENANT_PASSWORD`), as both realm files and Compose already assume.

## 7. Order of work

8d is committed first. Tell the user before: starting the runner, any load or reset, and running tests in this checkout.

**8e-1: ready for a second Demo** (no shared data touched)

1. Tests first: `DemoTenantSeederTest` (two entries, one without files: the named one seeds, the other is untouched; an
   unknown name is refused); the new Dashboard command's test; a Registry entry without a toml fails
   `test_tenant_config.py`; `RegistryCommandTest` for `--names`.
2. `demo-tenant:seed {name}`; `bin/demo-tenant` calls it.
3. The checks' `memory_limit`.
4. `demo-tenant:user`, then `bin/demo-tenant login`.
5. Check: both apps' `composer test`, the generator's and the pipeline's suites, `bash -n bin/demo-tenant` (shellcheck isn't installed here), and
   `up kopitiam --dry-run`.

**8e-2: the Demo**

1. Time the builds and record disk and memory with 9001 and 9002, before 9003 (9002 stays: section 8, A).
2. The entry at `days: 90`, the toml, both realm files, the test lists, the docs. `RegistryRealmTest` fails until the realm
   files are done.
3. `login hungry-house --dry-run`, then for real.
4. `up hungry-house --dry-run`, then for real, measured. Also `up kopitiam`, so `demo data` can pass.
5. Check: the `demo data` step is green for every Demo; the check passes in both apps; sign in to both as
   `demo-hungry-house@genie.test`: 78 stores in five regions, seven channels, none "Unknown" or "Unassigned". The next day,
   the nightly figure, then 182 if the table allows. Figures go in the plan's log.

**8f: staging**

1. Tests for `--names` exist; add a run of `up --all --dry-run` with one broken entry: the other still runs, exit 1.
2. `up --all`, `--before-nightly`, the units, the runbook.
3. Check: `systemd-analyze verify` on the units in a Linux container; each runbook block pasted from the raw file into
   `bash -n`. Applying it on the host is the user's, after the 8 GB upgrade.

**Size.** By what must be checked, 8e is over one slice, so it is cut as above. 8e-1 is about 12 files in four codebases; if
it runs over, cut `login` and `demo-tenant:user` into a slice of their own, before 8e-2. 8e-2 is mostly waiting: about 20
minutes a load, two loads if 182 is tried, and a night between. 8f is the smallest; `--before-nightly` can be cut from it.

## 8. Decisions

### For the user

**A. Tenant 9002 on dev**
- **Answered (the user, 2026-12-16): (b), keep it,** to see the load as Tenants grow. Measure before and after 9003.
- **Decision:** whether to delete the benchmark Tenant 9002 from dev before loading Hungry House.
- **Options:** (a) delete it; (b) keep it, and prune Docker's build cache for space.
- **Recommendation:** (a): it is stale, fails every build's Demo check, and can be generated again.
- **If you don't answer:** (b), unpruned, at 90 days.
- **Details:** section 3, "What 9001 and 9002 left".

**B. How many days the Demo covers**
- **Decision:** 90 or 182 days of orders.
- **Options:** (a) 90, then 182 if the measurements allow; (b) 182 at once; (c) 90 for good.
- **Recommendation:** (a): 182 gives the CDP a full "before" period, but doubles disk and load time.
- **If you don't answer:** (a).
- **Details:** section 4, "Which `days`".

**C. Writing to the shared Keycloak, and starting the runner**
- **Decision:** whether the build may add the login to dev's Keycloak and run the load in this checkout.
- **Options:** (a) yes, telling you just before; (b) you run both commands.
- **Recommendation:** (a): it adds one user and one Organization and changes no other.
- **If you don't answer:** 8e-1 and the files of 8e-2 are built; nothing is loaded.
- **Details:** sections 2 and 3.

### With a default, for the notes

1. The CDP seeds one named Demo; the seeder no longer loops.
2. `bin/demo-tenant login` adds missing logins; no realm is re-imported.
3. The checks get 512 MB; no rewrite.
4. The 1,800 s limit stays. An incremental `genie` load is a later slice, if staging's nights need it.
5. The timer moves to 02:00 and skips the Sync; a failed Demo doesn't stop the next.
6. One password for all Demos on staging.

## Wrong or missing in the plan

- Row 8e: the toml is `hungry_house.toml`, not `hungry-house.toml`.
- Row 8e: the Dashboard's seeder needs no change; the **CDP's** does.
- Row 8e leaves out `test_tenant_config.py`, `infra/keycloak/README.md`, and that 9002 is still loaded on dev.
- Row 8f: `up --all` and `registry --names` don't exist, and two Demos don't safely fit in the half hour.
- A "nightly-sized incremental build" doesn't exist for a Demo: each night rebuilds it.
