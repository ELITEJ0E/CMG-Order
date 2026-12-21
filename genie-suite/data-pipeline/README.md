# data-pipeline

The data pipeline: dlt loads each Tenant's sources (EIOS, MP API, MP DB, Genie POS) into its warehouse, and the CDP's own tables into the CDP's; dbt builds each product's marts, a project each (`dbt/dashboard`, `dbt/cdp`) with a shared macro package (`dbt/shared`, [dbt/README.md](dbt/README.md)); the runner (`runner/`) runs every load and build, from requests in each warehouse's run queue (schema `pipeline`). Each job signs in as a login of its own ([ADR-044](../docs/adr/044-one-database-login-per-job.md); the scripts are in `infra/postgres/`).

- [CLI](#cli) and [Ingestion runs](#ingestion-runs): dlt by hand.
- [Warehouses and placement](#warehouses-and-placement): where each Tenant's data lives.
- [The runner](#the-runner-runner): what runs every load and build, and when.
- [Sync](#sync-one-tenant-end-to-end), [Batch build](#batch-build-nightly-one-warehouse) and [The CDP's build](#the-cdps-build-raw_cdp-and-schema-cdp-in-genie_cdp_warehouse): the runs.
- [Local destination](#local-destination-dockerized-postgres): the dev warehouse.

## CLI

Plain open-source `dlt` (no dlthub), so the [official CLI docs](https://dlthub.com/docs/reference/command-line-interface) apply. Local pipeline state lives in `~/.dlt/pipelines`; dlt restores it from the warehouse when it is missing.

| Intent | Command |
|---|---|
| List pipelines | `uv run dlt pipeline --list-pipelines` |
| Pipeline status / pending packages | `uv run dlt pipeline hh_eios_hh info` |
| Last run trace | `uv run dlt pipeline hh_eios_hh trace` |
| Inspect a load package | `uv run dlt pipeline hh_eios_hh load-package [load_id]` |
| Failed jobs | `uv run dlt pipeline hh_eios_hh failed-jobs` |
| Drop pending packages | `uv run dlt pipeline hh_eios_hh drop-pending-packages` |

A Tenant's source is the pipeline `<tenant>_<source>`: `hh_eios_hh`, `mk_eios`, `mk_mp_api` (below, "Warehouses and placement").

There is **no** `… pipeline load` subcommand. To retry a pending / partially loaded package after Postgres is healthy again, re-run the pipeline script (dlt loads pending packages before new extract) or call `pipeline.load()` from Python. Do **not** `drop-pending-packages` until you have retried or accepted destination inconsistency.

## Ingestion runs

Primary entrypoint is `tenant_pipeline.py` (`--tenant` and `--source` required):

```bash
uv run python tenant_pipeline.py --tenant mk --source eios
uv run python tenant_pipeline.py --tenant hh --source eios_hh
uv run python tenant_pipeline.py --tenant mk --source mp_api
uv run python tenant_pipeline.py --tenant mk --source mp_db
uv run python tenant_pipeline.py --tenant kopitiam --source genie
uv run python tenant_pipeline.py --tenant mk --source eios \
  --backfill-start 2026-01-01 \
  --backfill-end 2026-05-01
uv run python tenant_pipeline.py --tenant hh --source eios_hh \
  --only-tables txn_order mst_customer
```

`eios_hh` table filters (`--only-tables` / `--skip-tables`) are mutually exclusive. Unlisted destination tables are left as-is.

**`genie`** (Genie POS, `genie/`) lands a Tenant's sales in its own `raw_<slug>_genie` as ADR-007 documents (the document key, the lineage, `payload jsonb`, merged by key): `orders` (`pos_order_id`, and `business_date` for the speed layer's raw index; the CDP's `OrderCompleted` order without `member`, plus `placed_at` and `voided_at`, money in sen), `refunds` (`pos_order_id` and `refund_id`, with the refund's own `business_date`), `outlets` (`outlet_id`), `categories` and `items`. A Tenant whose `[sources.genie]` names no `demo_directory` is read from the POS's read API (`genie/pos_api.py`; apps/pos's `/api/pipeline/v1`, its contract in `apps/pos/resources/contracts/pipeline/`): every sold and voided order, each refund of lines, and the outlets and menu, built by the POS with the code that builds the CDP's events, with no personal data. Its settings are the POS's, global (one Keycloak client, `data-pipeline`, for every Tenant, naming the Tenant in `Genie-Tenant-Id`: ADR-044): `[sources.genie.pos]` `base_url` and `token_url` in `.dlt/config.toml`, `client_id` and `client_secret` in `.dlt/secrets.toml` (`bin/setup` writes the dev secret), or `SOURCES__GENIE__POS__*`; a missing one fails before anything loads. Orders and refunds are read per outlet after a cursor the POS gives (the outlet's change numbers, exact, with no lookback), kept in dlt's state of the `orders` and `refunds` resources, so each load adds what the POS wrote since the last one, and an order written again (a refund, a payment paid back, a member linked) replaces its row with its higher `order_version`; a failed load keeps the cursors it started with. The outlets and the menu are read whole each time. A Sync reads `outlets`, `orders`, `items`, `categories` and `refunds` (the speed layer's lines take their code and category from the menu, and an order's refunds come off its net sales); the nightly (`--all-tables`) all five. A backfill (`--incremental-start`, any date) reads everything again, as the cursors are change numbers, not dates. A Tenant that loses the POS (403 `pos_not_entitled`) fails its load until its `[sources.genie]` is removed. A Demo Tenant's files are read instead where its file names them (`demo_directory`, `genie/demo.py`: it checks the manifest's format and every file's sha256, and names the `tenant-generator generate` command when one is wrong): its outlets and orders only, with IDs as the CDP's (`genie/ids.py`); a Demo keeps no cursor, each load reads the whole Demo and merges it by key. The Dashboard's genie staging reads every `raw_%_genie` schema the transform can read (`dbt/dashboard/macros/genie_raw.sql`), so a new schema needs `infra/postgres/grants/warehouse.sql` (or its grants) before its first build, or its rows are quietly missing; it reads `orders` (their lines too, of orders not voided), `outlets`, `items`, `categories` and `refunds`; a void counts at its bill, and a refund comes off its order's own business day (an order whose refunds reach what it collected is `refunded`, which still counts in sales; Net Sales never goes below nothing for one order).

Compatibility aliases inject `--source` for you (still require `--tenant`):

```bash
uv run python eios_pipeline.py --tenant mk
uv run python eios_hh_pipeline.py --tenant hh
uv run python mp_api_pipeline.py --tenant mk
uv run python mp_db_pipeline.py --tenant mk
```

Each loads as the pipeline `<tenant>_<source>` (`mk_eios`, `hh_eios_hh`, `mk_mp_api`, `mk_mp_db`) into the Tenant's warehouse. The mock generators keep their own names (`<tenant>_eios_mock`, `<tenant>_mp_api_mock`) and seed the Tenant's warehouse too (`--warehouse` for another).

## Warehouses and placement

Each warehouse database has a name, and every tool reaches it by that name, so none holds another's credentials. A pooled warehouse holds many Tenants, each row keyed by `tenant_id`; a silo (`silo_mk`) is for a Tenant that outgrows its pool. A dbt run builds one warehouse, never one Tenant.

| Name | Database | What |
|---|---|---|
| `pool_1` | `genie_analytics` | The Dashboard's first pool: every Tenant today |
| `cdp_warehouse` | `genie_cdp_warehouse` | The CDP's own warehouse (below): not a Tenant's, and not a Dashboard warehouse |

A Tenant's file names its warehouse:

```toml
[tenant]
tenant_id = 3
warehouse = "pool_1"
```

| Tool | How it resolves `pool_1` |
|---|---|
| dlt | A named destination, `dlt.destinations.postgres(destination_name="pool_1")` (`ingestion/destination.py`), which reads `[destination.pool_1.credentials]` in `.dlt/secrets.toml` or `DESTINATION__POOL_1__CREDENTIALS__*` |
| dbt | A target of the `dashboard` profile (`dbt/profiles.yml`), with its settings in `DBT_POOL_1_*` (`dbt/.env` or the environment). The runner passes `--target pool_1`, and `--target-path` and `--log-path` under `target/pool_1` and `logs/pool_1`, so builds of two warehouses never share dbt's files |
| The runner | The warehouse's run queue, schema `pipeline` in that database, where it signs in with the dbt target's settings (`runner/warehouses.py`). It reads the Tenants' files at its start. No credentials in any table |
| The Dashboard | Its connection `warehouse_pool_1`, from `WAREHOUSES=pool_1` and `WAREHOUSE_POOL_1_*` (`apps/dashboard/.env.example`). It reads the Tenants' files too (`TenantFilePlacements`; its image carries them). A Tenant's queries, and its Syncs, go to the connection its file names, and a Tenant with no file fails |

**The Tenants' files are checked before anything loads**, all of them, whichever Tenant runs (`ingestion/tenant_config.py`, `read_tenants`). A warehouse that isn't a target of dbt's `dashboard` profile, a file with no `warehouse`, a Tenant ID in two files, or two Tenants loading into the same dataset of one warehouse stops the load, the runner's start and its nightly, with every problem listed.

**Pipeline names never hold the warehouse.** dlt keeps a pipeline's state (its incremental cursors) in the raw dataset as well as on disk, so a Tenant whose raw dataset is copied to another warehouse carries on from the same cursors there. Until 2026-11-27 the names were per source (`eios_pipeline` for every EIOS Tenant, `eios_hh_pipeline`, `mp_api_pipeline`, `mp_db_pipeline`; `LEGACY_PIPELINE_NAMES` in `ingestion/destination.py`). The first load under a Tenant's own name copies the old name's newest completed state in that dataset to the new name, once, so it carries on from the old cursors instead of loading from the start (`carry_over_state`, which logs `carried dlt state over from pipeline …`). The copy can be removed once every warehouse has loaded each Tenant's sources under the new names (`docs/plans/data-pipeline/README.md`, "Follow-ups").

**Two Tenants of one source type in a warehouse** (MK's `raw_mk_eios` and SB's `raw_sb_eios_mock`, both `eios`) both load, but the Dashboard's dbt project reads one raw schema per source type (`eios_raw_schema`), so only one reaches the marts. The runner logs a warning for each such pair at its start. Not solved yet (`docs/plans/data-pipeline/README.md`, "Follow-ups"). `genie` is the exception: its staging reads every Tenant's `raw_%_genie`. Each `data_source_id` is used once across the files, since every key leads with it (ADR-004).

**A new warehouse**: create the database, run `infra/postgres/grants/warehouse.sql -v product=dashboard` on it, then add its name in each place: `[destination.<name>.credentials]`, a target in the `dashboard` profile with `DBT_<NAME>_*` (the runner signs in to its run queue with it, and migrates the queue at its next start), and `WAREHOUSES` with `WAREHOUSE_<NAME>_*` for the Dashboard. A Tenant moves when its file names the new warehouse and its raw dataset is copied there with dlt's tables; there is no runbook for that yet ("Follow-ups").

## The runner (`runner/`)

The pipeline's own service runs every load and build. Each warehouse holds its own run queue, schema `pipeline`, which its transform owns: anyone who wants a load or a build inserts a run request into `pipeline.runs` in the warehouse it is for (a Tenant's, by its file; the CDP's). A run's warehouse is the database it is in. The runner signs in to each warehouse it serves as its transform (the dbt target's settings), claims the requests one at a time, the oldest across the warehouses first, runs each with the steps below, and records its progress there. The Dashboard's Sync button is one requester, and the runner's own nightly trigger and its rebuild on deploy are others. Nothing else starts a load or a build.

```bash
uv run python -m runner                                   # serve: migrate each queue, queue a deploy's rebuilds, then run queued runs until stopped
uv run python -m runner migrate                           # apply runner/migrations/ in each warehouse served, then exit
uv run python -m runner request dashboard sync --tenant-id 3 --wait            # in Tenant 3's warehouse
uv run python -m runner request dashboard batch_build --warehouse pool_1 --wait
uv run python -m runner request cdp build --wait          # --wait: exit 1 if the run failed, 3 if only its Demo data tests did
uv run python -m runner request cdp reset_tenant --tenant-id 9001 --dry-run   # print what a reset would run; queue nothing
uv run python -m runner status --limit 5                  # the latest runs across the warehouses, one JSON line each
```

`bin/dev` starts the runner with the Dashboard. Staging runs it as the `runner` service, built from this folder's `Dockerfile` (entry point `python -m runner`). Settings come from the environment and, in dev, from `.env` (`bin/setup` copies `.env.example`). `runner/settings.py` lists them all. These are the ones that matter:

| Setting | |
|---|---|
| `DBT_<NAME>_*` | Each warehouse's dbt target (`dbt/profiles.yml`, `dbt/.env`), which the runner also signs in to the warehouse's run queue with, as its transform. No settings of its own for that. |
| `PIPELINE_PRODUCTS` | The installed products: `dashboard`, `cdp` or both. A run for any other product is refused (failed with a reason), so a CDP-only install needs no Dashboard. |
| `PIPELINE_TENANTS` | The installed Tenants' IDs. Empty means every `tenants/*.toml`. A Sync of any other Tenant is refused. The nightly loads these Tenants, and the Dashboard's warehouses served are theirs. |
| `PIPELINE_NIGHTLY_AT` | When the nightly is queued, as `HH:MM` in `PIPELINE_TIMEZONE` (Kuala Lumpur). Empty, as in dev, means no nightly. |
| `PIPELINE_REBUILD_ON_DEPLOY` | The installed products whose build a start queues when their fingerprint changed (below). Staging sets `cdp`; empty, as in dev, means none. |
| `PIPELINE_TIMEOUTS` | A run's time limit. It is 1800 s for every kind unless set, for example `full_sync=3600,batch_build=5400`. |

**Kinds of run** (`runner/work.py`):

| Product | Kind | Tenant | Warehouse | Steps | Asked by |
|---|---|---|---|---|---|
| `dashboard` | `sync` | yes | the Tenant's | `ingest:<source>` for each source, then `transform` (see "Sync" below) | the Dashboard's Sync button |
| `dashboard` | `full_sync` | yes | the Tenant's | the same, reading every table | the nightly |
| `dashboard` | `batch_build` | no | named (`--warehouse`) | `build`: the batch build of that warehouse (below); then `demo data`: the Demo data tests | the nightly, one per warehouse with Tenants |
| `dashboard` | `reset_tenant` | a Demo Tenant (9001 and up) | the Tenant's | `delete`: the Demo Tenant's rows in every `core`, `marts` and `staging` table with a `tenant_id`, and its finished runs, in one transaction as `dashboard_transform`; `raw`: drops its raw datasets and their `_staging`, as `dashboard_raw_loader`; `dlt state`: dlt's local folder for its pipelines. `--dry-run` prints them | `bin/demo-tenant reset` |
| `cdp` | `build` | no | `cdp_warehouse` | `load` (`raw_cdp`), `build` (the CDP's marts, below), then `demo data`: the Demo data tests. Fails without CDP credentials. | the nightly, a deploy that changed its fingerprint, and the CDP's Sync Now |
| `cdp` | `reset_tenant` | a Demo Tenant (9001 and up) | `cdp_warehouse`, wherever the Tenant's file puts it | `delete`: the Demo Tenant's rows in the `raw_cdp` tables the CDP's own reset empties (`CDP_RESET_TABLES` in `cdp/source.py`: Members, their consents, POS Orders with their lines and payments, Segment memberships) and in dlt's `raw_cdp_staging` twin of each; a table not loaded yet is skipped, in one transaction as `cdp_raw_loader`; then `build` (the CDP's marts). No load. `--dry-run` prints the deletes | `bin/demo-tenant reset` |

**Resets touch Demo Tenants only.** A `reset_tenant` names a Tenant, and only one from 9001 up, the IDs the Demo Tenant Registry keeps for Demo Tenants (`tools/tenant-generator/`). The queue's table checks it (`runs_reset_demo_tenant`, `0003_reset_tenant`), since the apps' readers may insert any run; `request` refuses it, and so do the runner, when it picks the run up, and the reset's own work.

**A Dashboard reset** (`dashboard reset_tenant`) empties a Demo Tenant from its warehouse in three steps. `delete`, signed in as the transform, deletes in one transaction the Tenant's rows from every table with a `tenant_id` in `core`, `marts` and `staging` (found when it runs; views follow their tables, partitions their partitioned table), then its finished runs; `raw`, signed in as the loader, drops its raw datasets and their `_staging` twins (dlt's state tables with them) in another; `dlt state` removes dlt's local folder for each of its pipelines (`<slug>_genie`, under `$DLT_DATA_DIR/pipelines` on staging). Two transactions, since neither login may write the other's schemas (ADR-044). Each step is safe to run again, so a reset that failed part-way is finished by requesting it again. It refuses a Tenant whose file has any source but `genie`, so no Tenant with a real source is reset whatever its ID, and refuses while another run of the Tenant is queued or running in that warehouse, or when the transform can't delete from one of those tables (one a superuser's dbt build left owned by `postgres`, say): it finds them in `pg_catalog`, which lists every table whatever the login's privileges, and names each with its owner and the `alter table … owner to` that fixes it, rather than report success with the Tenant's rows left there. The genie staging is ephemeral, so dropping one Tenant's raw dataset leaves the other Tenants' models alone.

**`request … --dry-run`** prints the statements the kind's work would run, and queues nothing. Only a kind with a plan offers it (`PLANS` in `runner/work.py`); the others refuse it. The plan reads the warehouse, signed in as its transform, in a read-only transaction, so it can find the tables it would touch and can't change one.

**The nightly.** At `PIPELINE_NIGHTLY_AT` the runner queues, in each warehouse it serves:
- a Dashboard warehouse: a `full_sync` per installed Tenant there, in ID order, then its `batch_build`;
- the CDP's: a `build`.

Runs go one at a time, oldest first, so a warehouse's batch build follows its Tenants' loads. Each night is queued once per warehouse, by one runner (that warehouse's `pipeline.nightlies`). A runner that was down at the nightly's time queues the night if it comes back within 3 hours, and skips it after that.

**Rebuild on deploy** (`runner/deploy.py`). A deploy recreates the runner, and at each start it computes each product's fingerprint (`runner/fingerprint.py`): a sha256 of the files the product's build is made from, by their paths relative to this folder and their contents, so the same files give the same fingerprint on any host and in any checkout.

| Product | Hashed |
|---|---|
| `dashboard` | `dbt/dashboard/`, `dbt/shared/`, `ingestion/`, `eios/`, `eios_hh/`, `mp_api/`, `mp_db/`, `genie/`, `sync/run.py`, `sync/transform.py`, `uv.lock` |
| `cdp` | `dbt/cdp/`, `dbt/shared/`, `cdp/`, `ingestion/loader.py`, `sync/cdp.py`, `uv.lock` |

A dbt project's folder includes its `package-lock.yml`. Not hashed: what dbt writes at a project's top (`target/`, `logs/`, `dbt_packages/`), caches (`__pycache__/`, `*.pyc`, `.DS_Store`), `dbt/profiles.yml`, `.env` and `.dlt/` (where to connect, not what to build), `tenants/`, the runner and the tests. The runner's image holds the very files its runs use (`Dockerfile`: `COPY . ./`), so the runner hashes those at its start rather than a value baked in at build time, which could drift from them; a missing input stops the start.

Each run records the fingerprint it ran with (`pipeline.runs.fingerprint`, set by the run's process when it starts). For each product in `PIPELINE_REBUILD_ON_DEPLOY` whose fingerprint differs from the one its last successful build ran with (or that has none), the start requests a build (`requested_by` `deploy`): `build` for the CDP, in `cdp_warehouse`, and for the Dashboard a `batch_build` in each Dashboard warehouse served whose last successful build there ran with another fingerprint (each warehouse's own runs). The request merges like any other, so it joins a build already queued or running. Staging rebuilds the CDP only: the Dashboard's marts are incremental, so a batch build wouldn't rebuild them. A build that fails is requested again at the next start, not before.

**The queue's rules.**
- *Duplicates merge.* The same product, kind and Tenant is queued or running in a warehouse at most once (index `runs_one_active_request`), so a second request joins the first. The Dashboard's Sync also follows a Tenant's nightly `full_sync` instead of queuing beside it.
- *One run at a time per warehouse* (index `runs_one_running`): a Tenant's Sync waits for its warehouse's batch build, and two warehouses' builds may run at once, on two runners. One runner runs one run at a time across all its warehouses; one warehouse it can't reach is skipped until it can, and the others carry on. Runs are claimed with `select … for update skip locked`, so two runners never take the same run.
- *Each run in its own process* (`python -m runner.child`, in its own process group).
  - The runner keeps the run's heartbeat while the process lives.
  - Past the run's timeout, it stops the process and fails the run.
  - If a run's heartbeat stops for 2 minutes (its runner died), the next runner to look fails it.
  - Stopping the runner fails the run in progress, which is not retried.
- *A queued run is given up* after 6 hours (`PIPELINE_MAX_WAIT_SECONDS`), so a request made while no runner was up does not run a day later.

**`pipeline.runs`** (`runner/migrations/`, applied by `python -m runner migrate` and at every start) has these columns:
- What to run and who asked: `product`, `kind`, `tenant_id`, `requested_by` (`dashboard`, `nightly`, `deploy` or `cli`) and `requested_by_user`.
- Progress: `status` (`queued`, `running`, `succeeded` or `failed`), `steps` (each step's status and times, as JSON), `step` (the step running, or the one the run failed at) and `error`.
- The runner's own: `runner`, `timeout_seconds`, `fingerprint` (the product's, which the run ran with), `requested_at`, `started_at`, `heartbeat_at` and `finished_at`.

The table holds no credentials: a run is in its warehouse, and each step reaches it through the pipeline's own settings. The runner refuses (fails, with the reason as its error) a run for a product not installed, in a warehouse of the other product, for a Tenant not installed, for a Dashboard Tenant whose file names another warehouse (one that moved since it was queued: queue it again), or a reset of a Tenant below 9001. A CDP run's Tenant is in `cdp_warehouse` whatever its file names.

A new migration is a new numbered file in `runner/migrations/`, applied in every warehouse. The Dashboard's tests apply the same files.

**Logins** (`infra/postgres/`). No login of the pipeline's own:
- The runner signs in to each warehouse as its transform (`dashboard_transform`, `cdp_transform`), which owns `pipeline` there (`grants/warehouse.sql` makes the schema the transform's; dbt never touches it).
- The Dashboard queues and reads runs over its warehouse connection, as `dashboard_reader`: it can read `runs`, and insert a request that names only `product`, `kind`, `tenant_id`, `requested_by` and `requested_by_user` (in a read-write transaction it opens for that, the login being read-only by default), and nothing else. The CDP does the same in its warehouse as `cdp_reader`, to queue its build from the top bar's Sync Now (`App\Warehouse\WarehouseSync`). Their grants are in `grants/warehouse.sql`, and again in the migrations (`0001_runs`, `0002_cdp_reader_queues_builds`). No other reader sees `pipeline`.

## Sync (one Tenant, end to end)

The runner's `dashboard sync` and `full_sync` run this (ADR-003). By hand:

```bash
uv run python -m sync --tenant-id 3
```

It ingests every source in that Tenant's `tenants/<slug>.toml`, in file order, into the Tenant's warehouse, then refreshes the speed layer there (`dbt run --target <warehouse> -s tag:speed`: today's figures, the Open Days of every Tenant in that warehouse). Each ingest reads only the tables the speed layer needs (`SPEED_LAYER_TABLES` in `ingestion/run.py`; for `eios_hh`, the `speed_layer=True` tables in `eios_hh/source.py`); a source without that list is ingested in full. `--all-tables` ingests every table: the nightly Sync, which feeds the batch build. `tests/test_speed_layer_tables.py` fails if a `tag:speed` model reads a raw table a Sync skips. Each ingest then makes the raw indexes the speed models read by, as the loader, which owns the tables (`ingestion/raw_indexes.py`; `raw_indexes=` on a table in `eios/source.py`, `eios_hh/source.py` or `genie/source.py`, `meta.raw_indexes` on the model (`genie.<table>.<index>` for genie, whose schemas are discovered), `tests/test_raw_indexes.py`), so a fresh load has them before its first transform. A Sync never builds the CDP's models: they are another dbt project (`dbt/cdp`, [dbt/README.md](dbt/README.md)), which no Dashboard model can read. It stops at the first failed step. The process exits with 0 when every step finished and 1 when a step failed.

stdout carries only JSON lines, one per event. Logs from dlt and dbt go to stderr.

```json
{"event": "step_started", "step": "ingest:eios_hh"}
{"event": "step_finished", "step": "ingest:eios_hh"}
{"event": "step_started", "step": "transform"}
{"event": "failed", "step": "transform", "error": "TransformFailed: ..."}
```

Steps are `ingest:<source>`, then `transform`. A failure before the first step, such as an unknown Tenant or an unsupported source, reports step `plan`. The runner records the same steps on the run.

To demo Sync with new orders for HH without writing to the shared POS, use the local stand-in: [docs/HH_EIOS_STANDIN.md](docs/HH_EIOS_STANDIN.md).

## Batch build (nightly, one warehouse)

```bash
uv run python -m runner request dashboard batch_build --warehouse pool_1 --wait
```

The runner's `dashboard batch_build` closes the business days that ended, in one warehouse. The nightly queues one per warehouse with Tenants, after the Tenants' loads. It runs `dbt build --target <warehouse>` over the Dashboard's batch layer (`dbt/dashboard`): every model and test except `batch_watermark` and what reads it (`--exclude batch_watermark+`). Only if that passed does it build the watermark, the speed layer and the serving views, with their tests (`--select batch_watermark+`; `sync.transform.build_batch_layer`). A failure in the batch layer leaves the watermark where it was. Nothing in the first build reads the watermark, so a new warehouse, which has none, builds the same way. ADR-003 ("Batch and speed layers") has the model layout. The CDP's build is a run of its own, `cdp build` (below).

### The Demo data tests (step `demo data`)

The build leaves out the tests tagged `demo` (`dbt/*/tests/demo/`, `--exclude ... tag:demo` in both of its builds). The run's last step, `demo data`, runs them after the watermark moved (`dbt test --select tag:demo`, `sync.transform.check_demo_data`); the CDP's `cdp build` does the same after its marts (`sync.cdp.check_cdp_demo_data`). Each checks every Demo Tenant found in the warehouse's raw data (ID 9001 and up, `shared.first_demo_tenant_id()`), so with none they pass: its raw orders against the marts per business date (orders and net sales; the CDP's orders and gross sales), and that it has orders on the last Closed Day (yesterday; the CDP's as-of date). A failure fails the run at `demo data`, its error naming each Demo Tenant and what is wrong, and for one that is behind, the command that extends it (`bin/demo-tenant up <name>`). The real Tenants' days closed anyway: **a run that failed at `demo data` built its data** (`runner/work.py`, `BUILT_ITS_DATA`), and `request --wait` exits 3 for it (0 a success, 1 any other failure; `EXIT_DEMO_DATA_FAILED`), and what reads runs follows that rule (the redeploy rebuild, `runner/deploy.py`; the CDP's Sync Now pill). See them by hand, as the transform: `dbt test --select tag:demo` and `dbt show --select <test>` in `dbt/dashboard` or `dbt/cdp`.

`sync.transform.build_warehouse(warehouse, extra_args)` runs `dbt build` over the Dashboard's project in that warehouse with any other arguments, such as `--full-refresh --select ...`.

## The CDP's build (`raw_cdp` and schema `cdp`, in `genie_cdp_warehouse`)

The CDP's Segments read member facts that dbt builds from the CDP's own Members and POS Orders (CDP slice 8a; ADR-003, "The CDP's step"). They live in the CDP's own warehouse, `genie_cdp_warehouse`, on the same Postgres as the Dashboard's `genie_analytics` but sharing nothing with it: dlt loads it through the named destination `cdp_warehouse` (`[destination.cdp_warehouse.credentials]`, as `cdp_raw_loader`), and dbt builds it through the `cdp` profile's target of the same name (`dbt/profiles.yml`, `DBT_CDP_WAREHOUSE_*` in `dbt/.env`, as `cdp_transform`). The runner's `cdp build` loads `raw_cdp` (step `load`), builds the marts (step `build`), then runs the Demo data tests (step `demo data`, above). The nightly queues it. Run it through the runner, or alone without one:

```bash
uv run python -m runner request cdp build --wait
uv run python -m sync.cdp
```

- **Source** (`cdp/`): one dlt load for every CDP Tenant into `raw_cdp` (pipeline `cdp_pipeline`): `members`, `member_consents`, `pos_orders`, `pos_order_lines` (each line's item, category, combo and quantity, no prices, with its order's version: a new version's lines replace the order's in the CDP, here they add rows with new ids, and dbt keeps the current version's; CDP hi-fi group A, A4), `pos_order_payments` (each payment's method and amount, never its provider or voucher reservation, versioned as the lines are: a Member's Preferred Payment, CDP v1.1 gaps W6), `point_entries`, `member_tier_changes`, `member_app_days` (the days a Member used the mobile app or the mini program, CDP HITL 14) and the open `point_lots` (replaced at each load) from `genie_cdp_customer`, and the Segment membership history, `segment_runs` and `segment_memberships` (CDP slice 8c), from `genie_cdp`. For Campaign Results (CDP slices 11 and 13g): `offer_issues` (what each Campaign Broadcast or Automation run offered, a Voucher or points for a complete profile, and on what terms; it was `voucher_issues`), `member_vouchers`, `offer_members` (whom a points offer reached; it has no `id`, so it merges on its issue and Member, with the issue's id as its cursor), Voucher `reservations` (with `returned_at`, set when a void or full refund gave the copy back, slice 06b), `sms_messages` and `sms_deliveries` from `genie_cdp_customer`, and for push (CDP slice 9c) `push_devices` (without the token or the app's device ID: only whether a Member has an active phone), `push_messages` and `push_deliveries` (tests left out, as for SMS), and `broadcasts`, `automation_runs` and `cost_settings` (each Tenant's food cost %) from `genie_cdp`. `point_entries` carry the Offer Issue that gave a `profile` entry. Members carry `profile_complete`, a column the Customer API's database computes from the profile's fields (slice 13g, D20), so the warehouse never reads the fields. Every column loads as nullable, so a `NOT NULL` column the CDP adds to a table already loaded still loads. Both databases land in the one `raw_cdp` on purpose: they are one product, and the CDP's facts join them (Campaign ROI joins `genie_cdp`'s audiences to the Customer API's deliveries, Vouchers and orders), so the join happens here and never in the CDP's code (ADR-025). Every column is listed in `cdp/source.py`, and `tests/test_cdp_source.py` fails if a personal column (names, phone, email, gender, notes) is listed (ADR-022). The CDP is not a Dashboard data source, so it has no `tenants/<slug>.toml` entry.
- **Loading a table in full again:** a table loads by a cursor, so a column added to or renamed in rows the cursor has passed never reaches them. Raise the table's `reload` in `cdp/source.py`: its resource is renamed (`members__reload_1`), so the next load starts a new cursor and merges every row into the same table, once. Slice 13g set `reload=1` on `members` (`profile_complete`), `member_vouchers` and `broadcasts` (`voucher_issue_id` became `offer_issue_id`; the old column stays in `raw_cdp`, null after the reload, and nothing reads it). Slice 06b set it on `reservations` (`returned_at`), so the column exists before `stg_cdp__voucher_uses` reads it.
- **The retired `raw_cdp.voucher_issues`** (slice 13g): `offer_issues` loads every issue afresh, and nothing reads the old table. In a warehouse built before 13g, after the first build with 13g, drop the old staging view, then the table with its dlt state: `drop view staging.stg_cdp__voucher_issues` (on the warehouse), then `uv run dlt --yes pipeline cdp_pipeline drop voucher_issues`. Left in place, they do no harm.
- **Credentials:** `[sources.cdp.customer.credentials]` and `[sources.cdp.cdp.credentials]` in `.dlt/secrets.toml` (see `secrets.toml.example`), both signed in as `cdp_source_reader` (it was `cdp_loader`), which can read the listed columns only. With neither, `cdp build` fails at `load`, and `python -m sync.cdp` skips the step. With only one, both fail.
- **Models** (the CDP's dbt project, `dbt/cdp/`): staging and intermediate views in `staging`, and tables in schema `cdp`, rebuilt in full as of the last Closed Day. A Visit's `collected` is what the order collected less what was refunded (CDP slice 15), so both marts' spend is net of refunds. `cdp_member_daily` (per Member, day, outlet, channel, order type and Day Part: Breakfast from 07:00, Lunch from 11:00, Tea from 15:00, Evening (`dinner`) from 17:00 and Late night (`supper`) from 21:00 to 07:00, in `business_timezone()`; macro `cdp_day_part`, CDP slice 12c, on prototype v1.1's hours since CDP v1.1 gaps W7b; with `gross_sales`, ADR-039, which Member Contribution sums by tier, and `voucher_visits`, the Visits a Voucher paid for as a discount or as cash, Ordering Habits' Discount Reliance), Ordering Habits' `cdp_member_orders_hourly` (Members' orders per day, outlet and hour of completion in `business_timezone()`), `cdp_member_order_gaps` (each Member's order, with the days since their order before it, 0 on the same day: the Median Visit Cadence counts orders, as the prototype does) and `cdp_order_items` (the items on each Member's order, one row per item and combo, no Member IDs), `cdp_member_profile` (with tier, points balance, `profile_complete`, since slice 9c `consent_push` and `push_device`, an active phone when the warehouse loaded, and since CDP v1.1 gaps W6 `main_payment`, the method that paid most of each Visit, most often over 364 days), `cdp_reachable_daily` (CDP v1.1 gaps W6, the Reachable Members page: per Tenant, day and combination of broadcast channels, `sms`, `whatsapp` and `push`, the Members with marketing consent on just those, replayed from the consent history), `cdp_member_points_daily` (per Member and day: points earned, redeemed, expired and adjusted, which sum to the change in their points, so a tier's points are followed from it, CDP HITL 3 group C), `cdp_member_points_expiring` (as of the load), `cdp_campaign_orders` and `cdp_campaign_results` (CDP slice 11: the orders credited to a Campaign's Broadcast or an Automation run, never through a copy a void or full refund gave back (slice 06b), and each one's sales (since CDP HITL 93 before the Voucher discount, which is a cost of its own), food cost, gross profit (sales less the discount and the food cost) and SMS cost, a results row per Broadcast and per run (CDP slice 10b); no Member IDs. An order that used copies from several outreach is credited once, to the one that went out last (ADR-034); since slice 13g, results add the offer, `members_reached`, and a profile offer's `already_complete`, `completed` and `points_given`; since slice 9c, `push_sent`, the Members a push reached), the customer analytics' `cdp_member_stages` (CDP slice 12a: each Member's Lifecycle Stage periods, replayed from their days visited in `int_cdp_visit_days`, an indexed table; since CDP v1.1 gaps W20a it merges `cdp_member_stage_spans`, the same spans before they are merged, each with the day visited it follows, `visited_on`, so a Member's days quiet on any day are that day less it: Recency's band drawer), `cdp_lifecycle_daily`, `cdp_stage_moves`, `cdp_join_cohorts` and `cdp_tenant_history` (each Tenant's first POS Order, where the analytics start), `cdp_orders_daily` (CDP hi-fi Member Trends and Member Contribution: per Tenant, day, outlet, channel and order type, the POS Orders not voided and the Members' orders of them, and the Gross Sales of each, ADR-039), the loyalty analytics' `cdp_points_daily` (CDP slice 12b: per Tenant and day with points entries, the points earned, spent, expired and adjusted, and the running outstanding, which data tests hold to the profiles' balances and to the day's columns; earned counts a profile offer's `profile` entries and a referral's `referral` entries (CDP D5: given, or taken back after a void or refund), here and in `cdp_member_points_daily`; spent, and the Member's redeemed, are net of `given_back` entries, the points a refund or void gave back, slice 06b), `cdp_points_channels_daily` (CDP v1.1 gaps W10, Loyalty Performance's figure pages: per Tenant, day and Order Channel, none for points not on an order, the points earned, and spent as cash off a bill or on a Reward's Voucher, told apart by the entry's `member_voucher_id`, with the cash uses; a data test holds them to `cdp_points_daily`), `cdp_tier_moves` (Members by day, from-tier, to-tier and reason), `cdp_member_tier_spans` (CDP v1.1 gaps W20a2: each Member's spans on a tier, from the tier changes, a day's last change giving its tier, so the span covering a day is their tier on it: Recency's band drawer; a data test holds the as-of date's to `cdp_member_profile.tier`) and `cdp_member_app_days` (the days each Member used the mobile app or the mini program, by app: the Acquisition Funnel's App Users, CDP HITL 14), and `cdp_refresh`, plus the staging views `stg_cdp__segment_runs` and `stg_cdp__segment_memberships`, which are empty until the first Segment run reaches `raw_cdp` (dlt creates a table only once it has rows; macro `cdp_optional_source`). The marts' contracts are enforced (`marts/_cdp__models.yml`): the CDP reads these columns, and its tests create the tables from that file, so renaming or retyping one means changing `apps/cdp` too. `dbt build` in `dbt/cdp` runs their unit and data tests. Set the var `cdp_as_of_date` to build as of another day. A Member anonymised in the CDP (`raw_cdp.members.deleted_at`, ADR-043: their personal data cleared from the row) stays in every mart, so figures do not change, flagged `anonymised` on `cdp_member_profile`; the CDP's Segments leave them out.
- **Logins** (`infra/postgres/`, at the repo root): `cdp_source_reader` reads the CDP's databases (`roles/cdp-postgres.sql`); `cdp_raw_loader` (dlt: owns `raw_cdp`, and with it dlt's state), `cdp_transform` (dbt: reads `raw_cdp`, owns `staging` and `cdp`) and `cdp_reader` (the CDP: reads `cdp` only, read-only with a 5-second statement timeout, set on the login) are in `roles/genie-postgres.sql`. Each password is passed as a psql variable. Their grants are in `grants/`: `cdp-customer.sql` and `cdp.sql` (`cdp_source_reader`'s columns on `genie_cdp_customer` and `genie_cdp`, in their schemas `cdp_customer` and `cdp_app`: ADR-038) and `warehouse.sql` with `-v product=cdp` (the CDP's warehouse: who owns each schema, the transform's reads of raw by the loader's default privileges, and `cdp_reader`'s `usage` on `cdp`; dbt grants `select` on each mart at each build, `dbt/README.md`). Run them as a superuser. `bin/setup` creates `genie_cdp_warehouse`, runs them all with dev passwords and adds the dev credentials to `.dlt/secrets.toml` and `dbt/.env`. By hand, from the repo root:

```bash
docker exec -i genie-postgres psql -U postgres -d postgres -1 -v ON_ERROR_STOP=1 -v cdp_source_reader_password=... < infra/postgres/roles/cdp-postgres.sql
docker exec -i genie-postgres psql -U postgres -d postgres -1 -v ON_ERROR_STOP=1 -v cdp_raw_loader_password=... -v cdp_transform_password=... -v cdp_reader_password=... < infra/postgres/roles/genie-postgres.sql
docker exec -i genie-postgres psql -U postgres -d genie_cdp_customer -1 -v ON_ERROR_STOP=1 < infra/postgres/grants/cdp-customer.sql
docker exec -i genie-postgres psql -U postgres -d genie_cdp -1 -v ON_ERROR_STOP=1 < infra/postgres/grants/cdp.sql
docker exec -i genie-postgres psql -U postgres -d genie_cdp_warehouse -1 -v ON_ERROR_STOP=1 -v product=cdp < infra/postgres/grants/warehouse.sql
```

## Local destination (dockerized Postgres)

Local warehouse is the Postgres service in `infra/docker/docker-compose.dev.yml` (`genie-postgres`). dlt loads into dataset schemas such as `raw_mk_eios` (MK / EIOS) in `genie_analytics` (warehouse `pool_1`: `[destination.pool_1.credentials]`), as `dashboard_raw_loader`, and dbt builds there as `dashboard_transform` (target `pool_1`, `DBT_POOL_1_*`). `bin/setup` renames the settings of a checkout from before (`[destination.postgres.credentials]`, `DBT_HOST` and the rest, the Dashboard's `ADB_*`); the CDP's load and build go to `genie_cdp_warehouse` (above). Credentials live only in `.dlt/secrets.toml` (see `secrets.toml.example`) and `dbt/.env` — not in this README. The logins, and where each read grant lives, are in `dbt/README.md` ("Warehouses and logins"). A `secrets.toml` from before may still sign in as `postgres`: it keeps working, but a table it makes is `postgres`'s, which the transform can't read, so run `bin/setup` again (or `warehouse.sql`) before a build as `dashboard_transform`.

Inspect data via the container, not a host-side `psql` install:

```bash
docker exec -it genie-postgres psql -d genie_analytics
```
