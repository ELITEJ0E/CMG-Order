from __future__ import annotations

from typing import Any, Callable

import pendulum
from dlt.extract import DltResource

LINEAGE_COLUMNS: dict[str, dict[str, Any]] = {
    "tenant_id": {"data_type": "bigint"},
    "data_source_id": {"data_type": "bigint"},
    "ingested_at": {"data_type": "timestamp", "timezone": True},
}


def stamp_lineage_row(
    tenant_id: int,
    data_source_id: int,
    ingested_at: pendulum.DateTime,
) -> Callable[[dict[str, Any]], dict[str, Any]]:
    ingested_at_value = ingested_at.to_iso8601_string()

    def _stamp(row: dict[str, Any]) -> dict[str, Any]:
        row["tenant_id"] = tenant_id
        row["data_source_id"] = data_source_id
        row["ingested_at"] = ingested_at_value
        return row

    return _stamp


def configure_resource(
    resource: DltResource,
    *,
    tenant_id: int,
    data_source_id: int,
    ingested_at: pendulum.DateTime,
) -> DltResource:
    return (
        resource.add_map(stamp_lineage_row(tenant_id, data_source_id, ingested_at))
        .apply_hints(columns=LINEAGE_COLUMNS)
    )
