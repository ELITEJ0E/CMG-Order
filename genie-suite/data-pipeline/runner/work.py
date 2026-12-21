"""What each kind of run does, with the pipeline's existing steps, and how its progress is recorded.

| Product     | Kind           | Tenant | Steps                                               | Asked by                   |
|-------------|----------------|--------|-----------------------------------------------------|----------------------------|
| `dashboard` | `sync`         | yes    | `ingest:<source>` for each source, then `transform` | the Dashboard's Sync       |
| `dashboard` | `full_sync`    | yes    | the same, reading every table, not only today's     | the nightly                |
| `dashboard` | `batch_build`  | no     | `build`: closes ended days, then the watermark;     | the nightly, per warehouse |
|             |                |        | then `demo data` (the Demo data tests)              |                            |
| `dashboard` | `reset_tenant` | Demo   | `delete` (transform), `raw` (loader), `dlt state`   | bin/demo-tenant            |
| `cdp`       | `build`        | no     | `load` (`raw_cdp`), `build` (the CDP's marts), then | the nightly, a deploy, the |
|             |                |        | `demo data` (the Demo data tests)                   | CDP's Sync Now             |
| `cdp`       | `reset_tenant` | Demo   | `delete`: its `raw_cdp` rows, then `build`          | bin/demo-tenant            |

Each run works in one warehouse, `run.warehouse`: the one it is queued in (runner/warehouses.py). A Dashboard Tenant's
run is queued in the warehouse its file names, a batch build in the one it builds, the CDP's runs (a Tenant's
included) in `cdp_warehouse`. A reset names a Demo Tenant only (`FIRST_DEMO_TENANT_ID`). A run raises out of its work
to fail; the step it was in records the error. dlt and dbt are imported only by the run's own process
(runner/child.py), never by the runner itself. A kind may offer a plan (`PLANS`): the statements its work would run,
which `python -m runner request … --dry-run` prints without queuing anything.

A build's last step, `demo data` (DEMO_DATA_STEP), runs the Demo data tests (sync/transform.py, run_demo_data_tests)
after its data is built, the watermark moved included. When they fail, the run fails, so operators see it; but **a run
that failed at `demo data` built its data** (BUILT_ITS_DATA). Whatever reads a run to tell whether its data was built
or refreshed follows that rule: runner/deploy.py, and the CDP's pill (apps/cdp/app/Warehouse/WarehouseSync.php,
which names the step too). So a Demo Tenant's problem never reads as a failed refresh to another Tenant's users. The
Dashboard reads only its Tenants' Syncs, which have no such step.
"""

from __future__ import annotations

import logging
import shutil
from collections.abc import Callable, Iterator, Sequence
from contextlib import contextmanager
from dataclasses import dataclass
from datetime import datetime, timezone
from pathlib import Path
from typing import TYPE_CHECKING, Any

from ingestion.tenant_config import DISCOVERED_SOURCE_TYPES, Tenant, pipeline_name, read_tenants

if TYPE_CHECKING:
    from psycopg2.extensions import connection as Connection
    from psycopg2.extensions import cursor as Cursor

logger = logging.getLogger(__name__)

PRODUCTS = ("dashboard", "cdp")
# The kinds that name a Tenant: those that load one Tenant's sources, and the resets.
TENANT_KINDS = frozenset({"sync", "full_sync", "reset_tenant"})
# The kinds that name a Demo Tenant only, and never a real one.
DEMO_KINDS = frozenset({"reset_tenant"})
# The first Demo Tenant ID: the Demo Tenant Registry's FIRST_TENANT_ID (tools/tenant-generator/core/src/Registry/
# Registry.php). The queue's table checks the same (migrations/0003_reset_tenant.sql), and dbt's
# shared.first_demo_tenant_id() (dbt/shared/macros/demo_tenants.sql) defaults to it.
FIRST_DEMO_TENANT_ID = 9001
# A build's last step: the Demo data tests, after its data is built (the module's docstring has the rule).
DEMO_DATA_STEP = "demo data"
# The rule as a condition on `pipeline.runs`: the run built its data. It succeeded, or it failed at DEMO_DATA_STEP,
# which runs only once every other step succeeded (a run's `step` is the one it failed at).
BUILT_ITS_DATA = f"(status = 'succeeded' or (status = 'failed' and step is not distinct from '{DEMO_DATA_STEP}'))"
# `python -m runner request … --wait` exits with this when the run failed only at DEMO_DATA_STEP: its data is built, a
# Demo data test failed (0 is a success, 1 any other failure).
EXIT_DEMO_DATA_FAILED = 3


