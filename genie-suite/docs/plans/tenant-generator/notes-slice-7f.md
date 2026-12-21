# Slice 7f notes (builder): `bin/demo-tenant --stack compose` and `--no-batch-build`

Re-read this and slice-7f-stack-compose.md after a compaction, before any code. Worktree
/Users/bx.chiew/dev/work/genie-suite-tenant-sim, branch feature/demo-tenants-staging, on 46346dec (7e committed;
bin/demo-tenant 512 lines, md5 83ef6f6e at the plan). Files: bin/demo-tenant, tools/tenant-generator/README.md (and
infra/docker/docker-compose.yml only if needed: it isn't, see "Left open"). Output: notes-slice-7f-output.txt.

## Status
- [x] Phase 1: plan (this file).
- [x] Built 2026-12-10 on 46346dec, as planned, with the coordinator's two 7e findings folded in: (1) `request`'s
  dry-run plan call and `guard_queue_migrations`' list of migration files go through `in_dir` (on compose the
  migrations are the runner image's: `exec runner ls runner/migrations`); (2) a failed run's message is "The run <kind
  args> failed (its error is above): stopped here." plus, in a reset, "Run bin/demo-tenant reset <name>[ --stack
  compose] again to finish the reset: each step is safe to repeat." (`RERUN`). Not committed. Output:
  notes-slice-7f-output.txt.
- Dev dry runs (up, reset) byte-identical to 46346dec's but for the runner's timestamped log lines.
- Text changes found while building: the `--no-batch-build` lines say "leaves it to $NIGHTLY" (no doubled parens); the
  migration guard's words by stack (`MIGRATIONS`, `RESTART`); `TOOLS_HELP`.
- Line numbers after the verifier's fixes (748 lines): compose_setting :61, preflight :212, demo_image :233,
  databases_ready :261, guard_runner :282, files :490, up :631, check :678 (the rest shifted by about +27).
- Verifier's fixes (2026-12-10): no build in a dry run or check (above, "Decisions"); `compose_setting` as Compose
  reads .env. Shim-tested with the image present and missing (no build call logged in any dry run or check); dev dry
  runs still identical to 46346dec's.
- Testing gotcha: the Bash tool's shell is zsh, where an unquoted `$a` doesn't word-split: loop over argument strings
  under `bash -c`.

## Facts read
- Compose (`infra/docker/docker-compose.yml`), project `genie-suite`, run from `infra/docker` (finds `.env` there; the
  runbook and the deploy job `cd` there). Services: `postgres` (env `POSTGRES_USER=$DASHBOARD_DB_USERNAME`, holds the
  Dashboard's db, pool_1 = `$WAREHOUSE_POOL_1_DATABASE`, and `genie_cdp_warehouse`); `cdp-postgres`
  (`POSTGRES_USER=$CDP_DB_USERNAME`; `genie_cdp`, `genie_cdp_customer`, keycloak); `runner` (debian, WORKDIR
  /data-pipeline, `.venv/bin` on PATH, so `python -m runner …`; `tenants/<slug>.toml` relative; `PIPELINE_TENANTS`,
  `DBT_POOL_1_DATABASE` in its env; nightly `PIPELINE_NIGHTLY_AT: '03:00'`); `keycloak` (`KC_BOOTSTRAP_ADMIN_USERNAME`
  admin, `KC_BOOTSTRAP_ADMIN_PASSWORD`, http on 8080 in the container, bash present); `demo` (profile demo, `<<: *cdp`:
  env_file `../../apps/cdp/.env.staging`, cdp_app on cdp-postgres; WORKDIR /app holds the CDP, `tools/tenant-generator`,
  `demo-tenants.yaml`; volume `demo_tenants:/app/.demo-tenants`; `depends_on: {}`). Dashboard `php` on :8080, CDP :8082.
- Every compose command loads every service's `env_file`: without `infra/docker/.env` or `apps/cdp/.env.staging`
  (and the other services' `.env.staging`), nothing runs. Both are git-ignored.
- Registry (`tenant-generator registry`): RESOLVED_ANCHOR/YESTERDAY in the Archetype's time zone (not the container's
  UTC), so 02:30 Kuala Lumpur resolves to the right day. DIRECTORY is relative (`.demo-tenants/<name>`), as is the
  generate command (`php tools/tenant-generator/tenant-generator generate … --out=.demo-tenants/<name> --force`): both
  run unchanged from `/app` in `demo`. The CDP seeder finds the Registry at `base_path()` = /app.
- Dev's runner nightly is off unless `PIPELINE_NIGHTLY_AT` is set (data-pipeline/README).
- The Dashboard's `demo-tenant:check` uses `Genie\TenantGenerator\Core` (not in staging's php image).

## Decisions
- **One dispatch point**: `STACK` (dev|compose) set by the arg loop; a `case $STACK` after parsing sets the
  per-stack settings (tools, env files, runner command, help texts); helpers branch on `$STACK` inside. Steps are
  shared; only the dev-only steps get an `if`.
- **`compose`** = `(cd "$ROOT/infra/docker" && docker compose "$@") </dev/null`: the runbook's own way (`.env` found
  beside the file); stdin from /dev/null so `run`/`exec` never eat the terminal's typed answer.
