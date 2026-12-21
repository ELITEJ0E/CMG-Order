# Slice 7g notes (builder): the staging host

Re-read this and slice-7g-staging-host.md after a compaction, before any code. Worktree
/Users/bx.chiew/dev/work/genie-suite-tenant-sim, branch feature/demo-tenants-staging, base b14fa209 (7f committed).
Output of the checks: notes-slice-7g-output.txt. Don't commit; no .env files; no real secrets; start or stop no
container of the stack; never touch dev's Keycloak.

## Status
- [x] Phase 1: read and planned (this file). Waiting for the build message.
- [x] Built 2026-12-10 on d9ee88be, as planned; the coordinator accepted calls 1-5 and added: the runbook lists the
  host's needs and confirms Keycloak's admin CLI login as a first-run step (Demo Tenants, step 3); the seed's peak is
  measured at the first `up` and recorded in plan.md's Log (step 8). Not committed. Output: notes-slice-7g-output.txt.
- Found while building: 7f's final script no longer builds the Demo image in a dry run (it stops if the image is
  missing), so runbook step 8 builds it first (`docker compose --profile demo build demo`).
- Tinker on stdin takes a multi-line closure (checked locally, no database), and the base64 password round-trips.
- Units: `systemd-analyze verify` clean on systemd 252 (ubi9/ubi-init: Debian has no systemd without a network
  install), as shipped and with User= set; calendar 02:30 Asia/Kuala_Lumpur = 18:30 UTC.
- README section "Demo Tenants" (before "Adminer"): intro, A day, host needs, Once steps 1-9, By hand, When the 02:30
  run failed, When a deploy overlaps it. Also: Deploy table row `infra/staging/host`, First time step 13, Keycloak list.
- Verifier's fixes (2026-12-10): RegistryRealmTest checks the full entitlements list (dashboard, cdp, mobile_app),
  check and message alike (mutation: mobile_app removed fails for each realm); the runbook says every docker compose
  command, the deploy's included, refuses until DEMO_TENANT_PASSWORD is set, that the owner must read infra/docker/.env
  and apps/cdp/.env.staging, and reads the password through `docker compose config --format json` (`demo_password`,
  step 3), as Compose hands it to Keycloak: plain, quoted, `export` and comments tested (output section 7).

## Left open
- On the host: the Keycloak admin CLI via localhost:8080 with KC_HOSTNAME set (step 3 checks it); the seed's peak
  memory (step 8, to plan.md's Log, for a `mem_limit` on `demo`); the kcadm creates (users, organizations, members)
  run first there; the `217/USER` fail-closed of the placeholder is systemd's documented behaviour, not run (no
  systemd as PID 1 in the throwaway container).

## Facts read
- Deploy job (`.gitlab-ci.yml:15-39`): `docker:27-cli` (Alpine), `resource_group: staging` (serialises deploy jobs only:
  nothing outside GitLab), git as the checkout's owner by `su-exec "$(stat -c '%u:%g' $APP_DIR)"`, then in infra/docker
  `config --quiet` and `up -d --build`. The owner's name is in no repo file.
