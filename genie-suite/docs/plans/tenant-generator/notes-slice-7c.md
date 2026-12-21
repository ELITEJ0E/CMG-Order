# Slice 7c notes (builder): `cdp reset_tenant`

Re-read this and slice-7c-cdp-reset.md after a compaction, before any code. Worktree
/Users/bx.chiew/dev/work/genie-suite-tenant-sim; `dp/` = `data-pipeline/`. Slice 7b is built, uncommitted, under
verification; line numbers below are its working tree on 2026-12-10.

## Status
- [x] Phase 1: plan (this file). No code edited.
- [x] Built 2026-12-10 on 1227b095 (7b committed unchanged), as planned below. Not committed.
- Runner 72 passed; CDP source 25 passed; whole pipeline 423 passed / 5 failed, the same 5 as notes-slice-3.md.
  Three mutations each fail tests. Output: notes-slice-7c-output.txt. docs/*.json restored.
- Verifier's gaps closed: fixture `cdp_loader`, `test_a_cdp_reset_whose_delete_fails_never_builds`,
  `test_a_cdp_reset_deletes_signed_in_as_the_loader`; work test renamed `test_a_cdp_reset_deletes_then_builds`.
  Runner 74 passed, CDP source 25. 7d extracts the inline loader connection into a shared helper: not mine.

## Line numbers after the build (for 7d / 7e)
- work.py: `raw_cdp_deletes` :217, `delete_raw_cdp_rows` :233, `cdp_reset_tenant` :247, `cdp_reset_plan` :284,
  `KINDS` :296, `PLANS` :310 (holds `("cdp","reset_tenant")`; 7d adds the dashboard's).
- cdp/source.py: `CDP_RESET_TABLES` :425.
- test_runner.py: `test_a_reset_s_work_is_a_demo_tenant_s_only` :1175 (now: refusal for both, "has no work yet" for
  dashboard only: 7d replaces that one assert); fixture `raw_cdp` :1190, `make_raw_cdp_table` :1201, `raw_cdp_rows`,
  `MEMBERS`/`ORDERS`; cdp reset tests :1220-1320. test_cdp_source.py: list test :53.
- Plan output (7e's bin/demo-tenant dry run prints it): `delete from raw_cdp.<t> where tenant_id = N;` per table that
  exists, `-- raw_cdp.<t>: no such table yet, skipped` otherwise, then `-- then the CDP's dbt build (dbt/cdp, target
  cdp_warehouse)`.

## What I read (facts the plan rests on)
- work.py (7b): `demo_tenant(run) -> int` :202, `cdp_reset_tenant` stub :216-219, `KINDS` :222, `Plan` :234,
  `PLANS = {}` :236, `logger` :35, `TYPE_CHECKING` block :32-33 (`Cursor`). Docstring table row :10. `cdp_build`
  :188-199 is the pattern (imports inside, `run.warehouse != WAREHOUSE` check, `progress.plan`, `progress.step`).
- The CLI's `dry_run()` (__main__.py :146-163) calls the plan with `Run(0, …, warehouse=name)` and a cursor signed in as
  the transform, in `set transaction read only`; prints the header line, then each returned string as is.
- `dp/cdp/source.py` imports dlt and SQLAlchemy at module level; `cdp/__init__.py` imports `cdp.pipeline` (dlt). So
  `cdp.source` is imported **inside** functions only in work.py. `CDP_TABLES` :87-417; `DATASET_NAME = "raw_cdp"` in
  `cdp/pipeline.py`. A reloaded table keeps its table name (`apply_hints(table_name=table.name)`), so raw_cdp's table
  names are the CdpTable names.
- Loader credentials: `ingestion.destination.warehouse_credentials(warehouse)` -> dlt `PostgresCredentials`
  (`host, port, database, username, password, connect_timeout`), from `[destination.cdp_warehouse.credentials]` (dev
  secrets.toml has the fields, `cdp_raw_loader`) or `DESTINATION__CDP_WAREHOUSE__CREDENTIALS__*` (env wins per field).
- The child logs INFO to stderr (child.py `logging.basicConfig`): "the step's log" = `logger.info` in the work.
- `raw_cdp` tables have no foreign keys (dlt), so delete order doesn't matter; I keep the map's order.
- Test DB fixtures: `cdp` (tests/conftest.py) = superuser psycopg2 connection to `genie_runner_testing_cdp_warehouse`,
  schema `pipeline` remigrated per test; `queues.SERVER`, `TEST_DATABASES`, `target_env`. CLI fixture `command_line`
  :934. 7b's work test `test_a_reset_s_work_is_a_demo_tenant_s_only` :1174; `test_every_kind_the_table_allows_has_work`
  :1188; `test_the_runner_never_imports_dlt_or_dbt` :1200 (imports runner.service and runner.__main__ only).

## Decisions
- **Name `CDP_RESET_TABLES`**, a `tuple[str, ...]` of table names, right after `CDP_TABLES` in cdp/source.py.
- **Statements as plain text with the Tenant as a parameter**: `f"delete from raw_cdp.{table} where tenant_id = %s"`.
  The names are code constants a test pins to CdpTables, never input, so no `psycopg2.sql` quoting; the printed plan
  reads `delete from raw_cdp.members where tenant_id = 9001;`, as today's CDP `--sql` does.
- **One function builds the statements for both the work and the plan** (`raw_cdp_deletes`), so the dry run prints
  exactly what the work runs, absent tables included.
- **Absent table**: `to_regclass('raw_cdp.<t>') is null` -> skipped. Works as the loader (owner) and as the transform
  (usage on raw_cdp); null too when schema raw_cdp doesn't exist at all.
- **Plan lines** end in `;` and the skips and the build are SQL comments, so the whole output is a valid psql script:
  `delete … = 9001;`, `-- raw_cdp.member_consents: no such table yet, skipped`, last
  `-- then the CDP's dbt build (dbt/cdp, target cdp_warehouse)`.
- **The loader's connection** is psycopg2 from `warehouse_credentials(WAREHOUSE)` (fields passed as kwargs,
  `application_name="pipeline-runner"`), not `warehouse_engine` (SQLAlchemy): the delete function takes a psycopg2
  connection, which is what the tests' fixtures are.
- **The dry run imports dlt in the CLI process** (the plan imports `cdp.source`, inside the function). Accepted: a
  one-shot command in the runner's own image; the runner service still never imports dlt (test :1200 unchanged).
- The work also checks `run.warehouse == WAREHOUSE`, as `cdp_build` does.
- Parallel with 7d: 7d edits the same work.py, README table and test :1174 (its dashboard half). Coordinator merges;
  I touch only the cdp lines.

## Changes, file by file

### dp/cdp/source.py (after `CDP_TABLES`, before `class CdpCredentialsIncomplete` :420)
```python
# The tables a Demo Tenant's reset empties in `raw_cdp` (runner/work.py, `cdp reset_tenant`): the warehouse's copies
# of the rows the CDP's own reset deletes (apps/cdp DemoTenantSeeder: its Members, their consents, POS Orders with
# their lines and payments, and Segment memberships). The load merges and never deletes, so a reset must delete
# them here too, or the reseeded Tenant's marts would keep the old Members and orders. Every other table stays: a Demo
# writes no rows to most, and the rest hold Tenant rows the CDP keeps (segment_runs, broadcasts, cost_settings, …),
# loaded by cursors that would never bring them back. Each is a CdpTable with a `tenant_id` (tests/test_cdp_source.py).
CDP_RESET_TABLES = (
    "members", "member_consents", "pos_orders", "pos_order_lines", "pos_order_payments", "segment_memberships",
)
```
(one name per line, as the file's style.)

### dp/runner/work.py
- TYPE_CHECKING: add `from psycopg2.extensions import connection as Connection`.
- Docstring row :10 -> `` `delete`: its `raw_cdp` rows, then `build` `` (fits the 51-char column).
- Replace the stub :216-219 with, in this order:
```python
def raw_cdp_deletes(cursor: Cursor) -> list[tuple[str, str | None]]:
    """Each table a CDP reset empties (cdp/source.py CDP_RESET_TABLES), in order, as `raw_cdp.<table>`, with the
    delete of a Tenant's rows from it (the Tenant its one parameter), or None where `raw_cdp` has no such table yet:
    a warehouse that has never loaded it, which the reset skips."""
    from cdp.pipeline import DATASET_NAME
    from cdp.source import CDP_RESET_TABLES
    # for each: cursor.execute("select to_regclass(%s) is not null", (name,)); statement or None

def delete_raw_cdp_rows(connection: Connection, tenant_id: int) -> dict[str, int | None]:
    """Deletes the Tenant's rows from each table a CDP reset empties, in one transaction, so all or none. The rows
    deleted per `raw_cdp.<table>`, None for a table skipped."""
    # with connection, connection.cursor() as cursor: for name, statement in raw_cdp_deletes(cursor): … rowcount

def cdp_reset_tenant(run: Run, progress: Progress) -> None:
    """Empties a Demo Tenant's rows in `raw_cdp` (`delete`, signed in as the loader, cdp_raw_loader, since the
    transform can't write raw: ADR-044), then builds the CDP's marts (`build`), which then have none of its rows.
    No load: the CDP's own reset has deleted its rows there."""
    import psycopg2
    from ingestion.destination import warehouse_credentials
    from sync.cdp import WAREHOUSE, build_cdp_marts
    tenant_id = demo_tenant(run)
    if run.warehouse != WAREHOUSE: raise WorkFailed(f"The CDP resets in {WAREHOUSE} only, not {run.warehouse}.")
    progress.plan(["delete", "build"])
    with progress.step("delete"):
        credentials = warehouse_credentials(WAREHOUSE)
        connection = psycopg2.connect(host=…, port=…, dbname=credentials.database, user=credentials.username,
                                      password=credentials.password, connect_timeout=credentials.connect_timeout,
                                      application_name="pipeline-runner")
        try: deleted = delete_raw_cdp_rows(connection, tenant_id)
        finally: connection.close()
        for name, count in deleted.items():
            logger.info("%s: %s", name, "no such table yet, skipped" if count is None
                        else f"deleted {count} rows of Tenant {tenant_id}")
    with progress.step("build"):
        build_cdp_marts()

def cdp_reset_plan(run: Run, cursor: Cursor) -> list[str]:
    """`cdp reset_tenant`'s statements: its deletes with the Tenant in place, then that the CDP's build follows."""
    tenant_id = demo_tenant(run)
    lines = [f"{cursor.mogrify(statement, (tenant_id,)).decode()};" if statement is not None
             else f"-- {name}: no such table yet, skipped" for name, statement in raw_cdp_deletes(cursor)]
    return [*lines, "-- then the CDP's dbt build (dbt/cdp, target cdp_warehouse)"]
```
- `PLANS: dict[...] = {("cdp", "reset_tenant"): cdp_reset_plan}` (it stays after `Plan`; the functions are defined
  above it, so no forward reference).

### dp/README.md, "The runner", kinds table row `cdp reset_tenant` (:126)
Steps cell: `` `delete`: the Demo Tenant's rows in the `raw_cdp` tables the CDP's own reset empties
(`CDP_RESET_TABLES` in `cdp/source.py`: Members, consents, POS Orders, their lines and payments, Segment memberships;
a table not loaded yet is skipped), in one transaction as `cdp_raw_loader`; then `build` (the CDP's marts). No load.
`--dry-run` prints the deletes. `` Drop "(not built yet: the run fails)". Leave the dashboard row to 7d.

### dp/tests/test_cdp_source.py
- Import `CDP_RESET_TABLES`. New `test_a_demo_tenant_s_reset_empties_the_tables_the_cdp_s_reset_does`: the tuple
  equals the six names in order; each is a CdpTable name whose `columns` include `tenant_id`.

### dp/tests/test_runner.py
- Fixture `raw_cdp(cdp)`: `drop schema if exists raw_cdp cascade; create schema raw_cdp` before, drop after (shared
  test DB: leave nothing). Helper `raw_rows(connection, table) -> list[tuple[int, int]]` (id, tenant_id ordered) and a
  `make(cursor, table, rows)` creating `raw_cdp.<table> (id int, tenant_id bigint)` with rows.
- `test_a_cdp_reset_deletes_only_the_tenant_s_rows_and_skips_a_table_not_loaded(raw_cdp)`: members {1:9001, 2:1,
  3:9001}, pos_orders {1:9001, 2:1}; everything else absent. `work.delete_raw_cdp_rows(raw_cdp, 9001)` ==
  {"raw_cdp.members": 2, "raw_cdp.member_consents": None, "raw_cdp.pos_orders": 1, …None}; only Tenant 1's rows left.
- `test_a_cdp_reset_that_fails_part_way_deletes_nothing(raw_cdp)`: members, pos_orders as above, and
  `raw_cdp.pos_order_lines (id int)` with no tenant_id (its delete fails after two have run) ->
  `pytest.raises(psycopg2.errors.UndefinedColumn)`; members and pos_orders unchanged.
- `test_a_cdp_reset_deletes_as_the_loader_then_builds(raw_cdp, monkeypatch)`: monkeypatch env
  `DESTINATION__CDP_WAREHOUSE__CREDENTIALS__{HOST,PORT,DATABASE,USERNAME,PASSWORD}` from `queues.SERVER` and the test
  DB; **guard first**: `assert warehouse_credentials("cdp_warehouse").database == TEST_DATABASES["cdp_warehouse"]`
  (never the dev warehouse); monkeypatch `sync.cdp.build_cdp_marts` to record. `execute(Run(1,"cdp","reset_tenant",
  9001,warehouse="cdp_warehouse"), progress)` is None; steps [("delete","succeeded"),("build","succeeded")]; build
  called once, after the delete (record the members count it sees at build time: 9001's gone); then build raising ->
  error text, steps delete succeeded / build failed. Also `warehouse="pool_1"` -> "The CDP resets in cdp_warehouse
  only, not pool_1." and no step.
- `test_a_cdp_reset_s_dry_run_prints_its_deletes_and_changes_nothing(raw_cdp, command_line, monkeypatch, capsys)`:
  `PIPELINE_TENANTS=2,3,9001`, members and pos_orders made; `request cdp reset_tenant --tenant-id 9001 --dry-run` == 0;
  out == header, `delete from raw_cdp.members where tenant_id = 9001;`, the consents skip line, the pos_orders delete,
  three skip lines, the build line; rows unchanged; `statuses` empty in every queue.
- Edit `test_a_reset_s_work_is_a_demo_tenant_s_only` (:1174): keep the below-9001 refusal for both products; the
  "has no work yet" assertion for `dashboard` only (cdp's 9001 path is the new work test, which needs the loader env).
- `test_every_kind_the_table_allows_has_work`: add `assert ("cdp", "reset_tenant") in PLANS`.
- 7b's `test_a_dry_run_prints_the_kind_s_plan_and_queues_nothing` uses `monkeypatch.setitem` on the cdp plan: still
  holds (restored after).

## Test runs
- Before each: `docker compose -f infra/docker/docker-compose.dev.yml exec -T postgres psql -U postgres -c "select
  datname, count(*) from pg_stat_activity where datname like 'genie_runner_testing%' group by 1"` (from the worktree
  root); another session connected -> wait, never drop or kill.
- `cd dp && uv run --extra dev pytest -q tests/test_runner.py tests/test_cdp_source.py`, then the whole
  `uv run --extra dev pytest -q` (5 known failures, compare notes-slice-7b-output.txt). After each run restore the
  three dp/docs/*.json files the suite rewrites (`git checkout -- data-pipeline/docs/<file>.json`, after checking
  `git status` names only those). Output to notes-slice-7c-output.txt.
- Mutation checks: drop `pos_order_payments` from the list (list test fails); delete outside one transaction (the
  part-way test fails); plan without the absent-table check (dry-run test fails).
- No migrations, no runner, no run requested on dev.
