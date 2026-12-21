# Multi-agent development: a test database per worktree

**Status:** Built 2026-12-02 on `chore/laravel-worktree-testing`. Research write-up: [Worktree test databases](https://claude.ai/artifact/RUqjyJoLkV7j8cnzUFYkEK), a claude.ai page (its source is kept local, in `.claude/artifacts/`).

**Where it stands:** steps 1 to 6 built and checked in this worktree, against `genie_*_testing_tenant_sim`:

- Tenant Portal: 70 of 70 pass; the helper's own 11 tests pass (`apps/tenant-portal/tests/Unit`).
- CDP, `--parallel`: workers used `…_tenant_sim_test_1` to `_test_12` and dropped them on exit. 1,491 of 1,495 pass; the 3 failures are `DemoTenantSeederTest`'s `demo-tenant:reset` tests, which fail the same way without the bootstrap (this branch's work).
- Dashboard, serially: 611 of 612 pass. The one error, `OrderCancellationsMetricsQueryTest` (`TenantNotPlaced`), fails the same way without the bootstrap.

**Found while building:**

- **The Dashboard's tests depended on tables left by earlier runs.** Pages read marts that only some tests create, so on a new database a test that renders a page failed. `Tests\TestCase` now runs every `ensure…Table(s)()` helper once per process (`createEveryMartTable()`).
- **The Dashboard under `--parallel` runs out of Postgres connections** ("too many clients already", 12 workers against `max_connections` 100). Fixed 2026-12-09: every app's `--parallel` runs 4 workers (see "Parallel runs" below).
- **The Dashboard's serial suite needs more than 128 MB** (`WorkbookPayload`); it was run with `-d memory_limit=1G`. The CDP sets 512M in its `phpunit.xml`; the Dashboard does not. Not changed.
- **A new worktree needs its front end built** (`pnpm run build` in the app) before page tests pass: `public/build/manifest.json` is per checkout.
- The double suffix is prevented by `GENIE_TEST_DB_SUFFIX_APPLIED`, which the first process sets and its workers inherit, rather than by checking the name's ending (a worktree named `…-testing` would defeat that).

**Code:** `apps/dashboard`, `apps/tenant-portal`, `apps/cdp` (their `phpunit.xml` and `tests/`), `bin/`, `tools/`.

## Why

Several agents work at once, each in its own git worktree. Every worktree's tests use the same databases, because the names are fixed in each app's committed `phpunit.xml`:

| App | Test databases | How a run resets them |
|---|---|---|
| Dashboard | `genie_testing` (the app's, and the `pool_1` warehouse's) | `tests/Support` helpers clear and rebuild the marts' tables |
| Tenant Portal | `genie_portal_testing` | `RefreshDatabase` |
| CDP | `genie_cdp_testing`, `genie_cdp_customer_testing`, `genie_cdp_warehouse_testing` | `Tests\RefreshDatabases` (`migrate:fresh` on two), under `--parallel` |

Two agents running one app's tests at the same time wipe each other's tables mid-run. A test then passes alone, fails on the next run and passes again, with no code change.

`--parallel` does not prevent this. Laravel names a worker's copy `{database}_test_{token}`, and `Tests\ParallelDatabases` does the same for the CDP's other two, but every worktree starts from the same base name, so two worktrees' worker 1 both use `genie_cdp_testing_test_1`.

Today the rule in `CLAUDE.md` ("tell the user before you run the whole test suite") is what keeps runs apart. It makes the user the lock.

## Where we end up

Each linked worktree gets its own test databases, named after its folder. The main checkout and CI keep today's names.

```
genie-suite/              genie_cdp_testing                      (unchanged)
genie-suite-tenant-sim/   genie_cdp_testing_tenant_sim
                          genie_cdp_testing_tenant_sim_test_1    (--parallel worker 1)
genie-suite-mp-cdp/       genie_cdp_testing_mp_cdp
```

An agent runs tests however it likes (`composer test`, `php artisan test --filter=…`, `vendor/bin/pest`) and gets its worktree's databases every time, without asking first.

## How

### The suffix

