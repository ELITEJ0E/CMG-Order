# Slice 5 notes (worker)

Re-read this and slice-5-one-command.md after a compaction, before code.

## Done
- CDP: `composer update symfony/yaml` (lock only: 8.1.9 → 8.1.13); all five Archetypes load. Slug test reads brands
  from `Archetype::available()`. Seeder's closing message points at the realm login and `bin/demo-tenant up`.
  `php artisan test --compact tests/Feature/DemoTenants`: 12 passed.

## Facts probed (read-only, 2026-12-03)
- `pgrep -f -- '-m runner( serve)?$'` matches 6 pids under bin/dev (concurrently, `sh -c … uv run python -m runner`,
  `uv run`, python). Use `'^[^ ]*python[0-9.]* -m runner( serve)?$'`: only the python process (14220 today, cwd
  `$ROOT/data-pipeline`).
- Start time: `ps -o etime=` (`[[dd-]hh:]mm:ss`, same on macOS and Linux) subtracted from `date +%s`; file mtime
  `date -r FILE +%s` (BSD and GNU date both).
- kcadm without a config file: `kcadm.sh get … --no-config --server http://localhost:8080 --realm master --user admin
  --password admin` (stderr "Logging into…"). User id: `get users -r genie -q email=… -q exact=true --fields id
  --format csv --noquotes`. Orgs with attributes: `get organizations/members/<id>/organizations -r genie -q
  briefRepresentation=false`.
- `runner request … --wait` prints `run N in X failed at step S: error` itself, exit 1.
- dlt pipelines dir: `uv run python -c "from dlt.common.pipeline import get_dlt_pipelines_dir; …"` →
  `~/.dlt/pipelines`; pipeline name `<slug>_genie` (`ingestion/tenant_config.py:77`). No override in the repo.
- Today: worktree runner running (bin/dev portal,cdp,runner), no `apps/dashboard/.env`, CDP 26,140 orders for 9001,
  no `raw_kopitiam_genie`, manifest anchor 2026-12-01 vs resolved 2026-12-02 (stale).

## Decisions
- Dry run: guards still run (read-only), but their failures are collected and reported at the end (exit 1), so the
  whole plan prints even without the Dashboard's .env. A real run stops at the first. Prompts are answered yes in a
  dry run and printed, so every step shows.
- `check` also checks both .env files (clear message instead of a Laravel error).
- The Dashboard reset transaction first raises if Tenant has a queued/running run (guard 3 raced).

## Built (status: done, awaiting coordinator review)
- `bin/demo-tenant` (executable; `bash -n` clean under bash 5 and /bin/bash 3.2; shellcheck not installed).
- Docs: tools/tenant-generator/README.md "Running a Demo"; AGENTS.md (CLAUDE.md symlink) one line after bin/setup.
- Guards exercised read-only: unknown name; no runner, old runner (PATH shims for pgrep / ps in /tmp/dt-shims);
  another checkout's runner (copy of the script in a /tmp tree with symlinked tools/apps); active run, missing
  login, Keycloak down, Postgres down (docker shim faking only that read); missing .env (real: no dashboard .env).
- Reset SQL and raw-schema SQL run in a rolled-back transaction on genie_testing_tenant_sim (own test DB): deletes
  only 9001 rows from base tables, skips views, drops both raw schemas; refuses with a queued run.
- Known limit: both apps' DemoTenantSeeder::run() seed every Registry entry, so `up <name>` seeds the others too.