- Every step of `up` can be stopped and repeated: the CDP seed/extend is one transaction
  (`apps/cdp/database/seeders/DemoTenantSeeder.php:182,211`), the files are regenerated whole, a run killed by a runner
  recreate fails and is re-requested by a rerun. A rerun extends every missed day (files to today; the CDP adds the days
  after its latest; the Sync loads what's completed). Git replaces bin/demo-tenant by a new file, so a running bash keeps
  the old one.
- `up` guards (`guard_no_active_run`): no queued/running run of Tenant 9001, no `batch_build`, no CDP `build`. So a run
  started inside the nightly (03:00, which queues 9001's full_sync and the batch build at once) is refused cleanly.
- Runner's nightly: 03:00-06:00 window (CATCH_UP 3h), compose `PIPELINE_NIGHTLY_AT: '03:00'`.
- Staging's Dashboard signs in locally (README:18). Dashboard `User` casts `password` => `hashed`; `Tenant` and `User`
  as the Dashboard's `DemoTenantSeeder` makes them (`apps/dashboard/database/seeders/DemoTenantSeeder.php:61-88`):
  Tenant `forceFill(['id' => 9001, 'tenant_name' => 'Kopi Lane', 'tenant_status' => 'active'])`; User
  `tenant_id 9001, name 'Kopi Lane Demo', email, password, email_verified_at now()`. `laravel/tinker` in `require`.
- The portal makes Organizations through the Admin API without `domains` on Keycloak 26.7.5 (`KeycloakSync.php:82-96`),
  so none is needed. Keycloak's own `${VAR}` placeholders are filled from the `keycloak` service's environment at
  first import only.
- `data-pipeline/tenants/kopitiam.toml` is on main since 35162a27: with an empty `PIPELINE_TENANTS` staging's runner
  already loads 9001.
- PHP CLI `memory_limit` in the Demo image is 128M (7a), which caps the seeder's process.
- Every other `${…}` in the `keycloak` service is `:?`; README "First time on a host" step 1 fills every empty key of
  `.env.example` with `openssl rand -hex 32`.

## Decisions
1. **No `Persistent=`** (false): a run caught up at boot starts before the stack is ready (fails at preflight), or in the
   nightly's 03:00-06:00 window, rewriting the files a full_sync of 9001 may be reading. The next 02:30 run adds every
   missed day; `sudo systemctl start demo-tenant` adds them now.
2. **No lock shared with the deploy.** A shared `flock` needs `.gitlab-ci.yml` (not in this slice's files), a lock path
   the job's container sees (in the checkout, so git-ignored or under `.git/`), and a choice of wait vs skip on every
   deploy; the overlap it prevents is harmless (each step stops and repeats safely; the 03:00 nightly still loads 9001).
   The runbook says what happens and how to finish a run. (Asked of the coordinator: if a lock is wanted, it goes in
   `.gitlab-ci.yml` and `bin/demo-tenant`, `flock -w` on `$APP_DIR/.git/demo-tenant.lock`.)
3. **`DEMO_TENANT_PASSWORD: ${DEMO_TENANT_PASSWORD:?}`**, not a default that disables the login: (a) host setup fills
   every empty key with a random secret, so a host without the Demo gets a login nobody holds the password of, not a
   failure; (b) an empty default would import an empty credential, and whether Keycloak 26 imports or refuses that (a
   failed import stops Keycloak on a fresh host) is unverified; (c) it matches every other secret in the service, and
   the deploy table already handles a new key (`config --quiet` refuses, old containers keep running). Said in a
   comment beside it.
4. **One password for both apps**: `DEMO_TENANT_PASSWORD` is the Keycloak login's and the Dashboard user's, so the
   script's "the password set at host setup" is one value, kept in `infra/docker/.env`.
5. **`User=` in the unit** is a placeholder no host has, `genie-checkout-owner`: the runbook's install writes the
   owner's name with `sed`; a plain copy fails closed (status 217/USER) rather than running as root. (A syntactically
   invalid name would be ignored by systemd and run as root, so not `@OWNER@`.)
6. **Keycloak on a live host by its admin CLI**, in its container, as bin/demo-tenant's guard signs in (bootstrap admin
   from the container's env): exact and checkable; the first command proves 7f's open point (kcadm via
   localhost:8080 with `KC_HOSTNAME` set, the bootstrap admin still valid). The console is named as the alternative in
   one line. The password reaches kcadm on stdin as JSON built by `python3` from an environment variable: any
   characters, never in a process's arguments.
7. **The Dashboard's row and user by tinker, from stdin**, the password passed base64-encoded inside the PHP (any
   characters, no quoting). Idempotent: an existing Tenant is kept, an existing user gets the password again.
8. **Seed's peak memory** (7f's open point): measured at the first `up` on the host with `docker stats`; the runbook
   shows how. No `mem_limit` on `demo` in this slice (PHP's 128M caps the process; the map's compose change is the
   keycloak env only). Raise to the coordinator if wanted: `mem_limit: 384m` on `demo`.

## Files and changes

### `infra/staging/host/systemd/demo-tenant.service` (new)
```ini
# The Demo Tenant kopitiam's day on staging (docs/plans/tenant-generator/staging.md, "A day on staging"): its files
# extended to today, the CDP's new days, a Sync of Tenant 9001 and a CDP build, then the CDP's check. pool_1's batch
# build is left to the runner's nightly at 03:00 (--no-batch-build), so pool_1 is not rebuilt twice half an hour apart.
# demo-tenant.timer starts it at 02:30; `sudo systemctl start demo-tenant` runs it now and waits for it. Its output is
# in the journal: journalctl -u demo-tenant. Installed by infra/staging/README.md (Demo Tenants).
[Unit]
Description=Demo Tenant kopitiam, extended to today (bin/demo-tenant up)
Documentation=file:///opt/docker/genie-suite/infra/staging/README.md
Wants=docker.service
After=docker.service

[Service]
Type=oneshot
# The checkout's owner, as whom the deploy job runs git, a member of group docker. The runbook writes the name here as
# it installs this file; this one, which no host has, fails the run (status 217/USER) until it does.
User=genie-checkout-owner
WorkingDirectory=/opt/docker/genie-suite
ExecStart=/opt/docker/genie-suite/bin/demo-tenant up kopitiam -y --stack compose --no-batch-build
# A run takes minutes. One still going after an hour is stuck (a run that never leaves the runner's queue): stopped
# then, it fails, and the journal shows the step.
TimeoutStartSec=1h
SyslogIdentifier=demo-tenant
```

