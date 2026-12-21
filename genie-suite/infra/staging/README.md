# Staging

One host, reached by its IP over HTTP. `infra/docker/docker-compose.yml` runs:

| Port | Service |
|---|---|
| 8080 | Dashboard (`php`, once `dashboard-migrate` has migrated its database; workers `queue`, `exports`, `daily-brief`; `scheduler`) |
| 8082 | CDP (`cdp`, workers `cdp-queue`, `cdp-customer-queue`, `cdp-exports`; `cdp-scheduler`; `cdp-migrate` runs once per `up`) |
| 8086 | POS backend (`pos`, once `pos-migrate` has migrated `genie_pos` as `pos_owner`; `pos-worker`: its queue and scheduler in one container) |
| 8100 | Adminer (`adminer`): a web client for the databases below (see Adminer) |
| 8180 | Keycloak: staff sign-in for the CDP, and the service tokens of POS and the Mini Program Backend |
| 5432 | The Dashboard's Postgres, also the POS's database (`genie_pos`, schema `pos`) and both warehouses, the Dashboard's `pool_1` (`WAREHOUSE_POOL_1_DATABASE`) and the CDP's (`genie_cdp_warehouse`), each with the data pipeline's run queue (schema `pipeline`) |
| 5433 | The CDP's Postgres: `genie_cdp` (schema `cdp_app`), `genie_cdp_customer` (schema `cdp_customer`), `keycloak` |
| none | `runner`: the data pipeline's runner, which runs every load and build: the Dashboard's Syncs, the nightly it queues at 03:00 Kuala Lumpur, and the CDP's build after a deploy that changed it (see The warehouse load) |

The Dashboard keeps its local sign-in.

Each app signs in with logins of its own, not as its Postgres' superuser: an owner that migrates (`dashboard_owner`, `cdp_owner`, `pos_owner`), a runtime login that reads and writes rows only (`dashboard_app`, `cdp_app`, `pos_app`), `cdp_source_reader` for the data pipeline's reads of the CDP, and `keycloak`, which owns Keycloak's database. Each warehouse has a loader (dlt), a transform (dbt) and readers: `dashboard_raw_loader`, `dashboard_transform`, `dashboard_reader` (the Dashboard) in the Dashboard's, and `cdp_raw_loader`, `cdp_transform` and `cdp_reader` (the CDP) in the CDP's (`data-pipeline/dbt/README.md`, "Warehouses and logins"). The runner signs in to each warehouse as its transform, which owns the run queue there, and the Dashboard queues a Sync as `dashboard_reader`. They and their grants are in `infra/postgres/`. On every `up`, `dashboard-db-init` and `cdp-db-init` set their passwords from `infra/docker/.env` and their grants, and the warehouses', before the migrations run; `cdp_source_reader`'s password is the pipeline's, in `secrets.staging.toml`, and is set by hand (The warehouse load).

Every `docker compose` command here runs in `infra/docker`, so Compose finds the staging stack and its `.env` by itself: no `-f`, no `--env-file`. That `.env` holds every `${...}` the compose file needs (`infra/docker/.env.example`). The dev stack beside it, `docker-compose.dev.yml`, is for laptops only.

## Deploy

Every commit on `main` deploys itself. GitLab's `deploy:staging` job (`.gitlab-ci.yml`) runs on the staging host's own runner (The deploy runner): it fast-forwards the host's checkout to the commit, checks `.env` with `docker compose config --quiet`, builds the images one at a time (`runner`, then `cdp`, then `pos`, then `php`; see The host's out-of-memory guard), and runs `docker compose up -d`. Its one-shot services run before the apps: the logins and grants (`dashboard-db-init`, `cdp-db-init`), the run queue's migrations in each warehouse (`pipeline-migrate`, as each one's transform), the apps' migrations as their owners, then `cdp_source_reader`'s columns (`cdp-source-grants`, `infra/postgres/grants/cdp*.sql`), now that the migrations have made the tables. The runner starts after the last of them. When the deploy changed what the CDP's marts are built from, `up` builds a new runner image and recreates `runner`, and the runner queues the CDP's build as it starts: it compares the CDP's fingerprint (a hash of its dbt project, the shared dbt package, its load code and the lockfiles) with the one its last successful build ran with (`data-pipeline/README.md`, "Rebuild on deploy"). The Dashboard's marts are incremental and wait for the nightly. Its log is under Build → Pipelines, and Operate → Environments → staging shows which commit is live.

The job does none of the table's steps below. Do them on the host before you merge: a new key in `infra/docker/.env` does no harm to the code before it. If one is missed, the job fails at `config --quiet`, with the old containers still running; fix the host and press Retry on the job. The job also fails, deploying nothing, when the host's checkout has local edits in a file the commit changes: undo them on the host (`git status`), then Retry.

To go back to an earlier commit, revert it on `main` through an MR; that deploys like any other change. Re-deploying an older job does not roll back: its fast-forward finds nothing to do and rebuilds what is checked out.

By hand, for a commit the job did not run or while the runner is down, from the checkout on the staging host:

```sh
cd /opt/docker/genie-suite
before=$(git rev-parse HEAD)
git pull
git diff --stat "$before" -- infra/docker infra/staging/keycloak infra/staging/host apps/cdp/.env.staging.example \
  data-pipeline/.dlt/secrets.toml.example infra/postgres
```

The diff names what the pull needs from you. Do each of these before `up`, except the last:

| Changed | Do |
|---|---|
| `infra/docker/.env.example` | Add its new keys to `infra/docker/.env`; an empty one is a new secret (`openssl rand -hex 32`). Compose refuses to start with `required variable … is missing a value` until each is set. |
| `infra/docker/docker-compose.yml` | New or changed services; read the diff. |
| `apps/cdp/.env.staging.example` | Add its new keys to `apps/cdp/.env.staging`. |
| `apps/pos/.env.staging.example` | Add its new keys to `apps/pos/.env.staging`. |
| `data-pipeline/.dlt/secrets.toml.example` | Add its new sections to `data-pipeline/.dlt/secrets.staging.toml`, if the load uses them. |
| `infra/staging/host` | Install the changed file in `/etc/systemd/system/` and run `sudo systemctl daemon-reload` (see The host's out-of-memory guard). `demo-tenant.service` goes through the `sed` in Demo Tenants, step 7, which writes the checkout's owner into it. |
| `infra/staging/keycloak` | Make the same change to realm `genie` in the console: the realm is imported only once (see Keycloak). |
| `infra/postgres` | `up` runs the logins' and the apps' scripts itself. After `up`, grant `cdp_source_reader` its columns again (The warehouse load, step 2, the last two commands). |

Then:

```sh
cd infra/docker
docker compose build runner && docker compose build cdp && docker compose build pos && docker compose build php \
  && docker compose up -d
```

The CDP's services start only once `cdp-migrate` has run, so when `up` returns, the CDP's database is migrated. `git log --oneline "$before"..` shows the changes in full.

The Dashboard is one image (`apps/dashboard/Dockerfile`), `genie-suite-php`, for `php`, `queue`, `exports`, `daily-brief` and `scheduler`. The data pipeline is another (`data-pipeline/Dockerfile`), `genie-suite-runner`, for `runner` alone. The deploy builds each on its own, as above. To rebuild and restart only one:

```sh
docker compose build php && docker compose up -d php queue exports daily-brief scheduler
docker compose build runner && docker compose up -d runner
```

The `demo` service is the Demo container (`docs/plans/tenant-generator/staging.md`): the CDP's runtime image (`apps/cdp/Dockerfile`, stage `demo`, image `genie-suite-cdp-demo`) plus the Tenant generator, which writes a Demo Tenant's files into the volume `demo_tenants` (the runner reads them, read-only, at `/.demo-tenants`) and seeds or resets the Demo's share of the CDP as `cdp_app`. It is under the `demo` profile, and the deploy builds only the services it names (Deploy), so neither the deploy nor `up -d --build` builds or starts it; `docker compose run --rm --build demo <command>` builds it, runs the command and exits. It builds on the CDP's `build` stage, frontend included, which the deploy's `cdp` build leaves cached; with that cache gone, it runs one `vite build` beside the running apps (The host's out-of-memory guard). The Dockerfile's last stage, `live`, is the CDP's `runtime`, so a build with no target never produces the Demo image; `cdp` names `target: runtime` all the same.

Recreating `runner` stops the run in progress, which fails and is not retried: rebuild it when no Sync is running (not around 03:00), or run the failed run again (`docker compose exec runner python -m runner request ...`). A CDP build it stopped is queued again by the new runner's start, as long as the CDP's fingerprint differs from its last build that built its data (one that succeeded, or failed only at its last step, `demo data`); `docker compose logs runner | grep fingerprint` shows what the start decided.

`dashboard-migrate` migrates the Dashboard's database, as `dashboard_owner`, on every `up`. `php` starts only once it has run, and the workers only once `php` has started, so when `up` returns the Dashboard's database is migrated too. `php` and its workers sign in as `dashboard_app`, which can't change the schema, so a migration never runs from them:

```sh
git diff --stat "$before" -- ../../apps/dashboard/database/migrations   # what this deploy adds
docker compose logs dashboard-migrate                                   # what it ran
docker compose exec php php artisan migrate:status | tail               # every migration Ran
docker compose up dashboard-migrate                                     # by hand, again
```

The *Once* sections below are for one deploy each, oldest first. Those before the last were written before the data pipeline's runner and the logins: in them, `sync` is now `runner`, `python -m sync.batch` is `python -m runner request cdp build` and `python -m runner request dashboard batch_build --warehouse pool_1`, `ADB_DATABASE` is `WAREHOUSE_POOL_1_DATABASE`, and `ADB_USERNAME` is the warehouse's logins (the last section).

### Once: the deploy that turns on the deploy job

Before merging the MR that adds `deploy:staging`, set up its runner (The deploy runner, all four steps); the merge is then the job's first deploy. If the host's checkout is behind `053893ad`, do "Once: the deploy that loads with COPY" by hand first: its hand edit to `infra/docker/docker-compose.yml` would stop the job's fast-forward.

### Once: the deploy that moves the compose file to `infra/docker`

This deploy replaces `docker-compose.staging.yml` and its two `--env-file`s with `infra/docker/docker-compose.yml` and one `infra/docker/.env`. The Dashboard's database and warehouse credentials move into that `.env` too, renamed `DASHBOARD_DB_*` (the `ADB_*` keep their names); the compose file hands them to the Dashboard's containers. The project name stays `genie-suite`, so `up` replaces the running containers rather than starting a second set, and every volume is kept.

```sh
cd /opt/docker/genie-suite
git pull
cp infra/staging/.env.staging infra/docker/.env
grep -E '^A?DB_(DATABASE|USERNAME|PASSWORD)=' apps/dashboard/.env.staging | sed 's/^DB_/DASHBOARD_DB_/' >> infra/docker/.env
cd infra/docker
docker compose config --quiet && docker compose up -d --build
docker compose ps
```

`config --quiet` prints nothing when every key is set. Check that the Dashboard (:8080) and the CDP (:8082) answer, then delete `infra/staging/.env.staging`, and the six lines the `grep` copied from `apps/dashboard/.env.staging`: the containers now get them from `infra/docker/.env`, which overrides that file, so a copy left there would only drift. Back up `infra/docker/.env` as you did the file it replaces.

### Once: the deploy that moves the CDP out of schema `public` (ADR-038)

`cdp-migrate` moves `genie_cdp`'s tables into schema `cdp_app` and `genie_cdp_customer`'s into `cdp_customer`, by renaming `public`. The CDP's running containers still look in `public` until they are replaced, so for this one deploy, stop them and the `sync` worker first, and back up both databases:

```sh
docker compose stop cdp cdp-queue cdp-customer-queue cdp-scheduler sync
CDP_USER=$(grep '^CDP_DB_USERNAME=' .env | cut -d= -f2-)
mkdir -p ~/backups
for db in genie_cdp genie_cdp_customer; do docker compose exec -T cdp-postgres pg_dump -U "$CDP_USER" -Fc "$db" > ~/backups/"$db"-$(date +%F).dump; done
docker compose up -d --build
docker compose logs cdp-migrate | grep -i schema
```

The log shows `moved its tables out of public into …` for each database. Then re-run the loader role (The warehouse load, step 2; the scripts are now in `infra/postgres/grants/`, and the deploy job runs them): the pull changed `data-pipeline/cdp/sql/`, and the scripts now name the new schemas. `cdp_loader`'s grants survive the move, so the night's load works either way. To undo, restore both dumps with `pg_restore --clean --if-exists -d <db>` and deploy the previous commit.

After this deploy, `schemas:prepare` finds each schema in place and changes nothing.

### Once: the deploy that loads with COPY

dlt now loads into Postgres with `COPY` (csv files) instead of `INSERT ... VALUES`. Each `INSERT` was up to 16 MB of SQL that Postgres parsed whole, about 0.5 GB, and several at once got `postgres` killed mid-load (24 Nov). `COPY` streams rows: a Hungry House full history peaks at about 20 MB in Postgres, so dlt keeps its default parallel load. Nothing to reload or reset: dlt's incremental state and the raw tables stay as they are.

The host's hand edit `LOAD__WORKERS: 1` on `sync` (24 Nov) is no longer needed: delete that line from `infra/docker/docker-compose.yml` on the host. Leave the untracked `infra/docker/.env.backup` alone. The code is in the `sync` image, so build it:

```sh
cd /opt/docker/genie-suite
git pull
cd infra/docker
docker compose build sync
docker compose up -d sync
docker compose exec sync printenv LOAD__WORKERS   # prints nothing
```

Then press Sync for Hungry House, and check that `postgres` was not killed for memory (`false`): `docker inspect -f '{{.State.OOMKilled}}' "$(docker compose ps -q postgres)"`.

### Once: the deploy that sizes staging for its VM

This deploy fits staging to its VM as it is: 2 vCPU, 3.8 GiB.

- `postgres` and `sync` get 1 GB each, and `sync` gets one core.
- `hh-eios`, `sync` and `postgres` can no longer swap.
- dbt runs one model at a time.
- The Sync's speed refresh uses hash joins and stops after 10 minutes.

