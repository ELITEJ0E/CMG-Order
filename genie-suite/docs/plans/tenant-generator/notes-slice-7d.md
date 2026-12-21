# Slice 7d notes (builder): `dashboard reset_tenant`

Re-read this and slice-7d-dashboard-reset.md after a compaction, before any code. Worktree
/Users/bx.chiew/dev/work/genie-suite-tenant-sim; `dp/` = `data-pipeline/`. 7c is built, uncommitted, under verification:
line numbers below are its working tree on 2026-12-10. **If 7c's files change before the build, re-read them first.**

## Status
- [x] Phase 1: plan (this file). No code edited.
- [x] Built 2026-12-10 on 3c63a255 (7c committed, re-read first), as planned. Not committed.
- Runner 83 passed (7c's 74 + 9); runner + CDP source 108 passed; whole pipeline 434 passed / 5 failed (the same 5).
  Mutations: no BASE TABLE filter, commit per delete, no genie guard, no path check, no active-run guard each fail
  tests. Output: notes-slice-7d-output.txt. docs/*.json restored.
- Coordinator's two extra test kinds added: a failed `delete` never reaches `raw` or the dlt folder
  (`test_a_dashboard_reset_whose_delete_fails_never_drops_or_forgets`), and `delete` signs in as the dbt target while
  `raw` signs in as dlt's loader (`test_a_dashboard_reset_deletes_as_the_transform_and_drops_as_the_loader`, which
  patches `runner.db.connect`, `work.delete_tenant_rows`, `ingestion.destination.warehouse_credentials` and
  `psycopg2.connect`). 7c's loader test passes unchanged through `loader_connection` (imports inside the function).
- Open for the coordinator: the runs delete is `status in ('succeeded','failed')`, not the map's `id <> <this run>`
  (see Decisions).

## Follow-up fix (after 28eba16c, its own commit)
- Found by 7e's dry run on dev: 13 marts/staging tables owned by `postgres` (a superuser's dbt build) were hidden by
  information_schema, so the reset skipped them and "succeeded" with 9001's rows left.
- `tenant_row_deletes` now discovers through pg_catalog: `pg_class` relkind in ('r','p') and `not relispartition`
  (a partitioned table is listed, its partitions not: a delete from it reaches them), joined to `pg_namespace` (the
  three schemas) and `pg_attribute` (`tenant_id`, not dropped). Per table: owner (`pg_get_userbyid`) and whether the
  login may delete: `has_schema_privilege(USAGE)` and `has_table_privilege(DELETE)` and
  `has_column_privilege(tenant_id, SELECT)` (the delete's where clause needs select; checked separately, since a
  comma list in has_table_privilege means "any of").
- Any table it can't delete from -> WorkFailed before any delete, naming each with owner and the `alter table … owner
  to <login>;` fix (or rebuild as the login). In the work it is raised inside the delete transaction (nothing
  deleted); the plan computes the deletes inside its try, so it prints the same as `-- refused: …`. The plan's
  "checks passed" line is unchanged (7e prints it).
- Tests: fixture `reset_login` (a nologin role `genie_runner_testing_reset`, `set role` on its own connection,
  grants on all tables but no delete on marts.fct_orders and nothing on a new marts.mart_members; `drop owned by` +
  `drop role` after); `test_a_dashboard_reset_refuses_a_table_its_login_can_t_delete_from` (work and plan refuse with
  the exact text, nothing deleted; after granting, the same login deletes, mart_members included);
  `test_a_dashboard_reset_deletes_from_a_partitioned_table_not_its_partitions`. README paragraph updated.

## Line numbers after the build (for 7e)
- work.py: `loader_connection` :212, `cdp_reset_tenant` :261, `DASHBOARD_RESET_SCHEMAS` :299, `resettable_tenant` :302,
  `active_run_refusal` :328, `tenant_row_deletes` :347, `runs_delete` :374, `delete_tenant_rows` :382,
  `raw_datasets_drop` :398, `drop_raw_datasets` :411, `dlt_state_dirs` :419, `remove_dlt_state` :428,
  `dashboard_reset_tenant` :439, `dashboard_reset_plan` :482, `KINDS` :509, `PLANS` :523.
- test_runner.py: `RESET_SCHEMAS`/`WAREHOUSE_ROWS` :1388, fixtures `dashboard_warehouse` :1405, `dlt_pipelines` :1470,
  `dashboard_logins` :1483; dashboard reset tests :1506-1720.
- Plan output (7e's dry run prints it, after the CLI's header): `-- checks passed: Tenant 9001 (tenants/kopitiam.toml)
  loads only genie, in pool_1; no other run of it is queued or running`, `-- step delete, as the transform, in one
  transaction:`, `delete from "core"."<t>" where tenant_id::text = '9001';` per table, `delete from pipeline.runs where
  tenant_id = 9001 and status in ('succeeded', 'failed');`, `-- step raw, as the loader, in one transaction:`,
  `drop schema if exists "raw_kopitiam_genie", "raw_kopitiam_genie_staging" cascade;`, `-- step dlt state: remove
  <dir>` (or `none at <dir>`). A refused reset prints only `-- refused: <message>` (exit 0).

## What I read (facts the plan rests on)
- work.py (7c tree, 332 lines): docstring table :3-10 (dashboard row :8), `TYPE_CHECKING` :32-34 (`Connection`,
  `Cursor`), `read_tenants` imported at top :30 (no dlt), `Run` :58, `WorkFailed` :72, `Progress` :85 (`plan`, `step`),
  `cdp_build` :189, `demo_tenant` :203, stub `dashboard_reset_tenant` :211-214, 7c's `raw_cdp_deletes` :217,
  `delete_raw_cdp_rows` :233, `cdp_reset_tenant` :247 (inline `psycopg2.connect` from `warehouse_credentials`
  :261-270), `cdp_reset_plan` :284, `KINDS` :296, `Plan`/`PLANS` :308-312, `execute` :315.
- The child (child.py) gives the work only `(run, progress)`: its own queue connection is not passed. So the work opens
  its own transform connection the way the child does: `runner.db.connect(runner.warehouses.credentials(named(w)))`
  (no dlt; `application_name="pipeline-runner"`, `connect_timeout=10`).
- Loader: `ingestion.destination.warehouse_credentials(w)` -> dlt `PostgresCredentials` (env
  `DESTINATION__<W>__CREDENTIALS__*` wins). destination.py imports dlt at module level: import inside functions only.
- Tenant files: `read_tenants(tenants_dir=None)` reads `ingestion.tenant_config.TENANTS_DIR` at call time (tests can
  monkeypatch it); `Tenant(slug, tenant_id, warehouse, datasets: {source slug: dataset}, data_source_ids)`; a source's
  type is its slug (`[sources.genie]`; `same_source_type_warnings` treats it so). `DISCOVERED_SOURCE_TYPES =
  {"genie"}`. `pipeline_name(slug, source)` = `<slug>_<source>`. tenants/kopitiam.toml: 9001, pool_1,
  `[sources.genie]` dataset `raw_kopitiam_genie`.
- dlt dir: `dlt.common.pipeline.get_dlt_pipelines_dir()` (honours `DLT_DATA_DIR`: checked, prints
  `$DLT_DATA_DIR/pipelines`). Imported inside the function, so a test's `monkeypatch.setattr(dlt.common.pipeline,
  "get_dlt_pipelines_dir", …)` takes.
- bin/demo-tenant `dashboard_reset_sql` :231-265 (active-run refusal, information_schema discovery, `tenant_id::text`
  delete, runs delete, `drop schema … cascade`), `dlt_state_dir` :268-273, path check `/?*/<slug>_genie` :306.
- The drop cascades safely: every genie staging model is ephemeral (`stg_genie_*`, `genie_raw_union`), so no view
  in `staging` depends on a `raw_%_genie` table. Staging defaults to views, but none reads genie raw.
- `pipeline.runs` constraints (0001): `runs_finished` (succeeded/failed iff finished_at), `runs_claimed` (running or
  succeeded needs runner). A test's finished run: `status='failed', finished_at=now()`.
- CLI dry run: `Run(0, …, warehouse=name)`, cursor as the transform, `set transaction read only`; prints header, then
  each returned line.
- Tests: `pool` fixture = superuser psycopg2 on `genie_runner_testing_pool_1`, `pipeline` remigrated per test;
  `command_line` sets `target_env("pool_1","cdp_warehouse")`, `PIPELINE_TENANTS=2,3`. test_destination uses
  `raw_test_carry_over` in the same DB (no clash). Test :1175 asserts dashboard 9001 "has no work yet" (drop it);
  :1322 every-kind test; :1039 dry-run-needs-a-plan deletes the dashboard plan first (still holds).

## Decisions
- **Keep it in work.py** (~+170 lines, to ~500): 7c's reset lives there, and a module of its own would import `Run`,
  `Progress`, `WorkFailed`, `demo_tenant` from work.py while `KINDS` imports it back (a cycle). Order in the file: the
  shared loader helper, 7c's CDP reset, then the Dashboard's reset, then `KINDS`.
- **Loader helper (coordinator's ask)**: `loader_connection(warehouse: str) -> Connection` in work.py, just before 7c's
  `raw_cdp_deletes`: psycopg2 from `warehouse_credentials(warehouse)` with 7c's exact kwargs
  (`application_name="pipeline-runner"`); imports inside. `cdp_reset_tenant` calls it (its 10 inline lines go; its
  `import psycopg2` / `warehouse_credentials` imports go). In work.py rather than ingestion/destination.py: the
  application name is the runner's, and work.py is a file the map names. 7c's tests pass unchanged (they set the env).
- **Statements carry their values** (`psycopg2.sql` `Identifier` for schema/table names, `Literal` for the Tenant), so
  the work executes exactly the string the plan prints, with no `%s` left: the table and dataset names come from the
  database and a Tenant's file, not code, so they are quoted (unlike 7c's code-constant names). A name with `%` can't
  break it (no parameters passed). Prints as `delete from "core"."dim_outlets" where tenant_id::text = '9001';`.
- **The runs delete**: `delete from pipeline.runs where tenant_id = 9001 and status in ('succeeded', 'failed');`
  instead of the map's `id <> <this run>`. Same rows once the guard has passed (this run is `running`), but it can
  never delete a run queued after the guard's read in the same transaction (read committed), and it prints as valid
  SQL in a dry run (whose run id is 0). **Flag to the coordinator**; if vetoed, `id <> %s` with the run id and a
  `-- 0: the reset's own run` comment in the dry run.
- **Genie-only guard**: refuse unless the Tenant's file has at least one source and every source's slug is in
  `DISCOVERED_SOURCE_TYPES`. Also refuse a dataset not starting `raw_` (dev's `pool_1` loader is the superuser, so a
  file naming `core` would drop it), and a run whose warehouse isn't the Tenant's file's. All before `progress.plan`,
  so a refused run writes nothing at all.
- **Generalised to every source of the file** (each is genie today, one): the drop lists each dataset and its
  `_staging`; the dlt step removes each `<slug>_<source>` folder. Same code size as one.
- **Active-run guard** inside the `delete` transaction, its first statement, so the refusal and the deletes are one
  read. Checks this warehouse's queue only (the CDP's queue is another database: bin/demo-tenant's guard 3 is 7e's).
