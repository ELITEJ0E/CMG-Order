from __future__ import annotations

import logging
from collections.abc import Callable
from typing import Any

from ingestion.run import SPEED_LAYER_TABLES, SUPPORTED_SOURCES, load_tenant_source
from ingestion.tenant_config import find_tenant_slug, tenant_source_slugs, tenant_warehouse
from sync.transform import refresh_speed_layer

logger = logging.getLogger(__name__)

TRANSFORM = "transform"
INGEST_PREFIX = "ingest:"

Emit = Callable[[dict[str, Any]], None]


def plan_steps(tenant_slug: str) -> tuple[str, ...]:
    """Every source in tenants/<slug>.toml, in file order, then the transform.

    The transform refreshes only the speed layer (today's figures); closed days
    are built nightly (the runner's `dashboard batch_build`, runner/work.py).
    """
    sources = tenant_source_slugs(tenant_slug)
    if not sources:
        raise ValueError(f"tenants/{tenant_slug}.toml has no [sources.*]")
    unsupported = [source for source in sources if source not in SUPPORTED_SOURCES]
    if unsupported:
        raise ValueError(
            f"tenants/{tenant_slug}.toml has unsupported sources {unsupported}; "
            f"expected any of {SUPPORTED_SOURCES}"
        )
    return (*(INGEST_PREFIX + source for source in sources), TRANSFORM)


def run_sync(
    tenant_id: int,
    emit: Emit,
    *,
    all_tables: bool = False,
    warehouse: str | None = None,
    ingest: Callable[..., Any] = load_tenant_source,
    transform: Callable[[str], None] = refresh_speed_layer,
) -> bool:
    """Run the Tenant's steps in order, stopping at the first failure.

    Each ingest reads only the tables the speed layer needs (SPEED_LAYER_TABLES),
    unless `all_tables`: the nightly Sync, which also feeds the batch build.
    The loads and the transform reach the Tenant's warehouse, as its file names
    it; `warehouse`, when given (the runner's run), must be that one, so a Tenant
    moved after its run was queued fails the run rather than loading elsewhere.
    """
    try:
        tenant_slug = find_tenant_slug(tenant_id)
        steps = plan_steps(tenant_slug)
        placed = tenant_warehouse(tenant_slug)
        if warehouse is not None and warehouse != placed:
            raise ValueError(
                f"Tenant {tenant_id} is in warehouse {placed} now (tenants/{tenant_slug}.toml), "
                f"but this run was queued for {warehouse}: queue it again."
            )
    except ValueError as error:
        emit({"event": "failed", "step": "plan", "error": str(error)})
        return False

    for step in steps:
        emit({"event": "step_started", "step": step})
        try:
            if step == TRANSFORM:
                transform(placed)
            else:
                source_slug = step.removeprefix(INGEST_PREFIX)
                only_tables = None if all_tables else SPEED_LAYER_TABLES.get(source_slug)
                ingest(tenant_slug, source_slug, only_tables=only_tables)
        except Exception as error:
            logger.exception("sync step %s failed for tenant %s", step, tenant_slug)
            emit({"event": "failed", "step": step, "error": f"{type(error).__name__}: {error}"})
            return False
        emit({"event": "step_finished", "step": step})

    return True
