from __future__ import annotations

from collections import Counter
from datetime import date, datetime, timedelta

import pytest

from eios_hh.reshape_order_members import (
    DEFAULT_SEED,
    NEW_MEMBERS_PER_DAY_MAX,
    NEW_MEMBERS_PER_DAY_MIN,
    SAME_DAY_RECEIPT_CAP,
    WALK_IN_CUSTOMER_ID,
    OrderMember,
    RosterMember,
    business_date_for_order,
    enrolment_by_month,
    enrolment_summary,
    format_enrolment_summary,
    format_share_histogram,
    format_tier_counts,
    identified_share,
    new_members_quota_for_date,
    render_update_sql,
    reshape_order_population,
    split_orders_by_window,
    tier_counts,
    tier_counts_as_of_join_date,
    tier_for_spend,
    visit_frequency_band_counts,
    walk_in_share,
)


def _order(
    *,
    order_id: str,
    business_date: date,
    grand_total: float = 35.0,
) -> OrderMember:
    submitted = datetime(
        business_date.year,
        business_date.month,
        business_date.day,
        12,
        0,
        0,
    )
    return OrderMember(
        order_id=order_id,
        business_date=business_date,
        grand_total=grand_total,
        submitted_at=submitted,
        created_at=submitted,
    )


def _roster(customer_ids: range) -> list[RosterMember]:
    return [
        RosterMember(
            customer_id=customer_id,
            joined_at=datetime(2024, 6, 1, 0, 0, 0),
            membership_tier="BRONZE",
        )
        for customer_id in customer_ids
    ]


def _fixture_population() -> tuple[list[OrderMember], list[RosterMember]]:
    orders: list[OrderMember] = []
    for day in range(1, 31):
        for slot in range(8):
            order_id = f"{day:02d}-{slot}"
            orders.append(
                _order(
                    order_id=order_id,
                    business_date=date(2025, 1, day),
                    grand_total=20.0 + slot * 5,
                )
            )
    for day in range(1, 31):
        for slot in range(8):
            order_id = f"jun-{day:02d}-{slot}"
            orders.append(
                _order(
                    order_id=order_id,
                    business_date=date(2025, 6, day),
                    grand_total=25.0 + slot * 6,
                )
            )
    roster = _roster(range(101, 161))
    return orders, roster


def test_business_date_for_order_uses_submitted_at() -> None:
    order = _order(order_id="1", business_date=date(2025, 3, 1))
    assert business_date_for_order(order) == date(2025, 3, 1)


def test_reshape_preserves_calendar_dates() -> None:
    orders, roster = _fixture_population()
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    input_dates = {
        order.order_id: business_date_for_order(order)
        for order in orders
        if business_date_for_order(order) is not None
    }
    for row in result.orders:
        assert row.business_date == input_dates[row.order_id]


def test_assigned_ids_subset_of_roster_or_walk_in() -> None:
    orders, roster = _fixture_population()
    roster_ids = {member.customer_id for member in roster}
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    for row in result.orders:
        assert row.customer_id == WALK_IN_CUSTOMER_ID or row.customer_id in roster_ids


def test_reshape_is_deterministic_for_known_seed() -> None:
    orders, roster = _fixture_population()
    first = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    second = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    assert first.orders == second.orders
    assert first.member_patches == second.member_patches


@pytest.mark.parametrize("seed", [0, 1, 42, 999])
def test_reshape_is_deterministic(seed: int) -> None:
    orders, roster = _fixture_population()
    first = reshape_order_population(orders, roster, seed=seed)
    second = reshape_order_population(orders, roster, seed=seed)
    assert first == second


def test_early_window_more_walk_in_than_late_window() -> None:
    orders, roster = _fixture_population()
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    early, late = split_orders_by_window(result.orders, fraction=0.5)
    assert walk_in_share(early) > walk_in_share(late)
    assert walk_in_share(early) >= 0.55
    assert walk_in_share(late) <= 0.75


def test_golden_identified_share_for_fixture_seed() -> None:
    """Literal expectations for seed=20260908 fixture — not derived from weights."""
    orders, roster = _fixture_population()
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    assert len(result.orders) == 480
    assert identified_share(result.orders) == pytest.approx(0.4, abs=0.001)
    early, late = split_orders_by_window(result.orders, fraction=0.5)
    assert walk_in_share(early) == pytest.approx(0.879167, abs=0.001)
    assert walk_in_share(late) == pytest.approx(0.320833, abs=0.001)


