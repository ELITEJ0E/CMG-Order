"""Reshape HH order member identity for realistic loyalty programme growth.

Pure module — no database I/O. See scripts/reshape_hh_order_members.py for apply.
"""

from __future__ import annotations

import hashlib
from dataclasses import dataclass, field
from datetime import date, datetime, timedelta
from typing import Literal

WALK_IN_CUSTOMER_ID = 0
DEFAULT_SEED = 20260908

# Identified-receipt probability (0–100) by decile of calendar span.
# Early deciles stay mostly Walk-in; late deciles identify more Members.
# Whole-file mix lands near ~40% identified / ~60% Walk-in.
IDENTIFIED_WEIGHTS: tuple[int, ...] = (
    0,
    4,
    10,
    18,
    26,
    34,
    42,
    50,
    55,
    62,
)

TIER_LADDER: tuple[tuple[str, float], ...] = (
    ("PLATINUM", 3500.0),
    ("GOLD", 1500.0),
    ("SILVER", 500.0),
    ("BRONZE", 0.0),
)

VISIT_GAP_MIN_DAYS = 16
VISIT_GAP_MAX_DAYS = 30
# Same-day reuse is extra tickets on one visit, not a whole lunch rush
# on one Member (that skip-jumps Bronze → Platinum). A busy day's
# identified capacity is (visitors that day) × this cap.
SAME_DAY_RECEIPT_CAP = 2
# New roster ids minted per calendar day (inclusive). Each day draws one
# integer in this range from the reshape seed so enrolment drips instead of
# emptying the roster on the first busy weeks.
NEW_MEMBERS_PER_DAY_MIN = 0
NEW_MEMBERS_PER_DAY_MAX = 4
# Single-visit Members enrol after the tagged receipt (CDP already knew them).
# Clamped to the order-file end so New members still land inside the span.
ENROLMENT_LAG_MIN_DAYS = 1
ENROLMENT_LAG_MAX_DAYS = 21

FREQUENCY_BANDS: tuple[tuple[str, int, int | None], ...] = (
    ("1 visit", 1, 1),
    ("2-3 visits", 2, 3),
    ("4-6 visits", 4, 6),
    ("7+ visits", 7, None),
)


@dataclass(frozen=True)
class OrderMember:
    order_id: str
    business_date: date
    grand_total: float
    submitted_at: datetime | None = None
    created_at: datetime | None = None


@dataclass(frozen=True)
class RosterMember:
    customer_id: int
    joined_at: datetime | None = None
    membership_tier: str = "BRONZE"


@dataclass(frozen=True)
class ReshapedOrderMember:
    order_id: str
    customer_id: int
    business_date: date


@dataclass(frozen=True)
class MemberSnapshotPatch:
    customer_id: int
    membership_tier: str
    joined_at: datetime | None
    joined_at_changed: bool


@dataclass(frozen=True)
class ReshapePopulationResult:
    orders: list[ReshapedOrderMember]
    member_patches: list[MemberSnapshotPatch]


def _order_digest(seed: int, order_id: str) -> bytes:
    payload = f"{seed}:{order_id}".encode()
    return hashlib.sha256(payload).digest()


def _digest_int(digest: bytes, offset: int) -> int:
    start = (offset * 4) % max(1, len(digest) - 3)
    return int.from_bytes(digest[start : start + 4], "big")


def business_date_for_order(order: OrderMember) -> date | None:
    anchor = order.submitted_at or order.created_at
    if anchor is None:
        return order.business_date if order.business_date else None
    return anchor.date()


def tier_for_spend(spend_rm: float) -> str:
    for tier_name, threshold in TIER_LADDER:
        if spend_rm >= threshold:
            return tier_name
    return "BRONZE"


def _date_progress(business_date: date, min_date: date, max_date: date) -> float:
    if min_date >= max_date:
        return 0.0
    span = (max_date - min_date).days
    if span <= 0:
        return 0.0
    return (business_date - min_date).days / span


def _identified_threshold(progress: float) -> int:
    index = min(len(IDENTIFIED_WEIGHTS) - 1, int(progress * len(IDENTIFIED_WEIGHTS)))
    return IDENTIFIED_WEIGHTS[index]


