from __future__ import annotations

from typing import Any

import dlt
import pendulum
from dlt.extract.incremental import Incremental

SECONDS_PER_DAY = 86_400


def lookback_incremental(
    cursor_column: str,
    lookback_days: int,
    *,
    start_date: pendulum.Date | None = None,
    end_date: pendulum.Date | None = None,
    cursor_is_date: bool = False,
) -> Incremental[Any]:
    """A date-bounded incremental that re-reads the last `lookback_days` on every run.

    The bounds take the cursor's type: dlt compares them with the stored last value,
    and a Date against a DateTime raises. dlt applies `lag` in days to a date cursor
    but in seconds to a timestamp cursor. Timestamp cursors are naive
    (`timestamp without time zone` in the EIOS SQL Server sources).
    """

    def bound(day: pendulum.Date) -> pendulum.Date | pendulum.DateTime:
        return day if cursor_is_date else pendulum.naive(day.year, day.month, day.day)

    start = start_date or pendulum.today("UTC").subtract(days=lookback_days).date()
    kwargs: dict[str, Any] = {"initial_value": bound(start)}
    if end_date is not None:
        # stateless bounded window; end_value excludes persisted cursor updates
        kwargs["end_value"] = bound(end_date)
    else:
        kwargs["lag"] = float(lookback_days if cursor_is_date else lookback_days * SECONDS_PER_DAY)

    return dlt.sources.incremental(cursor_column, **kwargs)