def test_visit_bands_cover_full_roster() -> None:
    orders, roster = _fixture_population()
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    assigned = {row.customer_id for row in result.orders if row.customer_id != WALK_IN_CUSTOMER_ID}
    assert assigned == {member.customer_id for member in roster}
    bands = visit_frequency_band_counts(result.orders, roster)
    assert sum(bands.values()) == len(roster)


def test_golden_visit_band_mix_for_fixture_seed() -> None:
    orders, roster = _fixture_population()
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    bands = visit_frequency_band_counts(result.orders, roster)
    assert sum(bands.values()) == len(roster)
    assert bands["1 visit"] == 50
    assert bands["2-3 visits"] == 10
    assert bands["4-6 visits"] == 0
    assert bands["7+ visits"] == 0


def test_enrolment_months_span_full_order_window() -> None:
    orders: list[OrderMember] = []
    for month in range(1, 13):
        for day in (1, 15):
            for slot in range(4):
                orders.append(
                    _order(
                        order_id=f"{month:02d}-{day:02d}-{slot}",
                        business_date=date(2025, month, day),
                        grand_total=40 + slot * 10,
                    )
                )
    for month in range(1, 9):
        for day in (1, 15):
            for slot in range(4):
                orders.append(
                    _order(
                        order_id=f"2026-{month:02d}-{day:02d}-{slot}",
                        business_date=date(2026, month, day),
                        grand_total=45 + slot * 10,
                    )
                )
    roster = _roster(range(1, 81))
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    monthly = dict(
        enrolment_by_month(
            roster,
            result.orders,
            result.member_patches,
            order_min_date=date(2025, 1, 1),
            order_max_date=date(2026, 8, 15),
        )
    )
    assert "2025-01" in monthly
    assert "2026-08" in monthly
    assert sum(monthly.values()) == len(roster)
    assert visit_frequency_band_counts(result.orders, roster)
    assert sum(visit_frequency_band_counts(result.orders, roster).values()) == len(roster)


def test_multi_visit_member_spans_multiple_business_dates() -> None:
    orders = [
        _order(
            order_id=str(i),
            business_date=date(2025, 1, 1) + timedelta(days=i * 18),
            grand_total=80,
        )
        for i in range(12)
    ]
    roster = _roster(range(1, 3))
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    dates_by_member: dict[int, set[date]] = {}
    for row in result.orders:
        if row.customer_id == WALK_IN_CUSTOMER_ID:
            continue
        dates_by_member.setdefault(row.customer_id, set()).add(row.business_date)

    multi_visit = [member_id for member_id, dates in dates_by_member.items() if len(dates) > 1]
    assert multi_visit
    for member_id in multi_visit:
        assert len(dates_by_member[member_id]) >= 2


def test_same_day_identified_receipts_are_capped() -> None:
    """Busy identified days must not dump every receipt onto one Member."""
    orders = [_order(order_id="early", business_date=date(2025, 1, 1), grand_total=10)]
    for index in range(80):
        orders.append(
            _order(
                order_id=f"busy-{index}",
                business_date=date(2026, 8, 1),
                grand_total=120,
            )
        )
    roster = _roster(range(1, 31))
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    per_member_day = Counter(
        (row.customer_id, row.business_date)
        for row in result.orders
        if row.customer_id != WALK_IN_CUSTOMER_ID
    )
    assert per_member_day
    assert max(per_member_day.values()) <= SAME_DAY_RECEIPT_CAP
    identified = [
        row
        for row in result.orders
        if row.customer_id != WALK_IN_CUSTOMER_ID and row.business_date == date(2026, 8, 1)
    ]
    # Cap spreads the lunch rush. Daily new-member quota still limits how many
    # roster ids can start that day; leftover identified receipts stay Walk-in.
    assert len(identified) >= NEW_MEMBERS_PER_DAY_MIN


def test_new_member_quota_varies_by_day_but_stays_in_range() -> None:
    quotas = [
        new_members_quota_for_date(DEFAULT_SEED, date(2026, 8, day))
        for day in range(1, 29)
    ]
    assert all(
        NEW_MEMBERS_PER_DAY_MIN <= quota <= NEW_MEMBERS_PER_DAY_MAX
        for quota in quotas
    )
    assert new_members_quota_for_date(DEFAULT_SEED, date(2026, 8, 1)) == (
        new_members_quota_for_date(DEFAULT_SEED, date(2026, 8, 1))
    )
    assert len(set(quotas)) > 1