def _wants_identified(seed: int, order_id: str, progress: float, grand_total: float) -> bool:
    digest = _order_digest(seed, order_id)
    threshold = _identified_threshold(progress)
    # Light AOV bias: high-value receipts nudge toward identification (+0–8 pts).
    aov_bonus = min(8, int(grand_total / 25))
    adjusted = min(99, threshold + aov_bonus)
    return (_digest_int(digest, 0) % 100) < adjusted


def _pick_member(
    digest: bytes,
    candidates: list[int],
) -> int | None:
    if not candidates:
        return None
    index = _digest_int(digest, 1) % len(candidates)
    return candidates[index]


def _visit_band_index(visit_days: int) -> int:
    for index, (_, minimum, maximum) in enumerate(FREQUENCY_BANDS):
        if visit_days < minimum:
            continue
        if maximum is None or visit_days <= maximum:
            return index
    return len(FREQUENCY_BANDS) - 1


@dataclass
class _MemberState:
    customer_id: int
    visit_dates: set[date]
    max_visit_days: int
    last_visit: date | None = None
    receipts_by_date: dict[date, int] = field(default_factory=dict)


def _max_visit_days_intent(digest: bytes) -> int:
    roll = _digest_int(digest, 3) % 100
    if roll < 40:
        return 1
    if roll < 68:
        return 2 + (_digest_int(digest, 4) % 2)
    if roll < 85:
        return 4 + (_digest_int(digest, 4) % 3)
    # Regulars need enough 16-day-gap visits to still transact in the
    # trailing 12-month window (and to keep late-window identification up).
    return 14 + (_digest_int(digest, 5) % 18)


def _receipts_on_date(state: _MemberState, business_date: date) -> int:
    return state.receipts_by_date.get(business_date, 0)


def _record_receipt(state: _MemberState, business_date: date) -> None:
    state.visit_dates.add(business_date)
    state.last_visit = max(state.last_visit or business_date, business_date)
    state.receipts_by_date[business_date] = _receipts_on_date(state, business_date) + 1


def _same_day_members(
    member_states: dict[int, _MemberState],
    business_date: date,
) -> list[int]:
    return sorted(
        customer_id
        for customer_id, state in member_states.items()
        if business_date in state.visit_dates
        and _receipts_on_date(state, business_date) < SAME_DAY_RECEIPT_CAP
    )


def _eligible_gap_members(
    member_states: dict[int, _MemberState],
    business_date: date,
) -> list[int]:
    candidates: list[int] = []
    for customer_id, state in member_states.items():
        if state.last_visit is None:
            continue
        if len(state.visit_dates) >= state.max_visit_days:
            continue
        gap = (business_date - state.last_visit).days
        if VISIT_GAP_MIN_DAYS <= gap <= VISIT_GAP_MAX_DAYS:
            candidates.append(customer_id)
    return sorted(candidates)


def _eligible_reuse_members(
    member_states: dict[int, _MemberState],
    business_date: date,
) -> list[int]:
    """Return visitors with remaining visit budget after at least VISIT_GAP_MIN_DAYS.

    Consecutive-day reuse burns a Member's visit-day budget in a week and
    leaves the trailing 12-month window with no identified spend.
    """
    return sorted(
        customer_id
        for customer_id, state in member_states.items()
        if state.last_visit is not None
        and (business_date - state.last_visit).days >= VISIT_GAP_MIN_DAYS
        and len(state.visit_dates) < state.max_visit_days
    )


def new_members_quota_for_date(seed: int, business_date: date) -> int:
    """Deterministic enrolment budget for one calendar day."""
    span = NEW_MEMBERS_PER_DAY_MAX - NEW_MEMBERS_PER_DAY_MIN + 1
    digest = _order_digest(seed, f"new-quota:{business_date.isoformat()}")
    return NEW_MEMBERS_PER_DAY_MIN + (_digest_int(digest, 0) % span)


def _choose_new_roster_member(
    digest: bytes,
    unused_roster: list[int],
) -> int | None:
    if not unused_roster:
        return None
    index = _digest_int(digest, 2) % len(unused_roster)
    return unused_roster[index]


