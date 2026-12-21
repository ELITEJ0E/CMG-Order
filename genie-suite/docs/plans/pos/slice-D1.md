# Slice D1: the backend on staging

Map for D1 ("Deployment" in [plan.md](./plan.md)). Not built. Size: about 3 hours of build and local checks, then a VM
step that only the user's host can do. Read first: [notes-B3a.md](./notes-B3a.md) ("Staging, by hand"),
`infra/staging/README.md` ("Deploy", "The host's out-of-memory guard"), `apps/cdp/Dockerfile`, and the CDP's services in
`infra/docker/docker-compose.yml`.

## Goal and out of scope

Goal: `deploy:staging` builds and starts the POS beside the CDP, from the repo alone: an image, a one-shot migration as
`pos_owner`, the API on :8084, Reverb on :8085, one worker container for the queue and the scheduler, the database and
its logins made by `dashboard-db-init`, every key in an example file, and the by-hand Keycloak steps written down. The
tablet reaches it by the host's IP over HTTP.

Out of scope: HTTPS and the hostname (D2: Caddy, `APP_URL` to the https name, Reverb `wss`); the tablet's `staging.json`
(D2); the pipeline reading the POS (the runner's `[sources.genie.pos]` secret; D1 only creates the `data-pipeline`
client); the Back Office on staging (not deployed; D1 creates `backoffice` and the secret waits for it); MyInvois's real
API (B14b; staging runs the local fake); any change to the POS's PHP beyond what Octane needs.

## What the code says (checked, 2026-12-18)

- **Octane is not in `apps/pos`.** `composer.json` has no `laravel/octane` and there is no `config/octane.php`; the CDP
  has `laravel/octane ~2.17.5` and a `config/octane.php`. D1 adds both. The POS's request state is already Octane-safe
  on its face: `CurrentTenant`, `CurrentDevice`, `CatalogRevision` and `FeedNotifier` are `scoped` in
  `AppServiceProvider` (lines 45-48), there is no `static` state in `app/`, and the APIs hold no session
  (`SESSION_DRIVER=array`).
- **Reverb is a dependency** (`laravel/reverb ^1.15`, `config/reverb.php`, `config/broadcasting.php`), and the backend
  does broadcast: `FeedNotifier::flush` sends `FeedAdvanced` (`ShouldBroadcastNow`, so a blocking HTTP call to Reverb
  inside the request), and `POST broadcasting/auth` signs the channel. The call is wrapped in `try`/`report`, so a
  down Reverb never fails a sale. But **no client uses it yet**: `apps/pos-terminal/lib` has no WebSocket code (the
  devices poll; README "a nudge only says read again"). `pos-reverb` is therefore deployed ahead of its first client.
- **A scheduler exists** (`routes/console.php`): `model:prune` daily; `SweepCdpOutbox` and `SweepEinvoiceOutbox` every
  minute; `ConsolidateEinvoices` hourly at :20 (Asia/Kuala_Lumpur); all `withoutOverlapping` (a lock in the cache, so
  `CACHE_STORE=database`, whose `cache`/`cache_locks` tables exist: migration `0001_01_01_000001`).
- **Queue**: `QUEUE_CONNECTION=database` (table `jobs`, migration `0001_01_01_000002`), `retry_after` 90, the one
  `default` queue: no `onQueue` anywhere in `app/`. The jobs are `DeliverCdpEvents`, `DeliverEinvoices`,
  `ConsolidateSupplier` (all `ShouldBeUnique`, a cache lock), `SendReceiptEmail`, `SendTaxInvoiceEmail`.
- **Storage**: one disk writes files, `catalog_images` (`storage/app/catalog-images`, served by Laravel at
  `/catalog-images/{path}`, content-named). It needs a volume, as the CDP's `public` disk has. `local` and `public` are
  unused by the POS.
- **Migrations**: `composer run migrate` = `schemas:prepare` then `migrate --force` (`composer.json` scripts), the same
  shape as the CDP's `cdp-migrate`. `genie_pos` has schema `pos` and no `public`.
- **Logins**: `infra/postgres/roles/genie-postgres.sql` already creates `pos_owner` and `pos_app` (when
  `-v pos_owner_password` / `-v pos_app_password` are given) and `infra/postgres/grants/app.sql` already lists
  `genie_pos` (owner `pos_owner`, runtime `pos_app`, schema `pos`). Nothing in `infra/postgres` changes.