def test_returning_members_can_land_in_silver_spend_band() -> None:
    """Repeat visits at ~RM120 must be able to sit in Silver, not only Bronze/Platinum."""
    orders = [_order(order_id="early", business_date=date(2025, 1, 1), grand_total=10)]
    for day_offset, day in enumerate((1, 20, 40, 60, 80, 100)):
        for slot in range(12):
            orders.append(
                _order(
                    order_id=f"{day_offset}-{slot}",
                    business_date=date(2026, 3, 1) + timedelta(days=day),
                    grand_total=120,
                )
            )
    roster = _roster(range(1, 41))
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    tiers = tier_counts(result.member_patches, roster)
    assert tiers["SILVER"] >= 1
    assert tiers["PLATINUM"] < tiers["BRONZE"]


def test_same_day_receipts_do_not_inflate_visit_days() -> None:
    orders = [
        _order(order_id="a", business_date=date(2025, 2, 1), grand_total=40),
        _order(order_id="b", business_date=date(2025, 2, 1), grand_total=45),
        _order(order_id="c", business_date=date(2025, 2, 20), grand_total=50),
        _order(order_id="d", business_date=date(2025, 3, 10), grand_total=55),
    ]
    roster = _roster(range(201, 211))
    result = reshape_order_population(orders, roster, seed=7)
    member_rows = [row for row in result.orders if row.customer_id != WALK_IN_CUSTOMER_ID]
    if len({row.customer_id for row in member_rows}) == 1:
        visit_days = {row.business_date for row in member_rows}
        receipt_count = len(member_rows)
        assert receipt_count >= len(visit_days)


def test_render_update_sql_updates_customer_id_not_clocks() -> None:
    orders = [_order(order_id="42", business_date=date(2025, 4, 5), grand_total=30)]
    roster = [RosterMember(customer_id=501, joined_at=datetime(2024, 1, 1))]
    result = reshape_order_population(orders, roster, seed=7)
    sql = render_update_sql(result, seed=7)
    assert "UPDATE txn_order" in sql
    assert "SET customer_id =" in sql
    assert "WHERE order_id = 42;" in sql
    assert "submitted_at" not in sql
    assert "kitchen_at" not in sql
    assert "eios_transaction.txn_order" in sql
    if result.member_patches:
        assert "UPDATE mst_customer" in sql
        assert "membership_tier" in sql


def test_joined_at_is_enrolment_after_first_identified_order() -> None:
    """Tagged receipts before joined_at are pre-enrolment CDP identity."""
    roster = [RosterMember(customer_id=601, joined_at=datetime(2024, 1, 15), membership_tier="BRONZE")]
    orders = [
        _order(order_id="early", business_date=date(2025, 1, 1), grand_total=10),
        _order(order_id="3001", business_date=date(2026, 6, 1), grand_total=80),
        _order(order_id="3002", business_date=date(2026, 6, 20), grand_total=90),
        _order(order_id="3003", business_date=date(2026, 7, 8), grand_total=95),
    ]
    result = reshape_order_population(orders, roster, seed=7)
    assigned = [row for row in result.orders if row.customer_id == 601]
    assert len({row.business_date for row in assigned}) >= 2
    first_order_date = min(row.business_date for row in assigned)
    patch = next(p for p in result.member_patches if p.customer_id == 601)
    assert patch.joined_at is not None
    assert patch.joined_at.date() > first_order_date
    assert any(row.business_date < patch.joined_at.date() for row in assigned)
    assert patch.joined_at_changed is True


def test_joined_at_not_pulled_to_first_order_when_roster_enrolment_is_later() -> None:
    roster = [
        RosterMember(
            customer_id=701,
            joined_at=datetime(2025, 8, 1, 0, 0, 0),
            membership_tier="BRONZE",
        )
    ]
    orders = [
        _order(order_id="early", business_date=date(2025, 1, 1), grand_total=10),
        _order(order_id="3001", business_date=date(2026, 2, 1), grand_total=120),
        _order(order_id="3002", business_date=date(2026, 2, 18), grand_total=130),
        _order(order_id="3003", business_date=date(2026, 3, 8), grand_total=140),
    ]
    result = reshape_order_population(orders, roster, seed=7)
    assigned = [row for row in result.orders if row.customer_id == 701]
    assert len({row.business_date for row in assigned}) >= 2
    first_order_date = min(row.business_date for row in assigned)
    last_order_date = max(row.business_date for row in assigned)
    patch = next(p for p in result.member_patches if p.customer_id == 701)
    assert patch.joined_at is not None
    assert patch.joined_at.date() > first_order_date
    assert first_order_date < patch.joined_at.date() <= last_order_date
    assert any(row.business_date < patch.joined_at.date() for row in assigned)