- **The plan, on a refusal**, returns one line `-- refused: <message>` (the CLI prints it, exit 0, nothing queued),
  not a traceback.
- Logs: each table's count when above 0, the runs count, the drop, the folder removed or "none at".

## Changes, file by file

### dp/runner/work.py
- Docstring row :8: `` `delete` (transform), `raw` (loader), `dlt state` `` (fits the 51-char column). Add one
  sentence to the module docstring? No: the README carries the why.
- Top-level import stays `from ingestion.tenant_config import read_tenants` (+ `DISCOVERED_SOURCE_TYPES`,
  `pipeline_name`, `Tenant`: tenant_config imports no dlt). `import shutil`, `import re`? (not needed).
- New, before `raw_cdp_deletes`:
```python
def loader_connection(warehouse: str) -> Connection:
    """A connection to the warehouse, by its name, signed in as its loader (dlt's named destination,
    ingestion/destination.py): the login that owns the raw datasets, which the transform can't write (ADR-044)."""
    import psycopg2
    from ingestion.destination import warehouse_credentials
    credentials = warehouse_credentials(warehouse)
    return psycopg2.connect(host=…, port=…, dbname=credentials.database, user=credentials.username,
                            password=credentials.password, connect_timeout=credentials.connect_timeout,
                            application_name="pipeline-runner")
```
- `cdp_reset_tenant`: `connection = loader_connection(WAREHOUSE)`; rest unchanged.
- Replace the stub :211-214 with (placed after 7c's functions, before `KINDS`):
```python
# The schemas whose rows a Dashboard reset deletes: dbt's, which the transform owns (ADR-044).
DASHBOARD_RESET_SCHEMAS = ("core", "marts", "staging")

def resettable_tenant(run: Run) -> Tenant:
    """The Demo Tenant a Dashboard reset names, from its file, after the guards that need no database: a Demo Tenant
    (demo_tenant), with a file, whose every source is generated (`genie`: DISCOVERED_SOURCE_TYPES, so no Tenant with a
    real source is reset, whatever its ID), loading into `raw_` datasets, in the run's warehouse. Raises WorkFailed."""
    # messages:
    # "No tenants/*.toml has Tenant {id}, so there is nothing to reset."
    # "Tenant {id} (tenants/{slug}.toml) has no source, so it is no Demo Tenant: not reset."
    # "Tenant {id} (tenants/{slug}.toml) loads {', '.join(sorted(others))}, not only genie: only a Tenant whose every
    #  source is generated can be reset."
    # "Tenant {id}'s dataset {ds} is not a raw dataset (raw_…): not dropping it."
    # "Tenant {id} is in warehouse {tenant.warehouse}, not {run.warehouse}."

def active_run_refusal(cursor: Cursor, tenant_id: int, run_id: int) -> str | None:
    """Why the Tenant can't be reset now: another of its runs queued or running in this warehouse, which would run on
    half-reset data or lose its row. None when there is none."""
    # select id, product, kind, status from pipeline.runs
    #   where tenant_id = %s and status in ('queued', 'running') and id <> %s order by id limit 1
    # -> f"Tenant {tenant_id} has run {id} ({product} {kind}) {status}: wait for it, then reset again."

def tenant_row_deletes(cursor: Cursor, tenant_id: int) -> list[tuple[str, str]]:
    """Each base table with a `tenant_id` in core, marts and staging, found now, as `schema.table`, with the delete of
    the Tenant's rows from it. Compared as text: some tables hold tenant_id as text (the display alias seeds). Views
    follow their tables, so none is listed."""
    # discovery (bin/demo-tenant's, as is):
    #   select c.table_schema, c.table_name
    #   from information_schema.columns c
    #   join information_schema.tables t on t.table_schema = c.table_schema and t.table_name = c.table_name
    #   where c.column_name = 'tenant_id' and t.table_type = 'BASE TABLE' and c.table_schema = any(%s)
    #   order by 1, 2
    # statement: sql.SQL("delete from {}.{} where tenant_id::text = {}").format(Identifier(s), Identifier(t),
    #            Literal(str(tenant_id))).as_string(cursor)

def runs_delete(cursor: Cursor, tenant_id: int) -> str:
    """The delete of the Tenant's finished runs: its history goes with its data; this run and any queued since stay."""
    # cursor.mogrify("delete from pipeline.runs where tenant_id = %s and status in ('succeeded', 'failed')", (tenant_id,))

def delete_tenant_rows(connection: Connection, tenant_id: int, run_id: int) -> dict[str, int]:
    """In one transaction, so all or none: refuses (WorkFailed) while another of the Tenant's runs is active, then
    deletes its rows from each table tenant_row_deletes finds, then its finished runs. The rows deleted per
    `schema.table`, the runs as `pipeline.runs`."""

def raw_datasets_drop(cursor: Cursor, tenant: Tenant) -> str:
    """The drop of the Tenant's raw datasets and dlt's `_staging` twins, with dlt's state tables in them."""
    # sql.SQL("drop schema if exists {} cascade").format(sql.SQL(", ").join(Identifier(n) for ds in datasets
    #   for n in (ds, f"{ds}_staging"))).as_string(cursor)

def drop_raw_datasets(connection: Connection, tenant: Tenant) -> str:   # returns the statement run, for the log
    """Drops them in one transaction."""

def dlt_state_dirs(tenant: Tenant) -> list[Path]:
    """dlt's local working folder of each of the Tenant's pipelines (<slug>_<source>), under dlt's pipelines dir:
    $DLT_DATA_DIR/pipelines on staging (volume dlt_state), ~/.dlt/pipelines on dev."""
    from dlt.common.pipeline import get_dlt_pipelines_dir

def remove_dlt_state(directory: Path, pipeline: str) -> bool:
    """Removes a pipeline's local folder; False when there is none. Refuses (WorkFailed) a path that isn't
    /…/<pipeline> (absolute, below a folder, named after the pipeline), as bin/demo-tenant did."""
    # if not (directory.is_absolute() and len(directory.parts) > 2 and directory.name == pipeline): raise
    # "Not removing {directory}: it isn't a dlt pipeline folder named {pipeline}."
    # if not directory.exists(): return False; shutil.rmtree(directory); return True

def dashboard_reset_tenant(run: Run, progress: Progress) -> None:
    """Empties a Demo Tenant from its warehouse, in three steps, each safe to run again, so a reset that fails part-way
    is finished by requesting it again:
    - `delete`, signed in as the transform, which owns core, marts, staging and pipeline: one transaction ...
    - `raw`, signed in as the loader, which owns the raw datasets: one transaction ... Two transactions, not one,
      since neither login may write the other's schemas (ADR-044).
    - `dlt state`: dlt's local folder for each pipeline, or its next load would resume from cursors of rows gone."""
    from runner.db import connect
    from runner.warehouses import credentials, named
    tenant = resettable_tenant(run)            # before anything is written
    assert run.warehouse is not None (resettable_tenant checked it equals the file's)
    progress.plan(["delete", "raw", "dlt state"])
    with progress.step("delete"):
        connection = connect(credentials(named(run.warehouse)))
        try: deleted = delete_tenant_rows(connection, tenant.tenant_id, run.id)
        finally: connection.close()
        log each count > 0: "%s: deleted %s rows of Tenant %s"
    with progress.step("raw"):
        connection = loader_connection(run.warehouse); try: statement = drop_raw_datasets(connection, tenant) ...
        logger.info("%s", statement)
    with progress.step("dlt state"):
        for directory in dlt_state_dirs(tenant): removed = remove_dlt_state(directory, directory.name)?
```
  Note: `remove_dlt_state(directory, pipeline_name(slug, source))` — pass the expected name from the Tenant, not from
  the path, so the check means something. `dlt_state_dirs` returns `list[tuple[str, Path]]` (pipeline, folder).
```python
def dashboard_reset_plan(run: Run, cursor: Cursor) -> list[str]:
    """`dashboard reset_tenant`'s statements, after its guards' outcome: the deletes for the tables found now, the
    runs delete, the drop, and the folders it would remove."""
    # try: tenant = resettable_tenant(run); refusal = active_run_refusal(cursor, tenant.tenant_id, run.id)
    # except WorkFailed as error: refusal = str(error)
    # if refusal: return [f"-- refused: {refusal}"]
    # lines:
    # -- checks passed: Tenant 9001 (tenants/kopitiam.toml) loads only genie, into pool_1; no other run of it is active
    # -- step delete, as the transform, in one transaction:
    # delete from "core"."…" where tenant_id::text = '9001';   (each)
    # delete from pipeline.runs where tenant_id = 9001 and status in ('succeeded', 'failed');
    # -- step raw, as the loader, in one transaction:
    # drop schema if exists "raw_kopitiam_genie", "raw_kopitiam_genie_staging" cascade;
    # -- step dlt state: remove /…/pipelines/kopitiam_genie        | -- step dlt state: none at /…/kopitiam_genie
```
- `PLANS` gains `("dashboard", "reset_tenant"): dashboard_reset_plan`.
- The dry run imports dlt in the CLI process (the folder), as 7c's plan does: accepted there.

### dp/README.md, "The runner"
- Kinds table row `dashboard reset_tenant` (:124) Steps cell: `` `delete`: the Demo Tenant's rows in every `core`,
  `marts` and `staging` table with a `tenant_id`, and its finished runs, in one transaction as the transform; `raw`:
  drops its raw datasets and their `_staging`, as the loader; `dlt state`: dlt's local folder for its pipelines.
  `--dry-run` prints them `` (drop "(not built yet: the run fails)").
- After the "Resets touch Demo Tenants only" paragraph, a short paragraph **"A Dashboard reset"**: its three steps and
  logins; two transactions since neither login may write the other's schemas (ADR-044); each step is safe to run
  again, so a reset that failed part-way is finished by requesting it again; it refuses a Tenant whose file has any
  source but `genie` (so no Tenant with a real source is reset, whatever its ID), and while another run of the Tenant
  is queued or running there. The genie staging is ephemeral, so the drop leaves the other Tenants' models alone.

### dp/tests/test_runner.py (after 7c's CDP reset tests, before `test_every_kind_…`)
- Fixture `dashboard_warehouse(pool)`: drops (cascade) then makes `core`, `marts`, `staging`, `raw_kopitiam_genie`,
  `raw_kopitiam_genie_staging` on `genie_runner_testing_pool_1`; drops them all after (the test DBs are shared):
  - `core.dim_outlets (id int, tenant_id bigint)` {1: 9001, 2: 1}; `core.dim_dates (day int)` (no tenant_id);
  - `marts.fct_orders (id int, tenant_id bigint)` {1: 9001, 2: 9001, 3: 1}; view `marts.v_orders` over it;
  - `staging.seed_display_aliases (id int, tenant_id text)` {1: '9001', 2: '1'};
  - `raw_kopitiam_genie.orders (id int)`, `raw_kopitiam_genie_staging.orders (id int)`.
  Helpers `tenant_rows(connection, table) -> dict[int, str]` (id -> tenant_id::text), `schemas(connection) -> set`
  (`select nspname from pg_namespace where nspname like 'raw_kopitiam%'`), `finished_run(connection, product, kind,
  tenant)` (request + `update … set status='failed', finished_at=now()`).
- `test_a_dashboard_reset_deletes_the_tenant_s_rows_only(dashboard_warehouse)`: this run = `request(pool,
  "dashboard","reset_tenant",9001)`, a finished 9001 sync, a queued Tenant 1 sync (`request(pool,"dashboard","sync",1)`
  … Tenant 1? TENANT_KINDS sync is fine). `work.delete_tenant_rows(pool, 9001, run_id)` == {"core.dim_outlets": 1,
  "marts.fct_orders": 2, "staging.seed_display_aliases": 1, "pipeline.runs": 1}; Tenant 1's rows remain in each; the
  view shows only Tenant 1's; `statuses(pool)` keeps this run and Tenant 1's; raw schemas untouched.
- `test_a_dashboard_reset_that_fails_part_way_deletes_nothing`: a `before delete` trigger on
  `staging.seed_display_aliases` raising (plpgsql function in staging) -> `pytest.raises(psycopg2.errors.RaiseException)`;
  core/marts rows and the finished run unchanged.
- `test_a_dashboard_reset_waits_for_the_tenant_s_other_runs`: a queued 9001 sync besides this run ->
  `pytest.raises(WorkFailed, match="Tenant 9001 has run 2 \(dashboard sync\) queued")`; nothing deleted.
- `test_a_dashboard_reset_deletes_drops_and_forgets_dlt_s_state(dashboard_warehouse, tmp_path, monkeypatch)`:
  env `target_env("pool_1")` and `DESTINATION__POOL_1__CREDENTIALS__{HOST,PORT,DATABASE,USERNAME,PASSWORD}` from
  `SERVER`; **guards first**: `credentials(named("pool_1")).dbname` and `warehouse_credentials("pool_1").database` ==
  `TEST_DATABASES["pool_1"]`; `monkeypatch.setattr(dlt.common.pipeline, "get_dlt_pipelines_dir", lambda:
  str(tmp_path / "pipelines"))`, with `pipelines/kopitiam_genie/state.json` and a sibling `pipelines/hh_eios_hh/`.
  `execute(Run(run_id, "dashboard", "reset_tenant", 9001, warehouse="pool_1"), progress) is None`; steps
  [delete, raw, dlt state] succeeded; 9001's rows gone, both raw schemas gone, `kopitiam_genie` gone, sibling kept.
  Then again on the emptied warehouse (rerun finishes a part-way reset): None, all three succeeded. Then
  `warehouse="silo_mk"` -> "Tenant 9001 is in warehouse pool_1, not silo_mk." and `progress.steps == []`.
- `test_a_dashboard_reset_refuses_a_tenant_with_a_real_source(tmp_path, monkeypatch)`: tmp tenants dir (monkeypatch
  `ingestion.tenant_config.TENANTS_DIR`) with `demo.toml` (9002, pool_1, `[sources.genie]` + `[sources.eios]`),
  `bare.toml` (9003, no sources), `odd.toml` (9004, genie with `dataset_name = "core"`): each `execute` returns its
  message, `progress.steps == []`; 9005 -> "No tenants/*.toml has Tenant 9005 …". No database needed.
- `test_dlt_s_state_is_removed_only_from_its_pipeline_s_folder(tmp_path)`: `remove_dlt_state(tmp_path/"other",
  "kopitiam_genie")` and `(Path("/kopitiam_genie"), …)` and a relative path raise WorkFailed; a missing folder ->
  False; an existing one -> True and gone.
- `test_a_dashboard_reset_s_dry_run_prints_its_statements_and_changes_nothing(dashboard_warehouse, queues,
  command_line, monkeypatch, capsys, tmp_path)`: `PIPELINE_TENANTS=2,3,9001`, dlt dir monkeypatched with the
  kopitiam folder; `request dashboard reset_tenant --tenant-id 9001 --dry-run` == 0; out lines exactly: header,
  checks line, `-- step delete …`, the three deletes (core.dim_outlets, marts.fct_orders, staging.seed_display_aliases,
  in that order), the runs delete, `-- step raw …`, the drop, `-- step dlt state: remove <tmp>/pipelines/kopitiam_genie`.
  Rows, schemas, folder unchanged; no run queued. Then a queued 9001 sync -> second dry run prints header and
  `-- refused: Tenant 9001 has run 1 (dashboard sync) queued: wait for it, then reset again.`
- Edit `test_a_reset_s_work_is_a_demo_tenant_s_only` (:1175): drop the dashboard "has no work yet" assertion (the
  below-9001 refusals stay for both products).
- `test_every_kind_the_table_allows_has_work`: `assert ("dashboard", "reset_tenant") in PLANS`.
- Imports: `from ingestion.tenant_config import …`? only in tests that need it, inside, as 7c did for `sync.cdp`.

## Test runs
- Before each: from the worktree root, `docker compose -f infra/docker/docker-compose.dev.yml exec -T postgres psql -U
  postgres -c "select datname, count(*) from pg_stat_activity where datname like 'genie_runner_testing%' group by 1"`;
  another session connected -> wait, never drop or kill.
- `cd data-pipeline && uv run --extra dev pytest -q tests/test_runner.py tests/test_cdp_source.py`, then the whole
  `uv run --extra dev pytest -q` (5 known failures: compare notes-slice-7c-output.txt). After each run restore the
  three `data-pipeline/docs/*.json` the suite rewrites (`git status` first: only those). Output to
  notes-slice-7d-output.txt.
- Mutations: discovery without `table_type = 'BASE TABLE'` (view delete fails / test fails); deletes outside one
  transaction (part-way test); drop the genie-only guard (refusal test); drop the path check (dlt test).
- No migrations, no runner started, no run requested on dev; dlt dir always a tmp dir in tests.