### `infra/staging/host/systemd/demo-tenant.timer` (new)
```ini
# Starts demo-tenant.service at 02:30 Kuala Lumpur, half an hour before the runner's nightly (03:00,
# PIPELINE_NIGHTLY_AT in infra/docker/docker-compose.yml), which then loads Tenant 9001 and builds pool_1 as for any
# Tenant. Installed by infra/staging/README.md (Demo Tenants).
#
# Not Persistent: a run missed while the host was down is not caught up at boot, where it would start before the stack
# is ready, or inside the nightly's window (03:00 to 06:00), rewriting the files a full_sync of Tenant 9001 reads. The
# next 02:30 run adds every missed day (bin/demo-tenant up extends the Demo to today); `sudo systemctl start
# demo-tenant` adds them now.
[Unit]
Description=Demo Tenant kopitiam at 02:30 Kuala Lumpur

[Timer]
OnCalendar=*-*-* 02:30:00 Asia/Kuala_Lumpur

[Install]
WantedBy=timers.target
```

### `infra/staging/keycloak/realm-genie.json`
- `organizations`: after Hungry House, `{ "name": "Kopi Lane (#9001)", "alias": "tenant-9001", "enabled": true,
  "attributes": { "tenant_id": ["9001"], "tenant_name": ["Kopi Lane"], "entitlements": ["dashboard", "cdp",
  "mobile_app"] }, "members": [{ "username": "demo-kopitiam@genie.test" }] }` (dev's, no domain), in the file's
  2-space, one-value-per-line layout.
- `users`: after `owner@genie.test`, `demo-kopitiam@genie.test` (email the same, emailVerified true, firstName "Kopi
  Lane", lastName "Demo", enabled true, credentials `[{ "type": "password", "value": "${DEMO_TENANT_PASSWORD}",
  "temporary": false }]`, `clientRoles: { "cdp": ["admin"] }`).

### `infra/docker/docker-compose.yml` (keycloak `environment`, after `CDP_STAFF_PASSWORD`)
```yaml
      # The Demo Tenant's login, demo-kopitiam@genie.test (infra/staging/README.md, Demo Tenants). Required like every
      # secret here: a host that runs no Demo still sets it at setup, so its login has a password nobody holds.
      DEMO_TENANT_PASSWORD: ${DEMO_TENANT_PASSWORD:?}