- Taken from the worktree's folder name, not the branch: a branch is renamed and holds slashes, the folder lasts as long as the worktree.
- `genie-suite-` is dropped from the front, the rest is lowercased, and each run of characters outside `a-z0-9` becomes `_`: `genie-suite-tenant-sim` gives `tenant_sim`.
- A checkout whose `.git` is a folder is the main checkout and gets no suffix. A linked worktree's `.git` is a file.
- `GENIE_TEST_DB_SUFFIX` overrides it: empty for none (CI), or a name, for two agents sharing one checkout.

### Where it runs

In each app's PHPUnit bootstrap, not in a wrapper script. A wrapper covers only the command that calls it, and agents call several. The bootstrap runs for every entry point and in every `--parallel` worker.

PHPUnit applies `phpunit.xml`'s `<php>` block and then loads the bootstrap file (`PHPUnit\TextUI\Application`: `PhpHandler`, then `BootstrapLoader`), so the bootstrap sees the committed names and can replace them before Laravel boots.

The bootstrap, per app:

1. Loads `vendor/autoload.php`, as now.
2. Works out the suffix. With none, it stops here.
3. Appends the suffix to each of the app's test database variables, in `putenv`, `$_ENV` and `$_SERVER`.
4. Creates each database that does not exist, connecting to `postgres` as the superuser the tests already use. "Already exists" (`42P04`) counts as success, since two workers may race.

### Guards

The bootstrap stops the run when a name it is about to use:

- does not contain `testing`, so a wrong variable can never point a `migrate:fresh` at a dev database;
- is longer than 55 bytes: Postgres allows 63, and `_test_{token}` needs up to 8. The message says to shorten the worktree's folder name.

### Cleanup

`bin/test-databases drop [worktree]` drops every database matching `genie%testing_{suffix}%`, for this worktree or the one named, and `bin/test-databases list` shows which worktree each belongs to and which belong to none. Run it when a worktree is removed. A `--parallel` worker's copies are dropped by the worker itself when it exits (`Genie\Testing\ParallelDatabases`, see "Parallel runs").

## Parallel runs

Built 2026-12-09 (branch `worktree-test-db-hygiene`). Before it, the local Postgres held 66 test databases, 41 of them `_test_N` worker copies the Dashboard and the portal had left behind (Laravel keeps them on purpose, and its `--drop-databases` runs in Pest's parent process, which reads `.env` rather than phpunit.xml). Only the CDP dropped its own.

`php artisan test --parallel` (Collision) starts `pest --parallel`, which hands the run to ParaTest; ParaTest starts the workers and gives each a `TEST_TOKEN`. Two pieces in `packages/testing`, used by all three apps:

- **`ParallelProcesses`**, a Pest plugin each app lists in composer.json (`extra.pest.plugins`): a parallel run that names no count gets `--processes=4`. Without it ParaTest started one worker per CPU core (12 on a developer's Mac), which ran Postgres (100 connections) out of connections. Pest runs plugins from outside its namespace before its own Parallel plugin, so this sees `artisan test`, `vendor/bin/pest` and `composer test` alike.
- **`ParallelDatabases`**, registered in each app's `tests/TestCase.php`: in a worker, every test, with a database trait or not, runs on the worker's copies, `{database}_test_{token}`. Every PostgreSQL connection naming a test database moves to that database's copy; one naming the default's database follows the default's copy (the Dashboard's test warehouse is its test database). The worker drops every copy when it exits. It replaced the CDP's own `Tests\ParallelDatabases`, which copied only its two other databases, and only for `RefreshDatabase` tests.

Laravel itself moves only the default connection, and only for a test using a database trait. Every other test stayed on the database the run started from, shared by all workers: that is why the Dashboard's worker copies lacked `pipeline.runs` (a worker's first test made the schema in the shared database, once per process).

Checked 2026-12-09, in a linked worktree, each run leaving no `_test_N` database:

| App | Serial | `--parallel` (4 workers) |
|---|---|---|
| CDP | (not rerun) | 1,521 of 1,525 in 55 s, the same as with the CDP's own class: the 2 `CheckDemoTenant` arch tests and `DemoTenantSeederTest`'s extend test, which passes alone and in its folder's parallel run |
| Tenant Portal | 82 of 82 | 82 of 82 |
| Dashboard | 606 of 625 in 210 s: 16 SSO tests fail on `Undefined array key "state"` only in the serial order, as before this change | 625 of 625 in 73 s, at PHP's default 128 MB (197 of 624 before) |