def demo_tenant_refusal(kind: str, tenant_id: int | None) -> str | None:
    """Why a run of the kind can't name that Tenant, or None: a reset names a Demo Tenant only."""
    if kind in DEMO_KINDS and (tenant_id is None or tenant_id < FIRST_DEMO_TENANT_ID):
        return (
            f"{kind} names a Demo Tenant only, ID {FIRST_DEMO_TENANT_ID} or above, "
            f"not {'no Tenant' if tenant_id is None else f'Tenant {tenant_id}'}."
        )
    return None


@dataclass(frozen=True)
class Run:
    id: int
    product: str
    kind: str
    tenant_id: int | None = None
    timeout_seconds: int | None = None
    # The warehouse the run works in, by name: the one whose queue holds it.
    warehouse: str | None = None


class RunNotActive(RuntimeError):
    """The run was settled by someone else (its timeout, or the stuck-run check), so its work stops."""


class WorkFailed(RuntimeError):
    """A run's own failure, whose message is meant for whoever reads the run."""


def describe(error: BaseException) -> str:
    return str(error) if isinstance(error, WorkFailed) else f"{type(error).__name__}: {error}"


def _now() -> str:
    return datetime.now(timezone.utc).isoformat()


class Progress:
    """A run's steps, in order, each pending, running, succeeded or failed; saved after every change.

    `save(steps, step)` writes them and returns False once the run is no longer this runner's to change.
    """

    def __init__(self, save: Callable[[list[dict[str, Any]], str | None], bool]) -> None:
        self._save = save
        self.steps: list[dict[str, Any]] = []
        self.current: str | None = None
        self.error: str | None = None

    def plan(self, names: Sequence[str]) -> None:
        self.steps = [{"step": name, "status": "pending"} for name in names]
        self._write()

    def start(self, name: str) -> None:
        self.current = name
        self._entry(name).update(status="running", started_at=_now())
        self._write()

    def succeed(self, name: str) -> None:
        self._entry(name).update(status="succeeded", finished_at=_now())
        self._write()

    def fail(self, name: str, error: str) -> None:
        self.current = name
        self.error = error
        entry = self._entry(name)
        entry.update(status="failed", finished_at=_now(), error=error)
        entry.setdefault("started_at", entry["finished_at"])
        self._write()

    @contextmanager
    def step(self, name: str) -> Iterator[None]:
        self.start(name)
        try:
            yield
        except RunNotActive:
            raise
        except Exception as error:
            self.fail(name, self.error or describe(error))
            raise
        self.succeed(name)

    def _entry(self, name: str) -> dict[str, Any]:
        for entry in self.steps:
            if entry["step"] == name:
                return entry
        entry = {"step": name, "status": "pending"}
        self.steps.append(entry)
        return entry

    def _write(self) -> None:
        if not self._save(self.steps, self.current):
            raise RunNotActive("The run was settled while it ran (its timeout, or the stuck-run check).")


Work = Callable[[Run, Progress], None]


def tenant_sync(run: Run, progress: Progress, *, all_tables: bool) -> None:
    """One Tenant's Sync (sync/run.py): each source's ingest, then the speed layer."""
    from ingestion.tenant_config import find_tenant_slug
    from sync.run import plan_steps, run_sync

    assert run.tenant_id is not None
    try:
        progress.plan(plan_steps(find_tenant_slug(run.tenant_id)))
    except ValueError:
        pass  # run_sync reports it, as step `plan`

    def emit(event: dict[str, Any]) -> None:
        if event["event"] == "step_started":
            progress.start(event["step"])
        elif event["event"] == "step_finished":
            progress.succeed(event["step"])
        elif event["event"] == "failed":
            progress.fail(event["step"], event["error"])

    if not run_sync(run.tenant_id, emit, all_tables=all_tables, warehouse=run.warehouse):
        raise WorkFailed(progress.error or "The Sync failed.")