When the VM grows, raise these in `infra/docker/docker-compose.yml`; each one is marked "Sized for the staging VM".

The checkout on the host still has hand edits from the incident of 24 Nov. Both files are on `main` now, so drop the edits before pulling, and leave the untracked `infra/docker/.env.backup` alone:

```sh
cd /opt/docker/genie-suite
git checkout -- infra/docker/docker-compose.yml data-pipeline/scripts/hh_eios_standin.py
git pull
cd infra/docker
docker compose up -d --build
```

`up` rebuilds `sync`, whose image carries the dbt models, and recreates `postgres`, `sync` and `hh-eios` with their limits. Postgres restarts, so the Dashboard and the CDP lose their connections for a few seconds.

Then:

1. **Check the out-of-memory guard.** It was installed by hand during the incident, so check it matches the repository (The host's out-of-memory guard). `diff` prints nothing when they match. If the second file is missing, install it and run `sudo systemctl daemon-reload`.

   ```sh
   diff ../staging/host/systemd/system.slice.d/oomd.conf /etc/systemd/system/system.slice.d/oomd.conf
   diff ../staging/host/systemd/ssh.service.d/oomd.conf /etc/systemd/system/ssh.service.d/oomd.conf
   ```

2. **Seed the POS stand-in again and sync Hungry House.** The stand-in has left staging since (Once: `hh-eios` removed), and its commands with it. The seed now copies 5,000 rows at a time.
3. **Check the Sync.** Watch it with `docker stats --no-stream` while it runs. Afterwards, check that the speed tables have rows, and that `sync` was not killed for memory (`false`):

   ```sh
   docker compose exec -T postgres psql -U '<ADB_USERNAME>' -d '<ADB_DATABASE>' -c 'select count(*) from core.fct_speed_order_items'
   docker inspect -f '{{.State.OOMKilled}}' "$(docker compose ps -q sync)"
   ```

   If it says `true`, the Sync needs more than 1 GB: raise `sync`'s `mem_limit` and `memswap_limit` together.

### Once: the Vouchers v2 deploy (`main`, from `db94434f`)

Until this deploy, staging ran `bcf2dbdb` (2026-11-04): specs 0.5.0 (POS) and 0.17.0 (consumer). It brings Order Payments (POS contract v0.8, consumer v0.19), superseded POS Events, Vouchers v2 (ADR-041: discount and cash vouchers; POS v0.9, consumer v0.20), Authorize and Try it on the API docs pages, and dbt building in the warehouse (`ADB_*`) rather than the Dashboard's own database (`d38ae63c`). Specs 0.6.0 and 0.18.0 after it.

Staging has had this deploy: it served both specs on 19 Nov. The steps are kept in today's layout (`infra/docker` and its one `.env`, the Dashboard in `apps/dashboard`), for a host that has not.

**Before you start:** the CDP load's fix for Vouchers v2 must be on `main`: in `data-pipeline/cdp/source.py`, `pos_orders` with `reload=1`, and `reservations` with `where="kind in ('voucher', 'cash_voucher')"` and `reload=2`. Without it, the CDP's dbt step fails after this deploy. The migration adds `pos_orders.cash_voucher_paid` without changing any order's `updated_at`, so the load never reads the old orders again, and dlt adds a column only when a row it loads carries it. Until an order changes, `raw_cdp.pos_orders` has no such column, and `stg_cdp__pos_orders` selects it.

1. **Move the checkout to `main`.** `origin/feature/cdp` lacks Vouchers v2, which is on `main` only. `git switch main` makes the local branch from `origin/main` the first time.

   ```sh
   cd /opt/docker/genie-suite
   before=$(git rev-parse HEAD)
   git fetch origin
   git switch main
   git pull --ff-only
   git diff --stat "$before" -- infra/docker infra/staging/keycloak infra/staging/host apps/cdp/.env.staging.example \
     data-pipeline/.dlt/secrets.toml.example data-pipeline/cdp/sql
   cd infra/docker
   ```

   Every later command runs in `infra/docker`. The diff names `apps/cdp/.env.staging.example` (step 2), `infra/staging/keycloak` (step 3) and `data-pipeline/cdp/sql` (step 6). Check that `grep -n 'reload=2' ../../data-pipeline/cdp/source.py` finds the `reservations` entry (*Before you start*).

2. **Name one warehouse in every place.** Compose refuses to start without `ADB_USERNAME`, `ADB_PASSWORD` and `ADB_DATABASE` in `infra/docker/.env`, which `sync` gives dbt. Before `d38ae63c`, dbt built in the Dashboard's own database (`DASHBOARD_DB_DATABASE`). Keep the warehouse where `raw_cdp` and `cdp` already are: moving it is a separate change (the CDP handoff's TODO 1), and the load would have to start over. Find them:

   ```sh
   val() { grep "^$1=" .env | cut -d= -f2-; }
   DB_USER=$(val DASHBOARD_DB_USERNAME); DB_NAME=$(val DASHBOARD_DB_DATABASE)
   for db in $(docker compose exec -T postgres psql -U "$DB_USER" -d "$DB_NAME" -Atc "select datname from pg_database where not datistemplate"); do
     docker compose exec -T postgres psql -U "$DB_USER" -d "$db" -Atc "select current_database(), nspname from pg_namespace where nspname in ('raw_cdp', 'cdp')"
   done
   grep -E '^ADB_(DATABASE|USERNAME)=' .env
   grep -E '^ADB_(HOST|PORT)=' ../../apps/dashboard/.env.staging
   grep -A8 '^\[destination.postgres.credentials\]' ../../data-pipeline/.dlt/secrets.staging.toml | grep -E 'database|username'
   grep '^WAREHOUSE_DATABASE=' ../../apps/cdp/.env.staging
   ```

   The database that holds both schemas is the warehouse. Make each of these name it, and change nothing that already does:
   - `infra/docker/.env`: `ADB_DATABASE`, with `ADB_USERNAME` and `ADB_PASSWORD` for a user that can create schemas there (the one dlt and dbt used before, from `secrets.staging.toml`);
   - `apps/dashboard/.env.staging`: `ADB_HOST` and `ADB_PORT`, set to the values of its `DB_HOST` and `DB_PORT` if they are missing: the Dashboard's `analytics` connection reads them;
   - `data-pipeline/.dlt/secrets.staging.toml`: `[destination.postgres.credentials]`'s `database`;
   - `apps/cdp/.env.staging`: `WAREHOUSE_DATABASE`.

   If no database has `raw_cdp`, no load has run yet: use the Dashboard's `ADB_DATABASE`, and follow *The warehouse load* from step 1. If two have it, stop: the load has written to both, and which to keep is a decision.

3. **Keycloak:** in the console, add `http://STAGING_HOST:8082` to the Web origins of `genie-pos`, `genie-mini-program` and `genie-mobile-app` (Clients, the client, Settings, Web origins, Save). The realm was imported before they were in `realm-genie.json`. Without them, the API docs pages' Authorize fails on CORS; the APIs themselves don't need them.

4. **Stop the CDP and back up its databases.** The migrations make each Voucher copy's first and last days required. The CDP's old containers keep running while `cdp-migrate` runs, and an Automation or Campaign issuing copies in that window would fail. The migrations change data and are not meant to be undone, so restore the dumps to undo them.

   ```sh
   docker compose stop cdp cdp-queue cdp-customer-queue cdp-scheduler sync
   CDP_USER=$(grep '^CDP_DB_USERNAME=' .env | cut -d= -f2-)
   mkdir -p ~/backups
   for db in genie_cdp genie_cdp_customer; do docker compose exec -T cdp-postgres pg_dump -U "$CDP_USER" -Fc "$db" > ~/backups/"$db"-$(date +%F).dump; done
   ls -l ~/backups
   ```

5. **Deploy:**

   ```sh
   docker compose up -d --build
   docker compose logs cdp-migrate | grep -E 'pos_order_payments|superseded|vouchers_v2'
   ```

   The log names the three migrations as done. Existing Vouchers become discount vouchers, `active`, or `ended` when they were ended, and each copy takes the Voucher's first and last days.

6. **Re-run the loader role**, for the `cash_voucher_paid` grant: the last two commands in *The warehouse load*, step 2 (now run by the deploy job after every `up`).

7. **Give `cdp_reader` the warehouse again**: `infra/postgres/grants/warehouse.sql`, as `ADB_USERNAME`, against `WAREHOUSE_DATABASE` (now run by `dashboard-db-init` on every `up`). It is safe to re-run, and needed when step 2 changed `WAREHOUSE_DATABASE`.

8. **Load and build now:**

   ```sh
   docker compose exec sync sh -c 'cd /data-pipeline && uv run python -m sync.batch'; echo "exit $?"
   ADB_USER=$(val ADB_USERNAME); ADB_NAME=$(val ADB_DATABASE)
   docker compose exec -T postgres psql -U "$ADB_USER" -d "$ADB_NAME" -Atc "select column_name from information_schema.columns where table_schema = 'raw_cdp' and table_name = 'pos_orders' and column_name = 'cash_voucher_paid'"
   ```

   `exit 0`, and the second command prints `cash_voucher_paid`.

9. **Check:**
   - the specs: `curl -s http://STAGING_HOST:8082/docs/api.json | grep -o '"version": *"[^"]*"' | head -1` gives 0.6.0, and `/docs/api/consumer.json` gives 0.18.0;
   - the mini program's token reaches the consumer API (*First time on a host*, step 8): `422`;
   - on http://STAGING_HOST:8082/docs/api/consumer, Test Request and then Authorize with `genie-mini-program` and its secret gives a token (step 3);
   - signed in as `owner@genie.test`: the Vouchers list shows each Voucher's kind and status, and Hungry House's loyalty programme and points-to-cash are on (Loyalty). The Mini Program Backend's earning and points-to-cash need both;
   - after 15 minutes, `docker compose logs --since 20m cdp-scheduler | grep -i error` finds nothing from `segments:evaluate`.

`MAIL_MAILER=log` and `LOG_CHANNEL=stderr`, so Vouchers v2's cap alerts are in the log of whichever CDP service reached the cap (`docker compose logs cdp cdp-queue cdp-scheduler`), not in a mailbox.

To undo, restore both dumps and deploy the previous commit. `raw_cdp.pos_orders` keeps the new column, which the old models ignore.

```sh
docker compose stop cdp cdp-queue cdp-customer-queue cdp-scheduler sync
for db in genie_cdp genie_cdp_customer; do docker compose exec -T cdp-postgres pg_restore -U "$CDP_USER" --clean --if-exists -d "$db" < ~/backups/"$db"-<date>.dump; done
git switch --detach "$before"
docker compose up -d --build
```

### Once: the CDP hi-fi deploy (MR from `feature/cdp`)

Run this after the MR from `feature/cdp` is merged to `main`. It assumes staging already had the Vouchers v2 deploy above. CI does not deploy (`.gitlab-ci.yml` has `workflow: when: never`), so every step is by hand. `feature/cdp` keeps this section up to date as it changes: whatever it lists when the MR merges is what the deploy needs.

The MR changes no compose file, env example, Keycloak realm, host file or loader role, so the first `git diff --stat "$before"` in step 1 should show nothing from it, only what other merges brought since the last deploy. If it does, do what *Deploy* says for each.

It brings these customer migrations, which `cdp-migrate` runs on `up`:

| Migration | What it does to data |
|---|---|
| `2026_11_23_000000_add_number_to_members` | Numbers each Tenant's Members from 1 in joining order (Member ID `CUS-000001`, HITL 7). A trigger numbers new ones. |
| `2026_11_23_000001_add_redemption_limits_to_rewards` | Adds Redemptions per member and Last day to redeem to Rewards. Existing Rewards stay unlimited (HITL 45). |
| `2026_11_23_000002_add_staff_request_to_member_consents` | Adds the staff user and Source to Consent rows, for Do Not Direct Market (HITL 10a). |
| `2026_11_23_000003_anonymise_members` | Anonymise replaces Delete Member (ADR-043). Every Member deleted before is anonymised: their name, phone, email, birthday, gender and notes move to the new `anonymised_members` table and are cleared from `members`. A check then refuses a deleted Member who still has a phone. |

It also brings dbt changes: the new mart `cdp_orders_daily` (Member Trends), and `cdp_member_profile.anonymised`. Anonymised Members now stay in every mart. The new CDP code reads both, so Member Trends, the Segment pages and `segments:evaluate` (every 15 minutes) fail until step 4 rebuilds the marts.

1. **Before you merge: stop the CDP and back up its databases.** `000005` rewrites the programme versions, and the old code must not save one meanwhile. After a `git fetch`, `git diff --stat origin/main origin/feat/cdp -- apps/cdp/database/migrations` names the sixteen migrations above, and any that `feat/cdp` added after this section was written.

   ```sh
   cd /opt/docker/genie-suite/infra/docker
   before=$(git rev-parse HEAD)
   docker compose stop cdp cdp-queue cdp-customer-queue cdp-scheduler sync
   CDP_USER=$(grep '^CDP_DB_USERNAME=' .env | cut -d= -f2-)
   mkdir -p ~/backups
   for db in genie_cdp genie_cdp_customer; do docker compose exec -T cdp-postgres pg_dump -U "$CDP_USER" -Fc "$db" > ~/backups/"$db"-groups-bcd-$(date +%F).dump; done
   ls -l ~/backups
   ```

   Then merge the MR. The job's `up -d --build` starts the stopped services again, on the new code.

2. **After the job has deployed, check the migrations and re-grant the loader:**

   ```sh
   docker compose logs cdp-migrate | grep -E '2026_11_25_000001_create_member_imports|2026_11_26_0000(0[1-9]|1[0-5])_' | grep -c DONE
   docker compose exec -T cdp-postgres psql -U "$CDP_USER" -d genie_cdp_customer -1 -v ON_ERROR_STOP=1 -q < ../postgres/grants/cdp-customer.sql
   ```

   Expect `16`. The second command is what the deploy job now runs after every `up`; it fails until the pipeline's login is `cdp_source_reader` (*Once: the deploy that adds the pipeline's runner, the logins and the named warehouses*), and before that deploy the script is `../../data-pipeline/cdp/sql/loader_role.sql`, with `-v password=` the loader's password from `secrets.staging.toml`.

