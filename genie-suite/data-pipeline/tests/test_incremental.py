from __future__ import annotations

import pendulum
import pytest

from ingestion.incremental import SECONDS_PER_DAY, lookback_incremental


@pytest.fixture(autouse=True)
def fixed_today(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(
        "ingestion.incremental.pendulum.today",
        lambda _tz: pendulum.datetime(2026, 7, 6, tz="UTC"),
    )


def test_timestamp_cursor_gets_naive_datetime_bounds_and_a_lag_in_seconds() -> None:
    incremental = lookback_incremental("created_at", lookback_days=7)

    assert incremental.cursor_path == "created_at"
    assert incremental.initial_value == pendulum.naive(2026, 6, 29)
    assert isinstance(incremental.initial_value, pendulum.DateTime)
    assert incremental.lag == 7.0 * SECONDS_PER_DAY


def test_date_cursor_gets_date_bounds_and_a_lag_in_days() -> None:
    incremental = lookback_incremental("effective_from", lookback_days=7, cursor_is_date=True)

    assert incremental.initial_value == pendulum.date(2026, 6, 29)
    assert not isinstance(incremental.initial_value, pendulum.DateTime)
    assert incremental.lag == 7.0


def test_start_date_overrides_the_lookback() -> None:
    incremental = lookback_incremental(
        "ORT_DATE", lookback_days=7, start_date=pendulum.date(2026, 1, 1)
    )

    assert incremental.initial_value == pendulum.naive(2026, 1, 1)
    assert incremental.lag == 7.0 * SECONDS_PER_DAY


def test_end_date_bounds_a_backfill_without_lag() -> None:
    incremental = lookback_incremental(
        "ORT_DATE",
        lookback_days=7,
        start_date=pendulum.date(2026, 3, 1),
        end_date=pendulum.date(2026, 3, 8),
    )

    assert incremental.initial_value == pendulum.naive(2026, 3, 1)
    assert incremental.end_value == pendulum.naive(2026, 3, 8)
    assert incremental.lag is None


def test_lag_never_moves_the_window_before_the_initial_value() -> None:
    """The comparison that raised `can't compare DateTime to Date` on every second run."""
    from dlt.extract.incremental.lag import apply_lag

    incremental = lookback_incremental("joined_at", lookback_days=7, start_date=pendulum.date(2024, 1, 1))

    assert apply_lag(
        incremental.lag, incremental.initial_value, pendulum.naive(2026, 6, 29), max
    ) == pendulum.naive(2026, 6, 22)