def dashboard_sync(run: Run, progress: Progress) -> None:
    tenant_sync(run, progress, all_tables=False)


def dashboard_full_sync(run: Run, progress: Progress) -> None:
    tenant_sync(run, progress, all_tables=True)


def dashboard_batch_build(run: Run, progress: Progress) -> None:
    """The Dashboard's batch layer, then its watermark, in the run's warehouse, for every Tenant in it; then the Demo
    data tests (sync/transform.py)."""
    from sync.transform import build_batch_layer, check_demo_data

    if run.warehouse is None:
        raise WorkFailed("A batch build names its warehouse.")
    progress.plan(["build", DEMO_DATA_STEP])
    with progress.step("build"):
        build_batch_layer(run.warehouse)
    with progress.step(DEMO_DATA_STEP):
        check_demo_data(run.warehouse)


def cdp_build(run: Run, progress: Progress) -> None:
    """`raw_cdp` from the CDP's databases, then the CDP's marts, then the Demo data tests (sync/cdp.py)."""
    from sync.cdp import WAREHOUSE, build_cdp_marts, check_cdp_demo_data, load_cdp_raw

    if run.warehouse != WAREHOUSE:
        raise WorkFailed(f"The CDP builds in {WAREHOUSE} only, not {run.warehouse}.")
    progress.plan(["load", "build", DEMO_DATA_STEP])
    with progress.step("load"):
        if not load_cdp_raw():
            raise WorkFailed("No [sources.cdp.*] credentials in .dlt/secrets.toml, so the CDP has nothing to load.")
    with progress.step("build"):
        build_cdp_marts()
    with progress.step(DEMO_DATA_STEP):
        check_cdp_demo_data()


def demo_tenant(run: Run) -> int:
    """The Demo Tenant a run names; it fails the run unless the Tenant is one (each reset's work checks it first)."""
    refusal = demo_tenant_refusal(run.kind, run.tenant_id)
    if refusal is not None or run.tenant_id is None:
        raise WorkFailed(refusal or f"{run.product} {run.kind} names no Tenant.")
    return run.tenant_id


def loader_connection(warehouse: str) -> Connection:
    """A connection to the warehouse, by its name, signed in as its loader (dlt's named destination,
    ingestion/destination.py): the login that owns its raw datasets, which the transform can't write (ADR-044)."""
    import psycopg2

    from ingestion.destination import warehouse_credentials

    credentials = warehouse_credentials(warehouse)
    return psycopg2.connect(
        host=credentials.host,
        port=credentials.port,
        dbname=credentials.database,
        user=credentials.username,
        password=credentials.password,
        connect_timeout=credentials.connect_timeout,
        application_name="pipeline-runner",
    )


def staging_dataset(dataset: str) -> str:
    """dlt's staging twin of a raw dataset, which holds the last merge load's batch."""
    return f"{dataset}_staging"


def raw_cdp_deletes(cursor: Cursor) -> list[tuple[str, str | None]]:
    """Each table a CDP reset empties (cdp/source.py `CDP_RESET_TABLES`), in order, as `raw_cdp.<table>` and then as
    `raw_cdp_staging.<table>` (dlt's twin, which keeps the last merge batch), with the delete of a Tenant's rows from
    it (the Tenant its one parameter), or None where the dataset has no such table yet: a warehouse that has never
    loaded it, which the reset skips."""
    from cdp.pipeline import DATASET_NAME
    from cdp.source import CDP_RESET_TABLES

    deletes: list[tuple[str, str | None]] = []
    datasets = (DATASET_NAME, staging_dataset(DATASET_NAME))
    for name in (f"{dataset}.{table}" for dataset in datasets for table in CDP_RESET_TABLES):
        cursor.execute("select to_regclass(%s) is not null", (name,))
        (exists,) = cursor.fetchone()
        deletes.append((name, f"delete from {name} where tenant_id = %s" if exists else None))
    return deletes


