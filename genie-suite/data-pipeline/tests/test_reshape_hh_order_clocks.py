from __future__ import annotations

from datetime import datetime
from pathlib import Path

import pytest

from eios_hh.reshape_order_clocks import (
    DEFAULT_OUTLET_HOURS_PATH,
    OrderClocks,
    ReshapedOrderClocks,
    hour_histogram,
    load_outlet_hours,
    parse_trading_hours,
    render_update_sql,
    reshape_order_clocks,
    reshape_order_population,
)


def _clocks(
    *,
    order_id: str = "1001",
    submitted_at: datetime | None = datetime(2025, 6, 15, 3, 15, 30),
    created_at: datetime | None = datetime(2025, 6, 15, 3, 10, 0),
    kitchen_at: datetime | None = datetime(2025, 6, 15, 3, 18, 0),
    ready_at: datetime | None = datetime(2025, 6, 15, 3, 42, 0),
    completed_at: datetime | None = datetime(2025, 6, 15, 4, 5, 0),
) -> OrderClocks:
    return OrderClocks(
        order_id=order_id,
        created_at=created_at,
        submitted_at=submitted_at,
        kitchen_at=kitchen_at,
        ready_at=ready_at,
        completed_at=completed_at,
    )


def test_reshape_order_clocks_golden_hour_for_known_seed() -> None:
    """Golden hour from seed=42 and order_id=1001 — independent of weight table code."""
    result = reshape_order_clocks(_clocks(), seed=42)
    assert result is not None
    assert result.submitted_at is not None
    assert result.submitted_at.hour == 18
    assert result.submitted_at.date() == datetime(2025, 6, 15).date()


def test_reshape_order_clocks_applies_same_offset_to_all_clocks() -> None:
    before = _clocks()
    result = reshape_order_clocks(before, seed=42)
    assert result is not None
    assert result.submitted_at is not None
    offset = result.submitted_at - before.submitted_at
    assert result.kitchen_at == before.kitchen_at + offset
    assert result.ready_at == before.ready_at + offset
    assert result.completed_at == before.completed_at + offset


def test_reshape_order_clocks_preserves_monotonic_lifecycle() -> None:
    result = reshape_order_clocks(_clocks(), seed=42)
    assert result is not None
    assert result.submitted_at is not None
    assert result.kitchen_at is not None
    assert result.ready_at is not None
    assert result.completed_at is not None
    assert result.kitchen_at >= result.submitted_at
    assert result.ready_at >= result.kitchen_at
    assert result.completed_at >= result.ready_at


def test_reshape_order_clocks_preserves_null_clocks() -> None:
    before = _clocks(kitchen_at=None, ready_at=None, completed_at=None)
    result = reshape_order_clocks(before, seed=42)
    assert result is not None
    assert result.kitchen_at is None
    assert result.ready_at is None
    assert result.completed_at is None


def test_reshape_order_clocks_preserves_calendar_date_when_anchor_is_late_night() -> None:
    before = _clocks(
        submitted_at=datetime(2025, 12, 31, 23, 45, 0),
        created_at=datetime(2025, 12, 31, 23, 40, 0),
        kitchen_at=datetime(2025, 12, 31, 23, 50, 0),
        ready_at=datetime(2026, 1, 1, 0, 10, 0),
        completed_at=datetime(2026, 1, 1, 0, 25, 0),
    )
    result = reshape_order_clocks(before, seed=7)
    assert result is not None
    assert result.submitted_at is not None
    assert result.submitted_at.date() == datetime(2025, 12, 31).date()


def test_reshape_order_clocks_skips_when_no_anchor() -> None:
    before = _clocks(submitted_at=None, created_at=None)
    assert reshape_order_clocks(before, seed=42) is None


def test_reshape_order_clocks_uses_created_at_when_submitted_is_null() -> None:
    before = _clocks(
        submitted_at=None,
        created_at=datetime(2025, 6, 15, 8, 0, 0),
        kitchen_at=None,
        ready_at=None,
        completed_at=None,
    )
    result = reshape_order_clocks(before, seed=42)
    assert result is not None
    assert result.submitted_at is None
    assert result.created_at == before.created_at


