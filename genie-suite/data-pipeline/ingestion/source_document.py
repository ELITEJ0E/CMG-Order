from __future__ import annotations

from copy import deepcopy
from typing import Any, Callable

from dlt.extract import DltResource

from ingestion.lineage import LINEAGE_COLUMNS

PAYLOAD_COLUMN = "payload"
PAYLOAD_COLUMN_HINT: dict[str, Any] = {"data_type": "json"}

_LINEAGE_KEYS = frozenset(LINEAGE_COLUMNS)


def wrap_source_document(
    row: dict[str, Any],
    *,
    document_key: str,
) -> dict[str, Any]:
    """Wrap a source document row with a promoted key and complete JSON payload."""
    payload = deepcopy(row)
    return {
        document_key: row[document_key],
        PAYLOAD_COLUMN: payload,
    }


def make_source_document_mapper(
    *,
    document_key: str,
) -> Callable[[dict[str, Any]], dict[str, Any]]:
    def _map(row: dict[str, Any]) -> dict[str, Any]:
        return wrap_source_document(row, document_key=document_key)

    return _map


def configure_source_document_resource(
    resource: DltResource,
    *,
    document_key: str,
) -> DltResource:
    """Apply source-document envelope before lineage stamping."""
    return resource.add_map(
        make_source_document_mapper(document_key=document_key)
    ).apply_hints(
        columns={
            document_key: {},
            PAYLOAD_COLUMN: PAYLOAD_COLUMN_HINT,
        }
    )
