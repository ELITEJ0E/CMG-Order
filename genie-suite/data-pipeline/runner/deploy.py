"""Rebuild on deploy: when the runner starts (a deploy recreates it), it queues a build of each product set to rebuild on
deploy (PIPELINE_REBUILD_ON_DEPLOY), in each of the product's warehouses whose last successful build there ran with
another fingerprint (runner/fingerprint.py). A warehouse never built successfully builds too.

| Product     | Queues        | In                                                                         |
|-------------|---------------|----------------------------------------------------------------------------|
| `cdp`       | `build`       | `cdp_warehouse`, the CDP's one warehouse                                   |
| `dashboard` | `batch_build` | each warehouse holding an installed Tenant (runner/warehouses.py)          |

Staging sets `cdp` only: the Dashboard's marts are incremental, so a batch build would not rebuild them.

The request goes through `request_run` like any other, so it joins the same build already queued or running (a nightly,
or one an earlier start queued). Each run records the fingerprint it ran with (runner/child.py), so after the build
succeeds, the next start finds the same fingerprint and queues nothing. A build that fails is queued again at the next
start, not before; one that failed only at its Demo data tests (`demo data`) built its data, so it counts as built
(runner/work.py, BUILT_ITS_DATA).
"""

from __future__ import annotations

import logging
from collections.abc import Callable, Collection, Sequence

from psycopg2.extensions import connection as Connection

from runner.fingerprint import fingerprint as product_fingerprint
from runner.runs import request_run
from runner.work import BUILT_ITS_DATA
from runner.warehouses import Warehouse

logger = logging.getLogger(__name__)

REBUILD_KINDS = {"cdp": "build", "dashboard": "batch_build"}
REQUESTED_BY = "deploy"


def last_built_fingerprint(connection: Connection, product: str) -> str | None:
    """The fingerprint the product's last build in the warehouse that built its data ran with (BUILT_ITS_DATA: it
    succeeded, or failed only at `demo data`); None when it has none."""
    with connection, connection.cursor() as cursor:
        cursor.execute(
            f"""
            select fingerprint from pipeline.runs
            where product = %s and kind = %s and tenant_id is null and {BUILT_ITS_DATA}
            order by finished_at desc, id desc
            limit 1
            """,
            (product, REBUILD_KINDS[product]),
        )
        row = cursor.fetchone()
    return row[0] if row else None


def queue_rebuild(
    connection: Connection, warehouse: Warehouse, fingerprint: Callable[[str], str] = product_fingerprint
) -> int | None:
    """Queue a build of the warehouse's product there when its fingerprint changed since its last successful build there.
    The run's ID, queued or joined; None when the last build ran with the same fingerprint."""
    product = warehouse.product
    current = fingerprint(product)
    built = last_built_fingerprint(connection, product)
    if built == current:
        logger.info("%s in %s: built with fingerprint %s already, no rebuild", product, warehouse.name, current[:12])
        return None
    with connection, connection.cursor() as cursor:
        run_id, queued = request_run(cursor, product, REBUILD_KINDS[product], requested_by=REQUESTED_BY)
    logger.info(
        "%s in %s: fingerprint %s, last built with %s: %s run %s",
        product,
        warehouse.name,
        current[:12],
        built[:12] if built else "none",
        "queued" if queued else "joined",
        run_id,
    )
    return run_id


def queue_rebuilds(
    connection_to: Callable[[str], Connection],
    warehouses: Sequence[Warehouse],
    products: Collection[str],
    fingerprint: Callable[[str], str] = product_fingerprint,
) -> dict[str, int]:
    """At a start: `queue_rebuild` in each warehouse of a product set to rebuild on deploy. The run queued or joined in
    each warehouse that needs one, by warehouse name."""
    queued = {}
    for warehouse in warehouses:
        if warehouse.product not in products:
            continue
        run_id = queue_rebuild(connection_to(warehouse.name), warehouse, fingerprint)
        if run_id is not None:
            queued[warehouse.name] = run_id
    return queued