3. **Load and build now:**

   ```sh
   docker compose exec sync sh -c 'cd /data-pipeline && uv run python -m sync.batch'; echo "exit $?"
   val() { grep "^$1=" .env | cut -d= -f2-; }
   docker compose exec -T postgres psql -U "$(val ADB_USERNAME)" -d "$(val ADB_DATABASE)" -Atc "select sum(points_expired), sum(points_adjusted) from cdp.cdp_member_points_daily where tenant_id = 3"
   docker compose exec -T postgres psql -U "$(val ADB_USERNAME)" -d "$(val ADB_DATABASE)" -Atc "select count(*) from cdp.cdp_member_app_days"
   ```

   Expect `exit 0`, then Hungry House's Members' expired and adjusted points, and a count (0 until a Member uses an app after the deploy).

4. **Check the images and the upload limit:**

   ```sh
   docker compose exec cdp ls -l public/storage
   docker compose exec cdp php -r 'echo ini_get("upload_max_filesize"), " ", ini_get("post_max_size"), PHP_EOL;'
   docker compose exec cdp-scheduler php artisan schedule:list | grep -E 'tier-rewards|referral|member-imports'
   ```

   Expect the link to `../storage/app/public`, then `25M 30M`, then the four new commands.

5. **Check**, signed in to http://STAGING_HOST:8082 as `owner@genie.test`:
   - Loyalty Rules shows the same tiers as before, their thresholds now in points (the RM threshold times the base rate), and a tier's page loads;
   - the Acquisition Funnel loads, with App Users;
   - a banner saved with an image under Banners and Pop-ups shows it after `docker compose up -d --build cdp` (the volume kept it);
   - the Change Log, Import Members (`/members/imports`), Referral Rules and Referral Performance load.

To undo, restore both dumps, deploy the previous commit, then run step 3's load again, so the old models rebuild the marts:

```sh
docker compose stop cdp cdp-queue cdp-customer-queue cdp-scheduler sync
for db in genie_cdp genie_cdp_customer; do docker compose exec -T cdp-postgres pg_restore -U "$CDP_USER" --clean --if-exists -d "$db" < ~/backups/"$db"-groups-bcd-<date>.dump; done
git switch --detach "$before"
docker compose up -d --build
docker compose exec sync sh -c 'cd /data-pipeline && uv run python -m sync.batch'
```

### Once: the deploy that adds the pipeline's runner, the logins and the named warehouses

One deploy brings the data pipeline's plan (`docs/plans/data-pipeline/README.md`, steps 1 to 9) to staging. Where it stands:
- Steps 1 to 8 are on `main` (!23). Their `deploy:staging` job stopped at `docker compose config --quiet` (`PIPELINE_REQUESTER_PASSWORD` missing), so the old containers run the old code, untouched. The job had already moved the host's checkout to the new commit.
- Step 9 (no pipeline database, no pipeline logins) follows in an MR of its own. Its job stops the same way until `.env` has the new keys, and moves the checkout on to it. This runbook is for that code: it needs no pipeline password, and nothing makes `genie_pipeline`.
- Until the deploy, every `docker compose` command on the host fails at interpolation, since `.env` lacks the new keys. This runbook writes them to a file of their own first, `~/backups/new-keys-$day.env`, runs every compose command with it (`dc`, step 1), and appends it to `.env` only as the last step before the deploy (step 11).

Until the deploy:
- every app, Keycloak, dlt and dbt signs in to each Postgres as its superuser, or as the warehouse's one login (`ADB_USERNAME`);
- the CDP's load and marts live in the Dashboard's warehouse (`ADB_DATABASE`), which has no name: dlt's destination `postgres`, dbt's target `dev`, the Dashboard's connection `analytics`;
- the Dashboard runs every load and build itself: its `scheduler` runs `sync:tenants` each night, its `sync` worker runs each Sync and the batch build from the `data-sync` queue, and it keeps the Syncs in `genie.sync_runs`.

After it:
- Each job signs in as a login of its own (ADR-044, `infra/postgres/`):

  | Postgres, database | Login | Signs in | May |
  |---|---|---|---|
  | `postgres`, the Dashboard's | `dashboard_owner` | `dashboard-migrate` | Own schema `genie`, and everything in it |
  | | `dashboard_app` | `php`, `queue`, `exports`, `daily-brief`, `scheduler` (`DB_*`) | Read and write rows in schema `genie` |
  | `postgres`, `pool_1` (`WAREHOUSE_POOL_1_DATABASE`, `ADB_DATABASE` until now) | `dashboard_raw_loader` | `runner`: dlt, the Tenants' loads | Own every `raw_*` schema, and dlt's state in each |
  | | `dashboard_transform` | `runner`: dbt, the Dashboard's project, and the run queue | Read `raw_*`; own `staging`, `core`, `marts`, `dbt_test__audit` and `pipeline` (the run queue) |
  | | `dashboard_reader` | `php` and its workers (`WAREHOUSE_POOL_1_*`) | Read `core` and `marts`, read-only; queue a Sync in `pipeline.runs` and read the runs |
  | | `ai_gateway_reader` | `ai-gateway` | Read the marts and the five dimensions it queries, read-only |
  | `postgres`, `genie_cdp_warehouse` (new) | `cdp_raw_loader` | `runner`: dlt, the CDP's load | Own `raw_cdp`, and dlt's state in it |
  | | `cdp_transform` | `runner`: dbt, the CDP's project, and the run queue | Read `raw_cdp`; own `staging`, `cdp` and `pipeline` |
  | | `cdp_reader` | the CDP (it read `ADB_DATABASE` until now) | Read schema `cdp`, read-only, 5-second statement timeout |
  | `cdp-postgres`, `genie_cdp` and `genie_cdp_customer` | `cdp_owner` | `cdp-migrate` | Own both, and everything in them |
  | | `cdp_app` | `cdp`, `cdp-queue`, `cdp-customer-queue`, `cdp-scheduler` | Read and write rows in both |
  | | `cdp_source_reader` (it was `cdp_loader`) | `runner`: the CDP's load | Read the listed columns |
  | `cdp-postgres`, `keycloak` | `keycloak` | Keycloak | Own the database, and everything in it |

  The superusers (`DASHBOARD_DB_*`, `CDP_DB_*`) stay, for the scripts, backups and Adminer. Only these logins and a superuser may connect to the CDP's databases, to the warehouses, and to the Dashboard's own database when it is not also the warehouse.
- The CDP has a warehouse of its own. Its first load reads everything from the CDP again (dlt starts its state afresh in a database without `raw_cdp`).
- The Dashboard's warehouse is `pool_1` everywhere: dlt's destination, dbt's target, and the Dashboard's `WAREHOUSES=pool_1` with `WAREHOUSE_POOL_1_*`. Each Tenant's file says `warehouse = "pool_1"`; the runner reads the files, and the Dashboard's image carries them, to choose the connection.
- The data pipeline's `runner` runs every load and build from run requests in each warehouse's run queue, schema `pipeline`: the Dashboard's in `pool_1`, the CDP's in `genie_cdp_warehouse`. It signs in to each as its transform. The Sync button inserts a request in `pool_1` as `dashboard_reader`. The runner queues the nightly itself, at 03:00 Kuala Lumpur: a full load per Tenant in `PIPELINE_TENANTS` (not each Tenant with an active data source: step 4 sets one from the other), a batch build per warehouse, and the CDP's build. The Dashboard's migration drops `sync_runs` and the `data-sync` queue's jobs.
- The loads' dlt pipelines are named per Tenant (`mk_eios`, `hh_eios_hh`), not per source (`eios_pipeline`). The first load under a new name copies the old name's state in that raw dataset, so it carries on from the same cursors.

Visible changes:
- "Updated" on the Dashboard reads the runner's runs. Step 13 carries each Tenant's last Sync over, so it doesn't show "—" until the first run.
- The CDP has no marts to read between the deploy and the end of its first build (step 14): Segments find no Members, and `segments:evaluate` logs an error.
- At each start the runner's log has a warning for MK and SB, which load the same source types into one warehouse ("Follow-ups" in `docs/plans/data-pipeline/README.md`).

The order:
- **Before the deploy**, steps 1 to 10, once step 9 is on `main` and the host's checkout is at it (its job failed at `config --quiet`), when no Sync is running (not around 03:00). The old containers still sign in as the superusers, which the new owners and grants don't affect; step 6's rename is the one change the old code sees. The warehouse's grants can't go in before the deploy: they give its schemas to the new logins, which the old code doesn't use.
- **The deploy**, step 11: append the new keys to `.env`, then press Retry on the failed `deploy:staging` job, or merge the next commit. Any of the failed jobs will do: an older commit's fast-forward finds nothing to do and deploys what the host has checked out ("Deploy" above).
- **After the deploy**, steps 12 to 15, straight away; step 16, the next morning; step 17, once the checks pass.

Every step runs in a shell set up as step 1 does. In a new shell, run its first block again, with `day` the day of step 1's key file. After the deploy the keys are in `.env`, so `dc` is plain `docker compose` with an extra file that only repeats them; `POOL_1` is `WAREHOUSE_POOL_1_DATABASE`; after step 17, `ADB_USER` is in `~/backups/docker-env-$day`.

1. **Set up the shell, and write the new keys to their own file**: every login's password, and the warehouse's new name. `CDP_READER_PASSWORD` takes `cdp_reader`'s password as it is, from `apps/cdp/.env.staging`, so the CDP's warehouse reads don't change. Keep the `ADB_*` keys in `.env` until step 17: undoing needs them.

   ```sh
   cd /opt/docker/genie-suite/infra/docker
   day=$(date +%F)
   mkdir -p ~/backups; touch ~/backups/new-keys-$day.env
   dc() { docker compose --env-file .env --env-file ~/backups/new-keys-$day.env "$@"; }
   val() { grep -h "^$1=" .env ~/backups/new-keys-$day.env | tail -1 | cut -d= -f2-; }
   docker compose version
   git log --oneline -1; grep -c pipeline-migrate docker-compose.yml
   ```

   Compose must be v2.17 or later, which reads repeated `--env-file`s, each overriding the one before; on an older one, stop. The checkout must be at step 9 or later: the `grep` prints a number above 0. If it prints `0`, the checkout is still at !23's commit: merge step 9 first.

   ```sh
   keys=~/backups/new-keys-$day.env
   for key in DASHBOARD_OWNER_PASSWORD DASHBOARD_APP_PASSWORD CDP_OWNER_PASSWORD CDP_APP_PASSWORD KEYCLOAK_DB_PASSWORD \
     DASHBOARD_RAW_LOADER_PASSWORD DASHBOARD_TRANSFORM_PASSWORD DASHBOARD_READER_PASSWORD AI_GATEWAY_READER_PASSWORD \
     CDP_RAW_LOADER_PASSWORD CDP_TRANSFORM_PASSWORD; do
     [ -n "$(val $key)" ] || echo "$key=$(openssl rand -hex 32)" >> "$keys"
   done
   grep '^WAREHOUSE_\(USERNAME\|DATABASE\)=' ../../apps/cdp/.env.staging
   [ -n "$(val CDP_READER_PASSWORD)" ] || echo "CDP_READER_PASSWORD=$(grep '^WAREHOUSE_PASSWORD=' ../../apps/cdp/.env.staging | cut -d= -f2-)" >> "$keys"
   [ -n "$(val WAREHOUSE_POOL_1_DATABASE)" ] || echo "WAREHOUSE_POOL_1_DATABASE=$(val ADB_DATABASE)" >> "$keys"
   chmod 600 "$keys"; cut -d= -f1 "$keys"
   dc config --quiet && echo "config ok"
   ```

   What to expect:
   - The `grep` of the CDP's file shows `WAREHOUSE_USERNAME=cdp_reader` and the Dashboard's `ADB_DATABASE`. If the username is another login, the CDP moves to `cdp_reader` with this deploy: make `CDP_READER_PASSWORD` a new secret instead (`openssl rand -hex 32`, in the key file).
   - The key file names each key above that `.env` lacks, and no pipeline password: there is none any more.
   - `config ok`. If it names a missing key, add it to the key file (`infra/docker/.env.example` says what each is).

   Then the rest of the shell, now that `dc` works:

   ```sh
   DB_USER=$(val DASHBOARD_DB_USERNAME); DB_NAME=$(val DASHBOARD_DB_DATABASE); CDP_USER=$(val CDP_DB_USERNAME)
   POOL_1=$(val WAREHOUSE_POOL_1_DATABASE); ADB_USER=$(val ADB_USERNAME)
   who='select usename, datname, count(*) from pg_stat_activity where backend_type = $$client backend$$ group by 1, 2 order by 1, 2'
   # A login's check: the service, the login, its password, the database, and a query (`select current_user` when none).
   login() { dc exec -T -e PGPASSWORD="$3" "$1" psql "host=127.0.0.1 user=$2 dbname=$4" -Atc "${5:-select current_user}"; }
   ```

2. **Stop the old Sync worker** once nothing is running. The compose file no longer has `sync`, so it is stopped by its label:

   ```sh
   dc exec -T postgres psql -U "$DB_USER" -d "$DB_NAME" -Atc \
     "select (select count(*) from genie.sync_runs where status in ('queued', 'ingesting', 'transforming')),
             (select count(*) from genie.jobs where queue = 'data-sync' and reserved_at is not null)"
   docker stop $(docker ps -q --filter label=com.docker.compose.project=genie-suite --filter label=com.docker.compose.service=sync)
   ```

   Expect `0|0`; otherwise wait and ask again. From here until the deploy a Sync button's job waits in the queue, and the deploy drops it.

