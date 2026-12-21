# Data orchestrator comparison for the Dashboard Sync button

**Status (2026-11-27):** history. Its recommendation, Baseline A (a Sync run owned by Laravel, a `pipeline-worker` service), was built and then replaced by the data pipeline's own runner, nearer to Baseline B: a Python service that runs requests queued in a Postgres table, each warehouse's `pipeline.runs` (`genie_pipeline` until 2026-11-30; ADR-003, "Sync"). Still current: the comparison of orchestrators, and §5's triggers for moving to one (Dagster first). Versions and prices are as of the date below.

Researched 2026-10-22. Each claim is tied to a version and a source in [Sources](#7-sources). "Unverified" means no primary source was found.

## 1. TL;DR

- **Recommendation: Baseline A, ADR-003 as written.** Laravel owns the Sync Run, the per-Tenant lock, the nightly schedule and both freshness facts. The Python steps run as subprocesses in a **new `pipeline-worker` compose service** (the PHP image plus uv and `data-pipeline/`) on its own long-timeout queue.
- Why: Laravel has to store the Sync Run state and freshness facts anyway, because the dashboard reads them and a failure must never show as zeros. Any orchestrator would add a second run-state store that Laravel must mirror, plus 1 to 4 services on a single host, for a two-step linear job across 3 Tenants with a daily freshness SLA.
- Next step up, when one of the triggers in §5 fires: **Dagster** (per-Tenant tag limits, dynamic partitions added over GraphQL, per-model dbt assets). Prefect is the lighter alternative. Kestra and Airflow fit worse. dltHub's runtime is out: it is SaaS-only and its licence limits use to dltHub Services.
- ADR-003 needed a revision: it said Laravel does not schedule ingestion, and that on-demand runs are dbt-only. Revised 2026-10-22 ("Sync" section).
- Side finding: the `dlthub` package this workspace depends on is commercial (EULA, licence required), but no pipeline code imports it. Decided 2026-10-22: dropped (§6).

## 2. Context

- Feature: an operator presses Sync. That runs dlt for the Tenant's sources, then `dbt build` for that Tenant. The icon spins until the marts are ready or a failure shows. The same thing runs nightly for each Tenant.
- Laravel needs to: start a run for one Tenant, get a run ID back, poll status and step (ingesting or transforming), and show last-updated.
- Existing decisions: [ADR-003](adr/003-dbt-refresh-orchestration.md) (the Tenant is the orchestration unit, `dbt build --vars target_tenant_id`, two freshness facts, Laravel scheduler and queue as orchestrator) and [ADR-002](adr/002-multi-tenant-warehouse-topology.md). None of ADR-003's checklist is built yet.
- Baseline pattern: `ImportCsvRun` plus `CsvImportDbtRunner` shell out to `uv run dbt run`, with a status state machine and the `useImportRun.ts` polling composable. It runs on the `csv-imports` database connection with `retry_after` 1200 and a job `$timeout` of 900.
- Staging constraint: `docker-compose.staging.yml` runs `queue:work --timeout=150`, and `apps/dashboard/Dockerfile` has no Python, uv or `data-pipeline/`. **Every option needs a new place for Python to run.**
- Code facts that apply to every option:
  - Tenant configs are files (`data-pipeline/tenants/*.toml`), so adding a Tenant is a code deploy unless that config moves to `genie.data_sources`.
  - dlt pipeline names are not Tenant-scoped. For example, `eios_pipeline` serves both `mk` and `sb` (`data-pipeline/eios/pipeline.py:139`).

Versions checked: dlt 1.31.0 (2026-10-07; this repo locks 1.28.1), dlthub 0.27.0, dlthub-client 0.27.9, dbt-core 1.11.11 (locked), Laravel 13.18.1 (locked), Procrastinate 3.10.0 (2026-09-23), Dagster 1.13.26 (2026-10-09), Airflow 3.3.2 (2026-09-17), Cosmos 1.15.1 (2026-08-04), Prefect 3.9.0 (2026-10-21), Kestra 2.0.7 (2026-10-20) [GH].

## 3. Comparison table

| Criterion | A: Laravel job shells out | B: Python worker (Procrastinate) | Dagster 1.13 OSS | Airflow 3.3 | Prefect 3.9 self-hosted | Kestra 2.0 OSS | dltHub runtime |
|---|---|---|---|---|---|---|---|
| Trigger → run ID | Laravel creates the `sync_runs` row; ID is local | SQL `procrastinate_defer_jobs_v1` returns job IDs [PR3] | GraphQL `launchRun` / `submit_job_execution` returns run ID [DG2][DG3] | `POST /api/v2/dags/{id}/dagRuns` returns a run with `dag_run_id` [AF1] | `POST /api/deployments/{id}/create_flow_run` returns a flow run [PF2] | `POST /api/v1/main/executions/{ns}/{id}` returns `id` [KS2][KS3] | `POST /api/v1/workspaces/{ws}/runs` (SaaS) [DH6] |
| Status and step | Own state machine; the step is exact because Laravel runs each step | Worker writes the step to a table (ours) | `runOrError` with `stepStats`, `RunStatus` [DG3] | DagRun state, then task instances list [AF1] | Flow run state, then `task_runs/filter` [PF11] | `state.current` plus `taskRunList` [KS2] | Run status enum, no step [DH6] |
| Push on completion | Not needed (same process) | Not needed (same DB) | `run_status_sensor` (Python) [DG10] | DAG `on_success_callback` / `on_failure_callback` [AF6] | Automation `call-webhook` [PF10] | `afterExecution` plus `http.Request` [KS8][KS9] | Unverified |
| Double-click dedupe | `ShouldBeUnique` with `uniqueId` = Tenant [L1] | `queueing_lock` raises `AlreadyEnqueued` [PR2] | Not native; Laravel checks first | 409 on duplicate `dag_run_id` only [AF1] | `idempotency_key` returns the existing run [PF3] | Not native | `mode: when_not_running` [DH6] |
| One run per Tenant | `WithoutOverlapping(tenant)` [L1] | `lock` = Tenant [PR1] | `tag_concurrency_limits` with `applyLimitPerUniqueValue` on a `tenant` tag [DG8] | `max_active_runs` is per DAG, so one DAG per Tenant [AF6] | Named global limit per Tenant, created up front [PF6][PF7] | Flow-level only, so one flow per Tenant [KS1] | Per job; no Tenant parameter [DH2] |
| Global cap | Worker process count | Worker concurrency | `max_concurrent_runs` [DG7] | Pools, `parallelism` [AF3][AF7] | Deployment `concurrency_limit` [PF4] | Flow, namespace or Tenant limit [KS1] | Unverified |
| Nightly per Tenant, no deploy | Scheduler loops over Tenants in the DB | Same (Laravel schedules) | Schedule per partition; partitions added over GraphQL [DG3][DG6] | Generated DAGs re-parsed from config [AF8] | Deployment schedules; per-Tenant parameters unverified [PF4] | Schedule trigger with `inputs`; flows created by API [KS11][KS4] | Decorator plus redeploy [DH2] |
| dlt / dbt integration | CLI; parse `run_results.json` [DBT1] | Python API (dlt, `dbtRunner`) | dagster-dlt and dagster-dbt: an asset per model, partition vars [DG4][DG5] | Cosmos: a task per model or watcher mode; dlt helper [CO1][DLT2] | prefect-dbt: a task per node [PF9]; dlt as plain Python | dbt plugin (Docker runner by default); dlt as a Python script [KS7][KS10] | dlt native; dbt unverified |
| Extra services | +1 (`pipeline-worker`) | +1 (Python worker) | +3 (webserver, daemon, code server) plus a DB [DG9] | +4 or more (api-server, scheduler, dag-processor, triggerer) plus a DB; at least 4 GB [AF2] | +1 or 2 (server, worker); Redis only for HA [PF8] | +1 JVM; at least 4 GiB and 2 vCPU [KS12] | 0 (SaaS) |
| Reuse our Postgres / Redis | Yes | Yes (Postgres) | Postgres yes [DG9] | Postgres yes | Postgres yes; Redis optional [PF8] | Postgres yes [KS5] | n/a |
| Observability | Laravel logs, `failed_jobs`, our columns | Our columns plus `procrastinate_events` | Best: asset UI, per-step logs, retries [DG11] | Strong UI, per-task logs | UI, task logs, automations | UI, task logs | SaaS UI |
| Two freshness facts | Written by the job after each step | Written by the worker | We write them in assets, or Laravel mirrors them | Same | Same | Same | Same |
| Fits `bin/dev` | Yes (already the pattern) | +1 process | +`dagster dev` | Heavy | +`prefect server start` | +JVM container | No |
| Licence | MIT (Laravel) | MIT [GH] | Apache-2.0 [DG12] | Apache-2.0 [GH] | Apache-2.0; some features Cloud-only [PF10] | Apache-2.0; RBAC, API tokens and multi-tenancy are EE [KS6] | dltHub EULA; use only within dltHub Services [DH3] |

## 4. Candidates

### 4.1 Baseline A: Laravel queue job shells out (ADR-003 as written)

**End to end**

1. `POST /sync` creates a `sync_runs` row (Tenant, `queued`) and dispatches `SyncTenant($runId)` on a `pipeline` connection. The response returns the run ID.
2. The job runs one `Process` per source (`uv run python tenant_pipeline.py --tenant hh --source eios_hh`).
3. After each source succeeds, it records **raw load state**. dlt adds a load ID to `_dlt_loads` only when the package is fully loaded [DLT1].
4. It runs `uv run dbt build --vars '{"target_tenant_id": 3}'`, then records **transform refresh state** (`refreshed_at`).
5. Each transition updates `status` and `step` (`ingesting:eios_hh`, then `transforming`). The frontend polls, as `useImportRun.ts` does today.

**What production needs**

- **Image:** a `pipeline-worker` service built from the PHP runtime stage plus uv, Python and `data-pipeline/` (with `uv sync --frozen`). It runs `queue:work pipeline --timeout=<max run>`. The `php` and `queue` images stay lean.
- **Timeouts:** a job's timeout must be less than the connection's `retry_after`, or the job is attempted again while it is still running [L1]. Use a dedicated connection with `retry_after` above the job `$timeout`, as `csv-imports` does with 1200 and 900. Mark the job `#[FailOnTimeout]` so a timeout fails it instead of retrying [L1]. Never run Sync on the staging `queue` service (`--timeout=150`).
- **Locking:**
  - `ShouldBeUnique` with `uniqueId()` = Tenant collapses double clicks while a job is queued. It needs a cache driver with locks; redis and database qualify [L1].
  - `WithoutOverlapping($tenantId)->expireAfter(...)` stops two runs for one Tenant [L1].
  - The global cap is the number of `pipeline-worker` processes.
- **Retries:** keep `tries=1` at the job level, as an operator retry is safer. dlt loads pending packages first on the next run and resolves crash-interrupted jobs from recorded outcomes [DLT1]. `dbt retry` re-executes from the point of failure [DBT2].
- **Deploys:** `queue:restart` lets the current job finish [L1]. But `docker compose` sends SIGKILL after `stop_grace_period`, which defaults to 10s [DC1]. Set a long grace period, or accept that a deploy fails the in-flight run and mark it failed in `failed()`.
- **Logs and failure reasons:** keep the stderr tail on the run row. Parse `target/run_results.json` for the failing `unique_id` and `message` [DBT1], and show "Transforming failed at mart_x".

**Pros**

- No new technology.
- Reuses the `ImportRun` state machine, polling composable and job middleware.
- The step is exact because Laravel sequences the steps.
- Matches ADR-003.

**Cons**

- One image holds both PHP and Python.
- A PHP worker holds the process for up to the length of a dlt run.
- No per-model UI.
- Retries and backfills are hand-built.

**API sketch (Laravel)**

```
POST /api/tenants/{tenant}/sync        -> 202 {run_id, status:"queued"}  (or 200 with the existing active run)
GET  /api/sync-runs/{run_id}           -> {status: queued|ingesting|transforming|succeeded|failed,
                                           step, source, failure_reason, started_at, finished_at}
GET  /api/tenants/{tenant}/freshness   -> {raw_loaded_at: {source: ts}, refreshed_at: ts}
```

### 4.2 Baseline B: a thin Python worker in `data-pipeline/` (reference)

**Shape**

- A `pipeline-worker` container from a data-pipeline Dockerfile, running a Procrastinate worker on our Postgres.
- Laravel inserts the `sync_runs` row and calls `procrastinate_defer_jobs_v1(...)` in the same transaction. The function takes `lock`, `queueing_lock` and `args`, and returns job IDs [PR3].
- `lock = "tenant:3"` runs jobs one at a time per Tenant [PR1]. `queueing_lock = "tenant:3"` rejects a second queued job with `AlreadyEnqueued` [PR2].
- The worker writes the step and both freshness facts.

**Pros**

- Clean runtime split.
- Python owns dlt and dbt through their Python APIs.
- Native per-key locks.
- No PHP process held for the whole run.

**Cons**

- Two job systems.
- Laravel depends on a versioned internal SQL function (`_v1`).
- Two writers to the run row.
- Alternatives were not researched in depth: RQ or Celery on Redis can't take jobs from PHP without a custom bridge, and a FastAPI endpoint still needs a queue behind it.

### 4.3 Dagster 1.13 (OSS)

**End to end**

1. Each Tenant is a dynamic partition. Laravel calls the GraphQL `addDynamicPartition` and `deleteDynamicPartitions` mutations when a Tenant is added or removed [DG3]. The docs also show partitions added from a sensor [DG6].
2. Sync calls `launchRun` (or the Python client's `submit_job_execution`, which takes `tags` and returns the run ID) with tags `dagster/partition=hh` and `tenant=hh` [DG2][DG3].
3. The dlt assets run. `@dlt_assets` binds `dlt_source` and `dlt_pipeline` at definition time, and `run()` accepts a source override from an op [DG4].
4. The dbt assets run `dbt build --vars` from `partition_key` [DG5].
5. Laravel polls `runOrError { status stepStats }` [DG3]. A `run_status_sensor` can push the result to Laravel [DG10].

**Concurrency**

- `tag_concurrency_limits: [{key: tenant, value: {applyLimitPerUniqueValue: true}, limit: 1}]` queues a second run for the same Tenant [DG8].
- `concurrency.runs.max_concurrent_runs` caps all runs [DG7].
- No native dedupe: a double click queues a second run, so Laravel must check for an active run first.

**Footprint:** webserver, daemon and a code-location gRPC server, with Postgres for run, schedule and event storage [DG9]. Memory: unverified.

**Retries:** run retries with `FROM_FAILURE` [DG11].

**Pros**

- Best per-model and per-source visibility.
- Partitions match the Tenant grain.
- Native per-Tenant run limits.
- Tenants are added at runtime over GraphQL.

**Cons**

- Heaviest Python-side model to learn (assets, partitions, components).
- Tenants have different source sets and raw datasets (`raw_hh_eios`, `raw_mk_eios`). That maps poorly onto one shared partitioned asset graph, so expect a dlt asset group per source type with Tenant-specific config resolved at run time.
- Run state is duplicated into Laravel.

**API sketch**

```graphql
mutation { launchRun(executionParams:{selector:{jobName:"tenant_sync",repositoryLocationName:"pipeline",repositoryName:"__repository__"},
  executionMetadata:{tags:[{key:"dagster/partition",value:"hh"},{key:"tenant",value:"hh"}]}}) { ... on LaunchRunSuccess { run { runId } } } }
query { runOrError(runId:"…") { ... on Run { status stepStats { stepKey status } } } }
```

### 4.4 Apache Airflow 3.3

**End to end**

1. `POST /api/v2/dags/tenant_sync__hh/dagRuns` with `{conf, dag_run_id}` and a JWT from `/auth/token` [AF1].
2. A dlt task (`PipelineTasksGroup`) runs, then a dbt task group: Cosmos `local` mode (one task per model) or `watcher` mode (a single `dbt build` with sensors, stable since 1.15) [DLT2][CO1][CO2].
3. Laravel polls `GET …/dagRuns/{id}` for the state (`queued|running|success|failed`) and `…/taskInstances` for the step [AF1].

**Concurrency:** `max_active_runs` is a DAG argument [AF6], so one run per Tenant means one generated DAG per Tenant. Pools limit task slots, not runs [AF3].

**Footprint:** api-server, scheduler, dag-processor and triggerer, plus workers (Celery) or LocalExecutor processes, plus the metadata DB. The docs ask for at least 4 GB (ideally 8 GB) and say the compose file is not for production [AF2][AF7].

**Pros**

- Mature.
- Rich UI.
- Strong dbt integration via Cosmos.

**Cons**

- Heaviest footprint.
- Per-Tenant concurrency only through DAG generation.
- Cosmos declares `apache-airflow>=2.9.0` [CO3]. An explicit Airflow 3 support statement is unverified, and so is the dlt helper's Airflow 3 compatibility.

### 4.5 Prefect 3.9 (self-hosted server)

**End to end**

1. `POST /api/deployments/{id}/create_flow_run` with `{parameters:{tenant:"hh"}, idempotency_key:"sync-<laravel run id>"}`. A repeated key returns the existing run [PF2][PF3]. `run_deployment(..., timeout=0)` does the same from Python [PF1].
2. The flow calls dlt as Python, then `PrefectDbtRunner().invoke(["build","--vars",…])`, which observes each dbt node as a task [PF9].
3. Laravel polls `GET /api/flow_runs/{id}` and `POST /api/task_runs/filter` [PF11].
4. An automation `call-webhook` can notify Laravel. The docs list it for "All"; explicit OSS availability is unverified [PF10].

**Concurrency**

- Deployment `concurrency_limit` with `ENQUEUE` or `CANCEL_NEW` gives the global cap [PF4][PF5]. There is no per-parameter key.
- Per Tenant: wrap the flow in `concurrency(f"tenant-{id}", strict=True)`. The limit must be created first ("Limits must be explicitly created before acquiring concurrency slots") through `POST /api/v2/concurrency_limits/` when a Tenant is added [PF6][PF7].

**Footprint:** a single API server (with UI and services), Postgres, and a worker process. Redis is needed only for multi-server HA [PF8]. Memory: unverified.

**Pros**

- Plain Python flows.
- Idempotency key.
- Lighter than Dagster or Airflow.
- Webhook automations.

**Cons**

- Per-Tenant locks are hand-managed limit objects.
- Weaker asset and partition model than Dagster.
- Some actions and incoming webhooks are Cloud-only [PF10].

### 4.6 Kestra 2.0 (OSS)

**End to end**

1. `POST /api/v1/main/executions/genie/tenant_sync_hh`: multipart inputs, optional `wait`, and `labels`. It returns an `ExecutionResponse` with `id` [KS2][KS3].
2. A Python `Commands` task with the Process runner runs dlt; Python is in the Kestra image but uv and our code are not [KS10]. Then `DbtCLI` runs `dbt build`; its default task runner is Docker [KS7].
3. Laravel polls `GET /api/v1/main/executions/{id}` for `state.current` and `taskRunList`, or follows `/{id}/follow` (SSE) [KS2][KS3].
4. `afterExecution` with `io.kestra.plugin.core.http.Request` can push to Laravel [KS8][KS9].

**Concurrency:** limits are per flow (QUEUE, CANCEL or FAIL), per namespace or per Kestra-Tenant, with no per-input key [KS1]. One run per Tenant means one flow per Tenant. Flows can be created through `POST /api/v1/{tenant}/flows` as YAML [KS4].

**Footprint:** one standalone JVM plus Postgres as both repository and queue [KS5]. It needs at least 4 GiB and 2 vCPU [KS12].

**Pros**

- One service.
- YAML flows.
- Strong API, including SSE.

**Cons**

- A JVM next to our stack.
- OSS auth is basic only; API tokens, RBAC and multi-tenancy are Enterprise [KS6].
- The dbt and Python plugins want Docker or a custom image.
- Per-Tenant concurrency needs flow-per-Tenant.

### 4.7 dltHub runtime (`dlthub` and `dlthub-client`)

**What exists**

- `dlthub-client` 0.27.9 (Apache-2.0) adds `dlt runtime` and `dlt job trigger`, and talks to `https://api.dlthub.com` [DH6].
- Run creation is `POST /api/v1/workspaces/{ws}/runs`, with `mode: when_not_running` to return an active run [DH6]. Statuses: pending, starting, running, completed, failed, cancelled, skipped [DH6].
- Jobs and schedules are defined by decorator; changing them means redeploying [DH2]. The documented `run_context` has no custom parameter such as a Tenant [DH2].
- The platform is "a managed cloud platform" with dltHub-hosted US and EU data planes [DH1][DH4]. No self-hosted option was found.
- `dlthub` 0.27.0 is "a commercial extension" that "requires a license" [DH5]. The dltHub License permits use "solely in connection with dltHub Services" and forbids generating pipelines for third-party orchestrators [DH3].

**Verdict:** not a fit. It is SaaS-only, takes no per-Tenant parameter, and our data would leave the host. Pricing: unverified.

## 5. Recommendation and migration path

**Recommend Baseline A**, built so the invoker can be swapped later.

1. **dbt (ADR-003 checklist):**
   - Add the `target_tenant_id` var, the `tenant_data_source_ids()` macro and Tenant-scoped incremental filters.
   - Make dlt pipeline names Tenant-scoped (`{tenant}_{source}`), so two Tenants never share a pipeline working directory.
2. **Python seam:** a single entry point, `uv run python -m sync step --tenant hh --step ingest:eios_hh|transform`. It exits non-zero on failure and writes a small JSON result (rows loaded, failing model). This is the only contract Laravel depends on, so a later Prefect or Dagster job can call the same steps.
3. **Laravel:**
   - A `SyncRun` model with a status and step state machine, like `ImportRunTransition`.
   - A `tenant_freshness` record holding raw load state per data source and `refreshed_at`.
   - `SyncTenant` with `ShouldBeUnique` and `WithoutOverlapping` keyed by Tenant.
   - A nightly scheduler entry looping over active Tenants.
   - The UI shows the last successful `refreshed_at` and never renders zeros for a failed or running Sync.
4. **Infra:**
   - A `pipeline-worker` service: the PHP runtime image plus uv and `data-pipeline/`, with `queue:work pipeline --timeout=3600` (tune it).
   - A `pipeline` queue connection with `retry_after` above the job timeout.
   - A long `stop_grace_period`.
   - Add the worker to `bin/dev` (the `composer run dev` queue already exists).
5. **Archive the CSV flow**, but keep its patterns.

**ADR-003 revision (yes)**

- Laravel now schedules and triggers ingestion (dlt) as well as dbt. This replaces "Laravel does not extract, load, or schedule source ingestion" with "does not extract or load".
- The on-demand row becomes "Tenant Sync: dlt tasks, then dbt build".
- Record where Python runs (`pipeline-worker`), the dedupe and per-Tenant lock rules, the global cap, and the never-show-zeros rule.

**Triggers to move to an orchestrator (Dagster first, Prefect if lighter is preferred)**

- More than about 20 Tenants, or nightly runs that no longer fit the window with a simple worker-count cap.
- A need for per-model retries or backfills from a UI, or for asset lineage and partition health views for ops or non-engineers.
- Sub-daily or event-driven freshness (Freshness SLA per Tenant), or cross-Tenant dependencies.
- Moving off a single host (Kubernetes, separate workers), or adding a second data team that authors pipelines.
- The hand-built retry, alerting and log code in Laravel growing past a thin layer.

Airflow and Kestra stay behind Dagster and Prefect for us because of their footprint (4 GB or more) and because per-Tenant concurrency forces one DAG or flow per Tenant.

## 6. Open questions for the team

Decisions so far (2026-10-22): the cap starts at 1 across Tenants (Q1); Tenant config stays in `tenants/*.toml` for now (Q2); `dlthub` is dropped (Q3); a Tenant's Sync is blocked while another of its Syncs, including the nightly one, is active, and the button follows that run (Q4); the job timeout is 1800s, against a 608s real Hungry House run (Q4); the deployment model is revisited later (Q6).

1. **Concurrent dbt across Tenants.** `dbt build` recreates the shared staging views on every run. Is it safe to run two Tenants' builds at once on shared incremental tables? This is unverified. Should the cap start at 1, or exclude views (`--exclude config.materialized:view`) from Tenant builds?
2. **Tenant config source.** Should `tenants/*.toml` move to `genie.data_sources`, so a new Tenant needs no deploy? This is needed for any option.
3. **The `dlthub` dependency.** The workspace depends on the commercial `dlthub` (EULA, licence required) [DH5][DH3], but pipeline code only imports OSS `dlt`. Drop `dlt[hub]`, `dlthub` and `dlthub-client`, which would also remove the `dlt local pipeline` CLI remap? Or confirm a licence?
4. **Run limits.** What is the maximum acceptable Sync duration (this sets the job timeout)? Should Sync be blocked while the nightly run for that Tenant is active, or should it attach to that run?
5. **Failure reasons.** What should operators see for a source auth failure versus a dbt model failure? This drives the failure-reason enum.
6. **Hosting.** Will staging and production stay single-host? That is the main trigger for an orchestrator.

## 7. Sources

Local (repo, 2026-10-22): `docs/adr/003-dbt-refresh-orchestration.md`, `docs/adr/002-multi-tenant-warehouse-topology.md`, `apps/dashboard/app/Jobs/ImportCsvRun.php`, `apps/dashboard/app/Services/Import/CsvImportDbtRunner.php`, `apps/dashboard/config/queue.php`, `apps/dashboard/Dockerfile`, `docker-compose.staging.yml`, `data-pipeline/{README.md,AGENTS.md,pyproject.toml,uv.lock,tenants/*.toml,ingestion/run.py,eios/pipeline.py}`.

- [GH] GitHub releases and repo licences (fetched 2026-10-22): https://github.com/dagster-io/dagster/releases, https://github.com/apache/airflow/releases, https://github.com/PrefectHQ/prefect/releases, https://github.com/kestra-io/kestra/releases, https://github.com/astronomer/astronomer-cosmos/releases, https://github.com/dlt-hub/dlt/releases, https://github.com/procrastinate-org/procrastinate/releases
- [L1] Laravel 13.x Queues (unique jobs, WithoutOverlapping, timeout vs retry_after, FailOnTimeout, queue:restart): https://laravel.com/docs/13.x/queues
- [DC1] Docker Compose `stop_grace_period`: https://docs.docker.com/reference/compose-file/services/
- [DLT1] dlt 1.31.0, Running in production: https://dlthub.com/docs/running-in-production/running
- [DLT2] dlt 1.31.0, Airflow helper: https://dlthub.com/docs/walkthroughs/deploy-a-pipeline/deploy-with-airflow-composer
- [DBT1] dbt `run_results.json`: https://docs.getdbt.com/reference/artifacts/run-results-json
- [DBT2] dbt `retry`: https://docs.getdbt.com/reference/commands/retry
- [PR1] Procrastinate locks: https://procrastinate.readthedocs.io/en/stable/howto/advanced/locks.html
- [PR2] Procrastinate queueing locks: https://procrastinate.readthedocs.io/en/stable/howto/advanced/queueing_locks.html
- [PR3] Procrastinate 3.10.0 schema (`procrastinate_defer_jobs_v1`): https://github.com/procrastinate-org/procrastinate/blob/3.10.0/procrastinate/sql/schema.sql
- [DG2] Dagster 1.13.26 dagster-graphql API (`submit_job_execution`): https://dagster.io/docs/api/libraries/dagster-graphql (client guide: https://dagster.io/docs/api/graphql/graphql-client)
- [DG3] Dagster 1.13.26 GraphQL schema (`launchRun`, `runOrError`, `stepStats`, `RunStatus`, `addDynamicPartition`): https://github.com/dagster-io/dagster/blob/1.13.26/js_modules/ui-core/src/graphql/schema.graphql
- [DG4] dagster-dlt: https://dagster.io/docs/integrations/libraries/dlt/dagster-dlt
- [DG5] dagster-dbt component (partition vars): https://dagster.io/docs/integrations/libraries/dbt
- [DG6] Partitioning assets (dynamic partitions): https://dagster.io/docs/guides/build/partitions-and-backfills/partitioning-assets
- [DG7] Managing concurrency: https://dagster.io/docs/guides/operate/managing-concurrency
- [DG8] Run tag limits: https://dagster.io/docs/guides/operate/managing-concurrency/run-tag-limits
- [DG9] OSS Docker deployment: https://dagster.io/docs/deployment/oss/deployment-options/docker
- [DG10] Run status sensors: https://dagster.io/docs/guides/automate/sensors/run-status-sensors
- [DG11] Run retries: https://dagster.io/docs/deployment/execution/run-retries
- [DG12] Dagster licence: https://github.com/dagster-io/dagster/blob/master/LICENSE
- [AF1] Airflow 3.3.2 REST API v2 OpenAPI (trigger, 409, DagRunState, `/auth/token`, task instances): https://github.com/apache/airflow/blob/3.3.2/airflow-core/src/airflow/api_fastapi/core_api/openapi/v2-rest-api-generated.yaml
- [AF2] Airflow 3.3.2 Docker Compose: https://airflow.apache.org/docs/apache-airflow/stable/howto/docker-compose/index.html
- [AF3] Pools: https://airflow.apache.org/docs/apache-airflow/stable/administration-and-deployment/pools.html
- [AF4] DAG runs: https://airflow.apache.org/docs/apache-airflow/stable/core-concepts/dag-run.html
- [AF5] Dynamic task mapping: https://airflow.apache.org/docs/apache-airflow/stable/authoring-and-scheduling/dynamic-task-mapping.html
- [AF6] Airflow 3.3.2 `DAG` source (`max_active_runs`, callbacks): https://github.com/apache/airflow/blob/3.3.2/task-sdk/src/airflow/sdk/definitions/dag.py
- [AF7] LocalExecutor: https://airflow.apache.org/docs/apache-airflow/stable/core-concepts/executor/local.html
- [AF8] Dags (dynamic Dags from config): https://airflow.apache.org/docs/apache-airflow/stable/core-concepts/dags.html
- [CO1] Cosmos execution modes: https://github.com/astronomer/astronomer-cosmos/blob/main/docs/guides/run_dbt/execution-modes.rst
- [CO2] Cosmos watcher mode: https://github.com/astronomer/astronomer-cosmos/blob/main/docs/guides/run_dbt/airflow-worker/watcher-execution-mode.rst
- [CO3] Cosmos 1.15.1 `pyproject.toml`: https://github.com/astronomer/astronomer-cosmos/blob/astronomer-cosmos-v1.15.1/pyproject.toml
- [PF1] Prefect, Run deployments: https://docs.prefect.io/v3/how-to-guides/deployments/run-deployments
- [PF2] Prefect 3.9.0 server `deployments.py` (`create_flow_run`): https://github.com/PrefectHQ/prefect/blob/3.9.0/src/prefect/server/api/deployments.py
- [PF3] Prefect 3.9.0 `schemas/actions.py` (`idempotency_key`): https://github.com/PrefectHQ/prefect/blob/3.9.0/src/prefect/server/schemas/actions.py
- [PF4] Prefect deployments concept (concurrency_limit, collision strategy, schedules): https://docs.prefect.io/v3/concepts/deployments
- [PF5] Prefect 3.9.0 `schemas/core.py` (`ConcurrencyOptions`): https://github.com/PrefectHQ/prefect/blob/3.9.0/src/prefect/server/schemas/core.py
- [PF6] Prefect global concurrency limits: https://docs.prefect.io/v3/how-to-guides/workflows/global-concurrency-limits
- [PF7] Prefect 3.9.0 `concurrency_limits_v2.py`: https://github.com/PrefectHQ/prefect/blob/3.9.0/src/prefect/server/api/concurrency_limits_v2.py
- [PF8] Prefect self-hosted: https://docs.prefect.io/v3/advanced/self-hosted
- [PF9] prefect-dbt: https://docs.prefect.io/integrations/prefect-dbt
- [PF10] Prefect automations: https://docs.prefect.io/v3/concepts/automations
- [PF11] Prefect 3.9.0 `flow_runs.py` / `task_runs.py`: https://github.com/PrefectHQ/prefect/blob/3.9.0/src/prefect/server/api/flow_runs.py, https://github.com/PrefectHQ/prefect/blob/3.9.0/src/prefect/server/api/task_runs.py
- [KS1] Kestra 2.0 concurrency: https://kestra.io/docs/workflow-components/concurrency
- [KS2] Kestra API how-to: https://kestra.io/docs/how-to-guides/api
- [KS3] Kestra v2.0.7 `ExecutionController.java`: https://github.com/kestra-io/kestra/blob/v2.0.7/webserver/src/main/java/io/kestra/webserver/controllers/api/ExecutionController.java
- [KS4] Kestra v2.0.7 `FlowController.java`: https://github.com/kestra-io/kestra/blob/v2.0.7/webserver/src/main/java/io/kestra/webserver/controllers/api/FlowController.java
- [KS5] Kestra Docker Compose install: https://kestra.io/docs/installation/docker-compose
- [KS6] Kestra OSS vs Enterprise: https://kestra.io/docs/oss-vs-paid
- [KS7] Kestra dbt plugin: https://kestra.io/plugins/plugin-dbt
- [KS8] Kestra afterExecution: https://kestra.io/docs/workflow-components/afterexecution
- [KS9] Kestra HTTP Request task (2.0.7): https://kestra.io/plugins/core/http/io.kestra.plugin.core.http.request
- [KS10] Kestra Process task runner: https://kestra.io/docs/task-runners/types/process-task-runner
- [KS11] Kestra Schedule trigger: https://kestra.io/plugins/core/trigger/io.kestra.plugin.core.trigger.schedule
- [KS12] Kestra requirements: https://kestra.io/docs/administrator-guide/requirements
- [DH1] dltHub platform overview (docs 1.31.0): https://dlthub.com/docs/hub/runtime/overview
- [DH2] dltHub triggers and scheduling: https://dlthub.com/docs/hub/runtime/triggers
- [DH3] dltHub License: https://dlthub.com/docs/hub/license
- [DH4] dltHub regions: https://dlthub.com/docs/hub/platform-capabilities/regions
- [DH5] `dlthub` 0.27.0 package metadata (installed `.venv`; https://pypi.org/project/dlthub/)
- [DH6] `dlthub-client` 0.27.9 source (`dlt_runtime/runtime_clients/api/…/create_run.py`, `create_run_request.py`, `run_status.py`; installed `.venv`; https://pypi.org/project/dlthub-client/)