def delete_raw_cdp_rows(connection: Connection, tenant_id: int) -> dict[str, int | None]:
    """Deletes the Tenant's rows from each table a CDP reset empties, in `raw_cdp` and its `raw_cdp_staging` twin, in
    one transaction, so all or none. The rows deleted per `<dataset>.<table>`, None for a table skipped."""
    deleted: dict[str, int | None] = {}
    with connection, connection.cursor() as cursor:
        for name, statement in raw_cdp_deletes(cursor):
            if statement is None:
                deleted[name] = None
                continue
            cursor.execute(statement, (tenant_id,))
            deleted[name] = cursor.rowcount
    return deleted


def cdp_reset_tenant(run: Run, progress: Progress) -> None:
    """Empties a Demo Tenant's rows in `raw_cdp` and `raw_cdp_staging` (`delete`, signed in as the warehouse's loader, cdp_raw_loader, since
    the transform can't write raw: ADR-044), then builds the CDP's marts (`build`), which then hold none of them. No
    load: the CDP's own reset has deleted the Tenant's rows there."""
    from sync.cdp import WAREHOUSE, build_cdp_marts

    tenant_id = demo_tenant(run)
    if run.warehouse != WAREHOUSE:
        raise WorkFailed(f"The CDP resets in {WAREHOUSE} only, not {run.warehouse}.")
    progress.plan(["delete", "build"])
    with progress.step("delete"):
        connection = loader_connection(WAREHOUSE)
        try:
            deleted = delete_raw_cdp_rows(connection, tenant_id)
        finally:
            connection.close()
        for name, count in deleted.items():
            if count is None:
                logger.info("%s: no such table yet, skipped", name)
            else:
                logger.info("%s: deleted %s rows of Tenant %s", name, count, tenant_id)
    with progress.step("build"):
        build_cdp_marts()


def cdp_reset_plan(run: Run, cursor: Cursor) -> list[str]:
    """`cdp reset_tenant`'s statements: its deletes with the Tenant in place, then that the CDP's build follows."""
    tenant_id = demo_tenant(run)
    lines = [
        f"{cursor.mogrify(statement, (tenant_id,)).decode()};"
        if statement is not None
        else f"-- {name}: no such table yet, skipped"
        for name, statement in raw_cdp_deletes(cursor)
    ]
    return [*lines, "-- then the CDP's dbt build (dbt/cdp, target cdp_warehouse)"]


# The schemas whose rows a Dashboard reset deletes: dbt's, which the transform owns (ADR-044).
DASHBOARD_RESET_SCHEMAS = ("core", "marts", "staging")


def resettable_tenant(run: Run) -> Tenant:
    """The Demo Tenant a Dashboard reset names, from its file, after the guards that need no database: a Demo Tenant
    (demo_tenant) with a file, whose every source is `genie` (DISCOVERED_SOURCE_TYPES: generated data, so no Tenant
    with a real source is reset, whatever its ID), loading into `raw_` datasets, in the run's warehouse. Raises
    WorkFailed."""
    tenant_id = demo_tenant(run)
    tenant = next((tenant for tenant in read_tenants() if tenant.tenant_id == tenant_id), None)
    if tenant is None:
        raise WorkFailed(f"No tenants/*.toml has Tenant {tenant_id}, so there is nothing to reset.")
    where = f"Tenant {tenant_id} (tenants/{tenant.slug}.toml)"
    if not tenant.datasets:
        raise WorkFailed(f"{where} has no source, so it is no Demo Tenant: not reset.")
    others = sorted(set(tenant.datasets) - DISCOVERED_SOURCE_TYPES)
    if others:
        raise WorkFailed(
            f"{where} loads {', '.join(others)}, not only {', '.join(sorted(DISCOVERED_SOURCE_TYPES))}: only a Tenant "
            "whose every source is generated can be reset."
        )
    for dataset in tenant.datasets.values():
        if not dataset.startswith("raw_"):
            raise WorkFailed(f"{where} loads into {dataset}, which is no raw dataset (raw_…): not dropping it.")
    if tenant.warehouse != run.warehouse:
        raise WorkFailed(f"Tenant {tenant_id} is in warehouse {tenant.warehouse}, not {run.warehouse}.")
    return tenant


