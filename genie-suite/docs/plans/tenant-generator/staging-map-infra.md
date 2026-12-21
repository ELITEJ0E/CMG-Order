# Staging map: the infra (demo container, compose, host, bin/demo-tenant, Keycloak)

Read-only exploration for [staging.md](staging.md), on `feature/demo-tenants-staging` at `cc09f387` (2026-12-10).
Line numbers are this commit's. Nothing was built, started or migrated.

## 0. Facts in staging.md checked against this tree

| staging.md says | Holds? |
|---|---|
| Both app Dockerfiles run `composer install --no-dev`; the core is `require-dev` | Yes (`apps/cdp/Dockerfile:40,47`, `apps/dashboard/Dockerfile:39,46`; `apps/cdp/composer.json:41`, `apps/dashboard/composer.json:51`) |
| In the runner image `REPO_ROOT` is `/`, so it reads `/.demo-tenants/kopitiam` | Yes (§2) |
| `demo-kopitiam` is in the dev realm, not the staging realm | Yes, but **adding it is not a plain copy** (§5): the staging realm has no `dashboard` client, and its passwords are placeholders |
| Staging loads `PIPELINE_TENANTS`; empty means every `tenants/*.toml` | Yes (`docker-compose.yml:37`). But the runbook that introduced the key **sets it to the Tenants with an active data source** (`infra/staging/README.md:487-494`), so the host very likely lists Hungry House only: 9001 is not loaded and its nightly is not failing. Still to confirm on the host |
| `--stack compose` changes only `run_in`, `request`, `psql_run` | **No.** Ten other places start a process or read the host's files (§4) |
| The raw schema grants must go into `warehouse.sql` | **Not needed.** `warehouse.sql` already grants every `raw_*` schema dlt makes as `dashboard_raw_loader` to `dashboard_transform`, by default privileges (§3) |
| The deploy's `up -d --build` neither builds nor starts a profiled service | Yes, but the `cdp` service builds the Dockerfile's **last stage** (no `target:`, `docker-compose.yml:471-479`): a `demo` stage appended after `runtime` would become the live CDP's image unless `cdp` gains `target: runtime` |
| Changes since `b6beaa40` | `cdp-exports` service and `cdp_private_storage` volume; Dockerfile copies `genie-export`, `genie-period`; `warehouse.sql` makes `cdp_reader` a requester. None changes the design |

## 1. The demo container

**`apps/cdp/Dockerfile`** (63 lines), context the repo root (line 1):
- `base` (4-13): `FROM dunglas/frankenphp` (unpinned tag), composer copied in (6), `install-php-extensions pcntl zip pdo_pgsql` (8).
- `build` (16-49): Node 22 + pnpm; `COMPOSER_MIRROR_PATH_REPOS=1` (27-28) so path packages are copied, not symlinked; `WORKDIR /repo`;
  copies the three `packages/genie-*` and `apps/cdp/composer.{json,lock}` (35-38), then
  `composer install --no-dev --no-scripts --no-autoloader --prefer-dist` (39-40); `COPY packages packages`, `COPY apps/cdp apps/cdp` (42-43);
  `composer install --no-dev --optimize-autoloader` + `pnpm run build` (45-49).
- `runtime` (52-63): `WORKDIR /app`, `COPY --from=build /repo/apps/cdp /app` (56), storage dirs and the `public/storage` link (60-63).
- No `ENTRYPOINT` change: compose sets `/app/docker/entrypoint.sh` (octane) on `cdp` only; every worker overrides `entrypoint`.

**How the CDP requires the core:** `apps/cdp/composer.json:21-24` path repository `../../tools/tenant-generator/core`;
`require-dev` holds `fakerphp/faker` (40), `genie/tenant-generator-core: ^0.1` (41), `symfony/yaml: ^8.1` (49). In
`composer.lock` all three are in `packages-dev`; the core's dist is `{"type":"path","url":"../../tools/tenant-generator/core"}`
with `transport-options.relative: true`. Without it the seeder refuses
(`apps/cdp/database/seeders/DemoTenantSeeder.php:150-158`):
```php
if (app()->isProduction()) { throw new RuntimeException('Demo Tenants are never seeded or reset in production.'); }
if (! class_exists(Reader::class)) { throw new RuntimeException('genie/tenant-generator-core is not installed. ...'); }
```
Staging's CDP is `APP_ENV: staging` (`docker-compose.yml:59`), so only the second refusal applies.