def _member_spend_last_12_months(
    member_orders: dict[int, list[tuple[date, float]]],
    customer_id: int,
    window_end: date,
) -> float:
    window_start = window_end - timedelta(days=365)
    total = 0.0
    for business_date, amount in member_orders.get(customer_id, []):
        if window_start <= business_date <= window_end:
            total += amount
    return total


def _assign_unused_roster_one_timers(
    reshaped: list[ReshapedOrderMember],
    unused_roster: list[int],
    *,
    member_states: dict[int, _MemberState],
    member_orders: dict[int, list[tuple[date, float]]],
    seed: int,
    grand_totals: dict[str, float],
) -> None:
    """Give leftover roster Members one Walk-in receipt so visit bands cover the roster.

    Walk-ins are spaced evenly across the calendar so leftover enrolments land
    throughout the file instead of only at the end.
    """
    if not unused_roster:
        return

    walk_in_indices = [
        index
        for index, row in enumerate(reshaped)
        if row.customer_id == WALK_IN_CUSTOMER_ID
    ]
    walk_in_indices.sort(
        key=lambda index: (reshaped[index].business_date, reshaped[index].order_id)
    )
    if not walk_in_indices:
        return

    needed = min(len(unused_roster), len(walk_in_indices))
    # Evenly spaced picks across the Walk-in timeline.
    spaced = [
        walk_in_indices[int(index * (len(walk_in_indices) - 1) / max(1, needed - 1))]
        if needed > 1
        else walk_in_indices[0]
        for index in range(needed)
    ]
    # Deduplicate while preserving order if rounding collapses indices.
    chosen: list[int] = []
    seen: set[int] = set()
    for index in spaced:
        if index not in seen:
            chosen.append(index)
            seen.add(index)
    for index in walk_in_indices:
        if len(chosen) >= needed:
            break
        if index not in seen:
            chosen.append(index)
            seen.add(index)

    for customer_id, index in zip(list(unused_roster)[:needed], chosen, strict=False):
        row = reshaped[index]
        digest = _order_digest(seed, f"one-timer:{customer_id}")
        intent = _max_visit_days_intent(digest)
        unused_roster.remove(customer_id)
        member_states[customer_id] = _MemberState(
            customer_id=customer_id,
            visit_dates={row.business_date},
            max_visit_days=max(1, intent),
            last_visit=row.business_date,
            receipts_by_date={row.business_date: 1},
        )
        member_orders.setdefault(customer_id, []).append(
            (row.business_date, grand_totals.get(row.order_id, 0.0))
        )
        reshaped[index] = ReshapedOrderMember(
            order_id=row.order_id,
            customer_id=customer_id,
            business_date=row.business_date,
        )


def enrolment_date_for_visits(
    visit_dates: list[date],
    *,
    seed: int,
    customer_id: int,
    window_end: date,
) -> date:
    """Programme enrolment: after the first tagged receipt when the calendar allows.

    Multiple visit days: join on a later visit (earlier tickets are CDP identity).
    One visit day: lag 1–21 days toward window_end. Same-day join only when the
    sole visit is already the last day of the order file.
    """
    unique = sorted(set(visit_dates))
    if not unique:
        return window_end
    digest = _order_digest(seed, f"enrol:{customer_id}")
    if len(unique) >= 2:
        later = unique[1:]
        return later[_digest_int(digest, 0) % len(later)]
    first = unique[0]
    if first >= window_end:
        return first
    max_lag = min(ENROLMENT_LAG_MAX_DAYS, (window_end - first).days)
    lag = ENROLMENT_LAG_MIN_DAYS + (
        _digest_int(digest, 0) % max(1, max_lag - ENROLMENT_LAG_MIN_DAYS + 1)
    )
    lag = min(lag, max_lag)
    return first + timedelta(days=lag)