def active_run_refusal(cursor: Cursor, tenant_id: int, run_id: int) -> str | None:
    """Why the Tenant can't be reset now: another of its runs is queued or running in this warehouse, which would run
    on half-reset data or lose its row. None when there is none."""
    cursor.execute(
        """
        select id, product, kind, status from pipeline.runs
        where tenant_id = %s and status in ('queued', 'running') and id <> %s
        order by id
        limit 1
        """,
        (tenant_id, run_id),
    )
    row = cursor.fetchone()
    if row is None:
        return None
    other_id, product, kind, status = row
    return f"Tenant {tenant_id} has run {other_id} ({product} {kind}) {status}: wait for it, then reset again."


def tenant_row_deletes(cursor: Cursor, tenant_id: int) -> list[tuple[str, str]]:
    """Each table with a `tenant_id` in core, marts and staging, found now, as `schema.table`, with the delete of the
    Tenant's rows from it (the Tenant in place). Compared as text: some tables hold tenant_id as text (the display
    alias seeds). Views follow their tables, so none is listed; a partitioned table is, its partitions not (a delete
    from it reaches them).

    Found through pg_catalog, which lists every table whatever the login's privileges (information_schema hides those
    it has none on). Raises WorkFailed when the login can't delete from one of them, before any delete: a reset that
    skipped a table would report success with the Tenant's rows left in it."""
    from psycopg2 import sql

    cursor.execute(
        """
        select n.nspname, c.relname, pg_get_userbyid(c.relowner),
            has_schema_privilege(n.oid, 'USAGE')
                and has_table_privilege(c.oid, 'DELETE')
                and has_column_privilege(c.oid, 'tenant_id', 'SELECT')
        from pg_class c
        join pg_namespace n on n.oid = c.relnamespace
        join pg_attribute a on a.attrelid = c.oid and a.attname = 'tenant_id' and not a.attisdropped
        where c.relkind in ('r', 'p') and not c.relispartition and n.nspname = any(%s)
        order by 1, 2
        """,
        (list(DASHBOARD_RESET_SCHEMAS),),
    )
    tables = cursor.fetchall()
    barred = [(schema, table, owner) for schema, table, owner, deletable in tables if not deletable]
    if barred:
        cursor.execute("select current_user")
        (login,) = cursor.fetchone()
        raise WorkFailed(
            f"{login} can't delete from "
            + ", ".join(f"{schema}.{table} (owner {owner})" for schema, table, owner in barred)
            + f", so the reset deletes nothing rather than leave Tenant {tenant_id}'s rows there. Make {login} own "
            "each, as the superuser ("
            + " ".join(f"alter table {schema}.{table} owner to {login};" for schema, table, _ in barred)
            + f"), or rebuild them as {login}; then reset again."
        )
    return [
        (
            f"{schema}.{table}",
            sql.SQL("delete from {}.{} where tenant_id::text = {}")
            .format(sql.Identifier(schema), sql.Identifier(table), sql.Literal(str(tenant_id)))
            .as_string(cursor),
        )
        for schema, table, _, _ in tables
    ]


def runs_delete(cursor: Cursor, tenant_id: int) -> str:
    """The delete of the Tenant's finished runs, whose history goes with its data. The reset's own run is running, so
    it stays, as does any run queued since the guard read the queue."""
    return cursor.mogrify(
        "delete from pipeline.runs where tenant_id = %s and status in ('succeeded', 'failed')", (tenant_id,)
    ).decode()


