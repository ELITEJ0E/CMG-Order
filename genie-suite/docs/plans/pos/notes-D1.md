# Notes: slice D1, the backend on staging

Built from [slice-D1.md](./slice-D1.md). Not deployed: the VM step stays with the user.

## What was built

- `apps/pos/Dockerfile` (+ `Dockerfile.dockerignore`): the CDP's `base` stage (FrankenPHP, `pcntl zip pdo_pgsql`,
  `OCTANE_SERVER=frankenphp`), a PHP and Composer `build` stage (no Node, no pnpm), a `runtime` stage as the last one.
  `genie/auth` is mirrored into `vendor/`. No uploads.ini: item photos are read from files by `pos:demo` /
  `AttachItemImages` (2 MB cap in `ItemImages`), never posted to the web process.
- `apps/pos/docker/entrypoint.sh` (`octane:frankenphp --workers=2 --max-requests=500`) and `worker.sh` (`schedule:work`
  and `queue:work --tries=1 --max-time=3600`, `wait -n`, TERM forwarded, non-zero exit when either dies).
- `laravel/octane` in `apps/pos/composer.json` and `.lock`, `config/octane.php` copied from the CDP's.
- `apps/pos/.env.staging.example`.
- `infra/docker/docker-compose.yml`: `x-pos`, `pos`, `pos-migrate`, `pos-reverb`, `pos-worker`, the volume
  `genie-staging_pos_catalog_images`, and `dashboard-db-init` (creates `genie_pos`, the two POS passwords, the `app.sql`
  line). Provisional `mem_limit` and equal `memswap_limit`: 512m, 128m, 256m.
- `infra/docker/.env.example` (3 keys), `.gitlab-ci.yml` (`docker compose build pos`), `infra/staging/README.md` (ports,
  build order, changed-files row, logins, "Once: the POS deploy", steps 1 to 6), `docs/ARCHITECTURE.md` (staging ports,
  `genie_pos` on the Dashboard's Postgres; the logins table already had `pos_owner` and `pos_app`), `apps/pos/README.md`
  ("Staging").
- `apps/pos/docker/smoke.sh`: re-runnable; builds the image, throwaway `postgres:18-alpine`, own network, 127.0.0.1 on
  two free host ports, everything `d1-smoke-*`, a `trap` removes containers, network, volume and image. It also fails if
  `dashboard-db-init` loses the POS lines.
- One test in `apps/pos/tests/Feature/TenancyTest.php`: the next request starts with no Tenant (scoped bindings, as
  under Octane).

## Checks and results

- `composer validate`: valid. `composer install --no-dev` in the image build passed the platform check with
  `pcntl zip pdo_pgsql` only.
- `composer test` through the gate: 1849 tests, 1848 passed, 1 skipped (1810 at T17, grown since); `pint --test` on the
  touched PHP: passed.
- `docker build -f apps/pos/Dockerfile .`: ok, 204 MB, no Node in it.
- `docker compose config --quiet` (dummy `--env-file`, empty `.env.staging` files made and removed): valid; also with
  `--profile demo`; `config --services` lists `pos pos-migrate pos-reverb pos-worker`; `mem_limit` and `memswap_limit`
  536870912, 134217728, 268435456 on the three. No `.env.staging` left.
- Smoke run (`apps/pos/docker/smoke.sh`, final run, 24 checks): `smoke ok`.
  - `genie_pos` and both logins made by the compose file's own commands; `pos-migrate` exit 0 twice; 52 tables in
    schema `pos`; `pos_app` cannot `create table`, can read.
  - `pos` healthy; `/up` 200; `/api/terminal/v1/time` 200; `/api/admin/v1/tenant` without a token 401
    `application/problem+json`; bad bearer 401; no PHP error lines in the log.
  - `pos-reverb`: `/up` 200, the compose healthcheck command passes, `getPusher()->get('/channels')` from `pos` returns.
  - `pos-worker`: `docker top` shows both processes; `schedule:list` names `pos:cdp-outbox`; a queued `about` command
    ran; the scheduler ran the sweeps; killing `schedule:work` took the container down and it restarted
    (RestartCount 1) and ran again.
  - `docker stats` (Mac, indicative only): `pos` 101 MiB, `pos-reverb` 39 MiB, `pos-worker` 74 MiB at idle.
  - Afterwards: no `d1-smoke-*` container, network, volume or image exists.

## Deviations from the map

1. **`laravel/octane ^2.28` (locked v2.28.0), not `~2.17.5`.** Composer refuses 2.17.5: it is under four security
   advisories (PKSA-sqnj-v6c4-1jbt and three more). The CDP still locks 2.17.5 and should move too (not touched here).
2. **bcmath is not installed.** The lock names `ext-bcmath` only for dev or suggested packages; no code in `app/`
   uses `bc*`. The install passes without it.
3. **Octane isolation (check 4d) is a Pest test, not a request run.** No Keycloak-free route sets the Tenant (receipts
   use `CurrentTenant::run`, which restores), so the map's fallback test (7 lines) went in `TenancyTest.php`. The
   suite's `TestCase::call` already calls `forgetScopedInstances()` before every request, as Octane does.
4. **The queue check queues `Artisan::queue('about')`**, not a closure: tinker's closures cannot be serialized.
5. **Smoke publishes the web and Reverb ports on `127.0.0.1`** (two free ports) and curls from the Mac, instead of a
   `curlimages/curl` container: one image less to pull.
6. **`pos-reverb` mounts no volume (`volumes: []`) and `pos` takes `depends_on` of its own** (`pos-migrate`
   completed, `pos-reverb` started), as the table says; `pos-migrate` has no limit as decided.
7. `infra/keycloak/README.md` unchanged: the new README section links to it. The map's "paragraph at 17" in
   ARCHITECTURE.md already lists `pos_owner` and `pos_app` in the logins table; only the ports and the server line
   changed.

## What stays for the VM and the user

- Steps 1 to 4 of "Once: the POS deploy" (keys, `.env.staging`, three Keycloak clients, the `pos` Entitlement, the
  `genie-pos` secret check) before the merge; then the merge or Retry of `deploy:staging`.
- A device pairing over the host's IP, a sale reaching the CDP, and the Keycloak directory call (`pos_not_entitled` or
  success): none can run without the VM's Keycloak.
- Step 6, the memory measurement, and replacing the provisional limits (512m, 128m, 256m). D1 is finished only then.
- `plan.md` (D1 row, "Where to pick up", line 268): the coordinator's.
- Bump the CDP's `laravel/octane` past 2.17.5 (advisories), separately.