def reshape_order_population(
    orders: list[OrderMember],
    roster: list[RosterMember],
    *,
    seed: int = DEFAULT_SEED,
) -> ReshapePopulationResult:
    roster_ids = {member.customer_id for member in roster if member.customer_id != WALK_IN_CUSTOMER_ID}
    roster_by_id = {member.customer_id: member for member in roster}

    dated_orders: list[tuple[OrderMember, date]] = []
    for order in orders:
        business_date = business_date_for_order(order)
        if business_date is None:
            continue
        dated_orders.append((order, business_date))

    if not dated_orders:
        return ReshapePopulationResult(orders=[], member_patches=[])

    dated_orders.sort(key=lambda item: (item[1], item[0].order_id))
    min_date = dated_orders[0][1]
    max_date = dated_orders[-1][1]

    unused_roster = sorted(roster_ids)
    member_states: dict[int, _MemberState] = {}
    member_orders: dict[int, list[tuple[date, float]]] = {}
    new_members_on_date = 0
    assignment_date: date | None = None
    new_member_quota = 0

    reshaped: list[ReshapedOrderMember] = []

    for order, business_date in dated_orders:
        if assignment_date != business_date:
            assignment_date = business_date
            new_members_on_date = 0
            new_member_quota = new_members_quota_for_date(seed, business_date)
        progress = _date_progress(business_date, min_date, max_date)
        digest = _order_digest(seed, order.order_id)

        customer_id = WALK_IN_CUSTOMER_ID
        if _wants_identified(seed, order.order_id, progress, order.grand_total):
            same_day = _same_day_members(member_states, business_date)
            picked = _pick_member(digest, same_day)
            if picked is not None:
                customer_id = picked
            else:
                gap_pool = _eligible_gap_members(member_states, business_date)
                picked = _pick_member(digest, gap_pool)
                if picked is not None:
                    customer_id = picked
                else:
                    picked = None
                    if new_members_on_date < new_member_quota:
                        picked = _choose_new_roster_member(digest, unused_roster)
                    if picked is not None:
                        customer_id = picked
                        unused_roster.remove(picked)
                        new_members_on_date += 1
                        member_states[picked] = _MemberState(
                            customer_id=picked,
                            visit_dates=set(),
                            max_visit_days=_max_visit_days_intent(digest),
                        )
                    else:
                        reuse_pool = _eligible_reuse_members(
                            member_states, business_date
                        )
                        picked = _pick_member(digest, reuse_pool)
                        if picked is not None:
                            customer_id = picked

        if customer_id != WALK_IN_CUSTOMER_ID:
            state = member_states.setdefault(
                customer_id,
                _MemberState(
                    customer_id=customer_id,
                    visit_dates=set(),
                    max_visit_days=_max_visit_days_intent(digest),
                ),
            )
            _record_receipt(state, business_date)
            member_orders.setdefault(customer_id, []).append(
                (business_date, order.grand_total)
            )

        reshaped.append(
            ReshapedOrderMember(
                order_id=order.order_id,
                customer_id=customer_id,
                business_date=business_date,
            )
        )

    _assign_unused_roster_one_timers(
        reshaped,
        unused_roster,
        member_states=member_states,
        member_orders=member_orders,
        seed=seed,
        grand_totals={order.order_id: order.grand_total for order, _ in dated_orders},
    )

    patches: list[MemberSnapshotPatch] = []
    for customer_id in sorted(roster_ids):
        roster_member = roster_by_id.get(customer_id)
        if roster_member is None:
            continue

        orders_for_member = member_orders.get(customer_id, [])
        if orders_for_member:
            visit_dates = sorted({business_date for business_date, _ in orders_for_member})
            spend = _member_spend_last_12_months(member_orders, customer_id, max_date)
            tier = tier_for_spend(spend)
            joined_date = enrolment_date_for_visits(
                visit_dates,
                seed=seed,
                customer_id=customer_id,
                window_end=max_date,
            )
            joined_at = datetime(
                joined_date.year,
                joined_date.month,
                joined_date.day,
            )
            joined_at_changed = (
                roster_member.joined_at is None
                or roster_member.joined_at.date() != joined_date
            )
        else:
            tier = "BRONZE"
            joined_at = roster_member.joined_at
            joined_at_changed = False

        if tier != roster_member.membership_tier or joined_at_changed:
            patches.append(
                MemberSnapshotPatch(
                    customer_id=customer_id,
                    membership_tier=tier,
                    joined_at=joined_at,
                    joined_at_changed=joined_at_changed,
                )
            )

    return ReshapePopulationResult(orders=reshaped, member_patches=patches)