```

### `infra/docker/.env.example` (Keycloak block, after `CDP_STAFF_PASSWORD=`)
```
# demo-kopitiam@genie.test: the Demo Tenant Kopi Lane (9001), cdp/admin, and its local user in the Dashboard: one
# password for both, for whoever demos it (infra/staging/README.md, Demo Tenants). Keycloak reads it only when it first
# imports the realm; change it later in the console and in the Dashboard as well.
DEMO_TENANT_PASSWORD=
```

### `tools/tenant-generator/tests/Feature/RegistryRealmTest.php`
One test over a keyed dataset of both realms, each with its own expectations:
```php
dataset('realms', [
    'dev' => ['infra/keycloak/realm-genie.json', 'password', ['dashboard' => ['admin'], 'cdp' => ['admin']],
        'password `password` (every dev login\'s), clientRoles dashboard/admin and cdp/admin'],
    'staging' => ['infra/staging/keycloak/realm-genie.json', '${DEMO_TENANT_PASSWORD}', ['cdp' => ['admin']],
        'password "${DEMO_TENANT_PASSWORD}" (the host fills it), clientRoles cdp/admin only (staging has no dashboard client)'],
]);
```
For each Registry entry, checks and collects what's wrong: the user exists, `emailVerified` and `enabled` true, one
`password` credential with that value and `temporary` false, `clientRoles` equal to the realm's (key order ignored);
an Organization with `tenant_id` `["<id>"]`, `alias` `tenant-<id>`, `name` `"<brand> (#<id>)"`, `tenant_name`
`["<brand>"]`, `entitlements` including `dashboard` and `cdp`, the user a member. Fails with "Add to <file> for Demo
Tenant '<name>': the user … (<that realm's credential and roles>) and the Organization …: <each problem>." Docblock says
why both (each Keycloak imports its realm once, fresh hosts only) and why they differ. Still asserts the Registry is not
empty.

### `infra/staging/README.md`
- New `## Demo Tenants` after "Hungry House's POS stand-in", before "Adminer" (between "The warehouse load" and
  "Keycloak"). Shape: a paragraph on what it is (Tenant 9001, Kopi Lane, `demo-tenants.yaml`; the files in volume
  `demo_tenants`; staging.md); "A day" bullets; "Once, on a host" numbered list; "By hand" (reset, check, run now);
  "When the 02:30 run failed"; "When a deploy overlaps it". Steps (each with its commands, from
  `/opt/docker/genie-suite/infra/docker` unless said):
  0. **Before merging this:** `DEMO_TENANT_PASSWORD` in `infra/docker/.env` (deploys refuse without it); one password
     for the Demo's Keycloak login and Dashboard user; keep it with the host's other secrets.
  1. **Deploy** (the merge's job): brings the `demo` service, the runner's `demo_tenants` mount, `tenants/kopitiam.toml`
     in both images.
  2. **Keycloak:** a fresh host imported the login and Organization from the realm file: check only. A live host: the
     `kc` function (`docker compose exec -T keycloak bash -c '/opt/keycloak/bin/kcadm.sh "$@" --no-config --server
     http://localhost:8080 --realm master --user "$KC_BOOTSTRAP_ADMIN_USERNAME" --password
     "$KC_BOOTSTRAP_ADMIN_PASSWORD"' kcadm "$@"`); `kc get realms/genie --fields realm` (signs in: if refused, the
     admin's password no longer is `KEYCLOAK_ADMIN_PASSWORD`, which bin/demo-tenant's guard needs too); then
     `export DEMO_TENANT_PASSWORD=$(sed -n 's/^DEMO_TENANT_PASSWORD=//p' .env)`, `user=$(python3 -I -c '…json.dumps({…,
     "credentials": [{"type": "password", "value": os.environ["DEMO_TENANT_PASSWORD"], "temporary": False}]})' | kc
     create users -r genie -f - -i)`, `kc add-roles -r genie --uid "$user" --cclientid cdp --rolename admin`,
     `org=$(kc create organizations -r genie -f - -i <<'JSON' … JSON)` (the realm file's Organization without members),
     `kc create "organizations/$org/members" -r genie -b "\"$user\""`, `unset DEMO_TENANT_PASSWORD`. Console alternative
     in one line. Check: `kc get "organizations/members/$user/organizations" -r genie --fields alias` prints tenant-9001.
  3. **The Dashboard:** Tenant 9001 (its reserved ID; the sequence untouched, so real Tenants never get one in the Demo
     range) and its local user, by `docker compose exec -T php php artisan tinker` with the PHP on stdin (heredoc;
     the password `base64_decode('<base64 of .env's value>')`), mirroring the Dashboard's DemoTenantSeeder (which
     staging's image can't run: the generator's core is a dev dependency). Prints the Tenant and user; run again to set
     the password again.
  4. **`PIPELINE_TENANTS`:** add 9001 in `.env` (empty means every Tenant, 9001 included: nothing to do), then when no
     run is active (`docker compose exec runner python -m runner status`; not around 03:00) `docker compose up -d
     runner`.
  5. **No grants:** `infra/postgres/grants/warehouse.sql`'s default privileges give `dashboard_transform` every `raw_*`
     schema `dashboard_raw_loader` makes, `raw_kopitiam_genie` included, from its first load.
  6. **The first `up`, by hand**, as the checkout's owner, from `/opt/docker/genie-suite`:
     `bin/demo-tenant up kopitiam --stack compose --dry-run` (every guard; nothing written), then without `--dry-run`
     (asks once, listing every write; with the batch build, so the Dashboard has its 182 days now; minutes; not around
     03:00). What it prints, in order (Demo image, guards' ok lines, Files: generate, Plan, Shared writes, the
     generation, CDP seed and build, the Dashboard's skipped line, Sync and batch build, the CDP's check, sign-in URLs).
     Memory: `docker stats --no-stream` in a loop in a second shell shows the Demo container (`genie-suite-demo-run-…`);
     PHP's 128 MB limit caps the seeder.
  7. **The timer:** owner in group docker check; `sed "s/^User=.*/User=$owner/" … | sudo tee
     /etc/systemd/system/demo-tenant.service >/dev/null`; `sudo install -m 644 …demo-tenant.timer /etc/systemd/system/`;
     `sudo systemctl daemon-reload`; `sudo systemd-analyze verify /etc/systemd/system/demo-tenant.{service,timer}`;
     `sudo systemctl enable --now demo-tenant.timer`; `systemctl list-timers demo-tenant.timer` (NEXT: 02:30 Kuala
     Lumpur, in the host's zone).
  - **A day:** 02:30 the timer (files to today, the CDP's new day, a Sync, a CDP build, the CDP's check); 03:00 the
    nightly (full_sync of 9001 among the Tenants, pool_1's batch build closing yesterday, the CDP build); during the
    day, Syncs from the Dashboard's button add the orders completed by then; the CDP holds today in full.
  - **By hand:** run now `sudo systemctl start demo-tenant` (waits; `journalctl -fu demo-tenant` follows); `check`;
    `reset` (asks, lists every write; data only), then `up`; outside 02:30-03:00.
  - **When the 02:30 run failed:** `systemctl status demo-tenant`, `journalctl -u demo-tenant --since yesterday`; the
    message names the step; the 03:00 nightly still loaded 9001 from the last files, so the Demo is a day behind, not
    broken. Fix the cause (common: a run queued, e.g. a CDP build after a deploy; Keycloak or the stack down), then
    `sudo systemctl start demo-tenant`; after a night with no nightly, `bin/demo-tenant up kopitiam --stack compose`
    by hand also runs the batch build when 9001 is behind yesterday.
  - **When a deploy overlaps it:** nothing serialises them (`resource_group` orders deploy jobs only). A deploy that
    recreates `runner` stops the run's Sync or CDP build; one that recreates `cdp-postgres` rolls the seed back; the
    unit fails, and a rerun finishes it. Each step is safe to stop and repeat. Avoid merging to main around 02:30.
- "Keycloak" section's list: a bullet for Organization Kopi Lane (Tenant 9001) and `demo-kopitiam@genie.test`
  (`DEMO_TENANT_PASSWORD`, `cdp/admin`): the Demo Tenant (Demo Tenants).
- "First time on a host": step 13, "If the host runs the Demo: Demo Tenants."
- Deploy table row `infra/staging/host`: "… (see The host's out-of-memory guard; `demo-tenant.*` as Demo Tenants
  installs them, which writes the checkout's owner into the service)."

### `tools/tenant-generator/README.md` ("On staging", line 164-165)
The last sentence points at the section: "…; the host's setup, the timer and what to do when its run fails are in the
runbook's [Demo Tenants](../../infra/staging/README.md#demo-tenants)."

## Tests (build phase; output to notes-slice-7g-output.txt)
- `cd tools/tenant-generator && vendor/bin/pest` (RegistryRealmTest: 2 cases).
- Mutations, in a scratch copy only (never the worktree's realm files): `$S/root/` with `demo-tenants.yaml`,
  `infra/keycloak/realm-genie.json`, `infra/staging/keycloak/realm-genie.json` and a copy of `tools/tenant-generator`
  (its `vendor/genie/tenant-generator-core` symlink is relative to `core/`, so it works); run its pest per mutation:
  staging user missing, staging password `password`, staging with `dashboard` role, staging org missing / not a member /
  wrong alias; dev's user with no `dashboard` role, dev's password changed. Each fails for its realm with its message.
- `python3 -m json.tool` both realm files.
- `docker compose -f infra/docker/docker-compose.yml config --no-env-resolution --quiet` under `bash -c` with every `:?`
  variable dummy (7a's way): passes; without `DEMO_TENANT_PASSWORD`: fails naming it; `config` shows it in keycloak's
  environment. Reads only, starts nothing.
- Units: `systemd-analyze verify` and `systemd-analyze calendar '*-*-* 02:30:00 Asia/Kuala_Lumpur'` in a throwaway
  `docker run --rm` debian:stable-slim with systemd and tzdata, worktree mounted read-only at `/opt/docker/genie-suite`
  (no network, no ports, not the stack) ONLY if the coordinator allows a throwaway container; else by hand against
  systemd.service(5)/systemd.timer(5)/systemd.exec(5), noted.
- The runbook's shell snippets: `bash -n` on each extracted block; the python JSON one-liner and the tinker heredoc
  rendered with a dummy password (printed, not run against anything).