3. **Back up** both servers' logins, every database the deploy changes, `sync_runs` (which it drops), the dlt state, and the five settings files:

   ```sh
   dc exec -T postgres pg_dumpall -U "$DB_USER" --globals-only > ~/backups/postgres-globals-$day.sql
   dc exec -T cdp-postgres pg_dumpall -U "$CDP_USER" --globals-only > ~/backups/cdp-postgres-globals-$day.sql
   dc exec -T postgres pg_dump -U "$DB_USER" -Fc -n genie "$DB_NAME" > ~/backups/"$DB_NAME"-genie-$day.dump
   dc exec -T postgres pg_dump -U "$DB_USER" -Fc -t genie.sync_runs "$DB_NAME" > ~/backups/sync_runs-$day.dump
   for db in genie_cdp genie_cdp_customer keycloak; do
     dc exec -T cdp-postgres pg_dump -U "$CDP_USER" -Fc "$db" > ~/backups/"$db"-$day.dump
   done
   dc exec -T postgres pg_dump -U "$DB_USER" -Fc "$POOL_1" > ~/backups/"$POOL_1"-warehouse-$day.dump
   dc exec -T postgres pg_dump -U "$DB_USER" -Fc -t 'raw_*._dlt_pipeline_state' -t 'raw_*._dlt_loads' \
     -t 'raw_*._dlt_version' "$POOL_1" > ~/backups/dlt-tables-$day.dump
   docker run --rm -v genie-staging_dlt_state:/state:ro -v ~/backups:/backups alpine \
     tar czf /backups/dlt_state-$day.tgz -C /state .
   cp .env ~/backups/docker-env-$day
   cp ../../apps/dashboard/.env.staging ~/backups/dashboard-env-staging-$day
   cp ../../apps/cdp/.env.staging ~/backups/cdp-env-staging-$day
   cp ../../ai-gateway/.env.staging ~/backups/ai-gateway-env-staging-$day
   cp ../../data-pipeline/.dlt/secrets.staging.toml ~/backups/secrets-staging-$day.toml
   ls -l ~/backups
   ```

   Each file should be non-empty. The dlt tables are in the warehouse's dump too; their own dump restores faster.

   Then hand the dlt state volume to the runner's user. The old `sync` container ran as root, and the runner runs as `runner` (uid 10001, `data-pipeline/Dockerfile`), which must write there:

   ```sh
   docker run --rm -v genie-staging_dlt_state:/state alpine chown -R 10001:10001 /state
   ```

4. **Choose the Tenants the nightly loads**: those it loaded until now, the ones with an active data source. Compose doesn't require the key (empty means every file), so it is added here rather than in step 1:

   ```sh
   tenants=$(dc exec -T postgres psql -U "$DB_USER" -d "$DB_NAME" -Atc \
     "select string_agg(distinct tenant_id::text, ',') from genie.data_sources where status = 'active'")
   echo "$tenants"; grep -h '^tenant_id' ../../data-pipeline/tenants/*.toml
   [ -n "$(val PIPELINE_TENANTS)" ] || echo "PIPELINE_TENANTS=$tenants" >> ~/backups/new-keys-$day.env
   grep -h -E '^(ADB_DATABASE|WAREHOUSE_POOL_1_DATABASE)=' .env ~/backups/new-keys-$day.env
   grep -E '^ADB_(HOST|PORT)=' ../../apps/dashboard/.env.staging
   ```

   What to expect:
   - Every Tenant ID in `$tenants` has a `tenant_id` in the list after it. The runner refuses to start with a Tenant that has no file in `data-pipeline/tenants/`.
   - The `grep` of the keys shows one database twice.
   - The last `grep` shows `ADB_HOST=postgres` and `ADB_PORT=5432`, or nothing. If it shows another host or port, stop: the Dashboard reads a warehouse elsewhere, and which to keep is a decision.

5. **See who connects, whether the Dashboard's database is the warehouse, and who owns the warehouse:**

   ```sh
   echo "Dashboard: $DB_NAME, warehouse: $POOL_1, as $ADB_USER"
   dc exec -T postgres psql -U "$DB_USER" -d postgres -c "$who"
   dc exec -T cdp-postgres psql -U "$CDP_USER" -d postgres -c "$who"
   q() { dc exec -T postgres psql -U "$DB_USER" -d "$POOL_1" -c "$1"; }
   q "select datdba::regrole as db_owner, (select rolsuper from pg_roles where rolname = '$ADB_USER') as adb_user_is_superuser from pg_database where datname = current_database()"
   q 'select nspowner::regrole, count(*) from pg_namespace where nspname ~ $$^(raw_.*|staging|core|marts|cdp|dbt_test__audit|pipeline)$$ group by 1'
   ```

   What to expect:
   - On `postgres`: `ADB_USERNAME` (`php` and its workers, `ai-gateway`), `cdp_reader` and the superuser. On `cdp-postgres`: the superuser. After the deploy only the logins in the table above may connect: a login listed here that is none of them, nor a superuser, loses `connect`, so stop and find what uses it first.
   - When the Dashboard's database and the warehouse are one, the scripts move only schema `genie` to `dashboard_owner`, and leave the database's owner and who may connect to `warehouse.sql` (`dashboard-db-init` logs a warning saying so on every `up`).
   - `ADB_USERNAME` owns every schema in the warehouse, and there is no `pipeline` yet; undoing gives them back to it.

6. **Rename the pipeline's login, then its name in the pipeline's secrets.** The rename keeps its password, so only the username changes. Run without passwords, the script renames `cdp_loader` and creates nothing:

   ```sh
   dc exec -T cdp-postgres psql -U "$CDP_USER" -d postgres -1 -v ON_ERROR_STOP=1 -q < ../postgres/roles/cdp-postgres.sql
   sed -i 's/^username = "cdp_loader"$/username = "cdp_source_reader"/' ../../data-pipeline/.dlt/secrets.staging.toml
   grep -c '^username = "cdp_source_reader"$' ../../data-pipeline/.dlt/secrets.staging.toml
   ```

   Expect `2`. `sync` is stopped, and the runner reads the file when it starts.

7. **Create the logins, and move the apps' databases to their owners**, as the deploy will. Each script is safe to re-run and runs in one transaction, so one that fails changes nothing. Not `warehouse.sql`: the deploy's `dashboard-db-init` runs it.

   ```sh
   pg() { svc=$1 user=$2 db=$3 file=$4; shift 4
     dc exec -T "$svc" psql -U "$user" -d "$db" -1 -v ON_ERROR_STOP=1 -q "$@" < "../postgres/$file"; }
   pg postgres "$DB_USER" postgres roles/genie-postgres.sql \
     -v dashboard_owner_password="$(val DASHBOARD_OWNER_PASSWORD)" -v dashboard_app_password="$(val DASHBOARD_APP_PASSWORD)" \
     -v cdp_reader_password="$(val CDP_READER_PASSWORD)" -v cdp_raw_loader_password="$(val CDP_RAW_LOADER_PASSWORD)" \
     -v cdp_transform_password="$(val CDP_TRANSFORM_PASSWORD)" \
     -v dashboard_raw_loader_password="$(val DASHBOARD_RAW_LOADER_PASSWORD)" \
     -v dashboard_transform_password="$(val DASHBOARD_TRANSFORM_PASSWORD)" \
     -v dashboard_reader_password="$(val DASHBOARD_READER_PASSWORD)" -v ai_gateway_reader_password="$(val AI_GATEWAY_READER_PASSWORD)"
   pg postgres "$DB_USER" "$DB_NAME" grants/app.sql -v owner=dashboard_owner -v runtime=dashboard_app -v schema=genie
   pg cdp-postgres "$CDP_USER" postgres roles/cdp-postgres.sql -v cdp_owner_password="$(val CDP_OWNER_PASSWORD)" \
     -v cdp_app_password="$(val CDP_APP_PASSWORD)" -v keycloak_password="$(val KEYCLOAK_DB_PASSWORD)"
   pg cdp-postgres "$CDP_USER" genie_cdp grants/app.sql -v owner=cdp_owner -v runtime=cdp_app -v schema=cdp_app
   pg cdp-postgres "$CDP_USER" genie_cdp_customer grants/app.sql -v owner=cdp_owner -v runtime=cdp_app -v schema=cdp_customer
   pg cdp-postgres "$CDP_USER" keycloak grants/app.sql -v owner=keycloak -v schema=public
   pg cdp-postgres "$CDP_USER" genie_cdp_customer grants/cdp-customer.sql
   pg cdp-postgres "$CDP_USER" genie_cdp grants/cdp.sql
   ```

8. **Give the Dashboard's readers what they will read**, so the Dashboard and the AI gateway read on through the deploy. The grants are recorded in the tables' owner's name, and the deploy's change of owner carries them over, so dbt can trim them later (step 14 cuts the AI gateway's down to the tables it queries):

   ```sh
   dc exec -T postgres psql -U "$DB_USER" -d "$POOL_1" -1 -v ON_ERROR_STOP=1 -q -v db="$POOL_1" <<'SQL'
   grant connect on database :"db" to dashboard_reader, ai_gateway_reader;
   grant usage on schema core, marts to dashboard_reader, ai_gateway_reader;
   grant select on all tables in schema core, marts to dashboard_reader;
   grant select on all tables in schema marts to ai_gateway_reader;
   grant select on core.dim_outlets, core.dim_outlet_geo, core.dim_products, core.dim_performance_targets,
       core.dim_hh_customer_segments to ai_gateway_reader;
   SQL
   ```

9. **Check that each login signs in with its password**, over the network as the apps do (`login`, step 1):

   ```sh
   login postgres dashboard_owner "$(val DASHBOARD_OWNER_PASSWORD)" "$DB_NAME"
   login postgres dashboard_app "$(val DASHBOARD_APP_PASSWORD)" "$DB_NAME"
   login postgres cdp_reader "$(val CDP_READER_PASSWORD)" "$POOL_1"
   login postgres dashboard_reader "$(val DASHBOARD_READER_PASSWORD)" "$POOL_1"
   login postgres ai_gateway_reader "$(val AI_GATEWAY_READER_PASSWORD)" "$POOL_1"
   login cdp-postgres cdp_owner "$(val CDP_OWNER_PASSWORD)" genie_cdp
   login cdp-postgres cdp_app "$(val CDP_APP_PASSWORD)" genie_cdp_customer
   login cdp-postgres keycloak "$(val KEYCLOAK_DB_PASSWORD)" keycloak
   dc exec -T cdp-postgres psql -U "$CDP_USER" -d keycloak -Atc \
     "select count(*) from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relowner <> 'keycloak'::regrole"
   ```

   Each `login` prints its login's name, and the last command `0`: Keycloak's login owns every table in its database.

10. **Export each Tenant's last successful Sync**, to carry it over after the deploy:

    ```sh
    dc exec -T postgres psql -U "$DB_USER" -d "$DB_NAME" -Atc \
      "\copy (select tenant_id, max(finished_at) from genie.sync_runs where status = 'succeeded' group by tenant_id order by tenant_id) to stdout csv" \
      > ~/backups/last-syncs.csv
    cat ~/backups/last-syncs.csv
    ```

    Expect one line per Tenant that has synced.

11. **Deploy.** Append the new keys to `.env`, the last change before the deploy, and check it without the key file:

    ```sh
    cat ~/backups/new-keys-$day.env >> .env
    docker compose config --quiet && echo "config ok"
    cp .env ~/backups/docker-env-$day-new
    ```

    Then press Retry on the failed `deploy:staging` job (Build → Pipelines), or merge the next commit. The job's `config --quiet` passes now. Its `up` then:
    - Builds the images: the runner's from `data-pipeline/Dockerfile`, and the Dashboard's, which carries `data-pipeline/tenants/`.
    - Runs `dashboard-db-init`. It creates `genie_cdp_warehouse`, sets the logins, and runs the grants: `app.sql` on the Dashboard's database, and `warehouse.sql` on both warehouses. That closes each warehouse to all but its logins, gives every `raw_*` schema and everything in it to `dashboard_raw_loader`, and `staging`, `core`, `marts`, `dbt_test__audit` and a new `pipeline` to `dashboard_transform` (in the CDP's, `pipeline` to `cdp_transform`), and lets `dashboard_reader` use `pipeline`. The indexes on raw tables that the speed models read by go with their tables, and the load makes any that is missing after each load, as the loader.
    - Runs `cdp-db-init`, which finds step 7's work done.
    - Runs `pipeline-migrate`, the runner's image once: it applies the run queue's migration, `0001_runs`, in `pool_1` and in `genie_cdp_warehouse`, as each one's transform, and grants `dashboard_reader` its read of `pipeline.runs` and its five-column insert.
    - Runs `dashboard-migrate` as `dashboard_owner`, after `pipeline-migrate`, which drops `sync_runs` and the `data-sync` queue's jobs, and `cdp-migrate` as `cdp_owner`.
    - Runs `cdp-source-grants` after `cdp-migrate`: `cdp_source_reader`'s columns, as step 7 did, now including any column this deploy's CDP migrations added.
    - Starts the apps again on their logins, and `ai-gateway` as `ai_gateway_reader`.
    - Starts `runner`, once `pipeline-migrate` and `cdp-source-grants` have finished. It finds the queues migrated, then queues the CDP's build (no build has a fingerprint yet, "Deploy" above) and runs it: a full load of the CDP into its new warehouse, then its marts. dlt and dbt sign in as the loaders and transforms, whatever `secrets.staging.toml` says.

    Every Dashboard process waits for `dashboard-migrate`, which waits for `pipeline-migrate`, so no page is served before its warehouse's run queue exists. If the job fails again, its log says where; the old containers keep running until `up`.

12. **Remove the old `sync` container and its image.** `up` leaves a service that left the compose file as it was, stopped since step 2:

    ```sh
    docker rm -f $(docker ps -aq --filter label=com.docker.compose.project=genie-suite --filter label=com.docker.compose.service=sync)
    docker image rm genie-suite-sync:staging
    ```