WindowLabel = Literal["early", "late"]


def split_orders_by_window(
    orders: list[ReshapedOrderMember],
    *,
    fraction: float = 0.5,
) -> tuple[list[ReshapedOrderMember], list[ReshapedOrderMember]]:
    if not orders:
        return [], []
    sorted_orders = sorted(orders, key=lambda row: (row.business_date, row.order_id))
    split_index = max(1, int(len(sorted_orders) * fraction))
    if split_index >= len(sorted_orders):
        split_index = len(sorted_orders) // 2 or 1
    return sorted_orders[:split_index], sorted_orders[split_index:]


def walk_in_share(orders: list[ReshapedOrderMember]) -> float:
    if not orders:
        return 0.0
    walk_ins = sum(1 for order in orders if order.customer_id == WALK_IN_CUSTOMER_ID)
    return walk_ins / len(orders)


def identified_share(orders: list[ReshapedOrderMember]) -> float:
    return 1.0 - walk_in_share(orders)


def visit_frequency_band_counts(
    orders: list[ReshapedOrderMember],
    roster: list[RosterMember] | None = None,
) -> dict[str, int]:
    visit_days_by_member: dict[int, set[date]] = {}
    if roster is not None:
        for member in roster:
            if member.customer_id != WALK_IN_CUSTOMER_ID:
                visit_days_by_member[member.customer_id] = set()
    for order in orders:
        if order.customer_id == WALK_IN_CUSTOMER_ID:
            continue
        visit_days_by_member.setdefault(order.customer_id, set()).add(order.business_date)

    counts = {label: 0 for label, _, _ in FREQUENCY_BANDS}
    for visit_days in visit_days_by_member.values():
        if not visit_days:
            continue
        band_index = _visit_band_index(len(visit_days))
        label = FREQUENCY_BANDS[band_index][0]
        counts[label] += 1
    return counts


def tier_counts(patches: list[MemberSnapshotPatch], roster: list[RosterMember]) -> dict[str, int]:
    tier_by_id = {member.customer_id: member.membership_tier for member in roster}
    for patch in patches:
        tier_by_id[patch.customer_id] = patch.membership_tier

    counts: dict[str, int] = {tier: 0 for tier, _ in reversed(TIER_LADDER)}
    for tier in tier_by_id.values():
        normalized = tier.upper() if tier else "BRONZE"
        counts[normalized] = counts.get(normalized, 0) + 1
    return counts


def tier_counts_as_of_join_date(
    roster: list[RosterMember],
    orders: list[ReshapedOrderMember],
    patches: list[MemberSnapshotPatch],
    *,
    as_of: date,
) -> dict[str, int]:
    """Tier snapshot as of a calendar day using joined_at only.

    Enrolment is Bronze. Uses resolved joined_at (programme join, not first
    tagged receipt). Members not yet enrolled by as_of are omitted.
    """
    patch_by_id = _patch_lookup(patches)
    first_orders = _first_order_dates(orders)
    counts: dict[str, int] = {tier: 0 for tier, _ in reversed(TIER_LADDER)}
    for member in roster:
        first_order_date = first_orders.get(member.customer_id)
        joined_at = _resolved_joined_at(
            member,
            patch_by_id.get(member.customer_id),
        )
        # Ignore leftover roster joined_at when the Member has no assigned
        # order in this file.
        if first_order_date is None and patches:
            continue
        if joined_at is None or joined_at.date() > as_of:
            continue
        counts["BRONZE"] += 1
    return counts


def format_tier_counts(
    tiers: dict[str, int],
    *,
    window_end: date | None = None,
    as_of: date | None = None,
    roster_total: int | None = None,
) -> str:
    lines: list[str] = []
    if as_of is not None:
        enrolled = sum(tiers.values())
        lines.append(
            f"  (as of {as_of.isoformat()}, by joined_at; enrolment = Bronze)"
        )
        if roster_total is not None:
            lines.append(
                f"  Enrolled by this date: {enrolled} / {roster_total} "
                f"(not yet enrolled: {roster_total - enrolled})"
            )
    elif window_end is not None:
        window_start = window_end - timedelta(days=365)
        lines.append(
            f"  (12-month spend window: {window_start.isoformat()} to {window_end.isoformat()})"
        )
    for tier_name in ("BRONZE", "SILVER", "GOLD", "PLATINUM"):
        lines.append(f"  {tier_name}: {tiers.get(tier_name, 0)}")
    return "\n".join(lines)