def test_reshape_population_shifts_volume_into_lunch_and_dinner() -> None:
    population = [
        _clocks(
            order_id=str(order_id),
            submitted_at=datetime(2025, 6, 1, order_id % 24, 0, 0),
            created_at=datetime(2025, 6, 1, order_id % 24, 0, 0),
            kitchen_at=None,
            ready_at=None,
            completed_at=None,
        )
        for order_id in range(24 * 20)
    ]
    reshaped = reshape_order_population(population, seed=99)
    before = hour_histogram(
        [
            ReshapedOrderClocks(
                order_id=order.order_id,
                created_at=order.created_at,
                submitted_at=order.submitted_at,
                kitchen_at=order.kitchen_at,
                ready_at=order.ready_at,
                completed_at=order.completed_at,
                submitted_before=order.submitted_at,
            )
            for order in population
        ],
        field="submitted_at",
    )
    after = hour_histogram(reshaped, field="submitted_at")

    assert before[8] == before[12]
    assert sum(after[h] for h in range(1, 10)) == 0

    lunch = sum(after[h] for h in range(11, 15))
    dinner = sum(after[h] for h in range(18, 22))
    trough = sum(after[h] for h in range(15, 18))
    assert after[0] < lunch
    assert lunch > trough
    assert dinner > lunch
    assert dinner > trough * 2


@pytest.mark.parametrize("seed", [0, 1, 42, 999])
def test_reshape_order_clocks_is_deterministic(seed: int) -> None:
    before = _clocks(order_id="5555")
    first = reshape_order_clocks(before, seed=seed)
    second = reshape_order_clocks(before, seed=seed)
    assert first == second


def test_render_update_sql_writes_mysql_updates() -> None:
    reshaped = reshape_order_clocks(_clocks(order_id="42"), seed=7)
    assert reshaped is not None
    sql = render_update_sql([reshaped], seed=7)
    assert "UPDATE txn_order" in sql
    assert "WHERE order_id = 42;" in sql
    assert "eios_transaction.txn_order" in sql


def test_parse_trading_hours_treats_midnight_close_as_end_of_day() -> None:
    hours = parse_trading_hours("05:00", "00:00")
    assert hours.closes_at_end_of_day is True
    assert not hours.wraps_midnight


def test_parse_trading_hours_overnight_when_close_before_open() -> None:
    hours = parse_trading_hours("07:00", "01:00")
    assert hours.wraps_midnight is True
    assert hours.closes_at_end_of_day is False


def test_reshape_stays_inside_same_day_campus_hours() -> None:
    hours = parse_trading_hours("08:00", "20:00")
    for order_id in range(80):
        result = reshape_order_clocks(_clocks(order_id=str(order_id)), seed=11, hours=hours)
        assert result is not None
        assert result.submitted_at is not None
        clock = result.submitted_at.time()
        assert clock >= hours.opening
        assert clock < hours.closing


def test_reshape_allows_early_morning_on_overnight_drive_thru() -> None:
    hours = parse_trading_hours("07:00", "01:00")
    submitted_hours = set()
    for order_id in range(400):
        result = reshape_order_clocks(_clocks(order_id=str(order_id)), seed=3, hours=hours)
        assert result is not None
        assert result.submitted_at is not None
        hour = result.submitted_at.hour
        submitted_hours.add(hour)
        assert hour not in range(1, 7)
    assert 0 in submitted_hours


def test_reshape_excludes_hours_before_airport_open() -> None:
    hours = parse_trading_hours("05:00", "00:00")
    for order_id in range(60):
        result = reshape_order_clocks(_clocks(order_id=str(order_id)), seed=8, hours=hours)
        assert result is not None
        assert result.submitted_at is not None
        assert result.submitted_at.hour >= 5
        assert result.submitted_at.hour <= 23


def test_reshape_clamps_partial_closing_hour() -> None:
    hours = parse_trading_hours("10:00", "22:30")
    late = False
    for order_id in range(400):
        result = reshape_order_clocks(_clocks(order_id=str(order_id)), seed=5, hours=hours)
        assert result is not None
        assert result.submitted_at is not None
        clock = result.submitted_at.time()
        assert clock >= hours.opening
        assert clock < hours.closing
        if result.submitted_at.hour == 22:
            late = True
            assert result.submitted_at.minute < 30
    assert late


def test_load_outlet_hours_reads_seed_csv() -> None:
    hours = load_outlet_hours(Path(DEFAULT_OUTLET_HOURS_PATH))
    campus = hours["cyberjaya"]
    assert campus.opening.hour == 8
    assert campus.closing.hour == 20
    drive = hours["shah alam drive thru"]
    assert drive.wraps_midnight is True
    airport = hours["klia terminal 1"]
    assert airport.closes_at_end_of_day is True