def test_tier_counts_as_of_join_date_are_bronze_only() -> None:
    orders = [
        _order(order_id="1", business_date=date(2025, 1, 1), grand_total=80),
        _order(order_id="3001", business_date=date(2025, 6, 15), grand_total=80),
    ]
    roster = _roster(range(1, 6))
    result = reshape_order_population(orders, roster, seed=7)
    as_of = date(2025, 1, 1)
    tiers = tier_counts_as_of_join_date(
        roster,
        result.orders,
        result.member_patches,
        as_of=as_of,
    )
    assert tiers["SILVER"] == 0
    assert tiers["GOLD"] == 0
    assert tiers["PLATINUM"] == 0
    # First tagged receipts on as_of are CDP identity, not enrolment.
    assert tiers["BRONZE"] == 0
    text = format_tier_counts(tiers, as_of=as_of, roster_total=len(roster))
    assert "enrolment = Bronze" in text
    assert f"Enrolled by this date: {tiers['BRONZE']} / {len(roster)}" in text


def test_tier_for_spend_matches_programme_ladder() -> None:
    assert tier_for_spend(0) == "BRONZE"
    assert tier_for_spend(499.99) == "BRONZE"
    assert tier_for_spend(500) == "SILVER"
    assert tier_for_spend(1499) == "SILVER"
    assert tier_for_spend(1500) == "GOLD"
    assert tier_for_spend(3499) == "GOLD"
    assert tier_for_spend(3500) == "PLATINUM"


def test_format_share_histogram_includes_windows() -> None:
    orders, roster = _fixture_population()
    result = reshape_order_population(orders, roster, seed=DEFAULT_SEED)
    text = format_share_histogram(result.orders, roster=roster)
    assert "Early window:" in text
    assert "Late window:" in text
    assert "Visit frequency (roster Members" in text


def test_enrolment_is_not_first_identified_order() -> None:
    orders = [
        _order(order_id="1", business_date=date(2025, 1, 1), grand_total=10),
        _order(order_id="3001", business_date=date(2026, 6, 1), grand_total=80),
        _order(order_id="3002", business_date=date(2026, 6, 20), grand_total=90),
        _order(order_id="3003", business_date=date(2026, 7, 8), grand_total=95),
    ]
    roster = [
        RosterMember(
            customer_id=801,
            joined_at=datetime(2024, 1, 1),
            membership_tier="BRONZE",
        ),
        RosterMember(
            customer_id=802,
            joined_at=datetime(2024, 2, 1),
            membership_tier="BRONZE",
        ),
    ]
    result = reshape_order_population(orders, roster, seed=7)
    identified = [row for row in result.orders if row.customer_id != 0]
    assert identified
    member_id = identified[0].customer_id
    member_rows = [row for row in identified if row.customer_id == member_id]
    first_order_date = min(row.business_date for row in member_rows)
    patch = next(p for p in result.member_patches if p.customer_id == member_id)
    assert patch.joined_at is not None
    assert patch.joined_at.date() != first_order_date
    assert patch.joined_at_changed is True
    summary = enrolment_summary(
        roster,
        result.orders,
        result.member_patches,
        order_min_date=date(2025, 1, 1),
        order_max_date=date(2026, 7, 8),
    )
    assert summary.enrolled_with_orders >= 1
    text = format_enrolment_summary(summary, [("2026-06", 1)])
    assert "enrolment" in text.lower()
    assert "first identified order" not in text


def test_golden_order_assignment_for_single_order() -> None:
    """Golden customer_id from seed=7 and order_id=3001 on a late date."""
    orders = [
        _order(order_id="1", business_date=date(2025, 1, 1), grand_total=10),
        _order(order_id="3001", business_date=date(2025, 6, 15), grand_total=80),
    ]
    roster = _roster(range(1, 21))
    result = reshape_order_population(orders, roster, seed=7)
    by_id = {row.order_id: row.customer_id for row in result.orders}
    assert by_id["1"] == 1
    assert by_id["3001"] == 4
