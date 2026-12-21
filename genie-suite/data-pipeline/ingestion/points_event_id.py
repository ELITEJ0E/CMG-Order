from __future__ import annotations

import hashlib
import json
from typing import Any, Callable

POINTS_EVENT_ID_COLUMN = "pointsEventId"
TRANSACTION_DATETIME_COLUMN = "transactionDateTime"


def canonical_payload_json(row: dict[str, Any]) -> str:
    """Stable JSON for hashing: sorted keys, compact separators, API fields only."""
    payload = {
        key: value
        for key, value in row.items()
        if key != POINTS_EVENT_ID_COLUMN
    }
    return json.dumps(payload, sort_keys=True, separators=(",", ":"), default=str)


def points_event_id(row: dict[str, Any], same_timestamp_index: int) -> str:
    """Synthetic merge key: content hash plus within-timestamp ordinal."""
    material = f"{canonical_payload_json(row)}|{same_timestamp_index}"
    return hashlib.sha256(material.encode("utf-8")).hexdigest()


def make_points_event_id_mapper() -> Callable[[dict[str, Any]], dict[str, Any]]:
    """Stateful map for a ``transactionDateTime DESC`` stream.

    Assigns ``sameTimestampIndex`` 0, 1, 2… among consecutive equal timestamps,
    then sets ``pointsEventId`` from the content hash + that index.

    Caveat: idempotent upsert relies on the API returning same-timestamp rows in
    the same relative order on every fetch. If that tie order isn't stable, a
    same-timestamp event can get a different index (and therefore a different
    pointsEventId) on re-fetch, which merge treats as a new row rather than an
    update — the old row is not deleted, since merge never removes keys missing
    from the current load.
    """
    previous_timestamp: Any = object()
    same_timestamp_index = 0

    def _map(row: dict[str, Any]) -> dict[str, Any]:
        nonlocal previous_timestamp, same_timestamp_index
        timestamp = row.get(TRANSACTION_DATETIME_COLUMN)
        if timestamp == previous_timestamp:
            same_timestamp_index += 1
        else:
            same_timestamp_index = 0
            previous_timestamp = timestamp
        mapped = dict(row)
        mapped[POINTS_EVENT_ID_COLUMN] = points_event_id(
            mapped, same_timestamp_index
        )
        return mapped

    return _map