- **`.env.example` keys** (every one): `APP_*`, `BCRYPT_ROUNDS`, `LOG_*`, `DB_*`, `GENIE_AUTH_ISSUER`,
  `KEYCLOAK_ADMIN_CLIENT_ID/_SECRET/_URL`, `CDP_URL/_CLIENT_ID/_CLIENT_SECRET` (and `CDP_TOKEN_URL`, `CDP_TIMEOUT`,
  `CDP_EVENTS_TIMEOUT` in `config/cdp.php`), `MYINVOIS_*` (`FAKE`, `API_URL`, `PORTAL_URL`, `CLIENT_ID/_SECRET`),
  `SESSION_DRIVER`, `BROADCAST_CONNECTION`, `REVERB_*` (APP_ID, APP_KEY, APP_SECRET, HOST, PORT, SCHEME, SERVER_HOST,
  SERVER_PORT), `FILESYSTEM_DISK`, `QUEUE_CONNECTION`, `CACHE_STORE`, `MAIL_*`, `POS_MIN_TERMINAL_VERSION` (D5, commented
  out, `config/pos.php` `min_terminal_version`). `REDIS_*`, `MEMCACHED_*` and `AWS_*` are Laravel's boilerplate: the POS
  uses none (`CACHE_STORE=database`, `QUEUE_CONNECTION=database`), so the staging example leaves them out.

## Contradictions with the D1 row

1. "FrankenPHP and Octane, as the CDP's": the POS has no Octane yet. D1 adds `laravel/octane` and its config (decided
   below).
2. "`genie_pos` and its logins in the compose's db-init": there are two db-inits. It goes in **`dashboard-db-init`**
   (the Dashboard's `postgres`, the server `genie-postgres.sql` and `app.sql`'s table already name for the POS), not
   `cdp-db-init`. The CDP's one has its own roles file (`cdp-postgres.sql`) that knows no POS login.
3. The row's Keycloak clients are not all the POS's: `data-pipeline`'s secret goes to the runner's dlt secrets and
   `backoffice`'s to the Back Office, neither deployed with D1. The README step creates all three (the clients are
   cheap and B3a's note lists them); only `pos-admin`'s secret reaches the POS's env. The CDP-side client the POS needs
   (`genie-pos`) is already in staging's realm: no new client.
4. Not in the row, but needed or the deploy builds the POS unthrottled: `.gitlab-ci.yml` builds the images one at a
   time (an OOM on 2026-12-10); `docker compose build pos` goes on its own line.

## Files

Add:

- `apps/pos/Dockerfile`: the CDP's `base` stage (`dunglas/frankenphp`, `COPY --from=composer:2`, `install-php-extensions
  pcntl zip pdo_pgsql` plus whatever `composer install`'s platform check names missing, `ENV OCTANE_SERVER=frankenphp`),
  a `build` stage with PHP and Composer only (no Node, no pnpm, no `pnpm fetch`), a `runtime` stage. Build context is the
  repo root (`docker build -f apps/pos/Dockerfile .`), because `genie/auth` is a path repository
  (`../../packages/genie-auth`): copy `packages/genie-auth` and `apps/pos/composer.json` + `composer.lock` first,
  `composer install --no-dev --no-scripts --no-autoloader` (the layer cache), then `COPY apps/pos`, then `composer
  install --no-dev --optimize-autoloader`, with `COMPOSER_MIRROR_PATH_REPOS=1` as the CDP's so the runtime stage has
  the package in `vendor/`. Runtime: `WORKDIR /app`, `storage/app/catalog-images` made, `chown -R www-data:www-data
  storage bootstrap/cache`, `chmod -R 775`. No uploads.ini: the POS takes JSON, and item photos arrive inside the
  catalogue import (check `ItemImages` for the limit; if a photo can exceed PHP's 2M/8M, copy the CDP's file with its
  own sizes). The last stage is `runtime`, so a build with no target is the live image.
- `apps/pos/Dockerfile.dockerignore`: as the CDP's (deny all, then `packages`, `apps/pos`, the lockfile-free
  `packages/*/vendor`, `apps/pos/vendor`, `apps/pos/.env*` except `.env.example`, `apps/pos/storage/logs/*`,
  `apps/pos/tests`, `apps/pos/.phpunit.result.cache`). The POS has no `package.json`, no pnpm files: not allowed through.
- `apps/pos/docker/entrypoint.sh`: the CDP's, with `--workers=2` in place of `auto` (decided below):
  `exec php artisan octane:frankenphp --host=0.0.0.0 --workers=2 --max-requests=500`.
- `apps/pos/docker/worker.sh`: bash (the image is Debian), starts `php artisan schedule:work` in the background and
  `php artisan queue:work --sleep=1 --tries=1 --max-time=3600` beside it, then `wait -n`, kills the other and exits
  non-zero, so one dying takes the container down and `restart: unless-stopped` brings both back. A `trap` on TERM
  forwards it to both so `docker stop` is clean. `--tries=1` as the CDP's queue workers: every POS job here is an outbox
  delivery that keeps its own retry state (`CdpOutbox`, `EinvoiceOutbox`), and a blind retry would send twice.
- `apps/pos/config/octane.php`: published by `php artisan octane:install --server=frankenphp` (or copied from the CDP's);
  keep the CDP's listener list. `OCTANE_SERVER` comes from the image's `ENV`.
- `apps/pos/.env.staging.example`: as `apps/cdp/.env.staging.example`, a header saying what the compose file sets. Keys in
  it: `APP_NAME=POS`, `APP_KEY=` (`php artisan key:generate --show`), `APP_LOCALE`, `APP_FALLBACK_LOCALE`,
  `LOG_CHANNEL=stderr`, `LOG_LEVEL=info`, `DB_CONNECTION=pgsql`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=database`,
  `CACHE_STORE=database`, `FILESYSTEM_DISK=local`, `BROADCAST_CONNECTION=reverb`, `MAIL_MAILER=log`, `MYINVOIS_FAKE=true`
  (with the comment: until B14b; never in production, the container binding ignores it there), `MYINVOIS_PORTAL_URL`,
  `REVERB_APP_ID=genie-pos`, `REVERB_APP_KEY=` and `REVERB_APP_SECRET=` (`openssl rand -hex 16/32`; both `pos` and
  `pos-reverb` read them from this file, so they stay together), `POS_MIN_TERMINAL_VERSION=` (empty: no gate; D5), and
  the rate-limit keys left commented. No `DB_*` credentials, issuer or secrets: the compose file sets those.
- `apps/pos/Dockerfile`-adjacent smoke script `apps/pos/docker/smoke.sh` (see "Checked locally"): a re-runnable script, so
  D2 and every later image change run the same checks. It touches only containers, a network and an image named
  `d1-smoke-*`.

Change:

- `apps/pos/composer.json` and `composer.lock`: `laravel/octane` at the CDP's version (`~2.17.5`), in `require`. The
  dev script (`composer dev`) is untouched. Run `composer test` after (Octane's service provider loads under test).
- `infra/docker/docker-compose.yml`: the services below, the `x-pos` anchor, the volume `pos_catalog_images`
  (`name: genie-staging_pos_catalog_images`), and `dashboard-db-init` (below). Sizing comments marked "Sized for the
  staging VM" as the others.
- `infra/docker/.env.example`: `POS_OWNER_PASSWORD=`, `POS_APP_PASSWORD=` (new secrets, `openssl rand -hex 32`),
  `POS_ADMIN_CLIENT_SECRET=` (made in the console, step 1 of the README section; the compose file hands it to
  `KEYCLOAK_ADMIN_CLIENT_SECRET`). Nothing else: `STAGING_HOST` and `GENIE_POS_CLIENT_SECRET` exist, and the POS's
  secret to the CDP is that one.
- `.gitlab-ci.yml`: `- docker compose build pos` after `build cdp`, in the same comment's list; the comment's "a new service
  with `build:` goes on one of these lines" is the reason.
- `infra/staging/README.md`: the port table (8084 POS, 8085 POS Reverb, a line naming the services and `genie_pos` in
  `postgres`), the Deploy paragraph's build order (`runner`, `cdp`, `pos`, `php`), the changed-files table (a row for
  `apps/pos/.env.staging.example`, and `infra/postgres` already covered), and a new section **"Once: the POS deploy"** (below).
- `infra/keycloak/README.md` ("Staging"): only if a step there differs from the new README section (it should not;
  the section links to it rather than copying).
- `docs/ARCHITECTURE.md`: the ports table says "in dev"; add the staging row for the POS and its Reverb (8084, 8085) and
  that the POS's database is on the Dashboard's Postgres on staging (the line at 55-56). The paragraph at 17 lists the
  logins on `up`: add `pos_owner` and `pos_app`.
- `apps/pos/README.md`: a "Staging" line pointing at the README section and the smoke script.
- `docs/plans/pos/plan.md`: D1's row marked built; the "Where to pick up" line for staging by hand points to the README
  section; the line 268 "no staging compose for the POS yet (D1)" is dropped. Coordinator's, not the builder's.

## The compose services

Common (an `x-pos` anchor beside `x-cdp`):

```
x-pos: &pos
  image: ${POS_IMAGE:-genie-suite-pos:staging}
  pull_policy: never
  working_dir: /app
  restart: unless-stopped
  env_file: [../../apps/pos/.env.staging]
  environment: &pos-env
    APP_ENV: staging
    APP_DEBUG: 'false'
    APP_URL: http://${STAGING_HOST:?}:8084          # customer links, item photo URLs; D2 makes it https
    DB_HOST: postgres
    DB_PORT: 5432
    DB_DATABASE: genie_pos
    DB_USERNAME: pos_app
    DB_PASSWORD: ${POS_APP_PASSWORD:?}
    GENIE_AUTH_ISSUER: http://${STAGING_HOST:?}:8180/realms/genie    # the issuer the tokens carry, as the CDP's
    KEYCLOAK_ADMIN_CLIENT_ID: pos-admin
    KEYCLOAK_ADMIN_CLIENT_SECRET: ${POS_ADMIN_CLIENT_SECRET:?}
    CDP_URL: http://cdp:8000/api/v1
    CDP_CLIENT_ID: genie-pos
    CDP_CLIENT_SECRET: ${GENIE_POS_CLIENT_SECRET:?}
    REVERB_HOST: pos-reverb      # where this app publishes, over the network; devices get their address from the app
    REVERB_PORT: 8080
    REVERB_SCHEME: http
    REVERB_SERVER_HOST: 0.0.0.0
    REVERB_SERVER_PORT: 8080
    COMPOSER_ALLOW_SUPERUSER: '1'
  volumes: [pos_catalog_images:/app/storage/app/catalog-images]
  depends_on: {pos-migrate: {condition: service_completed_successfully}}
  networks: [genie-network]
```

| Service | Command (entrypoint) | Login, env beyond `x-pos` | Health check | `depends_on` | Restart | Ports | Volume |
|---|---|---|---|---|---|---|---|
| `pos` | `["/bin/sh", "/app/docker/entrypoint.sh"]`; `build:` here only (`context ../..`, `dockerfile apps/pos/Dockerfile`, `target: runtime`) | `pos_app` | the image's FrankenPHP one (as `cdp`); not redefined | `pos-migrate` completed; `pos-reverb` started (`FeedNotifier` calls it on a write; a miss only logs) | `unless-stopped` | `8084:8000` | `pos_catalog_images` |
| `pos-migrate` | `["composer", "run", "migrate"]` | `DB_USERNAME: pos_owner`, `DB_PASSWORD: ${POS_OWNER_PASSWORD:?}` | disabled (not a web server) | `dashboard-db-init` completed (replaces the anchor's) | `'no'` | none | none (override `volumes: []`) |
| `pos-reverb` | `["php", "artisan", "reverb:start", "--host=0.0.0.0", "--port=8080"]` | `pos_app` (loads the app; the database stays untouched) | a TCP check as Keycloak's (`/dev/tcp/127.0.0.1/8080`, GET `/up`, `grep 200`), interval 10 s, start_period 10 s; the image's check is Caddy's and does not apply | `pos-migrate` completed | `unless-stopped` | `8085:8080` | none |
| `pos-worker` | `["/bin/bash", "/app/docker/worker.sh"]` | `pos_app` | disabled (not a web server); the script's exit on any child's death is its check | `pos-migrate` completed; `pos-reverb` started | `unless-stopped` | none | `pos_catalog_images` (`AttachItemImages` and the deliveries read item photos; a job must see what the web process wrote, as the CDP's exports do) |

`pos`, `pos-reverb` and `pos-worker` must be the same image, so only `pos` has `build:`; the others carry `image:` and
`pull_policy: never`, as `cdp-queue` does. The Dashboard's pattern for a worker that is not a web server
(`healthcheck: disable: true`) is reused.

`dashboard-db-init` changes: environment `POS_OWNER_PASSWORD`, `POS_APP_PASSWORD`; the `genie_cdp_warehouse` existence
check becomes a loop over `genie_cdp_warehouse genie_pos` (as `cdp-db-init`'s `for db in ...`); `genie-postgres.sql` gets
`-v pos_owner_password="$$POS_OWNER_PASSWORD" -v pos_app_password="$$POS_APP_PASSWORD"`; and one more line at the end,
`psql -1 -v ON_ERROR_STOP=1 -q -d genie_pos -f /postgres/grants/app.sql -v owner=pos_owner -v runtime=pos_app -v schema=pos`.
The comment above it names the POS's database. Re-running on every `up` stays safe (both scripts are).

## "Once: the POS deploy" (infra/staging/README.md)

Written in the style of the other "Once" sections, in the order the host needs them. The first four are the user's, on
the host and in the Keycloak console, before the merge; the last two are the deploy and the memory pass.

1. **Keys** (host, `infra/docker`): add `POS_OWNER_PASSWORD` and `POS_APP_PASSWORD` (`openssl rand -hex 32`) to `.env`;
   `POS_ADMIN_CLIENT_SECRET` is added at step 3. `cp ../../apps/pos/.env.staging.example ../../apps/pos/.env.staging` and
   fill `APP_KEY` (`docker run --rm --entrypoint php genie-suite-pos:staging artisan key:generate --show` after the first
   build, or `openssl rand -base64 32` prefixed `base64:`), `REVERB_APP_KEY` and `REVERB_APP_SECRET`. Back both files up
   as the CDP's are (the section "The CDP hi-fi deploy" step on backups).
2. **Keycloak clients** (console, realm `genie`; the steps are `infra/keycloak/README.md` "Staging", each a link plus
   what to copy): `pos-admin` (secret to `.env` as `POS_ADMIN_CLIENT_SECRET`), `backoffice` with its `pos-api` audience
   mapper (secret kept for the Back Office), `data-pipeline` with its own mapper (secret kept for the runner's dlt
   secrets, `[sources.genie.pos]`). Leave the 5-minute tokens.
3. **The `pos` Entitlement**: add `pos` to the `entitlements` attribute of each Organization whose Tenant has the POS
   (staging's Hungry House, Tenant 3, and the Demo Tenants that should have one). Without it every device sign-in and admin
   call answers 403 `pos_not_entitled` ([notes-B3a.md](./notes-B3a.md), "`PosTenants::entitled`").
4. **Check the realm lists `genie-pos`** (the POS's token to the CDP; it exists in staging's import) and that its secret
   is `GENIE_POS_CLIENT_SECRET`.
5. **Deploy** (merge, or Retry the failed job): `dashboard-db-init` makes `genie_pos` and the two logins, `pos-migrate`
   migrates as `pos_owner`, then `pos`, `pos-reverb` and `pos-worker` start. Checks: `curl http://STAGING_HOST:8084/up`
   (200), `curl http://STAGING_HOST:8085/up` (200), `docker compose ps` (`pos-migrate` exited 0), and a pairing code from
   `docker compose exec pos php artisan pos:pairing-code ...` (the command `IssuePairingCode` registers; read its
   signature) entered on the tablet over the host's IP (this is D3/D4's install, not D1's).
6. **Measure and size**: with the POS running as the tablets use it (a sale or two, a catalogue import, the 02:00 pipeline
   run not overlapping), `docker stats --no-stream` and `free -m` on the host over a few minutes, and once under the
   nightly; set each service's `mem_limit` (and `memswap_limit` equal, as `postgres`'s) to about 1.5 times its peak, in
   `docker-compose.yml`, with a "Sized for the staging VM" comment, and write the numbers in this section.

Rollback line: the POS is new, so `docker compose stop pos pos-reverb pos-worker` takes it away with nothing else
touched; `genie_pos` stays.

## Decided by the coordinator (the build makes these calls; none needs the user)

1. **Add Octane to the POS** (`laravel/octane ~2.17.5`, FrankenPHP worker mode, as the CDP and the Dashboard), rather
   than FrankenPHP in classic mode or `php artisan serve`. The row says Octane; the POS's request state is already
   scoped (above); `--max-requests=500` bounds a leak. Add the check below that two Tenants' requests in one worker do
   not see each other.
2. **`--workers=2`, not `auto`**: the VM is 2 vCPU and 3.8 GiB with the CDP, the Dashboard, two Postgres, Keycloak and the
   runner on it; `auto` would start more PHP workers than the POS's tablets need. Raised when the measurement says so.
3. **One database server for `genie_pos`**: the Dashboard's `postgres` (already the home `genie-postgres.sql` and
   `app.sql` name; its volume is the one with the room for a small database, `mem_limit: 1g` stays, re-measured in step
   6). Moving it later is a dump and a `DB_HOST`.
4. **Reverb is internal to the Docker network for the app's own publishing** (`REVERB_HOST=pos-reverb:8080` over
   `http`), and published on the host's :8085 for devices. D2 puts Caddy in front for `wss` and then stops publishing
   :8084/:8085 on the host (D2's call). `allowed_origins` stays `['*']`: the channel is private and signed.
5. **The worker's two processes in one container, a script with `wait -n`**, as the row says, rather than a process
   supervisor package (one more thing in the image) or `schedule:work` and `queue:work` as Compose's two entrypoints
   (which the row rules out for memory). `--max-time=3600` makes the worker recycle hourly, so its memory is bounded
   without a `--memory` guess.
6. **`MYINVOIS_FAKE=true` on staging** (APP_ENV `staging`, so the fake binds; production ignores it), until B14b: the real
   LHDN calls are not built. `MAIL_MAILER=log`: receipt and tax invoice emails go to the log; real mail is a later
   decision with the SMTP account.
7. **Provisional limits, so the first deploy cannot take the host down**: `pos` 512m, `pos-reverb` 128m, `pos-worker` 256m,
   `pos-migrate` none (it exits), each with `memswap_limit` equal, marked "provisional until D1's VM measurement", then
   replaced at step 6. The local smoke's `docker stats` numbers are indicative only (a Mac, not the VM).
8. **The volume `pos_catalog_images`** is named `genie-staging_pos_catalog_images`, like the CDP's, and backed up with
   the CDP's (same README note); the item photos are content-named and re-importable, so a loss costs a re-import, not
   data.
9. **`pos` takes `GENIE_POS_CLIENT_SECRET` for its CDP calls**: it is the same client (`genie-pos`) the dev env names
   `CDP_CLIENT_ID`; no new secret.
10. **The smoke script is a file in the repo** (`apps/pos/docker/smoke.sh`), not a one-off, because D2 changes the same
    image and files and must re-run it.

## For the user

None. Every call above follows from the row, ADR-047/050/051 and the CDP's pattern; the hostname and ports 80/443 are
D2's open question and D1 does not wait on them (plan, "Where to pick up"). The user's part is the by-hand steps
(README section, steps 1 to 4) and the merge.

## Checked locally (the builder; no shared stack touched)

No `docker compose up`, `down` or `run` against the real compose file (its project is `genie-suite` and shares
containers, ports and volumes with every checkout); nothing connects to the shared Postgres or Keycloak or runs a server
on the Mac's ports.

1. **`php -l` and `composer`**: `cd apps/pos && composer update laravel/octane --with-all-dependencies=false` (or
   `composer require laravel/octane:~2.17.5`), `composer validate`, then `composer test` (the whole suite, on the
   worktree's own test databases): green as before (1,810 pass at T17). `composer install --no-dev` in a scratch copy
   must pass the platform check.
2. **`docker build -f apps/pos/Dockerfile -t d1-smoke-pos .`** from the repo root. Expect no Node. Image size reported.
   `docker run --rm --entrypoint php d1-smoke-pos -m` lists `pdo_pgsql`, `pcntl`, `zip`, and `bcmath`/`gd` if the
   lock needs them (`apps/pos/composer.lock` names `ext-bcmath`).
3. **`docker compose config --quiet`** in `infra/docker`, with `--env-file` pointing at a temp file of dummy values for
   every `${...:?}` in `.env.example` (the POS's three new keys included), and the three `.env.staging` files the
   `env_file:` lines need created from their examples if missing and removed after (they are gitignored; check with
   `git status` before and after). Also `docker compose config --services` lists `pos`, `pos-migrate`, `pos-reverb`,
   `pos-worker`; `docker compose config | grep -A3 mem_limit` shows the limits; `--profile demo` unaffected.
4. **The smoke run** (`apps/pos/docker/smoke.sh`), on its own network `d1-smoke-net` and a throwaway `postgres:18-alpine`
   named `d1-smoke-pg` with no published port (containers reach it by name; nothing else on the Mac does), every
   resource named `d1-smoke-*`, torn down by a `trap` on exit (containers, network, volume, image) even when a step fails:
   a. Create `genie_pos`; run `roles/genie-postgres.sql` with only the two POS passwords and `grants/app.sql` for
      `genie_pos`, from a `postgres:18-alpine` container mounting `infra/postgres` read-only: the same commands as
      `dashboard-db-init` (copy them from the compose file; the script fails if they differ).
   b. `pos-migrate` equivalent: `docker run --network d1-smoke-net --env-file apps/pos/.env.staging.example -e
      APP_KEY=$(…key:generate --show…) -e DB_HOST=d1-smoke-pg -e DB_DATABASE=genie_pos -e DB_USERNAME=pos_owner … --entrypoint
      composer d1-smoke-pos run migrate`: exits 0; `\dt pos.*` shows the tables; the `pos_app` login cannot `create table`.
      Running it twice also exits 0. The example file booting the app with only those overrides proves it is complete.
   c. **`pos`**: the entrypoint script as `pos_app`. Wait for the image's health status `healthy` (`docker inspect`).
      `GET /up` 200; `GET /api/terminal/v1/time` 200; `GET /api/admin/v1/tenant` with no token 401 problem+json; a request
      with a bad bearer 401 (no Keycloak is reachable from the network, so only the unauthenticated paths are checked:
      pairing and device sign-in need Keycloak's directory and wait for the VM). `docker logs` shows no PHP errors.
   d. **Octane isolation**: with the app booted in worker mode, send a request that sets the Tenant and then one that
      does not (e.g. the unauthenticated admin call after a device or admin path that sets it can't run without Keycloak, so
      use the seeded path: `php artisan pos:demo` in the migrate step, then two `GET /r/{token}`-style or terminal calls
      the test fakes cover). If no Keycloak-free route sets the Tenant, add one Pest test in `apps/pos/tests` that boots
      the kernel twice with `Octane`'s `RequestReceived`/`RequestTerminated` events and asserts `CurrentTenant` is
      unset at the second request's start; keep it only if it needs under 20 lines.
   e. **`pos-reverb`**: `GET http://d1-smoke-reverb:8080/up` 200 from a `curlimages/curl` container on the network;
      from the `pos` container `php artisan tinker --execute='dump(Broadcast::connection("reverb")->getPusher()->get("/channels"));'`
      returns without an error (the keys and the host agree over the network).
   f. **`pos-worker`**: the script as the container's command: `docker top` shows `queue:work` and `schedule:work`;
      `docker exec … php artisan tinker --execute='dispatch(function () { logger()->info("d1-smoke-job"); });'` then the
      worker's log (stderr, `LOG_CHANNEL=stderr`) shows the job ran; within 70 s the log shows the scheduled sweeps
      (`schedule:list` also names `SweepCdpOutbox` every minute); killing `schedule:work` (`docker exec … pkill -f
      schedule:work`) makes the container exit non-zero and `--restart unless-stopped` start it again.
   g. `docker stats --no-stream` of the three containers after a minute, written in the build's notes as indicative.
5. **`git diff --stat` and `git status`** show only the files in "Files"; no `.env.staging` is left behind.

## Tests and checks that count as done

- `composer test` in `apps/pos` green (Octane added, no other PHP change), `pint` clean on anything touched.
- Steps 1 to 5 above pass, with the smoke script's output pasted in the build's notes (a short "smoke ok" log, not the
  whole run).
- `docker compose config --quiet` passes with the examples; the README section's steps exist and each names the exact
  console path (taken from `infra/keycloak/README.md`).
- A reviewer reading only the diff can find, for each service, its command, login, health check, dependencies and
  restart policy in the table above.

## Not done in D1 (stays for the host and the user)

- **The deploy itself** and everything that needs the VM: the real first `up`, a device pairing against the host's IP, a
  sale reaching the CDP (`genie-pos` token, `http://cdp:8000/api/v1`), the Keycloak directory call for `pos`
  (`pos_not_entitled` or success). The user's host and console: the Keycloak steps (README "Once: the POS deploy" 1 to 4)
  and the merge.
- **The memory measurement and the real `mem_limit`s** (README step 6), made on the VM with the POS running, by the user
  or the deploy runner's shell; D1 ships provisional limits and the step. D1 is built when the code is on `main` with
  provisional limits, and **finished** only when step 6's numbers have replaced them.
- D2 (Caddy, the hostname, `wss`), D3/D4's install on the tablet, the pipeline's POS source and the Back Office.
