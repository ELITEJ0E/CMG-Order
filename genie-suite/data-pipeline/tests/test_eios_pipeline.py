from __future__ import annotations

from unittest.mock import MagicMock

import pendulum
import pytest

from eios.pipeline import backfill_date_windows, backfill_eios


def test_backfill_date_windows_splits_range() -> None:
    start = pendulum.date(2026, 3, 1)
    end = pendulum.date(2026, 3, 15)

    windows = list(backfill_date_windows(start, end, chunk_days=7))

    assert windows == [
        (pendulum.date(2026, 3, 1), pendulum.date(2026, 3, 8)),
        (pendulum.date(2026, 3, 8), pendulum.date(2026, 3, 15)),
    ]


def test_backfill_date_windows_handles_partial_final_chunk() -> None:
    start = pendulum.date(2026, 3, 1)
    end = pendulum.date(2026, 3, 10)

    windows = list(backfill_date_windows(start, end, chunk_days=7))

    assert windows == [
        (pendulum.date(2026, 3, 1), pendulum.date(2026, 3, 8)),
        (pendulum.date(2026, 3, 8), pendulum.date(2026, 3, 10)),
    ]


def test_backfill_eios_calls_load_eios_per_window(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    calls: list[dict[str, object]] = []
    load_info = MagicMock()

    def fake_load_eios(**kwargs: object) -> MagicMock:
        calls.append(kwargs)
        return load_info

    monkeypatch.setattr("eios.pipeline.load_eios", fake_load_eios)
    monkeypatch.setattr(
        "eios.pipeline.pendulum.today",
        lambda _tz: pendulum.datetime(2026, 3, 15, tz="UTC"),
    )

    results = backfill_eios(
        pendulum.date(2026, 3, 1),
        pendulum.date(2026, 3, 15),
        chunk_days=7,
    )

    assert results == [load_info, load_info]
    assert len(calls) == 2
    assert calls[0] == {
        "incremental_start_date": pendulum.date(2026, 3, 1),
        "incremental_end_date": pendulum.date(2026, 3, 8),
        "write_schema_handoff": False,
    }
    assert calls[1] == {
        "incremental_start_date": pendulum.date(2026, 3, 8),
        "incremental_end_date": pendulum.date(2026, 3, 15),
        "write_schema_handoff": True,
    }


def test_backfill_eios_rejects_invalid_date_range() -> None:
    with pytest.raises(ValueError, match="must be before end_date"):
        backfill_eios(
            pendulum.date(2026, 3, 15),
            pendulum.date(2026, 3, 1),
        )