The Dashboard's `composer test` now runs `--parallel`. Two of its tests were fixed on the way: `AiEngineClientTest` wrote Tenants with no database trait, and `OrderCancellationsMetricsQueryTest` queried without a Tenant, which `TenantNotPlaced` refuses.

A run stopped with Ctrl-C still leaves its copies (PHP runs no shutdown function on SIGINT). The checkout's next run with as many workers replaces them and drops them on exit; in a linked worktree `bin/test-databases drop` removes them too. In the main checkout, a copy numbered above the next run's worker count (left by an earlier `--processes=8`) stays until dropped by hand.

Two runs of one app at once in one checkout (or in two sharing `GENIE_TEST_DB_SUFFIX`) use the same copy names, so each worker's start and exit drops the other run's copies: hence "tell the user first" in AGENTS.md. A worktree whose suffix ends in `test_N` is refused (`WorktreeDatabases::name()`), since its databases would carry a worker copy's name.

## Steps

1. **Shared helper.** `packages/testing/WorktreeDatabases.php` (first built under `infra/testing/`): the suffix, the guards and create-if-missing, as plain functions with no Laravel, and its own unit tests. Each app's `tests/bootstrap.php` requires it by relative path.
2. **Tenant Portal.** The simplest app: one variable, `DB_DATABASE`. Point `phpunit.xml`'s `bootstrap` at `tests/bootstrap.php`. Check by running the suite in two worktrees at once.
3. **CDP.** Three variables: `DB_DATABASE`, `DB_CUSTOMER_DATABASE`, `WAREHOUSE_DATABASE`. `Tests\ParallelDatabases` reads the names from config, so its copies and its drop on exit should follow; `ParallelDatabasesTest` confirms it. Check under `--parallel` in two worktrees at once.
4. **Dashboard.** Two variables that must stay equal: `DB_DATABASE` and `WAREHOUSE_POOL_1_DATABASE`. `EIOS_DB_DATABASE` (`postgres`, read-only) stays shared. Find where `genie_testing` is created, since `bin/setup`'s list does not name it.
5. **`bin/test-databases`** and a line in each app's test README.
6. **`CLAUDE.md`.** In "Agents working together", drop "run the whole test suite" from what an agent must announce, for agents in their own worktree. Migrating, servers and merging stay.

Each step is its own commit and leaves the main checkout's behaviour as it is.

## What stays shared

Not changed by this plan. Each is still covered by "tell the user first".

| Shared | What goes wrong | Would take |
|---|---|---|
| Dev databases (`genie_portal`, `genie_cdp`, `genie_dashboard`) | A branch's new migration changes the schema under every other worktree | A dev database set per worktree: `bin/setup` makes logins, grants, schemas and dbt targets for each |
| Job queue (database driver) | A worker from one worktree runs another's jobs, with its own branch's code | Follows from per-worktree dev databases |
| Ports 8000 to 8002 | `bin/dev` skips an app whose port is taken, so one worktree serves each app | A port block per worktree, and Keycloak redirect URIs for each |
| One checkout, two agents | Same folder, same suffix | `GENIE_TEST_DB_SUFFIX` by hand, or a worktree each |

Worth doing only when agents need to migrate or serve at the same time.

## Considered and not chosen

- **A wrapper script (`bin/test`)**, as in the mojowill article: misses `php artisan test` and `vendor/bin/pest` run directly.
- **A copied `.env.testing` per worktree**, as in the builtfast article: the names live in `phpunit.xml` here, which is committed, and a per-worktree file needs a create step that a plain `git worktree add` skips.
- **SQLite in memory:** the apps use Postgres schemas, roles and several databases.
- **A Postgres container per worktree:** Compose's project name is pinned to `genie-suite` so that checkouts share containers, and each container would need `bin/setup`'s provisioning.
- **A schema per worktree in one database:** the apps already use schemas for their own purposes (`DB_SCHEMA=genie`, ADR-038).

## Sources

- [Stop your agents fighting over one test database](https://www.mojowill.com/developer/a-test-database-per-worktree/), 4 June 2026: the folder-derived name, the guards, the create race. Postgres.
- [Git worktrees for parallel Laravel development](https://builtfast.com/blog/git-worktrees-for-parallel-laravel-development/), 28 February 2026: a full environment per worktree, created and removed by Claude Code's worktree hooks, and dropping test databases on removal. MySQL.