def delete_tenant_rows(connection: Connection, tenant_id: int, run_id: int) -> dict[str, int]:
    """In one transaction, so all or none: refuses (WorkFailed) while another of the Tenant's runs is queued or
    running, or when the login can't delete from one of the tables (tenant_row_deletes), then deletes its rows from
    each table, then its finished runs. The rows deleted per `schema.table`, the runs as `pipeline.runs`."""
    deleted: dict[str, int] = {}
    with connection, connection.cursor() as cursor:
        refusal = active_run_refusal(cursor, tenant_id, run_id)
        if refusal is not None:
            raise WorkFailed(refusal)
        statements = [*tenant_row_deletes(cursor, tenant_id), ("pipeline.runs", runs_delete(cursor, tenant_id))]
        for name, statement in statements:
            cursor.execute(statement)
            deleted[name] = cursor.rowcount
    return deleted


def raw_datasets_drop(cursor: Cursor, tenant: Tenant) -> str:
    """The drop of the Tenant's raw datasets and dlt's `_staging` twin of each, with dlt's state tables in them. No
    view depends on them: the genie staging is ephemeral (dbt/dashboard/macros/genie_raw.sql)."""
    from psycopg2 import sql

    schemas = [name for dataset in tenant.datasets.values() for name in (dataset, staging_dataset(dataset))]
    return (
        sql.SQL("drop schema if exists {} cascade")
        .format(sql.SQL(", ").join(sql.Identifier(name) for name in schemas))
        .as_string(cursor)
    )


def drop_raw_datasets(connection: Connection, tenant: Tenant) -> str:
    """Drops the Tenant's raw datasets in one transaction; the statement it ran."""
    with connection, connection.cursor() as cursor:
        statement = raw_datasets_drop(cursor, tenant)
        cursor.execute(statement)
    return statement


def dlt_state_dirs(tenant: Tenant) -> list[tuple[str, Path]]:
    """Each of the Tenant's dlt pipelines (`<slug>_<source>`) with its local working folder, under dlt's pipelines dir:
    `$DLT_DATA_DIR/pipelines` on staging (the `dlt_state` volume), `~/.dlt/pipelines` on dev."""
    from dlt.common.pipeline import get_dlt_pipelines_dir

    pipelines = Path(get_dlt_pipelines_dir())
    return [(name, pipelines / name) for name in (pipeline_name(tenant.slug, source) for source in tenant.datasets)]


def remove_dlt_state(directory: Path, pipeline: str) -> bool:
    """Removes a dlt pipeline's local folder; False when there is none. Refuses (WorkFailed) a path that isn't
    `/…/<pipeline>`: absolute, below a folder, and named after the pipeline."""
    if not (directory.is_absolute() and len(directory.parts) > 2 and directory.name == pipeline):
        raise WorkFailed(f"Not removing {directory}: it isn't a dlt pipeline folder named {pipeline}.")
    if not directory.exists():
        return False
    shutil.rmtree(directory)
    return True


def dashboard_reset_tenant(run: Run, progress: Progress) -> None:
    """Empties a Demo Tenant from its warehouse, after the guards (resettable_tenant), in three steps:

    - `delete`, signed in as the transform, which owns core, marts, staging and pipeline: in one transaction, refused
      while another of the Tenant's runs is queued or running, its rows in every core, marts and staging table with a
      `tenant_id`, then its finished runs (delete_tenant_rows);
    - `raw`, signed in as the loader, which owns the raw datasets: in one transaction, drops the Tenant's raw datasets
      and their `_staging` twins, dlt's state tables with them;
    - `dlt state`: dlt's local folder for each of its pipelines, or the next load would carry on from cursors whose
      rows are gone.

    Two transactions, not one: neither login may write the other's schemas (ADR-044). Each step is safe to run again,
    so a reset that fails part-way is finished by requesting it again.
    """
    from runner.db import connect
    from runner.warehouses import credentials, named

    tenant = resettable_tenant(run)
    warehouse = tenant.warehouse
    progress.plan(["delete", "raw", "dlt state"])
    with progress.step("delete"):
        connection = connect(credentials(named(warehouse)))
        try:
            deleted = delete_tenant_rows(connection, tenant.tenant_id, run.id)
        finally:
            connection.close()
        for name, count in deleted.items():
            if count > 0:
                logger.info("%s: deleted %s rows of Tenant %s", name, count, tenant.tenant_id)
    with progress.step("raw"):
        connection = loader_connection(warehouse)
        try:
            logger.info("%s", drop_raw_datasets(connection, tenant))
        finally:
            connection.close()
    with progress.step("dlt state"):
        for pipeline, directory in dlt_state_dirs(tenant):
            if remove_dlt_state(directory, pipeline):
                logger.info("removed dlt's state for %s: %s", pipeline, directory)
            else:
                logger.info("no dlt state for %s at %s", pipeline, directory)


