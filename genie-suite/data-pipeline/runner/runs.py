"""A warehouse's run queue, `pipeline.runs` (migrations/0001_runs.sql): requests, claims, heartbeats and outcomes.

Every function works on one warehouse's connection: a run's warehouse is the database it is queued in, and the runner
holds a connection to each warehouse it serves (runner/service.py). Functions that take a cursor run inside the
caller's transaction; those that take a connection commit their own. A runner changes a run only while it holds it:
every write after the claim names the run's `runner` and status `running`, so once the run is settled elsewhere (its
timeout, the stuck-run check) a late write changes nothing.
"""

from __future__ import annotations

import logging
from collections.abc import Callable, Collection, Sequence
from datetime import datetime
from typing import Any

import psycopg2
import psycopg2.errors
from psycopg2.extensions import connection as Connection
from psycopg2.extensions import cursor as Cursor
from psycopg2.extras import Json

from runner.work import TENANT_KINDS, Run, demo_tenant_refusal

logger = logging.getLogger(__name__)

ACTIVE = ("queued", "running")

# The steps still running when a run is failed from outside its process: they failed with it.
_FAIL_RUNNING_STEPS = """
    steps = (
        select coalesce(jsonb_agg(
            case when entry ->> 'status' = 'running'
                then entry || jsonb_build_object('status', 'failed', 'finished_at', now())
                else entry end
            order by position), '[]'::jsonb)
        from jsonb_array_elements(runs.steps) with ordinality as steps(entry, position)
    )
"""


class RequestRefused(ValueError):
    pass


def request_run(
    cursor: Cursor,
    product: str,
    kind: str,
    *,
    tenant_id: int | None = None,
    requested_by: str,
    requested_by_user: str | None = None,
) -> tuple[int, bool]:
    """Queue a run in the cursor's warehouse, or merge the request into the same work already queued or running there.

    The caller chooses the warehouse: a Tenant's run goes in the warehouse its file names, a batch build in the one it
    builds, the CDP's in `cdp_warehouse`. Returns the run's ID, and True when this request queued it. The Dashboard
    does the same in PHP (TenantSync).
    """
    if (kind in TENANT_KINDS) != (tenant_id is not None):
        raise RequestRefused(f"{product} {kind} {'needs' if kind in TENANT_KINDS else 'takes no'} Tenant.")
    refusal = demo_tenant_refusal(kind, tenant_id)
    if refusal is not None:
        raise RequestRefused(refusal)
    for _ in range(3):
        cursor.execute(
            """
            insert into pipeline.runs (product, kind, tenant_id, requested_by, requested_by_user)
            values (%s, %s, %s, %s, %s)
            on conflict do nothing
            returning id
            """,
            (product, kind, tenant_id, requested_by, requested_by_user),
        )
        inserted = cursor.fetchone()
        if inserted is not None:
            return inserted[0], True
        cursor.execute(
            """
            select id from pipeline.runs
            where product = %s and kind = %s and tenant_id is not distinct from %s and status in %s
            """,
            (product, kind, tenant_id, ACTIVE),
        )
        active = cursor.fetchone()
        if active is not None:
            return active[0], False
        # The active run settled in between: this request can have a run of its own.
    raise RuntimeError(f"Could not queue {product} {kind}: the same work kept settling and queuing.")


def next_queued(connection: Connection, products: Collection[str]) -> tuple[datetime, int] | None:
    """When the oldest run this warehouse would let a runner claim now was requested, and its ID; None when it has none.
    The runner compares warehouses by it, to claim the oldest across them."""
    with connection, connection.cursor() as cursor:
        cursor.execute(
            """
            select requested_at, id from pipeline.runs as queued
            where status = 'queued' and product = any(%s)
                and not exists (
                    select from pipeline.runs as running
                    where running.product = queued.product and running.status = 'running'
                )
            order by id
            limit 1
            """,
            (sorted(products),),
        )
        row = cursor.fetchone()
    return (row[0], row[1]) if row else None


def _claim_once(
    cursor: Cursor, products: Collection[str], runner: str, timeout_for: Callable[[str], int], warehouse: str
) -> Run | None:
    cursor.execute(
        """
        select id, product, kind, tenant_id
        from pipeline.runs as queued
        where status = 'queued'
            and product = any(%s)
            and not exists (
                select from pipeline.runs as running
                where running.product = queued.product and running.status = 'running'
            )
        order by id
        limit 1
        for update skip locked
        """,
        (sorted(products),),
    )
    row = cursor.fetchone()
    if row is None:
        return None
    run_id, product, kind, tenant_id = row
    timeout = timeout_for(kind)
    cursor.execute(
        """
        update pipeline.runs
        set status = 'running', runner = %s, timeout_seconds = %s,
            started_at = now(), heartbeat_at = now(), steps = '[]', step = null, error = null
        where id = %s
        """,
        (runner, timeout, run_id),
    )
    return Run(run_id, product, kind, tenant_id, timeout, warehouse)


def claim_next(
    connection: Connection,
    products: Collection[str],
    runner: str,
    timeout_for: Callable[[str], int],
    warehouse: str,
) -> Run | None:
    """Claim the warehouse's oldest queued run of an installed product, unless one of its runs is running; else None.

    `for update skip locked` keeps two runners off the same row. Two runners that each claim a different run of the
    warehouse at once collide on `runs_one_running`: the later one tries again, and then sees the other's run running.
    Runs in two warehouses share nothing, so they may run at once.
    """
    for _ in range(3):
        try:
            with connection, connection.cursor() as cursor:
                return _claim_once(cursor, products, runner, timeout_for, warehouse)
        except psycopg2.errors.UniqueViolation:
            continue
    return None


