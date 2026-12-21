"""The nightly trigger: one time for every Tenant, which queues each warehouse's nightly in that warehouse.

| A warehouse of | Queues, in this order                                                                         |
|----------------|-----------------------------------------------------------------------------------------------|
| `dashboard`    | a `full_sync` for each installed Tenant its files place there, in ID order, then a `batch_build` |
| `cdp`          | one `build`                                                                                   |

A warehouse's runs run one at a time, oldest first, so its batch build runs after the loads of the Tenants in it. A
batch build is per warehouse, never per Tenant: dbt builds every Tenant in the database at once. Each warehouse records
the nights queued in it (`pipeline.nightlies`), so a night is queued there once, by whichever runner gets there first,
and a warehouse that couldn't be reached at the time is queued when it can be. A runner that was down at the nightly's
time queues it when it comes back, for up to CATCH_UP after; later than that, the night is skipped, so a deploy in the
day never starts a nightly.
"""

from __future__ import annotations

import logging
from collections.abc import Collection
from datetime import date, datetime, time, timedelta
from zoneinfo import ZoneInfo

from psycopg2.extensions import connection as Connection

from runner.runs import request_run
from runner.warehouses import Warehouse

logger = logging.getLogger(__name__)

CATCH_UP = timedelta(hours=3)
REQUESTED_BY = "nightly"


def due_night(now: datetime, at: time, timezone: ZoneInfo) -> date | None:
    """The night to queue at `now`, or None outside the window from `at` to `at` + CATCH_UP, local time."""
    local = now.astimezone(timezone)
    scheduled = datetime.combine(local.date(), at, tzinfo=timezone)
    if scheduled <= local < scheduled + CATCH_UP:
        return local.date()
    return None


def queue_nightly(
    connection: Connection, night: date, warehouse: Warehouse, tenants: Collection[int]
) -> list[int] | None:
    """Queue the night's runs in the warehouse, once. None when this night was queued there already; else the runs' IDs.

    `tenants` are the installed Tenants whose files place them in this warehouse (none for the CDP's).
    """
    with connection, connection.cursor() as cursor:
        cursor.execute(
            "insert into pipeline.nightlies (night) values (%s) on conflict do nothing returning night", (night,)
        )
        if cursor.fetchone() is None:
            return None
        run_ids = []
        if warehouse.product == "dashboard":
            for tenant_id in sorted(tenants):
                run_ids.append(
                    request_run(cursor, "dashboard", "full_sync", tenant_id=tenant_id, requested_by=REQUESTED_BY)[0]
                )
            run_ids.append(request_run(cursor, "dashboard", "batch_build", requested_by=REQUESTED_BY)[0])
        else:
            run_ids.append(request_run(cursor, "cdp", "build", requested_by=REQUESTED_BY)[0])
    logger.info("queued the nightly for %s in %s: runs %s", night, warehouse.name, run_ids)
    return run_ids