13. **Carry over each Tenant's last Sync** into `pool_1`'s run queue, as the server's superuser. A run per Tenant, marked `migrated-from-sync_runs`, gives "Updated" its time again. It is safe to re-run:

    ```sh
    docker compose logs pipeline-migrate | grep 'applied migration'
    { echo 'create temp table carried (tenant_id bigint, finished_at timestamptz);'
      echo '\copy carried from stdin csv'; cat ~/backups/last-syncs.csv; echo '\.'
      echo "insert into pipeline.runs (product, kind, tenant_id, requested_by, status, runner, requested_at, started_at, finished_at)
            select 'dashboard', 'sync', c.tenant_id, 'dashboard', 'succeeded', 'migrated-from-sync_runs', c.finished_at, c.finished_at, c.finished_at
            from carried c
            where not exists (select from pipeline.runs r where r.runner = 'migrated-from-sync_runs' and r.tenant_id = c.tenant_id);"
    } | docker compose exec -T postgres psql -U "$DB_USER" -d "$POOL_1" -1 -v ON_ERROR_STOP=1 -q
    ```

    The log has `applied migration 0001_runs in` the warehouse's database, twice: `$POOL_1` and `genie_cdp_warehouse`. Every Tenant in `last-syncs.csv` is in `pool_1` (its file says so).

14. **Wait for the CDP's build, and apply the Dashboard's read grants** (`grant_readers` applies each model's `grants:` config to its table as it stands, as a build would):

    ```sh
    docker compose exec runner python -m runner request cdp build --wait; echo "exit $?"
    docker compose exec runner python -c "from sync.transform import run_dbt; run_dbt(\"dashboard\", \"run-operation\", [\"grant_readers\"], target=\"pool_1\")"
    ```

    The first joins the build the runner's start queued, and prints `exit 0` (`docker compose logs runner` has dbt's `Done. PASS=…  ERROR=0`). The second logs `grant_readers: applied the grants of … relations`.

