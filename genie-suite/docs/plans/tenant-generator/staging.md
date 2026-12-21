# Demo Tenants on staging

**Status:** design agreed in chat, 2026-12-10; built in slices 7a to 7i, and for every Demo the Registry names in 8f. Where this names
Kopi Lane or Tenant 9001, the same holds for each Demo. Diagrams: the "The Demo container" page (Claude
artifact). Facts come from `main` at `b6beaa40`; the staging host's own `infra/docker/.env` and Keycloak realm were not
read.

## The philosophy, kept

**Generate once, project in each app.** The generator writes one deterministic set of files and touches no database.
Each app takes its own share in its own way (decisions 3, 5 and 8). The Dashboard's way is the pipeline: the runner's
`genie` load reads the files. The CDP's way is its `DemoTenantSeeder`. In DataOps terms this is test data management:
one versioned, reproducible golden dataset, with each consumer loading it its own way. Testing the apps' entry points
(the POS and consumer APIs) is a different job, left to the backlog below.

## What blocks staging today

| Gap | Evidence | Effect |
|---|---|---|
| Seeders not in the images | Both app Dockerfiles run `composer install --no-dev`; the core is `require-dev` | Both `DemoTenantSeeder`s refuse: "without the generator's core" |
| No Demo files on the host | `.demo-tenants/` is git-ignored. In the runner image `REPO_ROOT` resolves to `/` (the code is at `/data-pipeline`), so it reads `/.demo-tenants/kopitiam` | The genie load finds nothing |
| No Demo login | `demo-kopitiam` is in `infra/keycloak/realm-genie.json`, not in `infra/staging/keycloak/realm-genie.json`; staging imports its realm once | No one can sign in to the CDP as the Demo |
| Tenant 9001 not chosen | Staging loads the Tenants in `PIPELINE_TENANTS`; empty means every `tenants/*.toml` | 9001 never loads, or loads and fails. **Check the host:** if its `PIPELINE_TENANTS` is empty, the nightly may already be failing 9001's genie load |
| Orchestration is dev-only | `bin/demo-tenant` checks for `bin/dev`'s runner, runs `uv run python -m runner` and `php artisan` on the host, and resets the warehouses as the Postgres superuser | It can't drive staging's `docker compose` stack |

## The design: one Demo container

**`demo`**, a service in `infra/docker/docker-compose.yml` under `profiles: [demo]`, built from a `demo` stage of
`apps/cdp/Dockerfile`: the CDP's `runtime` stage, plus a `vendor/` with the generator's core, plus the generator CLI.
It signs in as `cdp_app`, has no ports, runs and exits. Because it starts from the CDP's runtime stage, its seeder is
built from the same code the live CDP runs.

The profile keeps it out of deploys: `docker compose up -d --build` (the deploy job) neither builds nor starts it, and
`docker compose run --rm demo …` runs it on demand. It is one Compose file and one deploy, not a second deployment.

| It provides | It leaves to others |
|---|---|
| The Demo's files, generated or extended to today and verified, in a `demo_tenants` volume | Loading the Dashboard: the runner mounts `demo_tenants` read-only at `/.demo-tenants`, and the nightly's `full_sync` of Tenant 9001 loads it |
| The CDP's projection: `DemoTenantSeeder` (seed, then the new days), `rhythms:rebuild` | Building marts and testing data: the nightly's CDP build, `pool_1` batch build, and the dbt data tests |
| The CDP's half of a reset: `demo-tenant:reset` | Logins, Tenant rows and grants: set up once on the host |

**A day on staging:**
- **02:00:** a systemd timer (in `infra/staging/host/systemd/`) runs `bin/demo-tenant up --all -y --stack compose
  --before-nightly`: every Demo, one after the other, where one that fails doesn't stop the next. The flag leaves the
  Dashboard's load and the batch build to the nightly, which loads the same orders, so neither runs twice. The script
  builds `demo` (mostly cached), writes today's files, and adds today to the CDP.