def dashboard_reset_plan(run: Run, cursor: Cursor) -> list[str]:
    """`dashboard reset_tenant`'s statements, after its guards' outcome: the deletes for the tables found now, the runs
    delete, the drop, and the dlt folders it would remove. A refused reset's plan is the refusal alone."""
    try:
        tenant = resettable_tenant(run)
        refusal = active_run_refusal(cursor, tenant.tenant_id, run.id)
        deletes = tenant_row_deletes(cursor, tenant.tenant_id) if refusal is None else []
    except WorkFailed as error:
        refusal = str(error)
    if refusal is not None:
        return [f"-- refused: {refusal}"]
    sources = ", ".join(sorted(tenant.datasets))
    folders = [
        f"-- step dlt state: remove {directory}" if directory.exists() else f"-- step dlt state: none at {directory}"
        for _, directory in dlt_state_dirs(tenant)
    ]
    return [
        f"-- checks passed: Tenant {tenant.tenant_id} (tenants/{tenant.slug}.toml) loads only {sources}, in "
        f"{tenant.warehouse}; no other run of it is queued or running",
        "-- step delete, as the transform, in one transaction:",
        *(f"{statement};" for _, statement in deletes),
        f"{runs_delete(cursor, tenant.tenant_id)};",
        "-- step raw, as the loader, in one transaction:",
        f"{raw_datasets_drop(cursor, tenant)};",
        *folders,
    ]


KINDS: dict[tuple[str, str], Work] = {
    ("dashboard", "sync"): dashboard_sync,
    ("dashboard", "full_sync"): dashboard_full_sync,
    ("dashboard", "batch_build"): dashboard_batch_build,
    ("dashboard", "reset_tenant"): dashboard_reset_tenant,
    ("cdp", "build"): cdp_build,
    ("cdp", "reset_tenant"): cdp_reset_tenant,
}

# A kind's plan: the statements its work would run, as text to print, with their values in place. It gets the run
# (for a dry run `id` 0, as it is not queued; `warehouse` set) and a cursor on that warehouse, signed in as its
# transform, in a read-only transaction: it may read (to find tables), never write. Only the kinds here offer --dry-run.
Plan = Callable[[Run, "Cursor"], list[str]]

PLANS: dict[tuple[str, str], Plan] = {
    ("dashboard", "reset_tenant"): dashboard_reset_plan,
    ("cdp", "reset_tenant"): cdp_reset_plan,
}


def execute(run: Run, progress: Progress, works: dict[tuple[str, str], Work] = KINDS) -> str | None:
    """Run the work; None when it succeeded, else the error. RunNotActive propagates: there is nothing to record."""
    work = works.get((run.product, run.kind))
    if work is None:
        return f"No work is defined for {run.product} {run.kind}."
    try:
        work(run, progress)
    except RunNotActive:
        raise
    except Exception as error:  # noqa: BLE001 - every failure of a run is recorded the same way
        logger.exception("run %s (%s %s) failed", run.id, run.product, run.kind)
        return progress.error or describe(error)
    return None


def installed_tenant_ids(tenants_dir: Path | None = None) -> tuple[int, ...]:
    """Every Tenant with a tenants/<slug>.toml, in ID order, after checking every file (TenantFileError)."""
    return tuple(tenant.tenant_id for tenant in read_tenants(tenants_dir))