15. **Check.** The containers, the runs, and each login:

    ```sh
    docker compose ps -a dashboard-db-init cdp-db-init pipeline-migrate dashboard-migrate cdp-migrate runner   # Exited (0) five times, Up
    docker compose ps keycloak                                                                                # healthy
    docker ps -a --filter label=com.docker.compose.service=sync                                               # nothing
    docker compose logs dashboard-migrate cdp-migrate | tail
    docker compose logs runner | grep 'nightly at'
    docker compose exec runner python -m runner status
    for db in "$POOL_1" genie_cdp_warehouse; do
      docker compose exec -T postgres psql -U "$DB_USER" -d "$db" -Atc \
        "select current_database(), nspowner::regrole, (select string_agg(product || ' ' || kind, ', ') from pipeline.runs)
         from pg_namespace where nspname = 'pipeline'"
    done
    login postgres dashboard_reader "$(val DASHBOARD_READER_PASSWORD)" "$POOL_1" 'select count(*) from pipeline.runs'
    login postgres dashboard_reader "$(val DASHBOARD_READER_PASSWORD)" "$POOL_1" 'set transaction read write; delete from pipeline.runs'
    login postgres dashboard_reader "$(val DASHBOARD_READER_PASSWORD)" "$POOL_1" 'select count(*) from marts.mart_daily_sales_by_outlet'
    login postgres ai_gateway_reader "$(val AI_GATEWAY_READER_PASSWORD)" "$POOL_1" 'select count(*) from core.dim_outlets'
    login postgres ai_gateway_reader "$(val AI_GATEWAY_READER_PASSWORD)" "$POOL_1" 'select count(*) from core.dim_customers'
    login postgres ai_gateway_reader "$(val AI_GATEWAY_READER_PASSWORD)" "$POOL_1" 'select count(*) from pipeline.runs'
    login postgres cdp_reader "$(val CDP_READER_PASSWORD)" genie_cdp_warehouse 'select count(*) from cdp.cdp_member_profile'
    login postgres cdp_transform "$(val CDP_TRANSFORM_PASSWORD)" "$POOL_1"
    login postgres dashboard_transform "$(val DASHBOARD_TRANSFORM_PASSWORD)" genie_cdp_warehouse
    docker compose exec -T postgres psql -U "$DB_USER" -d postgres -c "$who"
    docker compose exec -T cdp-postgres psql -U "$CDP_USER" -d postgres -c "$who"
    ```

    What to expect:
    - The runner's log line reads `runner …: products cdp,dashboard, Tenants …, warehouses cdp_warehouse,pool_1, nightly at 03:00 Asia/Kuala_Lumpur`.
    - `status` lists the carried-over runs and the CDP's build, each with its `warehouse`, the build with `requested_by` `deploy` and its `fingerprint`.
    - Each warehouse's `pipeline` belongs to its transform, and holds its own product's runs: `pool_1`'s the carried-over `dashboard sync`s, `genie_cdp_warehouse`'s the `cdp build`.
    - `dashboard_reader` counts the runs; its `delete` fails with `permission denied for table runs`: it may only queue runs and read them.
    - The mart and the first dimension print counts; `dim_customers` says `permission denied for table dim_customers`, `ai_gateway_reader`'s `pipeline.runs` says `permission denied for schema pipeline`, the CDP's profile prints a count, and the last two `User does not have CONNECT privilege`.
    - `pg_stat_activity` lists `dashboard_app`, `dashboard_reader`, `cdp_reader` and both transforms (the runner's queues) on `postgres` (and, while a page or a run is at work, `ai_gateway_reader` and the loaders), and `cdp_app` and `keycloak` on `cdp-postgres`. No `ADB_USERNAME`, and no app as a superuser.

    Then a Sync, which also carries the dlt state over to the new pipeline names, and the logs:

    ```sh
    docker compose exec runner python -m runner request dashboard sync --tenant-id 3 --wait; echo "exit $?"
    docker compose logs runner | grep 'carried dlt state'
    docker compose exec -T postgres psql -U "$DB_USER" -d "$POOL_1" -Atc \
      "select pipeline_name, count(*), max(version) from raw_hh_eios._dlt_pipeline_state group by 1 order by 1"
    docker compose logs --since 30m php runner ai-gateway cdp 2>&1 | grep -ci 'permission denied'
    ```

    What to expect:
    - The Sync prints `run … in pool_1 succeeded` and `exit 0`, in about as long as a Sync took before. A reload from the start would take far longer.
    - Its log has `carried dlt state over from pipeline eios_hh_pipeline to hh_eios_hh in raw_hh_eios`.
    - The state table has a row for `eios_hh_pipeline` and one or two for `hh_eios_hh`, whose `max(version)` is at least the old name's.
    - The logs' count is `0`.

    Then by hand:
    - Sign in to the Dashboard (:8080) and open it for each Tenant. Press Sync for one: the button spins until the run finishes and the page reloads, and "Updated" shows a few seconds ago. While it runs, `docker compose exec runner python -m runner status --limit 3` shows the run with its step.
    - Sign in to the CDP (:8082) and open a Segment, which reads the CDP's warehouse.
    - Ask the AI a question about sales.
    - Once no run is running, `docker compose restart runner`. It queues nothing: `docker compose logs runner --since 5m | grep fingerprint` shows `cdp in cdp_warehouse: built with fingerprint … already, no rebuild`.

    To see the Dashboard's batch build now rather than at 03:00: `docker compose exec runner python -m runner request dashboard batch_build --warehouse pool_1 --wait`.

16. **The next morning:**
    - `docker compose exec runner python -m runner status --limit 10` shows the nightly's runs, `requested_by` `nightly`: a `full_sync` per Tenant and one `dashboard batch_build`, in `pool_1`, and the CDP's `build` in `cdp_warehouse`.
    - `docker compose logs runner --since 12h | grep 'carried dlt state'` shows one line per source of each other Tenant (MK's `eios_pipeline`, `mp_api_pipeline`, `mp_db_pipeline`).

17. **Once the checks pass, drop the CDP's leftovers from the Dashboard's warehouse, and delete what nothing reads now.** The leftovers are the CDP's staging views and the one table there (`staging.stg_cdp__*`, `staging.int_cdp_*`), and schemas `cdp`, `raw_cdp` (with the CDP's old dlt state) and `raw_cdp_staging`. Nothing reads them any more:

    ```sh
    docker compose exec -T postgres psql -U "$DB_USER" -d "$POOL_1" -1 -v ON_ERROR_STOP=1 -v db="$POOL_1" <<'SQL'
    select format('drop %s %s', case relkind when 'v' then 'view' else 'table' end,
        string_agg(format('staging.%I', relname), ', ' order by relname))
    from pg_class
    where relnamespace = 'staging'::regnamespace and relkind in ('v', 'r')
        and (relname like 'stg\_cdp\_\_%' or relname like 'int\_cdp\_%')
    group by relkind
    order by relkind desc
    \gexec
    drop schema if exists cdp cascade;
    drop schema if exists raw_cdp cascade;
    drop schema if exists raw_cdp_staging cascade;
    revoke connect on database :"db" from cdp_reader;
    SQL
    ```

    One `drop` per kind: the views read each other, so they go together.

    Then delete what the compose file now sets, since a copy left would only drift:
    - `ADB_DATABASE`, `ADB_USERNAME` and `ADB_PASSWORD` from `infra/docker/.env`;
    - `ADB_HOST`, `ADB_PORT` and any other `ADB_*` from `apps/dashboard/.env.staging`;
    - every `WAREHOUSE_*` from `apps/cdp/.env.staging`;
    - `MARTS_DATABASE_URL` and `DBT_*` from `ai-gateway/.env.staging`;
    - `[destination.postgres.credentials]` from `data-pipeline/.dlt/secrets.staging.toml`.

    Then `docker compose up -d`, and back up the five files. The `ADB_USERNAME` login stays, owning nothing in the warehouse; dropping it is a follow-up (not when it is the server's superuser, `DASHBOARD_DB_USERNAME`). `~/backups/new-keys-$day.env` holds secrets that are in `.env` now: delete it.

To undo, in this order:
1. Stop the runner, so it starts nothing more: `docker compose stop runner`.
2. While the new code is still live, put `sync_runs` back with its rows. `migrate:status` should show `drop_sync_runs_table` as the last migration that ran:

   ```sh
   docker compose exec php php artisan migrate:status | tail -3
   docker compose run --rm --entrypoint php dashboard-migrate artisan migrate:rollback --step=1 --force
   docker compose exec -T postgres pg_restore -U "$DB_USER" -d "$DB_NAME" --data-only < ~/backups/sync_runs-$day.dump
   ```

3. Give the warehouse back to `ADB_USERNAME`, and open it again, before the old `sync` runs:

   ```sh
   docker compose exec -T postgres psql -U "$DB_USER" -d "$POOL_1" -1 -v ON_ERROR_STOP=1 -v db="$POOL_1" -v adb_user="$ADB_USER" <<'SQL'
   reassign owned by dashboard_raw_loader, dashboard_transform to :"adb_user";
   grant connect, temporary on database :"db" to public;
   SQL
   ```

4. Rename the pipeline's login back, and its username in the secrets:

   ```sh
   docker compose exec -T cdp-postgres psql -U "$CDP_USER" -d postgres -c 'alter role cdp_source_reader rename to cdp_loader'
   sed -i 's/^username = "cdp_source_reader"$/username = "cdp_loader"/' ../../data-pipeline/.dlt/secrets.staging.toml
   ```

5. After step 17, put its keys back first: the old compose file needs `ADB_*` at `config --quiet`. `cp ~/backups/docker-env-$day-new .env`, and the other four files from `~/backups` (`*-$day`), then check the secrets' username again (4).
6. Revert step 9's MR and !23, newest first, in one MR. Its deploy brings back `sync`, `sync:tenants`, the apps on the superusers, and `ADB_*`. The old code reads the CDP's marts from `ADB_DATABASE` again, as they were.
7. Remove the runner's container, which `up` left, and `pipeline-migrate`'s: `docker rm -f $(docker ps -aq --filter label=com.docker.compose.project=genie-suite --filter label=com.docker.compose.service=runner --filter label=com.docker.compose.service=pipeline-migrate)`.
8. After step 17, also load and build the CDP's marts in the old warehouse once: `docker compose exec sync sh -c 'cd /data-pipeline && uv run python -m sync.batch'`. It loads `raw_cdp` there again from the start.

The old names' dlt state is still in each raw dataset and in the `genie-staging_dlt_state` volume, at the cursors before this deploy, so the old code's first loads re-read from there. Every resource merges on its primary key, so the re-read costs time and adds no duplicate rows.

`genie_cdp_warehouse`, the new logins, the apps' new owners and schema `pipeline` in both warehouses can stay: the old code signs in as the superusers, whatever the owners, and reads no `pipeline`. To drop the queues, run `drop schema pipeline cascade;` in `$POOL_1` and `genie_cdp_warehouse` as the superuser. Step 3's backups restore anything else.

Reverting step 9 alone (keeping steps 1 to 8) brings back `genie_pipeline` and the pipeline's logins: that code's compose file needs `PIPELINE_RUNNER_PASSWORD` and `PIPELINE_REQUESTER_PASSWORD` in `.env` (`config --quiet` fails, safely, until they are there), creates the database and the logins on its `up`, and its runner starts with an empty queue there. The runs in the warehouses' `pipeline` stay behind; "Updated" shows "—" until each Tenant's next Sync.

### Once: the deploy that retires the AI gateway (ADR-042)

The AI Engine reads the Dashboard's own cards at `/api/ai/v1` since its build of 2 December (its T080), so this deploy takes `ai-gateway` (:8081) and its `redis` out of the compose file, and the gateway's login out of the warehouse. Before merging, check that Ask Beely answers on staging: that is the AI Engine reading the Dashboard, with `AI_ENGINE_SEND_DATA_GRANT=true` in the Dashboard's `.env`.

The deploy itself:
- builds `runner` without `ai-gateway`, and its `up -d` leaves the two containers running: Compose does not stop a service the file no longer names;
- drops the login `ai_gateway_reader`: `dashboard-db-init` runs `infra/postgres/grants/warehouse.sql` in each warehouse, which drops what the login holds there (`drop owned`), then the login, once it holds nothing anywhere.

After it, in `/opt/docker/genie-suite/infra/docker`:

1. Remove the two containers and the gateway's image:

   ```sh
   for service in ai-gateway redis; do
     docker ps -aq --filter label=com.docker.compose.project=genie-suite --filter "label=com.docker.compose.service=$service" \
       | xargs -r docker rm -f
   done
   docker image rm genie-suite-ai-gateway:staging
   ```

   `docker ps -a --format '{{.Names}}' | grep -E 'ai-gateway|redis'` then prints nothing, and nothing listens on :8081.
2. Check the login is gone:

   ```sh
   docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d postgres -Atc "select count(*) from pg_roles where rolname = '"'"'ai_gateway_reader'"'"'"'
   ```

   It prints `0`. A `1` means it still holds something in a database the deploy's `warehouse.sql` didn't run in: `drop owned by ai_gateway_reader` there, then `drop role ai_gateway_reader`.
3. Remove what only the gateway used: the folder `ai-gateway/` the checkout keeps for its untracked `.env.staging` (`rm -r ../../ai-gateway`), and `AI_GATEWAY_READER_PASSWORD` from `.env`.
4. Ask Beely still answers a question about sales.

### Once: `hh-eios` removed

`hh-eios` was a SQL Server standing in for Hungry House's POS, which only Tenant 3's Sync read. The Hungry House Demo (Tenant 9003) replaces it for demos, so the compose file no longer has it, and the runner stops loading Tenant 3. Tenant 3 keeps its data, login and charts, and gets no new orders. Its Sync button still shows, and fails with "Unable to refresh the data".

**Deploy first, then do the steps, whenever the Demo is ready.** The deploy's `up -d` leaves `hh-eios` running: Compose does not stop a service the file no longer names (it warns of an orphan container). The runner still reaches it by name, so Tenant 3 loads as before until step 3. Don't do steps 4 to 6 before the deploy: the old compose file needs `HH_EIOS_SA_PASSWORD` for every `docker compose` command, and its `up -d` would create the container again.

In `/opt/docker/genie-suite/infra/docker`, as the checkout's owner, not between 02:00 Kuala Lumpur and the end of the nightly:

1. **Check that everything is ready.** The compose file no longer names the service (this prints `0`):

   ```sh
   grep -c 'hh-eios' docker-compose.yml
   ```

   The Hungry House Demo runs here and its check passes:

   ```sh
   (cd ../.. && bin/demo-tenant check hungry-house --stack compose)
   ```

   No run is `queued` or `running`:

   ```sh
   docker compose exec runner python -m runner status --limit 5
   ```

   Note the memory in use, to compare at the end:

   ```sh
   free -m
   ```

2. **Read which Tenants the runner loads now**, and which have a file in its image:

   ```sh
   grep -n '^PIPELINE_TENANTS=' .env
   docker compose exec runner sh -c 'grep -H "^tenant_id" tenants/*.toml'
   ```

   An empty value, or no line, means every Tenant with a file (it was empty on 2026-12-15). The new list is then every ID the second command prints except 3: `1,2,9001,9003` (MK, SB, Kopi Lane, the Hungry House Demo). If the value already lists Tenants, the new list is that one without 3 and with 9003. Every ID in it needs a file: the runner does not start with one that has none.

3. **Take Tenant 3 out.** Set `tenants` to the list from step 2. This backs up `.env`, writes the list only if the backup worked, and recreates the runner:

   ```sh
   tenants=1,2,9001,9003
   mkdir -p ~/backups && cp -p .env ~/backups/docker-env-$(date +%F-%H%M%S) && sed -i '/^PIPELINE_TENANTS=/d' .env && printf '\nPIPELINE_TENANTS=%s\n' "$tenants" >> .env
   grep '^PIPELINE_TENANTS=' .env
   docker compose up -d runner
   docker compose logs runner --since 5m | grep 'Tenants'
   ```

   The last command prints `… Tenants 1,2,9001,9003, warehouses …`; run it again if it prints nothing, since the runner takes a few seconds to start. If it prints `PIPELINE_TENANTS names Tenants with no tenants/*.toml`, take those IDs out and recreate the runner again.

4. **Remove the container** and its image. The volume stays:

   ```sh
   docker ps -aq --filter label=com.docker.compose.project=genie-suite --filter label=com.docker.compose.service=hh-eios | xargs -r docker rm -f
   docker image rm mcr.microsoft.com/mssql/server:2022-CU27-ubuntu-22.04
   ```

5. **Remove its credentials.** First the password, from `.env` (`config` then prints nothing):

   ```sh
   sed -i '/^HH_EIOS_SA_PASSWORD=/d' .env
   docker compose config --quiet
   ```

   Then the stand-in's blocks in `secrets.staging.toml`. Look before you change it:

   ```sh
   grep -nE '^(\[tenants\.hh\.|host)' ../../data-pipeline/.dlt/secrets.staging.toml
   ```

   Each `[tenants.hh.sources.eios_hh.…]` line should be followed by `host = "hh-eios"`. If one has another host, stop and edit the file by hand. Otherwise, this removes those blocks and keeps every comment, the real POS's commented-out blocks included:

   ```sh
   f=../../data-pipeline/.dlt/secrets.staging.toml; new=$(mktemp)
   mkdir -p ~/backups && cp -p "$f" ~/backups/secrets-staging-$(date +%F-%H%M%S).toml && awk '/^\[/ { hh = ($0 ~ /^\[tenants\.hh\.sources\.eios_hh\./) } !hh || /^#/' "$f" > "$new" && test -s "$new" && cp "$new" "$f" && echo "blocks removed"
   rm -f "$new"
   grep -nE '^\[|^host' ../../data-pipeline/.dlt/secrets.staging.toml
   ```

   Without `blocks removed`, a step failed: stop there, and if the file looks wrong, copy it back from the newest `~/backups/secrets-staging-*.toml`. The last command lists the sections left, the CDP's and the other Tenants', with no `hh-eios` among the hosts.

6. **Remove the volume, last: this can't be undone.** It holds `eios_menu` and `eios_transaction`, a copy of the warehouse's `raw_hh_eios`. What is lost is that copy, and any demo orders written into it since Tenant 3's last load. `raw_hh_eios` and Tenant 3's marts are in Postgres and stay. Check that `raw_hh_eios` is there first:

   ```sh
   docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$0" -c "select (select count(*) from pg_tables where schemaname = '"'raw_hh_eios'"') as tables, count(*) as orders, max(created_at) as newest from raw_hh_eios.txn_order"' "$(grep '^WAREHOUSE_POOL_1_DATABASE=' .env | cut -d= -f2-)"
   ```

   Go on only if it shows at least 33 tables, and orders. Then:

   ```sh
   docker volume rm genie-staging_hh_eios_data
   ```

7. **Confirm.** The first command prints nothing; `free -m` shows more memory available than in step 1 (`hh-eios` idled around 800 MB); the last prints `Tenant 3 is not installed here (PIPELINE_TENANTS).`:

   ```sh
   docker ps -a --format '{{.Names}}' | grep 'hh-eios'
   free -m
   docker compose exec runner python -m runner request dashboard sync --tenant-id 3 --wait
   ```

   After the next nightly, `docker compose exec runner python -m runner status --limit 10` shows no `full_sync` of Tenant 3, and a `batch_build` that succeeded.

To go back before step 6: put `HH_EIOS_SA_PASSWORD` back in `.env` and the blocks back in `secrets.staging.toml` from `~/backups`, add 3 to `PIPELINE_TENANTS`, then revert the MR. After step 6 the stand-in must be seeded again as well.

### Once: the POS deploy

The POS backend (`apps/pos`, ADR-051) starts beside the CDP: `pos` on :8086, `pos-worker` (the queue and the scheduler in one container), and `pos-migrate`, which migrates `genie_pos` as `pos_owner` first. `genie_pos` and its two logins are made by `dashboard-db-init`, on the Dashboard's Postgres. The tablet reaches it by the host's IP over HTTP; the hostname and `wss` are the next slice's. Steps 1 to 4 are done on the host and in the Keycloak console before the merge.

1. **Keys** (host, `infra/docker`): add `POS_OWNER_PASSWORD` and `POS_APP_PASSWORD` (`openssl rand -hex 32`) to `.env`; `POS_ADMIN_CLIENT_SECRET` is added at step 2. Then:

   ```sh
   cp ../../apps/pos/.env.staging.example ../../apps/pos/.env.staging
   ```

   and fill `APP_KEY` (`openssl rand -base64 32`, prefixed `base64:`, or `docker run --rm --entrypoint php genie-suite-pos:staging artisan key:generate --show` once the image is built). There are no Reverb keys: staging runs no Reverb, as devices poll. Back both files up as the CDP's are (The CDP hi-fi deploy). The volume `genie-staging_pos_catalog_images` holds item photos, which are content-named and re-imported with the catalogue, so a loss costs a re-import, not data.
2. **Keycloak clients** (console, realm `genie`; each is `infra/keycloak/README.md`, "Staging", which says what to tick and which mapper to add): `pos-admin` (its secret to `.env` as `POS_ADMIN_CLIENT_SECRET`), `backoffice` with its `pos-api` audience mapper (its secret is kept for the Back Office, which is not deployed), and `data-pipeline` with its own mapper (its secret is kept for the runner's dlt secrets, `[sources.genie.pos]`, which this deploy does not set). Leave the 5-minute tokens.
3. **The `pos` Entitlement**: add `pos` to the `entitlements` attribute of each Organization whose Tenant has the POS (staging's Hungry House, Tenant 3, and the Demo Tenants that should have one). Without it every device sign-in and admin call answers 403 `pos_not_entitled`.
4. **Check the realm lists `genie-pos`** (Clients; the POS's token to the CDP, in staging's import) and that its secret is `GENIE_POS_CLIENT_SECRET` in `.env`.
5. **Deploy** (merge, or Retry the failed `deploy:staging` job): `dashboard-db-init` makes `genie_pos` and the two logins, `pos-migrate` migrates, then `pos` and `pos-worker` start. Check:
   - `curl -s -o /dev/null -w '%{http_code}\n' http://STAGING_HOST:8086/up` answers 200;
   - `docker compose ps -a pos-migrate` shows `Exited (0)`, and `docker compose ps` shows `pos` and `pos-worker` up (`pos` healthy);
   - `docker compose exec pos php artisan list pos` names the pairing-code command; a pairing code entered on the tablet over the host's IP is the tablet's install, not this deploy's.
6. **Measure and size**: with the POS used as the tablets use it (a sale or two, a catalogue import, the 03:00 pipeline run not overlapping), run `docker stats --no-stream` and `free -m` on the host over a few minutes, and once under the nightly. Set each service's `mem_limit` (and an equal `memswap_limit`, as `postgres`'s) to about 1.5 times its peak, in `docker-compose.yml`, replacing the provisional 512m (`pos`) and 256m (`pos-worker`), and write the numbers here.

To take the POS away, `docker compose stop pos pos-worker`: nothing else is touched, and `genie_pos` stays.

## First time on a host

1. Copy `infra/docker/.env.example` to `infra/docker/.env`. Where a value is empty, make a new secret with `openssl rand -hex 32`. The Dashboard's `DASHBOARD_DB_*` and `WAREHOUSE_POOL_1_DATABASE`, and every login's password, go here, not in `apps/dashboard/.env.staging`. Set `PIPELINE_TENANTS` too: empty means every Tenant, Hungry House (3) included, whose load fails every night here (no POS to read). List the others: `PIPELINE_TENANTS=1,2,9001,9003`.
2. Copy `apps/cdp/.env.staging.example` to `apps/cdp/.env.staging`, and set:
   - `APP_KEY`: `echo "base64:$(openssl rand -base64 32)"`;
   - `MEMBER_TOKEN_PRIVATE_KEY`: the output of `openssl ecparam -name prime256v1 -genkey -noout`, in double quotes over several lines, in place of the example's placeholder.
3. Back up both new files (`infra/docker/.env` and `apps/cdp/.env.staging`): they hold the only copy of the secrets. Never make a new `APP_KEY` or Member Token key once in use: the first signs every staff user out, the second every Member.
4. Nothing to do for the apps' and the warehouses' logins: each `up` creates them, and the CDP's warehouse, with the passwords from `infra/docker/.env`, and grants them what they may do (`dashboard-db-init`, `cdp-db-init`). The data pipeline's `cdp_source_reader` is step 7.

5. Write `data-pipeline/.dlt/secrets.staging.toml` (The warehouse load, step 1).
6. Deploy (above). On this first start, Keycloak imports realm `genie` from `infra/staging/keycloak/realm-genie.json` and Postgres sets `CDP_DB_PASSWORD`. Both read the env file then, and never again.
7. Create `cdp_source_reader` and grant its columns (The warehouse load, step 2).
8. Check that a mini program token reaches the consumer API. A `422` is right: the token, its issuer and Tenant 3 were all accepted, and the empty request sends nothing. A `401` means the secret or the issuer is wrong; a `403` means the CDP could not read Hungry House from Keycloak.

   ```sh
   val() { grep "^$1=" .env | cut -d= -f2-; }
   TOKEN=$(curl -s "http://$(val STAGING_HOST):8180/realms/genie/protocol/openid-connect/token" \
     -d grant_type=client_credentials -d client_id=genie-mini-program \
     -d client_secret="$(val GENIE_MINI_PROGRAM_CLIENT_SECRET)" | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')
   curl -s -o /dev/null -w '%{http_code}\n' -X POST "http://$(val STAGING_HOST):8082/api/v1/consumer/members/otp" \
     -H "Authorization: Bearer $TOKEN" -H 'Genie-Tenant-Id: 3' -H "Idempotency-Key: $(openssl rand -hex 16)" \
     -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{}'
   ```

9. In the CDP, signed in as `owner@genie.test`, turn on Hungry House's loyalty programme and points-to-cash (Loyalty).
10. Run the first load (The warehouse load). Until dbt has built the `cdp` marts in the warehouse, Segments find no Members, and `segments:evaluate` (every 15 minutes) logs an error each run.
11. Install the out-of-memory guard (The host's out-of-memory guard).
12. Set up the deploy runner (The deploy runner).
13. If the host runs the Demo Tenants: Demo Tenants, Once, steps 3 to 7. Step 1 above made its `DEMO_TENANT_PASSWORD`, and step 6 imported its login with it.

## The deploy runner

`deploy:staging` runs on a GitLab Runner installed on the staging host (runner #40, docker executor). The job starts a `docker:27-cli` container with two of the host's paths mounted: the Docker socket, so `docker compose` drives the host's own Docker, and the checkout, at its own path, so the compose file's relative paths (`../../apps/...`) name the same files inside the job as on the host. It does not clone the repository.

Those mounts let a job stop or replace every container on the host, so only `main` may use this runner:

1. In GitLab, Settings → Repository → Protected branches: `main` is protected, allowed to merge is Maintainers, allowed to push and merge is No one.
2. In GitLab, Settings → CI/CD → Runners, edit runner #40: tag `staging-deploy`, tick Protected (it then takes jobs only from protected branches), untick Run untagged jobs.
3. On the host, in `/etc/gitlab-runner/config.toml`: set `concurrent = 1` at the top (one job at a time on two cores), and in #40's `[runners.docker]`:

   ```toml
   volumes = ["/var/run/docker.sock:/var/run/docker.sock", "/opt/docker/genie-suite:/opt/docker/genie-suite", "/cache"]
   ```

4. `sudo gitlab-runner restart`, then check that #40 shows online in GitLab.

A job for an unprotected branch with tag `staging-deploy` stays pending: no runner will take it. Jobs that do not need the host, such as lint and tests, belong on a separate runner without these mounts.

## The host's out-of-memory guard

The VM's 3.8 GiB is shared by every container. When it runs out, the kernel swaps until nothing answers, SSH included. systemd-oomd steps in first.

- **When it acts:** tasks in `system.slice`, which holds every container and system service, spend more than 60% of their time waiting for memory, for 30 s. That 60% is time spent waiting, not memory in use.
- **What it kills:** the unit under the most pressure, usually one container.
- **What it spares:** it picks `sshd` last.

It does not catch everything. On 2026-12-10 the deploy built the CDP's and the Dashboard's images at once, two `vite build`s on top of the running containers: the host swapped for 29 minutes, SSH and the apps not answering, without oomd acting, until the kernel's own OOM killer killed `hh-eios`'s SQL Server (`dmesg -T | grep -i 'killed process'`). The deploy now builds one image at a time, each build its own command (Deploy); `docker compose --parallel 1 build` does not do that, since Compose hands every image to BuildKit in one request.

Both settings are files in `host/systemd/`. To install them, from the checkout:

```sh
sudo apt install -y systemd-oomd
sudo install -D -m 644 infra/staging/host/systemd/system.slice.d/oomd.conf /etc/systemd/system/system.slice.d/oomd.conf
sudo install -D -m 644 infra/staging/host/systemd/ssh.service.d/oomd.conf /etc/systemd/system/ssh.service.d/oomd.conf
sudo systemctl daemon-reload
sudo systemctl enable --now systemd-oomd
oomctl
```

`oomctl` lists `/system.slice` with `Memory Pressure Limit: 60.00%`. If it says `Failed to dump context: Connection timed out`, D-Bus started before systemd-oomd registered: run `sudo systemctl reload dbus && sudo systemctl restart systemd-oomd`, then `oomctl` again.

oomd sees only memory. A query that holds a core without using memory never trips it: dbt's statement timeouts cover that.

## The warehouse load

Segments, Campaigns to a Segment, ROI and the CDP's analytics read the `cdp` marts in the CDP's warehouse, `genie_cdp_warehouse`. The data pipeline's `runner` builds them. Each night (03:00 Kuala Lumpur) it queues the full load of each Tenant in `PIPELINE_TENANTS` (all but 3, Hungry House, whose POS has no source here), the Dashboard's batch build in each of its warehouses (today `pool_1`) and the CDP's build, and runs them one at a time. The CDP's build reads the CDP's tables as `cdp_source_reader`, loads them into `raw_cdp` as `cdp_raw_loader`, and dbt builds the marts as `cdp_transform`. The runner also runs each Sync the Dashboard's button queues. Its runs, and how far each got, are in each warehouse's run queue, schema `pipeline`, which the runner reads and writes as that warehouse's transform (`docker compose exec runner python -m runner status`). The compose file gives `runner` both warehouses' credentials, so `secrets.staging.toml` holds the sources' only.

First time on a host (a host deployed before the warehouse load was added, too):

1. Before `up`: make a password for `cdp_source_reader` (`openssl rand -hex 32`). Copy `data-pipeline/.dlt/secrets.toml.example` to `data-pipeline/.dlt/secrets.staging.toml` (git ignores it; back it up), keep the sections the Tenants' sources need, and fill:
   - `[sources.cdp.customer.credentials]` and `[sources.cdp.cdp.credentials]`: `drivername = "postgresql"`, host `cdp-postgres`, port `5432`, databases `genie_cdp_customer` and `genie_cdp`, username `cdp_source_reader` and that password.

   The host is the container's name, and the port `5432`, not the example's `54321`: that is the dev stack's port on the Mac, and nothing listens on it inside Docker's network.

   The file must exist before `up`: otherwise Docker mounts an empty directory in its place, and the runner's runs fail.

2. After `up`: create the login on the CDP's Postgres, with that password, then grant its columns, which needs the CDP's migrations to have run. Until the login exists, `up`'s `cdp-source-grants` fails and the runner, which waits for it, doesn't start; run `docker compose up -d` again after these commands. Every later `up` grants the columns again; the first command sets the password, so run it again only with the password in `secrets.staging.toml`, or a new one locks dlt out.

   ```sh
   CDP_USER=$(grep '^CDP_DB_USERNAME=' .env | cut -d= -f2-)
   docker compose exec -T cdp-postgres psql -U "$CDP_USER" -d postgres -1 -v ON_ERROR_STOP=1 -q -v cdp_source_reader_password='<SOURCE_READER_PASSWORD>' < ../postgres/roles/cdp-postgres.sql
   docker compose exec -T cdp-postgres psql -U "$CDP_USER" -d genie_cdp_customer -1 -v ON_ERROR_STOP=1 -q < ../postgres/grants/cdp-customer.sql
   docker compose exec -T cdp-postgres psql -U "$CDP_USER" -d genie_cdp -1 -v ON_ERROR_STOP=1 -q < ../postgres/grants/cdp.sql
   ```

To load and build now rather than wait for the night (after a first deploy, or after re-running the role):

```sh
docker compose exec runner python -m runner request cdp build --wait; echo "exit $?"
docker compose exec runner python -m runner request dashboard batch_build --warehouse pool_1 --wait; echo "exit $?"
```

Each queues a run for the runner and waits for it. Exit code 0 means it passed. On a failure, `python -m runner status` names the failed step and its error, and `docker compose logs runner` has the rest. dlt keeps its incremental state in the `genie-staging_dlt_state` volume, so each run loads only what changed (and the last hour again, for rows committed late).

## Demo Tenants

A Demo Tenant is a made-up Tenant whose orders are generated, for demos (`docs/plans/tenant-generator/staging.md`). The Registry, `demo-tenants.yaml` at the repo root, names each, and staging runs every one it names:

| `name` | Tenant | Login |
|---|---|---|
| `kopitiam` | 9001, Kopi Lane, a café | `demo-kopitiam@genie.test` |
| `hungry-house` | 9003, Hungry House, 78 outlets and about 10,000 orders a day; not the real one (Tenant 3) | `demo-hungry-house@genie.test` |

Each login signs in to both apps with one password, `DEMO_TENANT_PASSWORD` in `infra/docker/.env`: to the CDP through Keycloak, to the Dashboard as a local user. `bin/demo-tenant … --stack compose` runs a Demo (`tools/tenant-generator/README.md`, "On staging"): the `demo` service (Deploy, above) writes its files into the volume `demo_tenants` and loads the CDP, and the runner loads the files into the Dashboard's warehouse as it loads any Tenant's source. Demos share the CDP's database and both warehouses with the real Tenants, kept apart by Tenant ID: a reset deletes only its own Tenant's rows.

**Hungry House's first load waits for the VM's upgrade to 8 GB.** Until `free -h` shows about 8 GB in total, do steps 4 to 6 for Kopi Lane only.

A day:
- **02:00 Kuala Lumpur:** the systemd timer `demo-tenant.timer` runs `bin/demo-tenant up --all -y --stack compose --before-nightly`. For each Demo, in the Registry's order, it extends the files to today, adds the new days to the CDP (today's in full), requests a CDP build and checks the CDP. A Demo that fails doesn't stop the next. `--before-nightly` loads nothing into the Dashboard, since the nightly loads the same orders an hour later.
- **03:00:** the runner's nightly, as for every Tenant: each Demo's full load, `pool_1`'s batch build, which closes yesterday, and the CDP's build. Each build ends with the step `demo data`, the Demo data tests: every Demo's raw orders against both apps' marts, and that it has yesterday's orders (`data-pipeline/README.md`, "The Demo data tests").
- **During the day:** the Dashboard's Sync button adds the orders completed by then. The CDP holds today in full.

`bin/demo-tenant` needs, on the host: Docker with Compose v2 (`docker compose version`); Python 3, which reads the Demo's manifest and Keycloak's answers; this checkout at `/opt/docker/genie-suite`, run as its owner (the user the deploy job's git runs as: `stat -c %U /opt/docker/genie-suite`; as another user, start a shell as them first, `sudo -iu <owner>`), who is in group `docker` and can read `infra/docker/.env` and `apps/cdp/.env.staging` (Compose reads both for every command; the script itself reads only `WAREHOUSE_POOL_1_DATABASE` and `STAGING_HOST` from the first); and the stack up. Each container signs in with its own environment. `login` hands the Demo's password from Keycloak's container to the Dashboard's through a pipe; no other password passes through the script.

### Once, on a host

Steps 1, 2, 3 and 7 are once for the host; 4, 5 and 6 are once for each Demo. Each is safe to repeat: **on a host that has only part of this, such as Kopi Lane's login in Keycloak and nothing else, start at step 3 and go through them all.** What exists is kept.

1. **Before merging the change that adds the first Demo** (on a new host, with the rest of `.env`): set `DEMO_TENANT_PASSWORD` in `infra/docker/.env`. Until it is set, every `docker compose` command on the host refuses to run (`required variable DEMO_TENANT_PASSWORD is missing a value`), the deploy job's included: it stops at `config --quiet`, with the old containers still running. It is every Demo login's password in both apps and is given to whoever demos them, so make one that can be typed (`openssl rand -hex 12`) and keep it with the host's other secrets.
2. **Deploy** (the merge does it). It brings the `demo` service, the runner's read-only mount of `demo_tenants`, the Dashboard's `demo-tenant:user`, and each Demo's `tenants/<name>.toml` in the runner's and the Dashboard's images. This lists the Demos' files, one for each Demo:

   ```sh
   cd /opt/docker/genie-suite/infra/docker
   docker compose exec -T runner grep -r '^tenant_id = 9' tenants </dev/null
   ```

3. **The Demo image**, in which the next steps read the Registry. They build it again themselves, mostly cached, but a dry run only reads, so it needs the image to exist:

   ```sh
   cd /opt/docker/genie-suite/infra/docker
   docker compose --profile demo build demo
   ```

4. **The login, in Keycloak and in the Dashboard:**

   ```sh
   cd /opt/docker/genie-suite
   name=kopitiam
   bin/demo-tenant login $name --stack compose --dry-run
   bin/demo-tenant login $name --stack compose
   ```

   The dry run lists what exists and what is missing in realm `genie` (the user, its `cdp` `admin` role, the Organization, and the membership), then the command for the Dashboard. The second asks, then:
   - adds to Keycloak what is missing, as the realm file has it (`infra/staging/keycloak/realm-genie.json`). A Keycloak whose first start imported a file that has the login says `Nothing to add.`;
   - makes the Dashboard's Tenant, with its reserved ID, and its local user, or keeps them, and sets the user's password. It does this when Keycloak had nothing to add, too. It ends with `The Dashboard has Tenant 9001, Kopi Lane, and its user …`.

   A password is never in a command's arguments or its output.

   - **`Refused: …`** names what it won't change by itself in Keycloak (a disabled user, an Organization of another Tenant with the same name). Nothing was written: settle it in the console (realm `genie`), then run it again.
   - **`Tenant 9001 in the Dashboard is …, not the Demo Tenant …`**, or **`… is a user of Tenant …`**: the Dashboard holds the ID or the email for someone else. It changed nothing there.
   - **`Invalid user credentials`** means `admin`'s password was changed in the console after Keycloak's first start. Set it back to `KEYCLOAK_ADMIN_PASSWORD` (realm master, Users, admin, Credentials): the script signs in with it, from the container's own environment, here and in every `up`.
   - **A changed `DEMO_TENANT_PASSWORD`:** recreate Keycloak (`docker compose up -d keycloak`), whose environment the script reads it from, then run this step again for each Demo, which sets it in the Dashboard. It doesn't reach a Keycloak user who exists: set it in the console (realm `genie`, Users, the user, Credentials, not temporary).
5. **The runner loads the Demo.** Read which Tenants it loads now, and check that no run is `queued` or `running`:

   ```sh
   cd /opt/docker/genie-suite/infra/docker
   grep '^PIPELINE_TENANTS=' .env
   docker compose exec -T runner python -m runner status --limit 5 </dev/null
   ```

   With no value the runner loads every Tenant that has a file. That includes a Demo whose files don't exist yet, and each nightly fails its load until they do. So list the Tenants, each Demo just before its first `up`: with both Demos, `1,2,9001,9003`; until Hungry House's first load, `1,2,9001`. Add 3, the real Hungry House, only while `hh-eios` still runs (Once: `hh-eios` removed). Not around 03:00, set the list, which backs up `.env` first, and recreate the runner:

   ```sh
   cd /opt/docker/genie-suite/infra/docker
   tenants=1,2,9001   # with Hungry House, just before its first up: 1,2,9001,9003
   mkdir -p ~/backups && cp -p .env ~/backups/docker-env-$(date +%F-%H%M%S) && sed -i '/^PIPELINE_TENANTS=/d' .env && printf '\nPIPELINE_TENANTS=%s\n' "$tenants" >> .env
   grep '^PIPELINE_TENANTS=' .env
   docker compose up -d runner
   ```

   The warehouse needs no grants: `infra/postgres/grants/warehouse.sql`'s default privileges give `dashboard_transform` every `raw_*` schema that `dashboard_raw_loader` makes, a new Demo's included, from its first load.
6. **The first `up`, by hand**, not between 02:00 and the end of the nightly:

   ```sh
   cd /opt/docker/genie-suite
   name=kopitiam
   bin/demo-tenant up $name --stack compose --dry-run
   bin/demo-tenant up $name --stack compose
   ```

   The dry run runs every check and writes nothing; it ends `Dry run: nothing was changed.`, or lists what would stop the real run. The real run builds the Demo image (mostly cached), checks the stack (an `ok` line per guard), says what it will do (Files: generate, ending today; CDP: seed; Dashboard: a Sync, then a batch build of `pool_1`, since the Tenant has no Closed Days yet), lists every write and asks once. Then it generates the files, seeds the CDP and builds it, says it skips the Dashboard's Tenant and login (step 4) and the Dashboard's check, requests the Sync and the batch build (which rebuilds every Tenant in `pool_1`: minutes), checks the CDP, and prints where to sign in. Without `--before-nightly`, the Dashboard has all the Demo's days at once rather than after the nightly.

   While it seeds the CDP, measure the Demo container's memory, which nobody has measured yet with a database. In a second shell:

   ```sh
   while sleep 1; do docker stats --no-stream --format '{{.Name}} {{.MemUsage}}' | grep demo-run; done
   ```

   Note the highest figure for the `genie-suite-demo-run-…` container, and the host's `free -h` beside it, in `docs/plans/tenant-generator/plan.md` (Log): it sizes a `mem_limit` for `demo`. PHP's own limit in the image (128 MB) caps the seeder's process; the checks run with 512 MB.
7. **The timer**, one for every Demo:

   ```sh
   cd /opt/docker/genie-suite
   owner=$(stat -c %U .)
   id -nG "$owner" | grep -qw docker && echo "$owner is in group docker"
   sed "s/^User=.*/User=$owner/" infra/staging/host/systemd/demo-tenant.service | sudo tee /etc/systemd/system/demo-tenant.service >/dev/null
   sudo install -m 644 infra/staging/host/systemd/demo-tenant.timer /etc/systemd/system/demo-tenant.timer
   sudo systemctl daemon-reload
   sudo systemd-analyze verify /etc/systemd/system/demo-tenant.service /etc/systemd/system/demo-tenant.timer
   sudo systemctl enable --now demo-tenant.timer
   systemctl list-timers demo-tenant.timer --no-pager
   ```

   `sed` writes the checkout's owner into the service: the file in the repo names a user no host has, so a copy installed without it fails (`status=217/USER`) rather than running as root. `verify` prints nothing when both files are right. `list-timers` shows the next run at 02:00 Kuala Lumpur, in the host's time zone. Its runs' output is in the journal: `journalctl -u demo-tenant`.

   The timer runs every Demo the Registry names. One that has not had steps 4 and 5 stops at its checks, before any write, and the night's run ends `failed`, with `failed: hungry-house` and `ok: kopitiam` as its last lines. That is expected until Hungry House is set up.

### Add a Demo to a host that runs one

Once the change that adds it to the Registry is deployed (and, for Hungry House, the VM has 8 GB), do steps 4, 5 and 6 with its `name`. The timer picks it up by itself. For Hungry House, step 4 is:

```sh
cd /opt/docker/genie-suite
name=hungry-house
free -h
bin/demo-tenant login $name --stack compose --dry-run
bin/demo-tenant login $name --stack compose
```

Then step 5, with `tenants=1,2,9001,9003`, and step 6:

```sh
cd /opt/docker/genie-suite
name=hungry-house
bin/demo-tenant up $name --stack compose --dry-run
bin/demo-tenant up $name --stack compose
```

### By hand

- **Check a Demo** (only reads), and that last night's `batch_build` and `cdp build` succeeded, `demo data` included:

  ```sh
  cd /opt/docker/genie-suite
  name=kopitiam
  bin/demo-tenant check $name --stack compose
  (cd infra/docker && docker compose exec -T runner python -m runner status </dev/null)
  ```

- **Bring one up to date now**, in both apps: `bin/demo-tenant up $name --stack compose`, from the checkout, not between 02:00 and the end of the nightly. Every Demo: `bin/demo-tenant up --all -y --stack compose`.
- **Run what the timer runs**: `sudo systemctl start demo-tenant`. It waits until the run ends; `journalctl -fu demo-tenant` in another shell follows it. `systemctl status demo-tenant` shows how the last run ended. It loads the CDP only: the Dashboard gets the new days from the next nightly.
- **Reset one:** this deletes its data from the CDP and both warehouses (the runner's `reset_tenant` runs). It lists every write and asks first. Its login, Tenant rows, the Dashboard's user and its files stay. Bring it back with `up`. Neither between 02:00 and the end of the nightly.

  ```sh
  cd /opt/docker/genie-suite
  name=kopitiam
  bin/demo-tenant reset $name --stack compose
  ```

- **Pause them all:** `sudo systemctl disable --now demo-tenant.timer`; `enable --now` turns it back on, and the next run adds every day they missed.

### When the 02:00 run failed

`systemctl status demo-tenant` shows `failed`; `journalctl -u demo-tenant --since yesterday` has its output. Its last lines name each Demo, `ok` or `failed`, and the last red line of a failed Demo's own part names the step and why. The 03:00 nightly still loaded that Demo from the files it had, so it is a day behind, not broken. Common causes: a run of its kind queued or running (a CDP build that a deploy queued, a reset), the runner or Keycloak down, a check that failed. Fix the cause, then run that Demo by hand, which also loads the Dashboard and runs `pool_1`'s batch build when the Demo is behind yesterday:

```sh
cd /opt/docker/genie-suite
name=kopitiam
bin/demo-tenant up $name --stack compose
```

Do the same for every Demo after a night without a nightly (the host was down at 03:00).

The timer doesn't catch up a run the host was down for: at boot the stack isn't ready yet, and a late run could land in the nightly's window (03:00 to 06:00), rewriting the files a full load reads. The next 02:00 run adds every missed day.

### When a Demo data test failed

`docker compose exec runner python -m runner status` shows the night's `batch_build` (in `pool_1`) or `cdp build` failed at step `demo data`, its error naming each Demo Tenant and what is wrong. The build itself finished: the real Tenants' days closed, and neither app tells its users the refresh failed (a run that failed at `demo data` built its data). Three kinds:

- **A Demo is behind** ("its orders end …", "It is behind: extend it with bin/demo-tenant up …"): its files were not extended, usually because the 02:00 run failed the night before (see "When the 02:00 run failed"; a missed run shows here a night late, as the next nightly still has that day). Fix that, then run `up` for that Demo as there: it batch-builds `pool_1` when the Demo is behind yesterday, so the tests run again.
- **Raw and the marts disagree** ("on <date>, raw has … the marts …", "a pipeline bug"): a bug in the pipeline, not in the Demo. The error lists the first dates; `docker compose logs runner` has dbt's output, and `docker compose exec runner dbt show --project-dir dbt/dashboard --profiles-dir dbt --target pool_1 --select assert_demo_orders_reach_the_daily_marts --limit 100` (for the CDP: `dbt/cdp`, `--target cdp_warehouse`, `assert_demo_orders_reach_cdp_orders_daily`) lists every date; it only reads.
- **A channel or a region is missing** ("a value the genie map lacks", "has no region"): the Demo's Archetype has a channel, an order type or a store name that dbt doesn't know. Its orders are loaded and the totals are right, but a chart shows them as "Unknown" or "Unassigned". The message names the file to add it to; that is a code change and a deploy.

### When a deploy overlaps the 02:00 run

Nothing makes them wait for each other: `resource_group: staging` orders the deploy jobs only. A deploy that recreates `runner` stops the run's CDP build; one that recreates `cdp-postgres` rolls the CDP's seed back (it is one transaction). That Demo then fails, and the journal says where. Every step is safe to stop and repeat, so the next 02:00 run, or `bin/demo-tenant up $name --stack compose` by hand, finishes it. A deploy that only moves the checkout doesn't disturb it. Merging to `main` around 02:00 Kuala Lumpur is best avoided.

## Adminer

http://STAGING_HOST:8100. It stores no credentials: sign in with a database's own, from `infra/docker/.env`. Server is the service's name, as the containers see each other:

| Database | System | Server | Username, password |
|---|---|---|---|
| The Dashboard's own, and both warehouses (`WAREHOUSE_POOL_1_DATABASE`, `genie_cdp_warehouse`) | PostgreSQL | `postgres` | `DASHBOARD_DB_*`; or a reader for a warehouse: `dashboard_reader` or `cdp_reader`, with its password |
| The CDP's (`genie_cdp`, `genie_cdp_customer`, `keycloak`) | PostgreSQL | `cdp-postgres` | `CDP_DB_*` |

`DASHBOARD_DB_*` and `CDP_DB_*` are the servers' superusers: what you change as one, you change for the apps. The apps' own logins (Once: the deploy that adds the pipeline's runner, the logins and the named warehouses), whose passwords are in `infra/docker/.env` too, show what an app can see and do. Like the other ports, :8100 is open to anyone who can reach the host; Adminer slows repeated failed sign-ins, and the database passwords are long random secrets.

## Keycloak

The admin console is http://STAGING_HOST:8180/admin (user `admin`, `KEYCLOAK_ADMIN_PASSWORD`). Realm `genie` has:

- `cdp`: staff sign-in for the CDP.
- `cdp-admin`: the CDP's read-only account for the Admin API (`view-organizations`).
- `genie-pos`, `genie-mini-program` and `genie-mobile-app`: service clients. They get access tokens by the client credentials grant, for the audience `cdp-api`. Each lists the CDP's URL (`http://STAGING_HOST:8082`) in its Web origins, so the API docs pages' Authorize can fetch a token from the browser. A realm imported before 2026-11-11 lacks those: add the URL to each client's Web origins in the console.
- Organization Hungry House (Tenant 3, entitlements `dashboard` and `cdp`).
- `owner@genie.test` (password `CDP_STAFF_PASSWORD`): a member of Hungry House with the `cdp/admin` role.
- Organization Kopi Lane (#9001) (Tenant 9001, alias `tenant-9001`) and `demo-kopitiam@genie.test` (password `DEMO_TENANT_PASSWORD`), its member with the `cdp/admin` role; and the same for Hungry House (#9003) (Tenant 9003, alias `tenant-9003`) and `demo-hungry-house@genie.test`: the Demo Tenants (Demo Tenants). A realm imported before one was added lacks it: Demo Tenants, step 4.

The realm is imported only while it does not exist. After that, change it in the console: a secret changed in `infra/docker/.env` must be changed on its client too. To import it again, stop Keycloak, drop the `keycloak` database on the CDP's Postgres, and deploy. Every user then gets a new subject, so also reset the CDP's users (see `infra/keycloak/README.md`).

A realm imported before `genie-mobile-app` was added (slice 7) lacks that client. Import it in the console (Clients, Import client) from a copy of `infra/staging/genie-mobile-app-client.json`, with its placeholder `secret` replaced by the value of `GENIE_MOBILE_APP_CLIENT_SECRET` and `CDP_URL` in its web origins by the CDP's URL; delete the copy after. It is set up like `genie-mini-program`: only the service account flow, and an audience mapper that adds `cdp-api` to access tokens. Deploys fail until `GENIE_MOBILE_APP_CLIENT_SECRET` is set in `infra/docker/.env`. Keep the file out of `infra/staging/keycloak` and `infra/keycloak`: Keycloak imports every file there as a realm.

To add a staff user, create them in realm `genie`, add them to their Tenant's Organization, and give them a `cdp` client role.

## SMS, push and one-time codes


`SMS_GATEWAYS=fake` until there is an iSMS account. Broadcasts and one-time codes (sign-in, points-to-cash) go to the fake gateway. Read them on http://STAGING_HOST:8082/dev/fake-phone, signed in as a CDP user.

`PUSH_GATEWAYS=fake` (the default) until the Mobile App Backend's team provides the Firebase service account and the APNs key (CDP slice 9c). Pushes then show on the same Fake phone, per phone.

The Test Phones in `OTP_TEST_PHONES` need neither: each one's code is fixed, and nothing is sent to it.

The fake POS, mini program and mobile app (`infra/fake-pos/`) are for the dev stack: they sign each run's new phone in with the code from the CDP's `otp.log`, which only the dev stack writes. Against staging they stop at sign-in.

## Member Tokens

A Member's sign-in returns a JWT that the CDP signs with `MEMBER_TOKEN_PRIVATE_KEY` (ADR-030). Set that key once in `apps/cdp/.env.staging` and keep it. Without it, the CDP would use a key file in the container's storage, and a rebuild would lose that file. A new key signs every Member out.

## Giving a service team access

Each service gets its own Keycloak client. Send its secret privately, not in a chat or a ticket. For the Mini Program Backend:

| | |
|---|---|
| Token URL | `http://STAGING_HOST:8180/realms/genie/protocol/openid-connect/token` |
| Grant | `client_credentials`, `client_id=genie-mini-program`, `client_secret=GENIE_MINI_PROGRAM_CLIENT_SECRET` |
| Token lifetime | 5 minutes: cache the token and get a new one before it expires |
| API | `http://STAGING_HOST:8082/api/v1/consumer`, with `Authorization: Bearer <token>` and `Genie-Tenant-Id: 3` |
| Member Tokens | Checked against the keys at `http://STAGING_HOST:8082/.well-known/jwks.json` |
| Test Phone | One from `OTP_TEST_PHONES`, with its code |
| API docs | `http://STAGING_HOST:8082/docs/api/consumer`, open without signing in; its requests go to staging |
| Contract | `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md`, `apps/cdp/resources/contracts/genie-mini-program-cdp/openapi.json` |

The Mobile App Backend gets the same setup, as `genie-mobile-app` with `GENIE_MOBILE_APP_CLIENT_SECRET`, on the same API: only it can use the Vouchers endpoints, and only the Mini Program Backend can send events. POS gets the same setup, as `genie-pos`, for `/api/v1` (docs at `/docs/api`).