- **03:00:** the nightly runs as for any Tenant: the CDP build, each Demo's `full_sync`, the `pool_1` batch build,
  the data tests.
- **During the day:** the genie load takes only the orders completed by its run's time, so the Dashboard's Sync adds
  them through the day. The CDP holds today in full, as on dev.

**Once for each Demo, at host setup:** the Keycloak login (`demo-kopitiam@genie.test` and its Organization `tenant-9001`),
in `infra/staging/keycloak/realm-genie.json` and added to the running Keycloak by `bin/demo-tenant login`, which also
makes the Dashboard's Tenant row and local login, with a
password from the host's secrets (staging is plain HTTP); its ID in `PIPELINE_TENANTS`, then recreate `runner`; the raw
schema grants in `infra/postgres/grants/warehouse.sql`, so `dashboard-db-init` runs them on every deploy. On staging
dlt loads as `dashboard_raw_loader`, so the default privileges name that role (`bin/demo-tenant` names `postgres`,
right only on dev):

```sql
create schema if not exists raw_kopitiam_genie authorization dashboard_raw_loader;
grant usage on schema raw_kopitiam_genie to dashboard_transform;
alter default privileges for role dashboard_raw_loader in schema raw_kopitiam_genie grant select on tables to dashboard_transform;
grant select on all tables in schema raw_kopitiam_genie to dashboard_transform;
```

**Mini program orders** are a channel value in the same files (built in slice 7h): the Archetype's `channel_mix` (`pos`,
`mini_program`, `app`; the kopitiam's is 0.85 / 0.10 / 0.05) draws each order's from a stream of its own, the CDP's
seeder writes the channel, and the Dashboard's genie value map (`data-pipeline/dbt/dashboard/macros/map_genie_value.sql`)
maps `mini_program` to `mobile_web` ("Mini Program", as Hungry House's; EIOS's stays `mobile`) and `app` to `app`
("Mobile App").

## Reset, on databases shared with Hungry House

On staging the Demo shares the CDP's database and both warehouses with Hungry House. A reset never drops a shared
table or database: it deletes the rows with `tenant_id = 9001`, and drops only the Demo's own raw schema. Each part
runs where its login and its data are.

| Store | Deleted | Run by |
|---|---|---|
| CDP database | Tenant 9001's Members, orders and Segment memberships; refused, changing nothing, if it has points or Moments | the `demo` container: `demo-tenant:reset`, as `cdp_app`, one transaction |
| CDP warehouse | Tenant 9001's `raw_cdp` rows, then a CDP build (its marts are full tables, rebuilt) | the runner: a new run kind `cdp reset_tenant`, as `cdp_raw_loader` |
| Dashboard warehouse `pool_1` | Tenant 9001's rows in every `core`, `marts` and `staging` table; its other runs; `raw_kopitiam_genie` and `_staging`; dlt's state for `kopitiam_genie` | the runner: a new run kind `dashboard reset_tenant`, as the warehouse's transform and loader, with dlt's state in its volume |

Kept: the Keycloak login, the Tenant rows in both apps, the Dashboard's user, the CDP's Segments and the files.
`up` brings the Demo back.

Why it is safe on shared databases:
- **Scoped:** every delete names Tenant 9001; the core, the seeders and the reset refuse any Tenant ID below 9001.
- **All or nothing:** one transaction per database (the dev run of 2026-12-03 stopped part-way and left nothing half
  reset).
- **Never beside a build:** the warehouse parts are runs in the runner's queue, so they wait for any build,
  Hungry House's included. Dev's check that no run is queued or running becomes a guarantee.
- **Shown first:** `--dry-run` prints every statement; the real run asks once, listing every write.

Why run kinds: on dev, `bin/demo-tenant` deletes in the warehouses as the Postgres superuser and deletes dlt's state
folder on the laptop. Staging has one login per job (ADR-044) and keeps dlt's state in the runner's volume. The runner
already holds those logins and that state. A run can't delete its own row, so the Dashboard's reset keeps that one row
of the Tenant's run history. Dev uses the same run kinds, which retires its superuser deletes.

