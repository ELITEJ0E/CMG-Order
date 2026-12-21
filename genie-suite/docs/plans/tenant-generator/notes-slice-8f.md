# Slice 8f notes: staging runs every Demo

Plan: [plan.md](plan.md), row 8f. Map: [slice-8ef-map.md](slice-8ef-map.md), section 6. Built on `77d39a5c` (2026-12-16).
Output: [notes-slice-8f-output.txt](notes-slice-8f-output.txt). **State: built and committed (`b50a9e5b`), nothing run on staging.**

## Decisions

- **`login --stack compose` always does the Dashboard's part**, also when Keycloak says "Nothing to add": that is staging
  today, and it is how a changed password reaches the Dashboard. It asks once for both parts. `--dry-run` prints the
  Dashboard's command and reads nothing there. If `php` isn't running, it stops before writing to Keycloak.
- **The password goes from Keycloak's container to `php`'s standard input through a pipe**, the same source
  `demo_login.py` uses, so both apps get one value. After changing `DEMO_TENANT_PASSWORD`, recreate Keycloak first.
- **`MakeDemoTenantUser`** (`apps/dashboard/app/Actions/DemoTenants`) is the one version. `demo-tenant:user` sets the
  password; `DemoTenantSeeder` keeps an existing one, as before. It refuses production and IDs below 9001; the tinker block
  checked neither. An unchanged password is not written again.
- **`registry <name>` also prints `BRAND`**, which `login` gives the Dashboard. `registry` needs a name or `--names`, not both.
- **`--before-nightly` also skips dev's check of the Dashboard.** On a Tenant never loaded it could only fail. Dev still
  makes the Tenant, its user and the raw schema.
- **After a failed night, the runbook now says `up <name>` by hand, not `systemctl start`.** The unit no longer Syncs, so
  after 03:00 it would leave the Dashboard a day behind.
- **The runbook's steps are 1 to 7** (were 9): 4 and 5 are one command, and "No grants" was not a step.
- **Until Hungry House is set up on staging, each night's unit ends `failed`** with `ok: kopitiam`. Its missing login or
  Tenant stops it before any write. 9003 stays out of `PIPELINE_TENANTS` until just before its first `up`: the nightly
  fails a Demo that has no files.
- `docker compose exec` lines inside a block read `/dev/null`, or they would swallow the rest of a paste.

## Not proved

- Nothing ran against staging, a real `php` container or a real Compose stack: the fake `docker` stands in.
- Whether both Demos finish between 02:00 and 03:00 on the 8 GB VM. `TimeoutStartSec` stops the unit at 03:00.
- The Dashboard has no arch tests. `DemoTenantUserTest` checks that the command names nothing of the generator's core, and
  the command was loaded with an autoloader that refuses the core's classes.