def load_run(connection: Connection, run_id: int, runner: str, warehouse: str) -> Run | None:
    """The run, if this runner holds it and it is still running."""
    with connection, connection.cursor() as cursor:
        cursor.execute(
            """
            select id, product, kind, tenant_id, timeout_seconds from pipeline.runs
            where id = %s and runner = %s and status = 'running'
            """,
            (run_id, runner),
        )
        row = cursor.fetchone()
    return Run(*row, warehouse=warehouse) if row else None


def record_fingerprint(connection: Connection, run_id: int, runner: str, fingerprint: str) -> bool:
    """The fingerprint the run runs with (runner/fingerprint.py). False once the run is no longer this runner's."""
    with connection, connection.cursor() as cursor:
        cursor.execute(
            "update pipeline.runs set fingerprint = %s where id = %s and runner = %s and status = 'running'",
            (fingerprint, run_id, runner),
        )
        return cursor.rowcount == 1


def save_steps(
    connection: Connection, run_id: int, runner: str, steps: Sequence[dict[str, Any]], step: str | None
) -> bool:
    with connection, connection.cursor() as cursor:
        cursor.execute(
            """
            update pipeline.runs set steps = %s, step = %s, heartbeat_at = now()
            where id = %s and runner = %s and status = 'running'
            """,
            (Json(list(steps)), step, run_id, runner),
        )
        return cursor.rowcount == 1


def touch(connection: Connection, run_id: int, runner: str) -> bool:
    """The heartbeat. False when the run is no longer this runner's."""
    with connection, connection.cursor() as cursor:
        cursor.execute(
            "update pipeline.runs set heartbeat_at = now() where id = %s and runner = %s and status = 'running'",
            (run_id, runner),
        )
        return cursor.rowcount == 1


def succeed(connection: Connection, run_id: int, runner: str) -> bool:
    with connection, connection.cursor() as cursor:
        cursor.execute(
            """
            update pipeline.runs set status = 'succeeded', finished_at = now(), heartbeat_at = now()
            where id = %s and runner = %s and status = 'running'
            """,
            (run_id, runner),
        )
        return cursor.rowcount == 1


def fail(connection: Connection, run_id: int, runner: str, error: str) -> bool:
    """Fail a run this runner holds. Steps still marked running fail with it."""
    with connection, connection.cursor() as cursor:
        cursor.execute(
            f"""
            update pipeline.runs set status = 'failed', error = %s, finished_at = now(), {_FAIL_RUNNING_STEPS}
            where id = %s and runner = %s and status = 'running'
            """,
            (error, run_id, runner),
        )
        return cursor.rowcount == 1


def fail_stuck(connection: Connection, stale_seconds: int) -> list[int]:
    """Fail every running run whose heartbeat stopped: its runner crashed or lost the database.

    A run still beating past its deadline (its timeout, with the same slack) fails too, in case the runner that holds
    it is wedged rather than gone.
    """
    with connection, connection.cursor() as cursor:
        cursor.execute(
            f"""
            update pipeline.runs
            set status = 'failed', finished_at = now(), {_FAIL_RUNNING_STEPS},
                error = case when heartbeat_at < now() - make_interval(secs => %(stale)s)
                    then 'The runner stopped while the run was running: no heartbeat since '
                        || to_char(heartbeat_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS') || ' UTC.'
                    else 'Timed out after ' || timeout_seconds || ' seconds.' end
            where status = 'running'
                and (heartbeat_at < now() - make_interval(secs => %(stale)s)
                    or started_at < now() - make_interval(secs => timeout_seconds + %(stale)s))
            returning id
            """,
            {"stale": stale_seconds},
        )
        return [row[0] for row in cursor.fetchall()]


def expire_queued(connection: Connection, max_wait_seconds: int) -> list[int]:
    """Give up runs that waited in the queue too long: run hours late, they would mislead more than help."""
    with connection, connection.cursor() as cursor:
        cursor.execute(
            """
            update pipeline.runs
            set status = 'failed', finished_at = now(),
                error = 'Waited in the queue for more than ' || %(wait)s || ' seconds, so it was not run.'
            where status = 'queued' and requested_at < now() - make_interval(secs => %(wait)s)
            returning id
            """,
            {"wait": max_wait_seconds},
        )
        return [row[0] for row in cursor.fetchall()]


def refuse(connection: Connection, reason: Callable[[str, str, int | None], str | None]) -> list[int]:
    """Fail each queued run that `reason(product, kind, tenant_id)` gives a reason for, with that reason as its error:
    the runner's refusals (a product or Tenant not installed here, a Tenant whose file names another warehouse)."""
    refused = []
    with connection, connection.cursor() as cursor:
        cursor.execute(
            "select id, product, kind, tenant_id from pipeline.runs where status = 'queued' order by id "
            "for update skip locked"
        )
        for run_id, product, kind, tenant_id in cursor.fetchall():
            error = reason(product, kind, tenant_id)
            if error is None:
                continue
            cursor.execute(
                """
                update pipeline.runs set status = 'failed', finished_at = now(), error = %s
                where id = %s and status = 'queued'
                """,
                (error, run_id),
            )
            refused.append(run_id)
    return refused


def get_run(connection: Connection, run_id: int) -> dict[str, Any] | None:
    with connection, connection.cursor() as cursor:
        cursor.execute("select * from pipeline.runs where id = %s", (run_id,))
        row = cursor.fetchone()
        if row is None:
            return None
        return dict(zip([column.name for column in cursor.description], row))


def recent_runs(connection: Connection, limit: int) -> list[dict[str, Any]]:
    with connection, connection.cursor() as cursor:
        cursor.execute("select * from pipeline.runs order by id desc limit %s", (limit,))
        names = [column.name for column in cursor.description]
        return [dict(zip(names, row)) for row in cursor.fetchall()]
