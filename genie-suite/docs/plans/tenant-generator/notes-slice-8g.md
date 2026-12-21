# Slice 8g notes: `hh-eios` out of staging

Map: [slice-8g-map.md](slice-8g-map.md). Output: [notes-slice-8g-output.txt](notes-slice-8g-output.txt). Nothing ran on
staging; the host steps wait for the Hungry House Demo to run there.

## Changed

| File | What |
|---|---|
| `infra/docker/docker-compose.yml` | The service, its volume and `HH_EIOS_SA_PASSWORD` gone. Comments: `PIPELINE_TENANTS` (36), dbt threads (204), Adminer (388) |
| `infra/docker/.env.example` | The key gone; `PIPELINE_TENANTS`'s comment (32–35) says 3 is left out, and why |
| `infra/staging/README.md` | The setup section is now "Once: `hh-eios` removed" (805), with the other "Once" sections under Deploy. The service table's and Adminer's rows gone. Also: the dangling pointer in an old "Once" (169), "The warehouse load" (which Tenants the nightly loads), Demo Tenants step 6 (its example listed 3) |
| `data-pipeline/docs/HH_EIOS_STANDIN.md`, `.dlt/secrets.toml.example`, `scripts/hh_eios_standin.py`, `eios_hh/standin.py` | Text and comments only: the stand-in is dev's |

Left as history: README lines 142 and 158 (what an earlier deploy did) and the 2026-12-10 incident (967).

## Decisions

- **The list is `1,2,9001,9003`:** every `tenant_id` in `data-pipeline/tenants/*.toml` (1 `mk`, 2 `sb`, 3 `hh`, 9001
  `kopitiam`) but 3, and 9003, whose file slice 8e adds. The runner does not start when the list names a Tenant with no
  file (`runner/settings.py:91-93`; tried, in the output), so the runbook reads the files in the runner's image first.
- **Deploy first, host steps after.** The deploy runs `docker compose up -d` without `--remove-orphans`
  (`.gitlab-ci.yml:44`), so `hh-eios` keeps running and Tenant 3 loads as before. The other order fails: the old file's
  `${HH_EIOS_SA_PASSWORD:?}` stops every `docker compose` command once the key is gone (the control in the output), and
  its `up -d` creates the container again.
- **The orphan is removed by label, with `docker`,** as the AI gateway's was: `docker compose` can't name a service its
  file lacks. `--remove-orphans` is not used: it would take any other orphan too.
- **The credentials are cut by one `awk` line** that reads the backup and writes into the existing file, so the file keeps
  its mode and owner, which the runner's user needs to read it. It keeps comments, the real POS's blocks among them.
  Tried on a made-up file only.

## To find out: does Tenant 3's stale data fail the nightly or a deploy?

**No.** Read from the code; not run on staging.

| What | Finding | Evidence |
|---|---|---|
| The nightly | Queues a `full_sync` for installed Tenants only, so none for 3, then `batch_build`, which builds every Tenant in `pool_1` from raw, 3 included | `runner/service.py:143-147`, `188`; `runner/nightly.py:57-62`; `sync/transform.py:104-110` |
| Source freshness | None: no `freshness`, `warn_after`, `error_after` or `loaded_at_field` in either dbt project, the runner, `sync/` or CI | grep |
| dbt tests | None wants recent orders from a Tenant that isn't a Demo. `assert_batch_layer_holds_closed_days_only` fails on days too new, never too old; `assert_daily_sales_closes_every_fct_orders_day` and `assert_serving_grains_agree` compare the marts with each other | `dbt/dashboard/tests/` |
| The watermark | Per Tenant, the newest day in its own `fct_orders`, not the clock. 3's stays at its last day and holds nobody else's back | `dbt/dashboard/models/core/batch_watermark.sql` |
| `demo data` | Only Tenants from 9001 up | `dbt/dashboard/tests/demo/assert_demo_tenants_closed_yesterday.sql` |
| A deploy | Queues only the CDP's build, when its fingerprint changed; that build loads every CDP Tenant from the CDP's own database, so Hungry House's CDP goes on as before | `docker-compose.yml`, `PIPELINE_REBUILD_ON_DEPLOY`; `runner/fingerprint.py`; `cdp/source.py:4-5` |
| "Last synced" | The last succeeded `sync` or `full_sync` of the Tenant: stays at 3's last load and reads "Updated N days ago". Nothing turns red: the dot is always green | `TenantSync.php:69-76`, `PipelineRun.php:39`; `packages/ui/src/components/topbar/DataStatusPill.vue:64` |

**What does change:** marts read against today's date age. Customer RFM covers the last 12 months
(`mart_customer_rfm.sql:85-86`), so it empties a year after 3's last order; churn counts a Member with no visit for over
60 days as churned (`mart_daily_customer_churn.sql:89`). Dev's newest `raw_hh_eios` order is 2026-10-23; staging's was
not read. Staging already gets new orders only when someone runs the stand-in's `orders`, so this is not new.

Had 3 stayed in the list, its `full_sync` would fail every night once the container is gone. The batch build would still
run, as its own run.

## To find out: what Tenant 3's user sees on the Sync button

The button still shows and can be pressed. A click queues a run (202); it spins; the runner refuses the run at its next
turn (every 5 s when idle, and at its heartbeats during a run: `service.py:216`, `270`), failing it with "Tenant 3 is not installed here
(PIPELINE_TENANTS)." (`runner/service.py:160-161`, `183`; `runner/runs.py`, `refuse`). The page polls every 2 s, stops
spinning and shows the toast **"Unable to refresh the data. The figures shown are from the last update."**
(`packages/ui/src/lib/data-sync.ts:173-175`, `useDataSync.ts:21-22`). The reason isn't shown: `PipelineRun::toClient`
(`83-90`) sends the id, status and step only. The figures stay. No code changed: no requirement fails without it.

## Tests

- `docker compose config --quiet`, env file without the key: exit 0. Control, the file before this slice: exit 1,
  `HH_EIOS_SA_PASSWORD is missing a value`. Dev's compose file unchanged; its profile still has `hh-eios`.
- `bash -n`: the new section's 13 `sh` blocks pass, indentation kept; no heredocs, no continued lines.
- No pipeline test reads the compose file or `.env.example`. Ran those on the touched modules and the runner's settings
  that open no Postgres: 37 passed. The rest of `test_runner.py` was not run: it writes to test databases.
- The runner with `PIPELINE_TENANTS=1,2,9001` refuses a Sync of 3 (exit 2).
- Step 6's query ran read-only on dev: 36 tables, 106,360 orders.

## Left for others

- 8e names the Registry entry `hungry-house`; step 1's check uses that name.
- 8f rewrites Demo Tenants: step 6 there now says to list every Tenant but 3.
