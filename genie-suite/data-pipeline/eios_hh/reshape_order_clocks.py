"""Reshape HH order header clocks for realistic restaurant daypart peaks.

Pure module — no database I/O. See scripts/reshape_hh_order_clocks.py for apply.
"""

from __future__ import annotations

import csv
import hashlib
from dataclasses import dataclass
from datetime import date, datetime, time, timedelta
from pathlib import Path
from typing import Literal

# Hour-of-day weights. Store opening hours mask this table (closed hours → 0).
# 00: late-night tail (overnight stores only after mask)
# 01–09: 0
# 10: low open
# 11–14: lunch
# 15–17: trough
# 18–20: dinner (highest)
# 21–23: close tail
HOUR_WEIGHTS: tuple[int, ...] = (
    1,  # 00
    0,
    0,
    0,
    0,
    0,
    0,
    0,
    0,
    0,  # 01-09
    3,  # 10
    18,
    22,
    20,
    16,  # 11–14 lunch
    4,
    3,
    2,  # 15–17 trough
    24,
    28,
    26,  # 18–20 dinner (highest)
    10,  # 21
    4,
    2,  # 22–23
)

DEFAULT_SEED = 20260908
SECONDS_PER_DAY = 24 * 3600
DEFAULT_OUTLET_HOURS_PATH = (
    Path(__file__).resolve().parent.parent / "dbt" / "dashboard" / "seeds" / "seed_eios_hh_outlets.csv"
)


@dataclass(frozen=True)
class TradingHours:
    opening: time
    closing: time

    @property
    def closes_at_end_of_day(self) -> bool:
        return self.closing == time(0, 0) and self.opening != time(0, 0)

    @property
    def wraps_midnight(self) -> bool:
        if self.closes_at_end_of_day:
            return False
        return self.closing <= self.opening


def parse_trading_hours(opening: str, closing: str) -> TradingHours:
    return TradingHours(
        opening=_parse_clock(opening),
        closing=_parse_clock(closing),
    )


def _parse_clock(value: str) -> time:
    hour_text, minute_text = value.strip().split(":")
    return time(int(hour_text), int(minute_text))


def load_outlet_hours(path: Path | None = None) -> dict[str, TradingHours]:
    hours_path = path or DEFAULT_OUTLET_HOURS_PATH
    lookup: dict[str, TradingHours] = {}
    with hours_path.open(newline="", encoding="utf-8") as handle:
        for row in csv.DictReader(handle):
            name = (row.get("outlet_name") or "").strip()
            opening = (row.get("opening_time") or "").strip()
            closing = (row.get("closing_time") or "").strip()
            if not name or not opening or not closing:
                continue
            lookup[name.casefold()] = parse_trading_hours(opening, closing)
    return lookup


def lookup_outlet_hours(
    outlet_name: str | None,
    hours_by_outlet: dict[str, TradingHours] | None,
) -> TradingHours | None:
    if not outlet_name or not hours_by_outlet:
        return None
    return hours_by_outlet.get(outlet_name.casefold())


def _seconds_since_midnight(clock: time) -> int:
    return clock.hour * 3600 + clock.minute * 60 + clock.second


def _trading_segments(hours: TradingHours) -> tuple[tuple[int, int], ...]:
    open_s = _seconds_since_midnight(hours.opening)
    close_s = _seconds_since_midnight(hours.closing)
    if hours.closes_at_end_of_day:
        return ((open_s, SECONDS_PER_DAY),)
    if close_s > open_s:
        return ((open_s, close_s),)
    return ((open_s, SECONDS_PER_DAY), (0, close_s))


def _hour_overlap_seconds(hour: int, hours: TradingHours) -> tuple[int, int] | None:
    hour_start = hour * 3600
    hour_end = hour_start + 3600
    overlaps: list[tuple[int, int]] = []
    for start, end in _trading_segments(hours):
        lo = max(hour_start, start)
        hi = min(hour_end, end)
        if lo < hi:
            overlaps.append((lo, hi))
    if not overlaps:
        return None
    return overlaps[0]


def _constrained_weights(hours: TradingHours | None) -> tuple[int, ...]:
    if hours is None:
        return HOUR_WEIGHTS
    constrained = tuple(
        weight if _hour_overlap_seconds(hour, hours) is not None else 0
        for hour, weight in enumerate(HOUR_WEIGHTS)
    )
    if sum(constrained) > 0:
        return constrained
    return tuple(
        1 if _hour_overlap_seconds(hour, hours) is not None else 0
        for hour in range(24)
    )


@dataclass(frozen=True)
class OrderClocks:
    order_id: str
    created_at: datetime | None
    submitted_at: datetime | None
    kitchen_at: datetime | None
    ready_at: datetime | None
    completed_at: datetime | None
    outlet_name: str | None = None


@dataclass(frozen=True)
class ReshapedOrderClocks:
    order_id: str
    created_at: datetime | None
    submitted_at: datetime | None
    kitchen_at: datetime | None
    ready_at: datetime | None
    completed_at: datetime | None
    submitted_before: datetime | None


def _order_digest(seed: int, order_id: str) -> bytes:
    payload = f"{seed}:{order_id}".encode()
    return hashlib.sha256(payload).digest()


def _digest_int(digest: bytes, offset: int) -> int:
    start = (offset * 4) % max(1, len(digest) - 3)
    return int.from_bytes(digest[start : start + 4], "big")


def _weighted_hour(digest: bytes, weights: tuple[int, ...] = HOUR_WEIGHTS) -> int:
    total = sum(weights)
    if total <= 0:
        raise ValueError("HOUR_WEIGHTS must sum to a positive value")

    pick = _digest_int(digest, 0) % total
    cumulative = 0
    for hour, weight in enumerate(weights):
        if weight <= 0:
            continue
        cumulative += weight
        if pick < cumulative:
            return hour
    return max(hour for hour, weight in enumerate(weights) if weight > 0)