@dataclass(frozen=True)
class EnrolmentSummary:
    roster_total: int
    with_joined_at: int
    enrolled_no_orders: int
    enrolled_with_orders: int
    joined_at_adjusted: int
    early_window_enrolments: int
    late_window_enrolments: int
    order_min_date: date
    order_max_date: date


def _transacting_member_ids(orders: list[ReshapedOrderMember]) -> set[int]:
    return {
        order.customer_id
        for order in orders
        if order.customer_id != WALK_IN_CUSTOMER_ID
    }


def _first_order_dates(orders: list[ReshapedOrderMember]) -> dict[int, date]:
    first_dates: dict[int, date] = {}
    for order in orders:
        if order.customer_id == WALK_IN_CUSTOMER_ID:
            continue
        existing = first_dates.get(order.customer_id)
        if existing is None or order.business_date < existing:
            first_dates[order.customer_id] = order.business_date
    return first_dates


def _patch_lookup(patches: list[MemberSnapshotPatch]) -> dict[int, MemberSnapshotPatch]:
    return {patch.customer_id: patch for patch in patches}


def _resolved_joined_at(
    member: RosterMember,
    patch: MemberSnapshotPatch | None,
) -> datetime | None:
    if patch is not None and patch.joined_at is not None:
        return patch.joined_at
    return member.joined_at


def _calendar_midpoint(min_date: date, max_date: date) -> date:
    midpoint_days = (max_date - min_date).days // 2
    return min_date + timedelta(days=midpoint_days)


def enrolment_summary(
    roster: list[RosterMember],
    orders: list[ReshapedOrderMember],
    patches: list[MemberSnapshotPatch],
    *,
    order_min_date: date,
    order_max_date: date,
) -> EnrolmentSummary:
    patch_by_id = _patch_lookup(patches)
    transacting = _transacting_member_ids(orders)
    midpoint = _calendar_midpoint(order_min_date, order_max_date)

    with_joined_at = 0
    enrolled_no_orders = 0
    enrolled_with_orders = 0
    joined_at_adjusted = sum(1 for patch in patches if patch.joined_at_changed)
    early_window_enrolments = 0
    late_window_enrolments = 0

    for member in roster:
        joined_at = _resolved_joined_at(
            member,
            patch_by_id.get(member.customer_id),
        )
        if joined_at is None:
            continue
        with_joined_at += 1
        if member.customer_id in transacting:
            enrolled_with_orders += 1
        else:
            enrolled_no_orders += 1

        joined_date = joined_at.date()
        if joined_date <= midpoint:
            early_window_enrolments += 1
        else:
            late_window_enrolments += 1

    return EnrolmentSummary(
        roster_total=len(roster),
        with_joined_at=with_joined_at,
        enrolled_no_orders=enrolled_no_orders,
        enrolled_with_orders=enrolled_with_orders,
        joined_at_adjusted=joined_at_adjusted,
        early_window_enrolments=early_window_enrolments,
        late_window_enrolments=late_window_enrolments,
        order_min_date=order_min_date,
        order_max_date=order_max_date,
    )


def enrolment_by_month(
    roster: list[RosterMember],
    orders: list[ReshapedOrderMember],
    patches: list[MemberSnapshotPatch],
    *,
    order_min_date: date,
    order_max_date: date,
) -> list[tuple[str, int]]:
    patch_by_id = _patch_lookup(patches)
    counts: dict[str, int] = {}

    for member in roster:
        joined_at = _resolved_joined_at(
            member,
            patch_by_id.get(member.customer_id),
        )
        if joined_at is None:
            continue
        joined_date = joined_at.date()
        if joined_date < order_min_date or joined_date > order_max_date:
            continue
        month_key = joined_date.strftime("%Y-%m")
        counts[month_key] = counts.get(month_key, 0) + 1

    return sorted(counts.items())


