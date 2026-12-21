"""Reshape HH txn_order header clocks in the warehouse for realistic daypart peaks.

Dry-run prints hour histograms. --apply updates genie_analytics.raw_hh_eios."txn_order"
and writes a replay SQL file for later POS use. --write-sql emits the SQL without
touching the warehouse.

Examples::

    # Inspect before/after hour mix (no writes)
    uv run python scripts/reshape_hh_order_clocks.py

    # Write replay SQL only
    uv run python scripts/reshape_hh_order_clocks.py --write-sql

    # Apply to warehouse + write SQL (hours from dbt/dashboard/seeds/seed_eios_hh_outlets.csv)
    uv run python scripts/reshape_hh_order_clocks.py --apply

After --apply:
  1. Freeze txn_order ingest (merge on created_at will overwrite clock edits).
  2. dbt test --select assert_hh_order_lifecycle_clocks_monotonic
  3. dbt run --full-refresh -s stg_eios_hh_orders+

Later POS replay: run scripts/sql/reshape_hh_order_clocks.sql against eios_transaction,
then full-extract txn_order so warehouse stays aligned.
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

from eios_hh.reshape_order_clocks import (
    DEFAULT_SEED,
    DEFAULT_OUTLET_HOURS_PATH,
    OrderClocks,
    ReshapedOrderClocks,
    TradingHours,
    format_histogram,
    hour_histogram,
    load_outlet_hours,
    lookup_outlet_hours,
    render_update_sql,
    reshape_order_clocks,
)

DEFAULT_SCHEMA = "raw_hh_eios"
DEFAULT_TABLE = "txn_order"
DEFAULT_SQL_PATH = Path(__file__).resolve().parent / "sql" / "reshape_hh_order_clocks.sql"
DEFAULT_POS_SCHEMA = "eios_transaction"




def _fetch_orders(engine, *, schema: str) -> list[OrderClocks]:
    query = text(
        f'''
        SELECT
            CAST(orders."order_id" AS text) AS order_id,
            orders."created_at",
            orders."submitted_at",
            orders."kitchen_at",
            orders."ready_at",
            orders."completed_at",
            store."store_name" AS outlet_name
        FROM "{schema}"."{DEFAULT_TABLE}" AS orders
        LEFT JOIN "{schema}"."mst_store" AS store
            ON store."store_id" = orders."store_id"
            AND store."data_source_id" = orders."data_source_id"
        WHERE COALESCE(orders."submitted_at", orders."created_at") IS NOT NULL
        ORDER BY orders."order_id"
        '''
    )
    with engine.connect() as conn:
        rows = conn.execute(query).mappings().all()

    return [
        OrderClocks(
            order_id=row["order_id"],
            created_at=row["created_at"],
            submitted_at=row["submitted_at"],
            kitchen_at=row["kitchen_at"],
            ready_at=row["ready_at"],
            completed_at=row["completed_at"],
            outlet_name=row["outlet_name"],
        )
        for row in rows
    ]


def _reshape_rows(
    orders: list[OrderClocks],
    *,
    seed: int,
    hours_by_outlet: dict[str, TradingHours],
) -> tuple[list[ReshapedOrderClocks], int]:
    reshaped: list[ReshapedOrderClocks] = []
    unmatched = 0
    for order in orders:
        hours = lookup_outlet_hours(order.outlet_name, hours_by_outlet)
        if hours is None:
            unmatched += 1
        result = reshape_order_clocks(order, seed=seed, hours=hours)
        if result is not None:
            reshaped.append(result)
    return reshaped, unmatched


def _before_histogram(orders: list[OrderClocks]) -> dict[int, int]:
    proxy = [
        ReshapedOrderClocks(
            order_id=order.order_id,
            created_at=order.created_at,
            submitted_at=order.submitted_at or order.created_at,
            kitchen_at=order.kitchen_at,
            ready_at=order.ready_at,
            completed_at=order.completed_at,
            submitted_before=order.submitted_at,
        )
        for order in orders
        if order.submitted_at is not None or order.created_at is not None
    ]
    return hour_histogram(proxy, field="submitted_at")


def _after_histogram(reshaped: list[ReshapedOrderClocks]) -> dict[int, int]:
    return hour_histogram(reshaped, field="submitted_at")


def _write_sql_file(
    reshaped: list[ReshapedOrderClocks],
    *,
    seed: int,
    sql_path: Path,
    pos_schema: str,
) -> None:
    sql_path.parent.mkdir(parents=True, exist_ok=True)
    sql_path.write_text(
        render_update_sql(reshaped, seed=seed, schema=pos_schema),
        encoding="utf-8",
    )


def _apply_updates(
    engine,
    *,
    schema: str,
    reshaped: list[ReshapedOrderClocks],
) -> int:
    update_sql = text(
        f'''
        UPDATE "{schema}"."{DEFAULT_TABLE}"
        SET
            "submitted_at" = :submitted_at,
            "kitchen_at" = :kitchen_at,
            "ready_at" = :ready_at,
            "completed_at" = :completed_at
        WHERE "order_id" = :order_id
        '''
    )
    updated = 0
    with engine.begin() as conn:
        for row in reshaped:
            if row.submitted_at is None:
                continue
            result = conn.execute(
                update_sql,
                {
                    "order_id": row.order_id,
                    "submitted_at": row.submitted_at,
                    "kitchen_at": row.kitchen_at,
                    "ready_at": row.ready_at,
                    "completed_at": row.completed_at,
                },
            )
            updated += result.rowcount or 0
    return updated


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
        "--hours-csv",
        type=Path,
        default=DEFAULT_OUTLET_HOURS_PATH,
        help="Outlet opening hours CSV (default: dbt/dashboard/seeds/seed_eios_hh_outlets.csv)",
    )
    parser.add_argument(
        "--apply",
        action="store_true",
        help="Apply clock updates to warehouse raw_hh_eios.txn_order",
    )
    return parser.parse_args()


def main() -> None:
    args = _parse_args()
    engine = warehouse_engine(args.warehouse or tenant_warehouse("hh"))
    orders = _fetch_orders(engine, schema=args.schema)
    if not orders:
        print(f"No orders found in {args.schema}.{DEFAULT_TABLE}")
        raise SystemExit(1)

    hours_by_outlet = load_outlet_hours(args.hours_csv)
    reshaped, unmatched = _reshape_rows(
        orders, seed=args.seed, hours_by_outlet=hours_by_outlet
    )
    updatable = [row for row in reshaped if row.submitted_at is not None]

    print(f"Loaded {len(orders)} orders from {args.schema}.{DEFAULT_TABLE}")
    print(f"Reshape seed: {args.seed}")
    print(f"Outlet hours: {args.hours_csv} ({len(hours_by_outlet)} stores)")
    print(f"Rows with submitted_at to update: {len(updatable)}")
    if unmatched:
        print(
            f"Unmatched outlets (unconstrained hour mix): {unmatched} orders"
        )
    print()
    print("Before (anchor hour mix):")
    print(format_histogram(_before_histogram(orders)))
    print()
    print("After (reshaped submitted_at hour mix):")
    print(format_histogram(_after_histogram(reshaped)))

    if args.write_sql or args.apply:
        _write_sql_file(
            updatable,
            seed=args.seed,
            sql_path=args.sql_path,
            pos_schema=args.pos_schema,
        )
        print()
        print(f"Wrote replay SQL to {args.sql_path}")

    if args.apply:
        updated = _apply_updates(engine, schema=args.schema, reshaped=updatable)
        print(f"Updated {updated} warehouse rows in {args.schema}.{DEFAULT_TABLE}")
        print()
        print("Next:")
        print("  1. Freeze txn_order ingest (or re-run this script after reload).")
        print("  2. dbt test --select assert_hh_order_lifecycle_clocks_monotonic")
        print("  3. dbt run --full-refresh -s stg_eios_hh_orders+")
    elif not args.write_sql:
        print()
        print("Dry run only. Pass --write-sql and/or --apply to persist changes.")


if __name__ == "__main__":
    main()