- **ANALYTICS on compose** = `WAREHOUSE_POOL_1_DATABASE` read from `infra/docker/.env` (one named, non-secret line;
  fails if empty). `compose_setting` reads it as Compose does (verifier, low): last line wins, `export` allowed, a quoted
  value is what's between its quotes, an unquoted one ends at ` #` and is trimmed (python3 on the host). Not the runner's env (it may be down in a dry run, and `check` doesn't need it). `STAGING_HOST` for
  the sign-in URLs likewise. No secret is read on the host: psql and kcadm sign in from their container's env.
- **The Demo image is built in preflight by up and reset only** (`compose --profile demo build --quiet demo`). Changed
  after 7f's verifier (medium): a dry run and `check` only read, so they build nothing; they find the image with
  `compose --profile demo config --images demo` and `docker image inspect`. Present: a dry run prints the build as a
  step it would run and reads with the image as it is. Missing: a dry run says every step reads the Registry in it,
  skips them all and ends "Dry run: nothing was changed." (exit 0); `check` fails (exit 1: it checked nothing), naming
  the build command. Compose v5.1.4's `run` has no `--no-build`: `run` builds only a missing image, so checking that the
  image exists first is what keeps a dry run from building.
- **postgres and cdp-postgres ready** is a hard fail in preflight (as dev's `pg_isready`): every read goes through them.
  The runner and Keycloak are guards (collected in a dry run), as on dev.
- **`--no-batch-build`** for `up` only; `reset` and `check` refuse it (exit 2, like check's -y). `CLOSED` still read for
  the message. `NIGHTLY` text: compose "the runner's nightly at 03:00"; dev "the runner's nightly (only if
  data-pipeline/.env sets PIPELINE_NIGHTLY_AT)".
- **`--stack` parsing**: `--stack dev|compose` and `--stack=…`; other value → usage. Arg loop becomes `while`/`shift`.
- **Text that names commands** carries `$FLAGS` (empty on dev, ` --stack compose` on compose): "bin/demo-tenant reset
  $NAME$FLAGS, then up", "Bring it back with", "On a new day". Dev's output stays byte-identical.
- **A failed run**: `request`'s fail becomes "The run <kind args> failed (its error is above): stopped here." plus
  `$RERUN` when set; `reset_command` sets `RERUN="Run bin/demo-tenant reset $NAME$FLAGS again to finish the reset:
  each step is safe to repeat."`.
- The CDP build after seeding stays with `--no-batch-build`, so the timer's CDP check reads today's marts.

## Helpers, dev form / compose form
| Helper | dev (unchanged output) | compose |
|---|---|---|
| `compose` (new) | – | `(cd infra/docker && docker compose "$@") </dev/null` |
| `in_dir dir cmd…` (new; runs, no dry-run print) | `(cd "$dir" && "$@")` | `.`/`apps/cdp`: `compose --profile demo run --rm -T demo "$@"`; `data-pipeline`: `compose exec -T runner "$@"`; else fail |
| `run_in dir cmd…` | dry: `[dry run] in <dir>: cmd`; else `in_dir` | dry: `[dry run] in demo (docker compose run): cmd` / `in runner (docker compose exec): cmd` |
| `RUNNER` array | `uv run python -m runner` | `python -m runner` |
| `request [--planned] …` | plan via `in_dir data-pipeline "${RUNNER[@]}" request … --dry-run`; run via `run_in data-pipeline "${RUNNER[@]}" request … --wait` | same calls, routed by `in_dir` |
| `psql_query db sql` | `docker exec genie-postgres psql -U postgres …` | `compose exec -T <server> sh -c 'psql -U "$POSTGRES_USER" -d "$1" -tA -F "|" -v ON_ERROR_STOP=1 -c "$2"' psql db sql`; server `cdp-postgres` for genie_cdp / `$CDP_CUSTOMER`, else `postgres` |
| `psql_run` | as today | no caller (raw_schema is skipped); comment says dev only |
| `kcadm` | `docker exec genie-keycloak …--user admin --password admin` | `compose exec -T keycloak bash -c '…kcadm.sh "$@" --no-config --server http://localhost:8080 --realm master --user "$KC_BOOTSTRAP_ADMIN_USERNAME" --password "$KC_BOOTSTRAP_ADMIN_PASSWORD"' kcadm …` |
| `manifest_field` | parses `$MANIFEST` (stdin) with host python3 | same; `MANIFEST=$(in_dir . cat "$DIRECTORY/manifest.json")` read once in `files` |
| dir test in `files` | `in_dir . test -d "$DIRECTORY"` | same (in demo) |
| Registry reads | `in_dir . php "$GENERATOR" registry …` | same (in demo) |
| migration list | `in_dir data-pipeline ls runner/migrations` → `*.sql` stems | same (the runner image's) |
| `preflight` | tools `docker php python3 uv`; registry; `pg_isready` genie-postgres | tools `docker python3`; env files exist (hard); build demo (up/reset; a dry run and check only look for the image); registry; ANALYTICS from .env; `pg_isready` in postgres and cdp-postgres (hard) |

## Guards
1. `guard_runner`: dev unchanged (pgrep/lsof/etime). Compose: `compose ps --status running --services runner` is
   `runner`; its image has `tenants/<slug>.toml` (`in_dir data-pipeline test -f`); its `PIPELINE_TENANTS` is empty or
   lists the Tenant (it refuses others).
2. `guard_env`: `ENV_FILES` dev `apps/dashboard/.env apps/cdp/.env`, compose `infra/docker/.env apps/cdp/.env.staging`;
   same messages on dev.
3. `guard_no_active_run`, 4. `guard_queue_migrations`: same SQL through `psql_query` (both warehouses on `postgres`).
5. `guard_login` (up): compose kcadm; messages name the service and point at infra/staging/README.md.

## Dev-only steps under compose (each a line saying why)
- Dashboard `DemoTenantSeeder` and `raw_schema` (one `if` in `up`): "Skipped on --stack compose: staging's Tenant row and
  login are made once, at host setup, and warehouse.sql grants every raw schema on each deploy."
- `checks`' Dashboard half: "Skipped on --stack compose: it reads the files through the tenant generator's core, which
  staging's Dashboard image doesn't carry; the pipeline's data tests check it there."
- Sign-in text: staging's URLs (`http://$STAGING_HOST:8080`, `:8082`), the password "set at host setup", no `password`.
- `confirm_up`/`reset_plan`: "the staging stack's databases" for "the shared dev databases…"; no Dashboard-db or raw
  schema line under compose.

## The 02:30 timer's command (7g puts it in the unit)
`/opt/docker/genie-suite/bin/demo-tenant up kopitiam -y --stack compose --no-batch-build`, as the checkout's owner (in
the `docker` group); the script `cd`s to its checkout itself. Host needs `docker` (compose v2) and `python3`;
`infra/docker/.env` (with `WAREHOUSE_POOL_1_DATABASE`, `STAGING_HOST`) and `apps/cdp/.env.staging`; the stack up; 9001 in
`PIPELINE_TENANTS` (or empty); the Demo login in realm genie.

## Docker shim (scratchpad, never the dev stack)
- Scratch root `$S/root` with `bin/demo-tenant` symlinked to the worktree's (so ROOT = scratch root), symlinks
  `data-pipeline`, `tools`, `demo-tenants.yaml`, and fake `infra/docker/.env` (`WAREHOUSE_POOL_1_DATABASE=genie_pool_1`,
  `STAGING_HOST=10.9.9.9`) and `apps/cdp/.env.staging`. Nothing written in the worktree.
- `$S/shim/docker` logs `cwd | args` to a log; answers: `compose … build` → 0; `run … demo` → delegates reads (`php …
  registry`, `test -d`, `cat`) to the worktree with the real php; writes (generate, verify, artisan) → logged, 0;
  `exec … postgres|cdp-postgres sh -c …` → canned by SQL (pg_isready 0; pos_orders count `$SHIM_ORDERS`;
  batch_watermark `$SHIM_CLOSED`; active runs empty; to_regclass `t`; schema_migrations every stem); `exec runner`:
  `ps` → runner, `test -f` 0, PIPELINE_TENANTS empty, `ls runner/migrations` real list, `request --dry-run` canned plan
  (with `$SHIM_REFUSE` a `-- refused:` line), `--wait` logged 0; `exec keycloak` → user id, then org JSON with 9001.
- `$S/shim/php` and `$S/shim/uv` log `HOST <tool>` and exit 99, so any host call shows.
- Runs: `up/reset/check --stack compose --dry-run`; `up --stack compose -y --no-batch-build` (real, against the shim);
  assert: every docker call runs in infra/docker, names the right service and database, no `HOST php|uv`, no
  `docker exec genie-`, skips print their line.

## Tests
- `bash -n`; shellcheck not installed.
- Dev unchanged: `up kopitiam --dry-run`, `reset kopitiam --dry-run` in the worktree (reads only), diffed with 7e's
  output in notes-slice-7e-output.txt (allowing data that moved); `up --dry-run --no-batch-build`: no batch build.
- Arg errors: `--stack foo`, `reset --no-batch-build`, `check --no-batch-build` → exit 2.
- The compose shim runs above. Logs to notes-slice-7f-output.txt.

## Left open
- The seed's memory peak in `demo` (needs a database): not measured; 7g on the host. No compose change.
- kcadm via localhost:8080 inside the keycloak container with `KC_HOSTNAME` set, and the bootstrap admin still being
  valid after first start: 7g confirms on the host.