def format_enrolment_summary(summary: EnrolmentSummary, monthly: list[tuple[str, int]]) -> str:
    midpoint = _calendar_midpoint(summary.order_min_date, summary.order_max_date)
    lines = [
        "Enrolment (joined_at = programme join; earlier tagged receipts are CDP identity):",
        f"  Order span: {summary.order_min_date.isoformat()} to {summary.order_max_date.isoformat()}",
        f"  Roster: {summary.roster_total} members ({summary.with_joined_at} with joined_at)",
        f"  Enrolled, no orders in file: {summary.enrolled_no_orders}",
        f"  Enrolled, with orders in file: {summary.enrolled_with_orders}",
        (
            "  Enrolments by calendar half "
            f"(midpoint {midpoint.isoformat()}): "
            f"{summary.early_window_enrolments} early / {summary.late_window_enrolments} late"
        ),
    ]
    if summary.joined_at_adjusted:
        lines.append(
            f"  joined_at set to enrolment after first tagged receipt: {summary.joined_at_adjusted}"
        )
    if monthly:
        lines.append("  New enrolments by month (joined_at within order span):")
        for month_key, count in monthly:
            lines.append(f"    {month_key}: {count}")
    return "\n".join(lines)


def format_share_histogram(
    orders: list[ReshapedOrderMember],
    *,
    fraction: float = 0.5,
    roster: list[RosterMember] | None = None,
) -> str:
    early, late = split_orders_by_window(orders, fraction=fraction)
    bands = visit_frequency_band_counts(orders, roster)
    roster_n = len(roster) if roster is not None else sum(bands.values())
    lines = [
        f"Overall: {walk_in_share(orders) * 100:.1f}% Walk-in, {identified_share(orders) * 100:.1f}% identified",
        f"Early window: {walk_in_share(early) * 100:.1f}% Walk-in ({len(early)} orders)",
        f"Late window: {walk_in_share(late) * 100:.1f}% Walk-in ({len(late)} orders)",
        "",
        f"Visit frequency (roster Members, n={roster_n}):",
    ]
    for label, count in bands.items():
        lines.append(f"  {label}: {count}")
    return "\n".join(lines)


def format_mysql_timestamp(value: datetime | None) -> str:
    if value is None:
        return "NULL"
    return f"'{value.strftime('%Y-%m-%d %H:%M:%S')}'"


def format_mysql_date(value: date | None) -> str:
    if value is None:
        return "NULL"
    return f"'{value.strftime('%Y-%m-%d')}'"


def render_update_sql(
    result: ReshapePopulationResult,
    *,
    seed: int,
    schema: str = "eios_transaction",
) -> str:
    header = f"""-- HH order member identity reshape (seed={seed})
-- Warehouse replay: genie_analytics.raw_hh_eios."txn_order" + "mst_customer"
-- POS replay: {schema}.txn_order + {schema}.mst_customer
--
-- Columns updated: txn_order.customer_id; mst_customer.membership_tier, mst_customer.joined_at
-- Clocks, money, status, and line tables are untouched.
--
-- After POS apply: run a full extract of txn_order and mst_customer so warehouse stays aligned.
-- After warehouse apply: dbt run --full-refresh -s stg_eios_hh_orders+ stg_eios_hh_customers+
"""
    if not result.orders and not result.member_patches:
        return header + "\n-- No rows to update.\n"

    statements: list[str] = [header.rstrip(), ""]
    for order in result.orders:
        statements.append(
            "UPDATE txn_order\n"
            f"SET customer_id = {order.customer_id}\n"
            f"WHERE order_id = {order.order_id};\n"
        )

    if result.member_patches:
        statements.append("")
        for patch in result.member_patches:
            statements.append(
                "UPDATE mst_customer\n"
                f"SET membership_tier = '{patch.membership_tier}',\n"
                f"    joined_at = {format_mysql_timestamp(patch.joined_at)}\n"
                f"WHERE customer_id = {patch.customer_id};\n"
            )

    return "\n".join(statements)
