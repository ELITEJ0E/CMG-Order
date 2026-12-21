"""Reshape HH txn_order member identity in the warehouse for realistic loyalty growth.

Dry-run prints identification and visit histograms. --apply updates
genie_analytics.raw_hh_eios."txn_order".customer_id and mst_customer snapshot
fields, and writes a replay SQL file for later POS use. --write-sql emits the
SQL without touching the warehouse.

joined_at is programme enrolment, not the first tagged receipt. Earlier
identified orders are CDP/POS identity before join.

Examples::

    # Inspect before/after identification mix (no writes)
    uv run python scripts/reshape_hh_order_members.py

    # Write replay SQL only
    uv run python scripts/reshape_hh_order_members.py --write-sql

    # Apply to warehouse + write SQL
    uv run python scripts/reshape_hh_order_members.py --apply

After --apply:
  1. Freeze txn_order and mst_customer ingest (merge on created_at overwrites edits).
  2. dbt run --full-refresh -s stg_eios_hh_orders+ stg_eios_hh_customers+

Later POS replay: run scripts/sql/reshape_hh_order_members.sql against eios_transaction,
then full-extract txn_order and mst_customer so warehouse stays aligned.
"""

from __future__ import annotations

import argparse
import sys
from pathlib import Path

_ROOT = Path(__file__).resolve().parent.parent
if str(_ROOT) not in sys.path:
    sys.path.insert(0, str(_ROOT))

from sqlalchemy import text

from ingestion.destination import warehouse_engine
from ingestion.tenant_config import tenant_warehouse

from eios_hh.reshape_order_members import (
    DEFAULT_SEED,
    WALK_IN_CUSTOMER_ID,
    OrderMember,
    ReshapedOrderMember,
    RosterMember,
    ReshapePopulationResult,
    enrolment_by_month,
    enrolment_summary,
    format_enrolment_summary,
    format_share_histogram,
    format_tier_counts,
    render_update_sql,
    reshape_order_population,
    tier_counts,
    tier_counts_as_of_join_date,
)

DEFAULT_SCHEMA = "raw_hh_eios"
DEFAULT_ORDER_TABLE = "txn_order"
DEFAULT_CUSTOMER_TABLE = "mst_customer"
DEFAULT_SQL_PATH = Path(__file__).resolve().parent / "sql" / "reshape_hh_order_members.sql"
DEFAULT_POS_SCHEMA = "eios_transaction"




def _fetch_orders(engine, *, schema: str) -> list[OrderMember]:
    query = text(
        f'''
        SELECT
            CAST(orders."order_id" AS text) AS order_id,
            orders."created_at",
            orders."submitted_at",
            CAST(orders."grand_total" AS double precision) AS grand_total
        FROM "{schema}"."{DEFAULT_ORDER_TABLE}" AS orders
        WHERE COALESCE(orders."submitted_at", orders."created_at") IS NOT NULL
        ORDER BY orders."order_id"
        '''
    )
    with engine.connect() as conn:
        rows = conn.execute(query).mappings().all()

    orders: list[OrderMember] = []
    for row in rows:
        anchor = row["submitted_at"] or row["created_at"]
        business_date = anchor.date() if anchor is not None else None
        if business_date is None:
            continue
        orders.append(
            OrderMember(
                order_id=row["order_id"],
                business_date=business_date,
                grand_total=float(row["grand_total"] or 0.0),
                submitted_at=row["submitted_at"],
                created_at=row["created_at"],
            )
        )
    return orders


def _fetch_roster(engine, *, schema: str) -> list[RosterMember]:
    query = text(
        f'''
        SELECT
            CAST(customer."customer_id" AS integer) AS customer_id,
            customer."joined_at",
            customer."membership_tier"
        FROM "{schema}"."{DEFAULT_CUSTOMER_TABLE}" AS customer
        WHERE customer."customer_id" <> 0
        ORDER BY customer."customer_id"
        '''
    )
    with engine.connect() as conn:
        rows = conn.execute(query).mappings().all()

    return [
        RosterMember(
            customer_id=int(row["customer_id"]),
            joined_at=row["joined_at"],
            membership_tier=(row["membership_tier"] or "BRONZE").strip().upper(),
        )
        for row in rows
    ]


