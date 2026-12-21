from __future__ import annotations

from ingestion.points_event_id import (
    POINTS_EVENT_ID_COLUMN,
    make_points_event_id_mapper,
    points_event_id,
)


def _sample_row(**overrides: object) -> dict[str, object]:
    row: dict[str, object] = {
        "accName": "Ada",
        "accContact": "60123456789",
        "storeName": "MADAM KWANS KLCC",
        "pointsReference": "MK-110001-151011_20260803",
        "pointsCollected": 70,
        "pointsRedeemed": 0,
        "transactionDateTime": "2026-08-03T02:10:43.022Z",
        "exchangeType": "ORDER",
        "exchangeProcess": "Yes",
        "adminID": None,
        "source": "POS",
        "loyaltyPointsConfigID": "ORDER",
        "loyaltyPointsCustomerId": "6a6fed30fa2a966f54830865",
    }
    row.update(overrides)
    return row


def test_points_event_id_stable_for_identical_payload_and_index() -> None:
    row = _sample_row()
    assert points_event_id(row, 0) == points_event_id(dict(row), 0)


def test_points_event_id_changes_when_field_changes() -> None:
    base = points_event_id(_sample_row(), 0)
    changed = points_event_id(_sample_row(pointsCollected=71), 0)
    assert base != changed


def test_points_event_id_changes_when_same_timestamp_index_changes() -> None:
    row = _sample_row()
    assert points_event_id(row, 0) != points_event_id(row, 1)


def test_mapper_assigns_distinct_ids_for_same_timestamp_ties() -> None:
    mapper = make_points_event_id_mapper()
    ts = "2026-08-03T02:10:43.022Z"
    first = mapper(_sample_row(transactionDateTime=ts, pointsReference="A"))
    second = mapper(_sample_row(transactionDateTime=ts, pointsReference="B"))
    third = mapper(
        _sample_row(transactionDateTime="2026-08-03T01:00:00.000Z", pointsReference="C")
    )

    assert first[POINTS_EVENT_ID_COLUMN] != second[POINTS_EVENT_ID_COLUMN]
    assert first[POINTS_EVENT_ID_COLUMN] != third[POINTS_EVENT_ID_COLUMN]
    assert second[POINTS_EVENT_ID_COLUMN] != third[POINTS_EVENT_ID_COLUMN]


def test_mapper_identical_payloads_at_same_timestamp_stay_distinct() -> None:
    mapper = make_points_event_id_mapper()
    row = _sample_row()
    first = mapper(dict(row))
    second = mapper(dict(row))
    assert first[POINTS_EVENT_ID_COLUMN] != second[POINTS_EVENT_ID_COLUMN]


def test_mapper_replay_is_stable() -> None:
    rows = [
        _sample_row(transactionDateTime="2026-08-03T02:00:00Z", pointsReference="A"),
        _sample_row(transactionDateTime="2026-08-03T02:00:00Z", pointsReference="B"),
        _sample_row(transactionDateTime="2026-08-03T01:00:00Z", pointsReference="C"),
    ]
    first_pass = [make_points_event_id_mapper()(dict(r)) for r in rows]
    # Fresh mapper state, same ordered sequence
    second_pass = [make_points_event_id_mapper()(dict(r)) for r in rows]
    assert [r[POINTS_EVENT_ID_COLUMN] for r in first_pass] == [
        r[POINTS_EVENT_ID_COLUMN] for r in second_pass
    ]
