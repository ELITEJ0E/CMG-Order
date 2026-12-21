from __future__ import annotations

import random
from datetime import date, datetime, timedelta
from decimal import Decimal

import pytest

from eios_hh.live_orders import (
    NextIds,
    NoTemplateFits,
    TemplateOrder,
    TemplatePayment,
    build_demo_orders,
    end_of_window,
    place_recent,
    place_today_so_far,
)
from eios_hh.standin import DEMO_ID_BASE

DAY = date(2026, 10, 22)


def _template(created_at: datetime, *, order_id: int = 92352, lifecycle_minutes: int = 18) -> TemplateOrder:
    completed_at = created_at + timedelta(minutes=lifecycle_minutes)
    order = {
        "order_id": order_id,
        "order_no": "AUG26-140061-20260807-01",
        "store_id": "140061",
        "channel_id": "SHOPEEFOOD",
        "customer_id": 0,
        "grand_total": Decimal("69.95"),
        "created_at": created_at,
        "submitted_at": created_at,
        "kitchen_at": created_at + timedelta(minutes=2),
        "ready_at": completed_at - timedelta(minutes=1),
        "completed_at": completed_at,
        "updated_at": datetime(2026, 8, 10, 18, 14, 47),
    }
    items = (
        {"order_item_id": 239067, "order_id": order_id, "line_no": 1, "item_code": "BUR-001", "created_at": created_at},
        {"order_item_id": 239068, "order_id": order_id, "line_no": 2, "item_code": "BUR-001", "created_at": created_at},
    )
    payment = TemplatePayment(
        payment={
            "payment_id": order_id,
            "order_id": order_id,
            "payment_no": "PAY-AUG26-140061-20260807-01",
            "paid_amount": Decimal("69.95"),
            "paid_at": completed_at,
        },
        lines=(
            {
                "payment_line_id": order_id,
                "payment_id": order_id,
                "method_code": "EWALLET",
                "amount": Decimal("69.95"),
                "reference_no": "EWALLET-PAY-AUG26-140061-20260807-01",
            },
        ),
    )
    return TemplateOrder(order=order, items=items, payments=(payment,))


def test_lifecycle_runs_to_the_last_clock() -> None:
    template = _template(datetime(2026, 8, 7, 11, 27), lifecycle_minutes=18)
    assert template.lifecycle == timedelta(minutes=18)


def test_place_today_so_far_keeps_time_of_day_up_to_now() -> None:
    lunch = _template(datetime(2026, 8, 7, 12, 0))
    dinner = _template(datetime(2026, 8, 7, 19, 0))
    placed = place_today_so_far(
        [lunch, dinner], day=DAY, now=datetime(2026, 10, 22, 15, 0), count=5, rng=random.Random(1)
    )
    assert [created for _, created in placed] == [datetime(2026, 10, 22, 12, 0)] * 5


def test_place_today_so_far_needs_a_template_placed_by_now() -> None:
    with pytest.raises(NoTemplateFits, match="--minutes"):
        place_today_so_far(
            [_template(datetime(2026, 8, 7, 12, 0))],
            day=DAY,
            now=datetime(2026, 10, 22, 11, 59),
            count=1,
            rng=random.Random(1),
        )


def test_place_recent_creates_orders_in_the_window() -> None:
    now = datetime(2026, 10, 22, 15, 7, 30)
    templates = [_template(datetime(2026, 8, 7, 12, 0), lifecycle_minutes=40)]
    placed = place_recent(templates, now=now, minutes=15, count=50, rng=random.Random(3))
    assert len(placed) == 50
    for _, created in placed:
        assert now - timedelta(minutes=15, seconds=59) <= created <= now
        assert created.second == 0
    assert placed == sorted(placed, key=lambda item: item[1])


def test_place_recent_needs_templates() -> None:
    with pytest.raises(NoTemplateFits, match="seed"):
        place_recent([], now=datetime(2026, 10, 22, 15, 0), minutes=10, count=1, rng=random.Random(1))


def test_build_demo_orders_moves_clocks_and_takes_demo_ids() -> None:
    template = _template(datetime(2026, 8, 7, 11, 27))
    created = datetime(2026, 10, 22, 11, 27)
    demo = build_demo_orders([(template, created), (template, created)], NextIds())

    first, second = demo.orders
    assert (first["order_id"], second["order_id"]) == (DEMO_ID_BASE, DEMO_ID_BASE + 1)
    assert first["order_no"] == f"DEMO-140061-20261022-{DEMO_ID_BASE}"
    assert first["submitted_at"] == created
    assert first["kitchen_at"] == created + timedelta(minutes=2)
    assert first["completed_at"] == created + timedelta(minutes=18)
    assert first["updated_at"] == first["completed_at"]
    assert first["grand_total"] == Decimal("69.95")
    assert template.order["order_id"] == 92352  # the template is left as it was

    assert [item["order_item_id"] for item in demo.items] == [DEMO_ID_BASE + n for n in range(4)]
    assert {item["order_id"] for item in demo.items[:2]} == {DEMO_ID_BASE}
    assert demo.items[0]["created_at"] == created

    payment = demo.payments[0]
    assert payment["payment_id"] == DEMO_ID_BASE
    assert payment["payment_no"] == f"PAY-{first['order_no']}"
    assert payment["paid_at"] == created + timedelta(minutes=18)

    line = demo.payment_lines[0]
    assert (line["payment_line_id"], line["payment_id"]) == (DEMO_ID_BASE, DEMO_ID_BASE)
    assert line["reference_no"] == f"EWALLET-{payment['payment_no']}"


def test_build_demo_orders_continues_after_existing_demo_ids() -> None:
    ids = NextIds(order_id=DEMO_ID_BASE + 40, order_item_id=DEMO_ID_BASE + 91)
    demo = build_demo_orders([(_template(datetime(2026, 8, 7, 12, 0)), datetime(2026, 10, 22, 12, 0))], ids)
    assert demo.orders[0]["order_id"] == DEMO_ID_BASE + 40
    assert demo.items[0]["order_item_id"] == DEMO_ID_BASE + 91
    assert ids.order_id == DEMO_ID_BASE + 41


def test_end_of_window() -> None:
    now = datetime(2026, 10, 22, 15, 0)
    assert end_of_window(DAY, now) == now
    assert end_of_window(date(2026, 10, 15), now) == datetime(2026, 10, 15, 23, 59, 59)
    with pytest.raises(ValueError, match="future"):
        end_of_window(date(2026, 10, 23), now)