def _time_of_day_for_hour(
    digest: bytes,
    hour: int,
    hours: TradingHours | None = None,
) -> time:
    if hours is None:
        minute = _digest_int(digest, 1) % 60
        second = _digest_int(digest, 2) % 60
        return time(hour=hour, minute=minute, second=second)

    overlap = _hour_overlap_seconds(hour, hours)
    if overlap is None:
        raise ValueError(f"hour {hour} is outside trading hours")
    start, end = overlap
    span = end - start
    picked = start + (_digest_int(digest, 1) % span)
    return time(hour=picked // 3600, minute=(picked % 3600) // 60, second=picked % 60)


def _combine_date_and_time(anchor_date: date, clock_time: time) -> datetime:
    return datetime(
        anchor_date.year,
        anchor_date.month,
        anchor_date.day,
        clock_time.hour,
        clock_time.minute,
        clock_time.second,
    )


def _anchor_timestamp(order: OrderClocks) -> datetime | None:
    return order.submitted_at or order.created_at


def _shift_timestamp(
    value: datetime | None,
    *,
    offset: timedelta,
) -> datetime | None:
    if value is None:
        return None
    return value + offset


def reshape_order_clocks(
    order: OrderClocks,
    *,
    seed: int = DEFAULT_SEED,
    hours: TradingHours | None = None,
) -> ReshapedOrderClocks | None:
    anchor = _anchor_timestamp(order)
    if anchor is None:
        return None

    digest = _order_digest(seed, order.order_id)
    weights = _constrained_weights(hours)
    target_hour = _weighted_hour(digest, weights)
    target_time = _time_of_day_for_hour(digest, target_hour, hours)
    new_submitted = _combine_date_and_time(anchor.date(), target_time)

    if order.submitted_at is None:
        return ReshapedOrderClocks(
            order_id=order.order_id,
            created_at=order.created_at,
            submitted_at=None,
            kitchen_at=order.kitchen_at,
            ready_at=order.ready_at,
            completed_at=order.completed_at,
            submitted_before=None,
        )

    offset = new_submitted - order.submitted_at
    return ReshapedOrderClocks(
        order_id=order.order_id,
        created_at=order.created_at,
        submitted_at=new_submitted,
        kitchen_at=_shift_timestamp(order.kitchen_at, offset=offset),
        ready_at=_shift_timestamp(order.ready_at, offset=offset),
        completed_at=_shift_timestamp(order.completed_at, offset=offset),
        submitted_before=order.submitted_at,
    )


def reshape_order_population(
    orders: list[OrderClocks],
    *,
    seed: int = DEFAULT_SEED,
    hours: TradingHours | None = None,
    hours_by_outlet: dict[str, TradingHours] | None = None,
) -> list[ReshapedOrderClocks]:
    reshaped: list[ReshapedOrderClocks] = []
    for order in orders:
        outlet_hours = hours
        if hours is None and hours_by_outlet is not None:
            outlet_hours = lookup_outlet_hours(order.outlet_name, hours_by_outlet)
        result = reshape_order_clocks(order, seed=seed, hours=outlet_hours)
        if result is not None:
            reshaped.append(result)
    return reshaped


HistogramField = Literal["submitted_at", "submitted_before"]


def hour_histogram(
    orders: list[ReshapedOrderClocks],
    *,
    field: HistogramField = "submitted_at",
) -> dict[int, int]:
    counts = {hour: 0 for hour in range(24)}
    for order in orders:
        timestamp = getattr(order, field)
        if timestamp is None:
            continue
        counts[timestamp.hour] += 1
    return counts


def format_histogram(counts: dict[int, int]) -> str:
    total = sum(counts.values())
    lines: list[str] = []
    for hour in range(24):
        count = counts.get(hour, 0)
        pct = (100.0 * count / total) if total else 0.0
        bar = "#" * int(round(pct / 2))
        lines.append(f"{hour:02d}: {count:5d} ({pct:5.1f}%) {bar}")
    return "\n".join(lines)


def format_mysql_timestamp(value: datetime | None) -> str:
    if value is None:
        return "NULL"
    return f"'{value.strftime('%Y-%m-%d %H:%M:%S')}'"


def render_update_sql(
    orders: list[ReshapedOrderClocks],
    *,
    seed: int,
    schema: str = "eios_transaction",
) -> str:
    header = f"""-- HH order header clock reshape (seed={seed})
-- Warehouse replay: genie_analytics.raw_hh_eios."txn_order"
-- POS replay: {schema}.txn_order
--
-- Columns updated: submitted_at, kitchen_at, ready_at, completed_at
-- created_at, money, status, and line tables are untouched.
--
-- After POS apply: run a full extract of txn_order so warehouse stays aligned.
-- After warehouse apply: dbt run --full-refresh -s stg_eios_hh_orders+
"""
    if not orders:
        return header + "\n-- No rows to update.\n"

    statements: list[str] = [header.rstrip(), ""]
    for order in orders:
        if order.submitted_at is None:
            continue
        statements.append(
            "UPDATE txn_order\n"
            f"SET submitted_at = {format_mysql_timestamp(order.submitted_at)},\n"
            f"    kitchen_at = {format_mysql_timestamp(order.kitchen_at)},\n"
            f"    ready_at = {format_mysql_timestamp(order.ready_at)},\n"
            f"    completed_at = {format_mysql_timestamp(order.completed_at)}\n"
            f"WHERE order_id = {order.order_id};\n"
        )
    return "\n".join(statements)