def _current_assignment(
    orders: list[OrderMember],
    current_customer_ids: dict[str, int],
) -> list[ReshapedOrderMember]:
    return [
        ReshapedOrderMember(
            order_id=order.order_id,
            customer_id=current_customer_ids.get(order.order_id, WALK_IN_CUSTOMER_ID),
            business_date=order.business_date,
        )
        for order in orders
    ]


def _fetch_current_customer_ids(engine, *, schema: str) -> dict[str, int]:
    query = text(
        f'''
        SELECT
            CAST("order_id" AS text) AS order_id,
            CAST("customer_id" AS integer) AS customer_id
        FROM "{schema}"."{DEFAULT_ORDER_TABLE}"
        '''
    )
    with engine.connect() as conn:
        rows = conn.execute(query).mappings().all()
    return {row["order_id"]: int(row["customer_id"]) for row in rows}


def _write_sql_file(
    result: ReshapePopulationResult,
    *,
    seed: int,
    sql_path: Path,
    pos_schema: str,
) -> None:
    sql_path.parent.mkdir(parents=True, exist_ok=True)
    sql_path.write_text(
        render_update_sql(result, seed=seed, schema=pos_schema),
        encoding="utf-8",
    )


def _apply_updates(
    engine,
    *,
    schema: str,
    result: ReshapePopulationResult,
) -> tuple[int, int]:
    order_sql = text(
        f'''
        UPDATE "{schema}"."{DEFAULT_ORDER_TABLE}"
        SET "customer_id" = :customer_id
        WHERE "order_id" = :order_id
        '''
    )
    customer_sql = text(
        f'''
        UPDATE "{schema}"."{DEFAULT_CUSTOMER_TABLE}"
        SET
            "membership_tier" = :membership_tier,
            "joined_at" = :joined_at
        WHERE "customer_id" = :customer_id
        '''
    )
    orders_updated = 0
    customers_updated = 0
    with engine.begin() as conn:
        for row in result.orders:
            update = conn.execute(
                order_sql,
                {
                    "order_id": row.order_id,
                    "customer_id": row.customer_id,
                },
            )
            orders_updated += update.rowcount or 0

        for patch in result.member_patches:
            update = conn.execute(
                customer_sql,
                {
                    "customer_id": patch.customer_id,
                    "membership_tier": patch.membership_tier,
                    "joined_at": patch.joined_at,
                },
            )
            customers_updated += update.rowcount or 0
    return orders_updated, customers_updated


def _member_aov(result: ReshapePopulationResult, orders: list[OrderMember]) -> tuple[float, float]:
    totals_by_id = {order.order_id: order.grand_total for order in orders}
    member_total = 0.0
    member_count = 0
    walk_in_total = 0.0
    walk_in_count = 0
    for row in result.orders:
        amount = totals_by_id.get(row.order_id, 0.0)
        if row.customer_id == WALK_IN_CUSTOMER_ID:
            walk_in_total += amount
            walk_in_count += 1
        else:
            member_total += amount
            member_count += 1
    member_aov = member_total / member_count if member_count else 0.0
    walk_in_aov = walk_in_total / walk_in_count if walk_in_count else 0.0
    return member_aov, walk_in_aov


def _parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--schema",
        default=DEFAULT_SCHEMA,
        help=f"Warehouse raw schema (default: {DEFAULT_SCHEMA})",
    )
    parser.add_argument(
        "--warehouse",
        default=None,
        help="Warehouse to reshape, by name (default: Hungry House's, from tenants/hh.toml)",
    )
    parser.add_argument(
        "--seed",
        type=int,
        default=DEFAULT_SEED,
        help=f"Deterministic reshape seed (default: {DEFAULT_SEED})",
    )
    parser.add_argument(
        "--sql-path",
        type=Path,
        default=DEFAULT_SQL_PATH,
        help="Replay SQL output path",
    )
    parser.add_argument(
        "--pos-schema",
        default=DEFAULT_POS_SCHEMA,
        help=f"Schema name embedded in SQL header for POS replay (default: {DEFAULT_POS_SCHEMA})",
    )
    parser.add_argument(
        "--write-sql",
        action="store_true",
        help="Write replay SQL file (also written on --apply)",
    )
    parser.add_argument(
        "--apply",
        action="store_true",
        help="Apply member updates to warehouse raw_hh_eios tables",
    )
    return parser.parse_args()