**The core** (`tools/tenant-generator/core/composer.json`): `genie/tenant-generator-core` 0.1.0, framework-free; requires
`php ^8.3`, `fakerphp/faker ~1.24.1`, `symfony/yaml ^7.4 || ^8.0`. Its lock: symfony/yaml v8.2.0 (needs PHP ≥ 8.4.1).

**The CLI** (`tools/tenant-generator/composer.json`): Laravel Zero (`laravel-zero/framework ^13.0`, `foundation ^13.23`),
its own path repository `./core` (6-11), its own `vendor/` and lock (laravel-zero 13.1.0, symfony/console etc. need PHP ≥ 8.4.1).
Run as `php tools/tenant-generator/tenant-generator <cmd>` (a `#!/usr/bin/env php` script; loads `__DIR__/vendor/autoload.php`, line 18).
Commands: `generate`, `verify`, `registry`, `archetypes` (`app/Commands/`). `config/app.php:46` env `development`.
`box.json` exists (a PHAR build is possible; not used anywhere).

**PHP versions:** both locks set `platform.php ^8.3` but their packages need ≥ 8.4.1; the CDP's lock also has openspout
`~8.4.0 || ~8.5.0 || ~8.6.0`. The CDP image is whatever `dunglas/frankenphp` latest ships (8.4+). One PHP serves both;
no conflict. Dev's host PHP is 8.5.12.

**Paths the code resolves** (this decides the layout inside the image):
- CDP seeder, CDP `demo-tenant:reset` and `:check`: `Registry::find(base_path())` (`DemoTenantSeeder.php:71`,
  `app/DemoTenants/ResetDemoTenant.php:31`, `CheckDemoTenant.php:44`): walks up from `/app` to the first `demo-tenants.yaml`
  (`core/src/Registry/Registry.php:57-73`).
