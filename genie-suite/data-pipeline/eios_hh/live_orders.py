"""Demo orders for the HH EIOS stand-in, so a Sync has new trading to bring in.

Pure module — no database I/O. See scripts/hh_eios_standin.py for apply.

Each demo order copies a recent POS order (its basket, prices, tax, channel, service
type, Member and payment lines) and moves its clocks to the demo time, keeping the
offsets between them. Totals therefore stay consistent and every sold item_code is one
the POS already sells.
"""

from __future__ import annotations

import random
from dataclasses import dataclass, field
from datetime import date, datetime, time, timedelta
from typing import Any

from eios_hh.standin import DEMO_ID_BASE

ORDER_CLOCKS: tuple[str, ...] = ("created_at", "submitted_at", "kitchen_at", "ready_at", "completed_at")

Row = dict[str, Any]


class NoTemplateFits(ValueError):
    pass


@dataclass(frozen=True)
class TemplatePayment:
    payment: Row
    lines: tuple[Row, ...] = ()


@dataclass(frozen=True)
class TemplateOrder:
    order: Row
    items: tuple[Row, ...] = ()
    payments: tuple[TemplatePayment, ...] = ()

    @property
    def created_at(self) -> datetime:
        return self.order["created_at"]

    @property
    def lifecycle(self) -> timedelta:
        """Created to the last clock (order or payment): how long the order takes to finish."""
        clocks = [self.order[name] for name in ORDER_CLOCKS if self.order.get(name) is not None]
        clocks += [p.payment["paid_at"] for p in self.payments if p.payment.get("paid_at") is not None]
        return max(clocks) - self.created_at


@dataclass
class NextIds:
    """Next free id per table; demo ids start at DEMO_ID_BASE."""

    order_id: int = DEMO_ID_BASE
    order_item_id: int = DEMO_ID_BASE
    payment_id: int = DEMO_ID_BASE
    payment_line_id: int = DEMO_ID_BASE

    def take(self, name: str) -> int:
        value = getattr(self, name)
        setattr(self, name, value + 1)
        return value


@dataclass
class DemoOrders:
    orders: list[Row] = field(default_factory=list)
    items: list[Row] = field(default_factory=list)
    payments: list[Row] = field(default_factory=list)
    payment_lines: list[Row] = field(default_factory=list)


def place_today_so_far(
    templates: list[TemplateOrder],
    *,
    day: date,
    now: datetime,
    count: int,
    rng: random.Random,
) -> list[tuple[TemplateOrder, datetime]]:
    """Orders at their template's time of day on `day`, created by `now`.

    Templates keep the POS's own daypart mix (lunch and dinner peaks, store hours).
    """
    candidates = [template for template in templates if datetime.combine(day, template.created_at.time()) <= now]
    if not candidates:
        raise NoTemplateFits(
            f"No recent POS order was placed by {now:%H:%M} on {day}; use --minutes to place orders now."
        )
    picked = rng.choices(candidates, k=count)
    return sorted(
        ((template, datetime.combine(day, template.created_at.time())) for template in picked),
        key=lambda placed: placed[1],
    )


def place_recent(
    templates: list[TemplateOrder],
    *,
    now: datetime,
    minutes: int,
    count: int,
    rng: random.Random,
) -> list[tuple[TemplateOrder, datetime]]:
    """Orders created in the last `minutes` (minute clocks, like the POS).

    Kitchen, ready and completed clocks follow the template, so the newest orders
    finish a few minutes after `now`, as orders still in the kitchen would.
    """
    if not templates:
        raise NoTemplateFits("The stand-in has no POS orders to copy; run `seed` first.")
    start = now - timedelta(minutes=minutes)
    placed = [
        (template, (start + (now - start) * rng.random()).replace(second=0, microsecond=0))
        for template in rng.choices(templates, k=count)
    ]
    return sorted(placed, key=lambda item: item[1])


def build_demo_orders(placed: list[tuple[TemplateOrder, datetime]], ids: NextIds) -> DemoOrders:
    demo = DemoOrders()
    for template, created_at in placed:
        _copy_order(template, created_at, ids, demo)
    return demo


def _shift(value: datetime | None, delta: timedelta) -> datetime | None:
    return None if value is None else value + delta


def _copy_order(template: TemplateOrder, created_at: datetime, ids: NextIds, demo: DemoOrders) -> None:
    delta = created_at - template.created_at
    order_id = ids.take("order_id")
    order_no = f"DEMO-{template.order['store_id']}-{created_at:%Y%m%d}-{order_id}"

    order = dict(template.order, order_id=order_id, order_no=order_no)
    for name in ORDER_CLOCKS:
        order[name] = _shift(template.order.get(name), delta)
    order["updated_at"] = created_at + template.lifecycle
    demo.orders.append(order)

    for item in template.items:
        demo.items.append(
            dict(
                item,
                order_item_id=ids.take("order_item_id"),
                order_id=order_id,
                created_at=_shift(item["created_at"], delta),
            )
        )

    for template_payment in template.payments:
        payment_id = ids.take("payment_id")
        payment_no = f"PAY-{order_no}"
        demo.payments.append(
            dict(
                template_payment.payment,
                payment_id=payment_id,
                order_id=order_id,
                payment_no=payment_no,
                paid_at=_shift(template_payment.payment["paid_at"], delta),
            )
        )
        for line in template_payment.lines:
            demo.payment_lines.append(
                dict(
                    line,
                    payment_line_id=ids.take("payment_line_id"),
                    payment_id=payment_id,
                    reference_no=(
                        None if line.get("reference_no") is None else f"{line['method_code']}-{payment_no}"
                    ),
                )
            )


def end_of_window(day: date, now: datetime) -> datetime:
    """Orders land up to `now` on today, across the whole day on a past day."""
    if day > now.date():
        raise ValueError(f"{day} is in the future")
    return now if day == now.date() else datetime.combine(day, time.max).replace(microsecond=0)