## One script on dev and staging

`bin/demo-tenant up|reset|check` keeps every step, branch and guard. `--stack compose` changes only the helper
functions that start a process (`run_in`, `request`, `psql_run` today).

| Step | Dev (apps on the laptop; Postgres and Keycloak in Docker) | Staging (`--stack compose`) |
|---|---|---|
| Generate, verify | `php tools/tenant-generator/tenant-generator` | `docker compose run --rm demo tenant-generator` |
| CDP seed, reset, check | `php artisan` in `apps/cdp` | `docker compose run --rm demo php artisan` |
| Dashboard Tenant and login | `DemoTenantSeeder` in `apps/dashboard`, on each `up` | `demo-tenant:user` in `php`, by `bin/demo-tenant login`, once at host setup; `up` skips it |
| Runner runs | `uv run python -m runner request … --wait` | `docker compose exec runner python -m runner request … --wait` |
| Warehouse resets | the `reset_tenant` run kinds (today: SQL as the superuser) | the `reset_tenant` run kinds |
| Raw schema grants | SQL on `up`, as today | `infra/postgres/grants/warehouse.sql`, on every deploy |
| Data checks | `demo-tenant:check` in both apps, later the dbt tests | the CDP's check in the container; the Dashboard's as dbt tests |
| Guards | this checkout's `bin/dev` runner, the apps' `.env` files | the compose services up, no run queued or running |
| Daily | `up` by hand | the 02:00 timer, `up --all` |

## Data tests in the pipeline

As built (slice 7i): four dbt tests in `tests/demo/` of each project, tagged `demo`, over every Demo Tenant found in
the warehouse's raw data (ID 9001 and up, `shared.first_demo_tenant_id()`). Per business date, not by hour and channel
(the PHP checks keep those on dev): the Dashboard's raw genie orders against the daily serving views (orders, completed
orders, net sales), and the CDP's `raw_cdp.pos_orders` against `cdp_orders_daily` (orders, gross sales); freshness is
yesterday, not today (the Dashboard's watermark and yesterday's orders; the CDP's as-of date). Both builds exclude them;
each run's last step, `demo data`, runs them after the watermark moved, and a failure fails the run, its error naming the
Demo, its last order date and `bin/demo-tenant up <name>`. Such a run built its data (`runner/work.py`,
`BUILT_ITS_DATA`): the CDP's pill and the redeploy rebuild read it as built, so Hungry House's users never see it. A
missed 02:00 run fails the nightly one night late. `demo-tenant:check` stays for dev.

## Considered and set aside

- **The generator playing POS for the Demo:** moved to the backlog; it tests the doors, not demo data, and costs the
  Members' join dates, emails and birthdays, about 26k queue jobs, and points firing.
- **The core as a normal dependency of the apps:** demo code and Faker in every image, production's included.
- **Copying Tenant 9001's rows from dev with `pg_dump`:** tied to sequences and watermarks, and fixed on the day copied.

## Backlog (DataOps): the generator as each producer

For proving the integrations on staging, not for demos. Its own Tenant, a handful of orders after each deploy, as
`infra/fake-pos/fake_pos.py` and `fake_mini_program.py` do on dev, kept apart from the Demo.

| Producer | Door | Needs |
|---|---|---|
| POS | `POST /api/v1/events`, client `genie-pos` | channels `pos` and `app`; Members captured by phone; a POS client for the Tenant |
| Mini Program Backend | `POST /api/v1/consumer/events`, client `genie-mini-program` | channel `mini_program`, UUID order IDs, a signed-in `member_id` (looked up through the POS API, since a simulator can't read SMS codes) |
| Mobile App Backend | sign-in and Vouchers through the consumer API; its orders reach the CDP through POS | a `genie-mobile-app` client; Voucher reservations on the orders POS reports |
| Checks | the contracts' own answers: `accepted`, `duplicate`, `rejected` | fail the run on any `rejected`; deterministic `event_id`s (UUID v5 of the `order_ref`) make a resend safe |