- Each entry's directory is `<the yaml's directory>/.demo-tenants/<name>` (`Registry.php:75,92`; `RegistryEntry.php:19,38-41`).
  No environment override exists.
- CLI `registry` and `generate`'s default: repo root = `dirname(basePath, 2)` (`RegistryCommand.php:34`, `GenerateCommand.php:97-100`).
  `generate --out=.demo-tenants/<name>` (the Registry's `generateCommand()`, `RegistryEntry.php:59-66`) is relative to the cwd.
- The Writer writes in place (`core/src/Format/Writer.php:35-39`: mkdir, unlink the manifest first), so a reader during a
  regenerate sees a missing manifest or wrong hashes and refuses; nothing half-written is loaded.
- `anchor: today` resolves in the Archetype's timezone, not the container's (`GenerateCommand.php:79`, `RegistryCommand.php:51-53`).

So the image can mirror the repo under `/app`: CDP at `/app`, `demo-tenants.yaml` at `/app/demo-tenants.yaml`, CLI at
`/app/tools/tenant-generator`, the volume at `/app/.demo-tenants`. Then every path above resolves with no code change, and
`php tools/tenant-generator/tenant-generator …` and `php artisan …` both run from `/app`. (Alternative: keep `/repo/apps/cdp`
layout; it changes the CDP's working dir from the live one, `docker-compose.yml:53`.)

**What a `demo` stage must add:**
1. A `demo-build` stage `FROM build`: `COPY tools/tenant-generator tools/tenant-generator`, `COPY demo-tenants.yaml ./`; then
   `cd apps/cdp && composer install --optimize-autoloader` **with dev** (the core, Faker and symfony/yaml are dev; the path
   `../../tools/tenant-generator/core` resolves under `/repo`; mirrored by line 28); and
   `cd tools/tenant-generator && composer install --no-dev --optimize-autoloader` (path `./core`, mirrored).
   Dev install also runs `post-autoload-dump` → `package:discover` (`composer.json:95-98`), rewriting `bootstrap/cache/packages.php`.
2. `demo` `FROM runtime`: copy `/repo/apps/cdp/vendor` and `/repo/apps/cdp/bootstrap/cache/{packages,services}.php` over
   `/app`, `/repo/tools/tenant-generator` to `/app/tools/tenant-generator`, `/repo/demo-tenants.yaml` to `/app/`; create
   `/app/.demo-tenants`. Code stays the runtime stage's, so the seeder is the live CDP's.
3. `demo` must come after `runtime` in the file, so `cdp` needs `build.target: runtime` (the Dashboard's `php` already has it, line 101).

**Build context:** `cdp` builds with `context: ../..` (the repo root), `dockerfile: apps/cdp/Dockerfile` (`docker-compose.yml:473-475`).
BuildKit uses `apps/cdp/Dockerfile.dockerignore` (the root `.dockerignore` holds only `node_modules`). It is an allow-list:
```
*
!package.json
!pnpm-lock.yaml
!pnpm-workspace.yaml
!packages
!apps/cdp
```
then excludes `**/node_modules`, `packages/*/vendor`, `apps/cdp/vendor`, `apps/cdp/.env*` (bar `.env.example`), `apps/cdp/tests` and others.
**Neither `tools/` nor `demo-tenants.yaml` is visible today.** Add `!tools/tenant-generator`, `!demo-tenants.yaml`, and exclude
`tools/tenant-generator/vendor`, `tools/tenant-generator/core/vendor`, `tools/tenant-generator/tests`,
`tools/tenant-generator/core/tests`, `.demo-tenants`. The `build`/`runtime` COPYs don't name them, so `cdp`'s cache is unaffected.

## 2. Compose (`infra/docker/docker-compose.yml`, 673 lines)

- `name: genie-suite` (7). **No service has `profiles:` today**; no `container_name`s (containers are `genie-suite-<service>-1`).
- `x-cdp` anchor (50-91): `image: ${CDP_IMAGE:-genie-suite-cdp:staging}`, `pull_policy: never`, `working_dir: /app`,
  `restart: unless-stopped`, `env_file: ../../apps/cdp/.env.staging`, `environment: &cdp-env` with `APP_ENV: staging`,
  `DB_HOST: cdp-postgres`, `DB_DATABASE: genie_cdp`, `DB_CUSTOMER_DATABASE: genie_cdp_customer`,
  `DB_USERNAME: cdp_app` / `DB_PASSWORD: ${CDP_APP_PASSWORD:?}` (68-69), the warehouse as `cdp_reader`
  (`WAREHOUSE_HOST: postgres`, `genie_cdp_warehouse`, 72-76), Keycloak secrets; volumes `cdp_public_storage`,
  `cdp_private_storage` (84-86); `depends_on: cdp-migrate: service_completed_successfully` (87-89); network `genie-network`.
- `cdp` (471-479): `<<: *cdp`, `build: {context: ../.., dockerfile: apps/cdp/Dockerfile}` (no target), entrypoint, port 8082.
  `cdp-migrate` (482-496, as `cdp_owner`), `cdp-source-grants` (499-519), `cdp-queue`, `cdp-customer-queue`, `cdp-exports`,
  `cdp-scheduler` (521-553) each `<<: *cdp` with `healthcheck: disable: true`.
- `runner` (170-227): `image: ${RUNNER_IMAGE:-genie-suite-runner:staging}`, `build: context: ../../data-pipeline`;
  env `<<: *pipeline-env` (34-48: `PIPELINE_PRODUCTS: dashboard,cdp`, `PIPELINE_TENANTS: ${PIPELINE_TENANTS:-}`, dbt targets as
  `dashboard_transform` / `cdp_transform`), `PIPELINE_NIGHTLY_AT: '03:00'` (179), `PIPELINE_REBUILD_ON_DEPLOY: cdp`,
  `PIPELINE_TIMEZONE: Asia/Kuala_Lumpur`, `DLT_DATA_DIR: /var/lib/dlt` (185), dlt destinations as `dashboard_raw_loader`
  (190-194) and `cdp_raw_loader` (197-201), `DBT_THREADS: 1`; volumes (206-208):
  ```yaml
  - ../../data-pipeline/.dlt/secrets.staging.toml:/data-pipeline/.dlt/secrets.toml:ro
  - dlt_state:/var/lib/dlt
  ```
  `cpus: 1`, `mem_limit: 1g`; depends on `pipeline-migrate` and `cdp-source-grants`.
- `dashboard-db-init` (341-384): runs `roles/genie-postgres.sql`, `grants/app.sql`, then
  `psql -1 … -d "$$WAREHOUSE_POOL_1_DATABASE" -f /postgres/grants/warehouse.sql -v product=dashboard` (377-378) and the same
  for `genie_cdp_warehouse` with `product=cdp` (379), as the Postgres superuser `${DASHBOARD_DB_USERNAME}`, on every `up`.
- `keycloak` (616-653): `start --import-realm` (620), `../staging/keycloak:/opt/keycloak/data/import:ro` (642); imports only
  while realm `genie` does not exist.
- Volumes (655-669): each with `name: genie-staging_<name>`, e.g. `dlt_state: name: genie-staging_dlt_state`.

**Where the new pieces go:**
- `demo` service after `cdp-scheduler` (~553): `<<: *cdp`, then override `image: genie-suite-cdp-demo:staging` (**must** differ,
  else it retags the live CDP image), `build: {context: ../.., dockerfile: apps/cdp/Dockerfile, target: demo}`,
  `profiles: [demo]`, `restart: 'no'`, no entrypoint override (the image's default; `run` passes the command), `healthcheck: disable: true`,
  `volumes: [demo_tenants:/app/.demo-tenants]` (replaces the anchor's storage volumes: YAML merge is shallow), no `ports`.
  `depends_on` is inherited (`cdp-migrate`): `docker compose run` would start `cdp-db-init` and `cdp-migrate` first; use
  `run --no-deps` or `depends_on: !reset []` (Compose ≥ 2.24).
- `runner.volumes` (+1 line after 208): `- demo_tenants:/.demo-tenants:ro`.
- `volumes:` (+2 lines): `demo_tenants: name: genie-staging_demo_tenants`.
- Memory: the host is 2 vCPU / 3.8 GiB with systemd-oomd killing under pressure (`infra/staging/host/systemd/system.slice.d/oomd.conf`);
  give `demo` a `mem_limit` once the generate and seed peak is measured.

**REPO_ROOT in the runner image:** `data-pipeline/Dockerfile` copies the pipeline to `/data-pipeline` (50, `WORKDIR` 52), runs as
uid 10001 (45-47, 60). `data-pipeline/genie/demo.py:31-32`:
```python
REPO_ROOT = Path(__file__).resolve().parent.parent.parent   # /data-pipeline/genie/demo.py -> /
REGISTRY = REPO_ROOT / "demo-tenants.yaml"                  # /demo-tenants.yaml: absent; used only for error messages
```
`genie/pipeline.py:28-31`: `demo_directory_of(setting)` returns `REPO_ROOT / path` unless absolute; `tenants/kopitiam.toml`
sets `demo_directory = ".demo-tenants/kopitiam"`, `tenant_id = 9001`, `warehouse = "pool_1"`. So the runner reads
`/.demo-tenants/kopitiam`: the volume at `/.demo-tenants` works with no code change. Files written as root with mode 644 / dirs
755 are readable by uid 10001. `data-pipeline/.dockerignore` keeps `tenants/` in (the file is in the image); the Dashboard
image also carries `data-pipeline/tenants` (`apps/dashboard/Dockerfile:56`).

## 3. Staging host and deploy

**`infra/staging/`** holds only: `README.md` (977 lines, the runbook), `keycloak/realm-genie.json`,
`genie-mobile-app-client.json`, and `host/systemd/` with two oomd drop-ins (`ssh.service.d/oomd.conf`,
`system.slice.d/oomd.conf`). **No timer or service unit exists yet**; the README's table installs `infra/staging/host` changes by
hand (`/etc/systemd/system/`, `systemctl daemon-reload`, README "Deploy" table and "The host's out-of-memory guard", 820). The host
checkout is `/opt/docker/genie-suite` (`.gitlab-ci.yml` `APP_DIR`); every compose command runs in `infra/docker`, which finds `.env`
itself (README 20). `infra/docker/.env.example:33-35`: `PIPELINE_TENANTS=` ("every one when empty"). No env file example for staging
lives under `infra/staging/`.

**Deploy job** (`.gitlab-ci.yml`, `deploy:staging`): tag `staging-deploy`, `docker:27-cli`, `GIT_STRATEGY: none`,
`resource_group: staging`; script: fast-forward the host checkout as its owner, then
```
cd "$APP_DIR/infra/docker"; docker compose config --quiet; docker compose up -d --build; docker compose ps
```
It installs nothing on the host (no systemd), so a timer is a once-per-host runbook step.

**`warehouse.sql` already covers the Demo's raw schema.** For `product=dashboard` the loader is `dashboard_raw_loader` (43);
every `raw_*` schema is owned by the loader (80-90), and (130-143):
```sql
alter default privileges for role dashboard_raw_loader grant usage on schemas to dashboard_transform;
alter default privileges for role dashboard_raw_loader grant select on tables to dashboard_transform;
grant usage on schema <each raw_*> to dashboard_transform; grant select on all tables in schema <each raw_*> to dashboard_transform;
```
On staging dlt loads as `dashboard_raw_loader` (compose 193), which may create schemas (63), so `raw_kopitiam_genie` gets its
grants from these defaults at its first load, before that Sync's transform. staging.md's four statements are redundant on
staging; only dev (dlt as `postgres`) needs `bin/demo-tenant`'s `raw_schema()`.

**ADR-044** (`docs/adr/044-one-database-login-per-job.md`): one login per job, by product (point 1); warehouse logins table
(point 3): `dashboard_raw_loader` owns every `raw_*` and dlt's state; `dashboard_transform` owns `staging`, `core`, `marts`,
`pipeline`; `cdp_raw_loader` owns `raw_cdp`; point 5: the runner signs in to each warehouse as its transform; point 6: superusers
stay for scripts, backups and Adminer, no app signs in as one. Hence: `dashboard reset_tenant` needs the transform (core, marts,
staging, `pipeline.runs`) and the loader (drop `raw_kopitiam_genie`, `_staging`); `cdp reset_tenant` needs `cdp_raw_loader`
(deletes in `raw_cdp`). The runner holds all three passwords (compose 190-201). dlt's state on staging is
`DLT_DATA_DIR=/var/lib/dlt` (volume `dlt_state`), i.e. `/var/lib/dlt/pipelines/kopitiam_genie` (pipeline name
`<slug>_genie`, `ingestion/tenant_config.py:77`).

**The nightly** is the runner's own, no timer: `runner/service.py:180-183` (`housekeeping`) calls `due_night(now, nightly_at, tz)`
and `queue_nightly(...)` per warehouse; window 03:00 to 06:00 local (`runner/nightly.py:31-40`, `CATCH_UP = 3h`), once per night
per warehouse (`pipeline.nightlies`). `queue_nightly` (`nightly.py:43-65`) queues, in `pool_1`, a `full_sync` per installed Tenant
placed there in ID order, then one `batch_build`; in `cdp_warehouse`, one `cdp build`. `tenants_in()` (`service.py:143-147`) is
`settings.tenants` (PIPELINE_TENANTS) placed in that warehouse. `refusal()` (149-162) refuses a Tenant not in PIPELINE_TENANTS, so
`runner request dashboard sync --tenant-id 9001` fails until it is listed (also checked client-side, `runner/__main__.py:92-94`).
Run kinds today (`runner/work.py:180-185`): `dashboard sync|full_sync|batch_build`, `cdp build`; `TENANT_KINDS = {sync, full_sync}`
(32). A new kind needs an entry in `KINDS`, `TENANT_KINDS` (for `dashboard reset_tenant`), the CLI's choices derive from `KINDS`
(`__main__.py:154-155`), and `PIPELINE_TIMEOUTS` accepts any kind (`settings.py:117`).

**Once-at-host-setup items that the images can't do:** the Dashboard's `DemoTenantSeeder` needs the core (the `php` image is
`--no-dev`) and hard-codes `PASSWORD = 'password'` (`apps/dashboard/database/seeders/DemoTenantSeeder.php:30`), so on staging
the Tenant 9001 row and local user are made by hand (`docker compose exec php php artisan tinker`; `laravel/tinker` is in `require`).

## 4. `bin/demo-tenant` (527 lines)

**Settings** (21-30): `GENERATOR`, `POOL=pool_1`, `ANALYTICS=genie_analytics`, `CDP_WAREHOUSE`, `CDP_CUSTOMER`, `RUNNER_PATTERN`,
`PASSWORD=password`. Parsing (506-527): `up|reset|check <name>`, `-y` (`YES`), `--dry-run` (`DRY`); `check` refuses both flags.

**Every place that starts a process or reads the host** (what `--stack compose` must route):

| Line | Helper / site | Dev does | Staging (compose) needs |
|---|---|---|---|
| 37 | `psql_query` | `docker exec genie-postgres psql -U postgres -d $1` | `docker compose exec -T postgres psql -U $DASHBOARD_DB_USERNAME`; CDP databases are on **`cdp-postgres`** (`-U $CDP_DB_USERNAME`); pool_1 is `$WAREHOUSE_POOL_1_DATABASE`, not `genie_analytics` |
| 40-47 | `psql_run` (dry-run aware) | superuser SQL, one transaction | no caller left on staging (grants: §3; resets: run kinds) |
| 50-58 | `run_in` (dry-run aware) | `(cd $dir && "$@")` | `docker compose run --rm [--no-deps] demo …` for `.`/`apps/cdp`; `apps/dashboard` steps skipped |
| 61-63 | `request` | `run_in data-pipeline uv run python -m runner request … --wait` | `docker compose exec -T runner python -m runner request … --wait` |
| 113-115 | `preflight` tool check | `docker php python3 uv` | `docker python3` |
| 118 | `preflight` | `php $GENERATOR registry $1` on the host | in `demo` |
| 124 | `preflight` | `docker exec genie-postgres pg_isready` | `docker compose ps` / services up |
| 131-152 | `guard_runner` | `pgrep`, `lsof` cwd, `ps -o etime`, `date -r $TOML` | runner service running; its start after the deploy (its image carries the toml) |
| 155-164 | `guard_env` | `apps/{dashboard,cdp}/.env` | `infra/docker/.env`, `apps/cdp/.env.staging` |
| 167-181 | `guard_no_active_run` | `psql_query` on both warehouses | same SQL on the right server, or `runner status` |
| 184-205 | `kcadm`, `guard_login` | `docker exec genie-keycloak … --password admin` | `docker compose exec -T keycloak …` with `$KEYCLOAK_ADMIN_PASSWORD` |
| 101-107 | `manifest_field` | host `python3` reads `$DIRECTORY/manifest.json` | the files are in a volume: read via `demo` (`cat`), parse on host |
| 345 | `files` | `[[ -d $DIRECTORY ]]` on the host | test in `demo` |
| 342 | `files` | `php $GENERATOR registry --generate-command` | in `demo` |
| 268-273, 305-314 | `dlt_state_dir`, `rm -rf` | `uv run python -c get_dlt_pipelines_dir()` | inside `dashboard reset_tenant` |
| 294 | reset | `(cd apps/cdp && php artisan demo-tenant:reset --sql)` | replaced by `cdp reset_tenant` |
| 377, 386, 460-464 | `plan_loads`, `latest_loaded` | `psql_query` counts, watermark, max `completed_at` | via the right server, or skipped with the batch flag |

**Guards** (`guards()` 207-214): the toml exists (209), `guard_runner` (1), `guard_env` (2), `guard_no_active_run` (3), and for
`up` `guard_login` (4). Failures collected in a dry run (`guard_fail` 79-83, `dry_run_end` 217-225).

**Prompt machinery:** `ask` (66-75: yes with `-y`, yes and printed in a dry run); `reset_plan` (275-284); `confirm_up` (399-420)
lists every shared write; the batch-build line is 416.

**`up`** (466-496): `preflight` → `guards up` → `files` (339-370: generate | verify then extend | current; mismatch → fail
"reset then up") → `plan_loads` (375-397: `CDP_STEP` seed|extend from `pos_orders` count; `BATCH=1` when
`core.batch_watermark.closed_through_date` is missing or `< $YESTERDAY`, 386-396) → `confirm_up` → `regenerate` (422-426) →
`load_cdp` (428-438: `php artisan db:seed --class=DemoTenantSeeder --force`, then `request cdp build`) → Dashboard seeder (476) →
`raw_schema` (440-448) → `request dashboard sync --tenant-id` (479) → **batch build when `BATCH == 1` (480-484)** → `checks`
(450-457: both apps' `demo-tenant:check`) → sign-in text (486-494, localhost URLs).
The raw schema SQL (444-447):
```sql
create schema if not exists $RAW authorization dashboard_raw_loader;
grant usage on schema $RAW to dashboard_transform;
alter default privileges for role postgres in schema $RAW grant select on tables to dashboard_transform;
grant select on all tables in schema $RAW to dashboard_transform;
```
**`reset`** (286-328): CDP `demo-tenant:reset` (290) → `--sql` piped to `psql_run` in `genie_cdp_warehouse` (294-298) →
`request cdp build` (299) → `dashboard_reset_sql` (231-265: refuse an active run, delete `tenant_id::text = 9001` from every
base table in `core`, `marts`, `staging`, delete `pipeline.runs`, drop `$RAW`, `${RAW}_staging`) via `psql_run` (302) →
dlt state `rm -rf` (304-314). **`check`** (500-504): `preflight`, `guard_env`, `checks`.

**A flag to leave the batch build to the nightly** fits in the arg loop (509-516, e.g. `--no-batch-build`), forcing `BATCH=0` in
`plan_loads` (387-396) with its own message, and dropping line 416. On staging the CDP build (437) could likewise be left to the
nightly, but the CDP check (455) reads its marts, so the 02:30 run would check against yesterday's build: decide whether the
timer's `up` runs the CDP check or not.

**Dev-only assumptions to keep apart under `--stack compose`:** `guard_login` (Keycloak admin is `admin/admin` on dev only), the
Dashboard seeder step (476; staging does it once by hand), `raw_schema` (§3), the `checks`' Dashboard half (no core in the `php`
image), the sign-in text's URLs. **Tests:** none for the script (no bash framework; the slice-5/6 verifier ran `--dry-run` with
PATH shims, notes-slice-5.md, notes-slice-6.md). `bash -n` clean; shellcheck not installed on this machine.

## 5. Keycloak

**Dev realm** `infra/keycloak/realm-genie.json` (Keycloak 26.7.5 on dev and staging), user (385-407):
```json
{ "username": "demo-kopitiam@genie.test", "email": "demo-kopitiam@genie.test", "emailVerified": true,
  "firstName": "Kopi Lane", "lastName": "Demo", "enabled": true,
  "credentials": [ { "type": "password", "value": "password", "temporary": false } ],
  "clientRoles": { "dashboard": [ "admin" ], "cdp": [ "admin" ] } }
```
Organization (521-543):
```json
{ "name": "Kopi Lane (#9001)", "alias": "tenant-9001", "enabled": true,
  "attributes": { "tenant_id": [ "9001" ], "tenant_name": [ "Kopi Lane" ],
                  "entitlements": [ "dashboard", "cdp", "mobile_app" ] },
  "members": [ { "username": "demo-kopitiam@genie.test" } ] }
```
**Staging realm** `infra/staging/keycloak/realm-genie.json` (8.3 kB): clients `cdp`, `cdp-admin`, `genie-pos`,
`genie-mini-program`, `genie-mobile-app` (**no `dashboard`**, no `tenant-portal`); users `owner@genie.test` (245-262, password
`"${CDP_STAFF_PASSWORD}"`, `clientRoles: {"cdp": ["admin"]}`) and four service accounts; one Organization, Hungry House (tenant 3,
with `domains: [{"name": "hungryhouse.test"}]`, member `owner@genie.test`, ~line 47). Its `${...}` are filled from the keycloak
service's environment (compose 623-640). So the staging copy must: drop `clientRoles.dashboard`; use a placeholder password
(e.g. `${DEMO_TENANT_PASSWORD}`, plus that key in `.env.example` and the `keycloak` service's `environment`), not `password`
over plain HTTP. The file change only reaches a fresh host; the live host needs the user and Organization made in the console
(README "Keycloak", 931-946: "The realm is imported only while it does not exist").

**The Registry–realm test:** `tools/tenant-generator/tests/Feature/RegistryRealmTest.php` (41 lines), one Pest test reading
`{root}/infra/keycloak/realm-genie.json` (15): for each Registry entry, a user `demo-<name>@genie.test` with `emailVerified`, an
Organization whose `tenant_id` is `["<id>"]` and `tenant_name` `["<brand>"]`, with the user as a member. It does not check client
roles or the password. Extending it to the staging realm is a loop over both paths; the failure message (21-23) names the dev
realm's content (password `password`, `dashboard/admin`) and would need a staging variant (`cdp/admin` only, the placeholder).

## Suggested slices

| # | Slice | Touches | Depends on | ~Time |
|---|---|---|---|---|
| I1 | **Demo image**: `demo-build` and `demo` stages; `Dockerfile.dockerignore` lets in `tools/tenant-generator` and `demo-tenants.yaml` (vendors and tests out); `cdp` gets `target: runtime`; `demo` service (own image tag, `profiles: [demo]`, no deps, volume) and `demo_tenants` volume; runner mounts it `:ro` at `/.demo-tenants`. Check: `docker compose --profile demo build demo`, `run --rm demo php tools/tenant-generator/tenant-generator registry kopitiam`, `run --rm demo php artisan list \| grep demo-tenant`, and that `cdp`'s image is unchanged | `apps/cdp/Dockerfile`, `apps/cdp/Dockerfile.dockerignore`, `infra/docker/docker-compose.yml` | — | 1 h |
| I2 | **`cdp reset_tenant` run kind**: as `cdp_raw_loader`, deletes the Tenant's `raw_cdp` rows (the SQL `DemoTenantSeeder::warehouseResetSql` prints) then builds; refuses < 9001. Tests in `data-pipeline/tests/test_runner.py` | `data-pipeline/runner/work.py`, `sync/cdp.py` | — | 1 h |
| I3 | **`dashboard reset_tenant` run kind**: transform deletes in `core`/`marts`/`staging` and `pipeline.runs` (not its own row), loader drops `raw_<slug>_genie` and `_staging`, dlt's local state for `<slug>_genie` under `DLT_DATA_DIR`; one transaction per login; refuses < 9001 and an active run | `runner/work.py`, `runner/runs.py`, tests | — | 1–1.5 h |
| I4 | **`bin/demo-tenant` helpers by stack**: `--stack dev\|compose`, every row of §4's table behind a helper; `--no-batch-build`; `reset` through I2/I3 on both stacks (dev drops its superuser deletes and `rm -rf`). Dry runs on dev and, with a docker shim, compose | `bin/demo-tenant`, `tools/tenant-generator/README.md` | I1, I2, I3 | 1.5 h (split: up / reset) |
| I5 | **Host and Keycloak**: `infra/staging/host/systemd/demo-tenant.{service,timer}` (02:30 Asia/Kuala_Lumpur; runs `bin/demo-tenant up kopitiam -y --stack compose --no-batch-build` in the checkout); staging realm user and Organization with a placeholder password, its `.env.example` key and keycloak env; `RegistryRealmTest` over both realms; README "Demo Tenants" runbook (console login, Dashboard row and user by tinker, `PIPELINE_TENANTS` + recreate `runner`, install the timer, first `up`) | `infra/staging/**`, `infra/docker/.env.example`, compose `keycloak` env, the test | I1, I4 | 1 h |

Out of this map: the dbt data tests (source-to-target, freshness) and the `mini_program` channel; they need a pipeline map.