def main() -> None:
    args = _parse_args()
    engine = warehouse_engine(args.warehouse or tenant_warehouse("hh"))
    orders = _fetch_orders(engine, schema=args.schema)
    roster = _fetch_roster(engine, schema=args.schema)
    if not orders:
        print(f"No orders found in {args.schema}.{DEFAULT_ORDER_TABLE}")
        raise SystemExit(1)
    if not roster:
        print(f"No roster members found in {args.schema}.{DEFAULT_CUSTOMER_TABLE}")
        raise SystemExit(1)

    current_ids = _fetch_current_customer_ids(engine, schema=args.schema)
    before_orders = _current_assignment(orders, current_ids)
    result = reshape_order_population(orders, roster, seed=args.seed)
    member_aov, walk_in_aov = _member_aov(result, orders)
    order_min_date = min(order.business_date for order in orders)
    order_max_date = max(order.business_date for order in orders)
    before_tiers = tier_counts([], roster)
    after_tiers = tier_counts(result.member_patches, roster)
    before_tiers_as_of_start = tier_counts_as_of_join_date(
        roster,
        before_orders,
        [],
        as_of=order_min_date,
    )
    after_tiers_as_of_start = tier_counts_as_of_join_date(
        roster,
        result.orders,
        result.member_patches,
        as_of=order_min_date,
    )
    before_enrolment = enrolment_summary(
        roster,
        before_orders,
        [],
        order_min_date=order_min_date,
        order_max_date=order_max_date,
    )
    after_enrolment = enrolment_summary(
        roster,
        result.orders,
        result.member_patches,
        order_min_date=order_min_date,
        order_max_date=order_max_date,
    )
    before_enrolment_monthly = enrolment_by_month(
        roster,
        before_orders,
        [],
        order_min_date=order_min_date,
        order_max_date=order_max_date,
    )
    after_enrolment_monthly = enrolment_by_month(
        roster,
        result.orders,
        result.member_patches,
        order_min_date=order_min_date,
        order_max_date=order_max_date,
    )

    print(f"Loaded {len(orders)} orders from {args.schema}.{DEFAULT_ORDER_TABLE}")
    print(f"Loaded {len(roster)} roster members from {args.schema}.{DEFAULT_CUSTOMER_TABLE}")
    print(f"Reshape seed: {args.seed}")
    print()
    print("Before:")
    print(format_share_histogram(before_orders, roster=roster))
    print()
    print(format_enrolment_summary(before_enrolment, before_enrolment_monthly))
    print()
    print("Tier counts (roster snapshot before reshape):")
    print(format_tier_counts(before_tiers))
    print()
    print(f"Tier counts as of {order_min_date.isoformat()} (before reshape):")
    print(
        format_tier_counts(
            before_tiers_as_of_start,
            as_of=order_min_date,
            roster_total=len(roster),
        )
    )
    print()
    print("After:")
    print(format_share_histogram(result.orders, roster=roster))
    print()
    print(format_enrolment_summary(after_enrolment, after_enrolment_monthly))
    print()
    print(f"Tier counts as of {order_min_date.isoformat()} (after reshape):")
    print(
        format_tier_counts(
            after_tiers_as_of_start,
            as_of=order_min_date,
            roster_total=len(roster),
        )
    )
    print()
    print("Tier counts (spend snapshot after reshape):")
    print(format_tier_counts(after_tiers, window_end=order_max_date))
    print()
    print(f"Average order value — Members: RM {member_aov:.2f}, Walk-in: RM {walk_in_aov:.2f}")
    print(f"Member snapshot patches: {len(result.member_patches)}")

    if args.write_sql or args.apply:
        _write_sql_file(
            result,
            seed=args.seed,
            sql_path=args.sql_path,
            pos_schema=args.pos_schema,
        )
        print()
        print(f"Wrote replay SQL to {args.sql_path}")

    if args.apply:
        orders_updated, customers_updated = _apply_updates(
            engine,
            schema=args.schema,
            result=result,
        )
        print(
            f"Updated {orders_updated} warehouse rows in {args.schema}.{DEFAULT_ORDER_TABLE}"
        )
        print(
            f"Updated {customers_updated} warehouse rows in {args.schema}.{DEFAULT_CUSTOMER_TABLE}"
        )
        print()
        print("Next:")
        print("  1. Freeze txn_order and mst_customer ingest (or re-run this script after reload).")
        print("  2. dbt run --full-refresh -s stg_eios_hh_orders+ stg_eios_hh_customers+")
    elif not args.write_sql:
        print()
        print("Dry run only. Pass --write-sql and/or --apply to persist changes.")


if __name__ == "__main__":
    main()
