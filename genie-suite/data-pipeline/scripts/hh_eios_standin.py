"""Local HH EIOS stand-in: seed it, write demo orders into it, purge them.

The stand-in is the hh-eios SQL Server container (docker compose -f infra/docker/docker-compose.dev.yml --profile hh-eios).
Dev only: staging has none. tenants.hh.sources.eios_hh.* in .dlt/secrets.toml must point at it; every command
refuses any other host. See docs/HH_EIOS_STANDIN.md.

Examples::

    # (Re)create eios_menu and eios_transaction from the warehouse's raw_hh_eios
    uv run python scripts/hh_eios_standin.py seed

    # 40 orders across today so far, at the POS's usual times of day
    uv run python scripts/hh_eios_standin.py orders --count 40

    # 10 orders in the last 15 minutes (the live band's current hour moves)
    uv run python scripts/hh_eios_standin.py orders --count 10 --minutes 15

    # A whole past day, such as last week's same weekday for the live band's comparison
    uv run python scripts/hh_eios_standin.py orders --count 300 --date 2026-10-15

    # Remove every demo order from the stand-in and the warehouse, then rebuild HH models
    uv run python scripts/hh_eios_standin.py purge

After `orders`, press Sync on the Dashboard (or `uv run python -m sync --tenant-id 3`).
Days after HH's batch watermark (core.batch_watermark) show right after it; demo orders
on or before it need a batch build (`uv run python -m runner request dashboard batch_build`).
"""

from __future__ import annotations

import argparse
import random
import sys
import time as clock
from collections import Counter, defaultdict
from collections.abc import Iterable
from datetime import date, datetime
from pathlib import Path
from typing import Any
from zoneinfo import ZoneInfo

_ROOT = Path(__file__).resolve().parent.parent
if str(_ROOT) not in sys.path:
    sys.path.insert(0, str(_ROOT))

import sqlalchemy as sa
from dlt.common.configuration import resolve_configuration
from dlt.sources.credentials import ConnectionStringCredentials
from sqlalchemy import text
from sqlalchemy.engine import Connection, Engine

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
from eios_hh.source import EIOS_HH_TABLE_CONFIGS, SOURCE_SLUG, resolve_database_credentials, resolve_database_name
from eios_hh.standin import (
    DEMO_ID_BASE,
    DEMO_ID_COLUMNS,
    TEXT_TYPES,
    WarehouseColumn,
    assert_local_host,
    is_source_column,
    render_create_table,
)
from ingestion.destination import warehouse_engine
from ingestion.tenant_config import TenantSourceConfig, resolve_tenant_source, tenant_warehouse
from sync.transform import build_warehouse

TENANT_SLUG = "hh"
TRANSACTION_DB_KEY = "eios_transaction"
POS_TIMEZONE = ZoneInfo("Asia/Kuala_Lumpur")  # POS clocks are naive Malaysian time
DBT_SOURCE = "eios_hh_source"  # dbt/dashboard/models/staging/eios_hh_sources.yml
TEMPLATE_DAYS = 28
COPY_BATCH_ROWS = 5000


# --- connections -----------------------------------------------------------


def _warehouse_engine(tenant_source: TenantSourceConfig) -> Engine:
    """Engine on the Tenant's warehouse (tenants/<slug>.toml), as its loader."""
    return warehouse_engine(tenant_warehouse(tenant_source.tenant_slug))


def _standin_engine(tenant_source: TenantSourceConfig, database_key: str, *, database: str | None = None) -> Engine:
    """Engine on the stand-in, from the same secrets Sync reads (database overridable, e.g. master)."""
    database_name = resolve_database_name(database_key, tenant_source=tenant_source)
    cred = resolve_database_credentials(database_name, tenant_source=tenant_source)
    spec = ConnectionStringCredentials()
    for key, value in dict(cred).items():
        setattr(spec, key, value)
    if database is not None:
        spec.database = database
    spec = resolve_configuration(spec)
    assert_local_host(spec.host)
    return sa.create_engine(spec.to_url(), fast_executemany=True)


def _insert(conn: Connection, table_name: str, rows: list[dict[str, Any]], *, schema: str = "dbo") -> None:
    if not rows:
        return
    table = sa.table(table_name, *(sa.column(name) for name in rows[0]), schema=schema)
    conn.execute(sa.insert(table), rows)


# --- seed --------------------------------------------------------------------


def _warehouse_columns(conn: Connection, *, schema: str, table_name: str) -> list[WarehouseColumn]:
    rows = conn.execute(
        text(
            """
            SELECT column_name, data_type, is_nullable = 'YES' AS nullable,
                   numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = :schema AND table_name = :table
            ORDER BY ordinal_position
            """
        ),
        {"schema": schema, "table": table_name},
    ).all()
    columns = [row for row in rows if is_source_column(row.column_name)]
    if not columns:
        raise ValueError(f"{schema}.{table_name} is missing in the warehouse; run a Sync from the POS first")

    text_columns = [row.column_name for row in columns if row.data_type in TEXT_TYPES]
    longest: dict[str, int | None] = {}
    if text_columns:
        lengths = ", ".join(f'MAX(LENGTH("{name}"))' for name in text_columns)
        values = conn.execute(text(f'SELECT {lengths} FROM "{schema}"."{table_name}"')).one()
        longest = dict(zip(text_columns, values))

    return [
        WarehouseColumn(
            name=row.column_name,
            data_type=row.data_type,
            nullable=row.nullable,
            numeric_precision=row.numeric_precision if row.data_type == "numeric" else None,
            numeric_scale=row.numeric_scale if row.data_type == "numeric" else None,
            longest_text=longest.get(row.column_name),
        )
        for row in columns
    ]


def _recreate_database(master: Engine, database: str) -> None:
    with master.connect().execution_options(isolation_level="AUTOCOMMIT") as conn:
        conn.execute(
            text(
                f"IF DB_ID(N'{database}') IS NOT NULL BEGIN "
                f"ALTER DATABASE [{database}] SET SINGLE_USER WITH ROLLBACK IMMEDIATE; "
                f"DROP DATABASE [{database}]; END"
            )
        )
        conn.execute(text(f"CREATE DATABASE [{database}]"))


def _copy_rows(
    warehouse: Connection,
    standin: Engine,
    *,
    schema: str,
    table_name: str,
    columns: list[WarehouseColumn],
) -> int:
    names = [column.name for column in columns]
    select = ", ".join(f'"{name}"' for name in names)
    result = warehouse.execution_options(stream_results=True).execute(
        text(f'SELECT {select} FROM "{schema}"."{table_name}"')
    )
    copied = 0
    with standin.begin() as conn:
        # The size goes to partitions() itself: yield_per set on the Connection does not reach it (SQLAlchemy 2.0.51),
        # and the whole table went into one executemany, which ran SQL Server out of memory on staging.
        for batch in result.partitions(COPY_BATCH_ROWS):
            rows = [dict(zip(names, row)) for row in batch]
            _insert(conn, table_name, rows)
            copied += len(rows)
    return copied


def seed(tenant_source: TenantSourceConfig) -> None:
    schema = tenant_source.dataset_name
    warehouse = _warehouse_engine(tenant_source)
    by_database: dict[str, list[Any]] = defaultdict(list)
    for table_config in EIOS_HH_TABLE_CONFIGS:
        by_database[table_config.database_key].append(table_config)

    for database_key, table_configs in by_database.items():
        database = resolve_database_name(database_key, tenant_source=tenant_source)
        _recreate_database(_standin_engine(tenant_source, database_key, database="master"), database)
        standin = _standin_engine(tenant_source, database_key)
        print(f"{database}:")
        with warehouse.connect() as source:
            for table_config in table_configs:
                columns = _warehouse_columns(source, schema=schema, table_name=table_config.table_name)
                with standin.begin() as conn:
                    conn.execute(text(render_create_table(table_config.table_name, columns, table_config.primary_key)))
                copied = _copy_rows(source, standin, schema=schema, table_name=table_config.table_name, columns=columns)
                print(f"  {table_config.table_name}: {copied} rows")
        standin.dispose()
    print(f"Seeded the stand-in from {schema}.")


# --- orders ------------------------------------------------------------------


def _rows(conn: Connection, sql: str, params: dict[str, Any]) -> list[dict[str, Any]]:
    return [dict(row) for row in conn.execute(text(sql), params).mappings()]


def _load_templates(conn: Connection) -> list[TemplateOrder]:
    """Completed, paid POS orders from the stand-in's last TEMPLATE_DAYS days of trading."""
    recent = """
        SELECT order_id FROM dbo.txn_order
        WHERE order_id < :base AND order_status = 'COMPLETED' AND payment_status = 'PAID'
          AND created_at >= DATEADD(day, -:days,
              (SELECT MAX(created_at) FROM dbo.txn_order WHERE order_id < :base))
    """
    params = {"base": DEMO_ID_BASE, "days": TEMPLATE_DAYS}
    orders = _rows(conn, f"SELECT * FROM dbo.txn_order WHERE order_id IN ({recent})", params)
    items = _rows(conn, f"SELECT * FROM dbo.txn_order_item WHERE order_id IN ({recent})", params)
    payments = _rows(conn, f"SELECT * FROM dbo.txn_payment WHERE order_id IN ({recent})", params)
    lines = _rows(
        conn,
        "SELECT line.* FROM dbo.txn_payment_line AS line "
        f"JOIN dbo.txn_payment AS payment ON payment.payment_id = line.payment_id "
        f"WHERE payment.order_id IN ({recent})",
        params,
    )

    items_by_order: dict[int, list[dict[str, Any]]] = defaultdict(list)
    for item in sorted(items, key=lambda row: row["line_no"]):
        items_by_order[item["order_id"]].append(item)
    lines_by_payment: dict[int, list[dict[str, Any]]] = defaultdict(list)
    for line in sorted(lines, key=lambda row: row["payment_line_id"]):
        lines_by_payment[line["payment_id"]].append(line)
    payments_by_order: dict[int, list[TemplatePayment]] = defaultdict(list)
    for payment in sorted(payments, key=lambda row: row["payment_id"]):
        payments_by_order[payment["order_id"]].append(
            TemplatePayment(payment=payment, lines=tuple(lines_by_payment[payment["payment_id"]]))
        )

    return [
        TemplateOrder(
            order=order,
            items=tuple(items_by_order[order["order_id"]]),
            payments=tuple(payments_by_order[order["order_id"]]),
        )
        for order in orders
        if order["created_at"] is not None
    ]


def _next_ids(conn: Connection) -> NextIds:
    def next_free(table_name: str) -> int:
        column = DEMO_ID_COLUMNS[table_name]
        highest = conn.execute(
            text(f"SELECT MAX([{column}]) FROM dbo.[{table_name}] WHERE [{column}] >= :base"),
            {"base": DEMO_ID_BASE},
        ).scalar()
        return DEMO_ID_BASE if highest is None else highest + 1

    return NextIds(
        order_id=next_free("txn_order"),
        order_item_id=next_free("txn_order_item"),
        payment_id=next_free("txn_payment"),
        payment_line_id=next_free("txn_payment_line"),
    )


def _summarise(orders: Iterable[dict[str, Any]]) -> str:
    orders = list(orders)
    total = sum(order["grand_total"] for order in orders)
    channels = Counter(order["channel_id"] for order in orders)
    first = min(order["created_at"] for order in orders)
    last = max(order["created_at"] for order in orders)
    mix = ", ".join(f"{channel} {count}" for channel, count in channels.most_common())
    return (
        f"{len(orders)} orders, {first:%Y-%m-%d %H:%M} to {last:%H:%M}, "
        f"grand total RM {total:,.2f}\n  channels: {mix}"
    )


def write_orders(tenant_source: TenantSourceConfig, args: argparse.Namespace) -> None:
    now = datetime.now(POS_TIMEZONE).replace(tzinfo=None, microsecond=0)
    day = args.date or now.date()
    end = end_of_window(day, now)
    rng = random.Random(args.seed)

    engine = _standin_engine(tenant_source, TRANSACTION_DB_KEY)
    with engine.begin() as conn:
        templates = _load_templates(conn)
        if args.minutes is not None:
            placed = place_recent(templates, now=end, minutes=args.minutes, count=args.count, rng=rng)
        else:
            placed = place_today_so_far(templates, day=day, now=end, count=args.count, rng=rng)
        demo = build_demo_orders(placed, _next_ids(conn))
        _insert(conn, "txn_order", demo.orders)
        _insert(conn, "txn_order_item", demo.items)
        _insert(conn, "txn_payment", demo.payments)
        _insert(conn, "txn_payment_line", demo.payment_lines)

    print(f"Wrote {_summarise(demo.orders)}")
    print(f"  {len(demo.items)} order items, {len(demo.payments)} payments, {len(demo.payment_lines)} payment lines")
    print(f"Next: press Sync on the Dashboard, or `uv run python -m sync --tenant-id {tenant_source.tenant_id}`.")
    print("  Days on or before HH's batch watermark also need `uv run python -m runner request dashboard batch_build`.")


# --- purge -------------------------------------------------------------------


def _delete_demo_rows(conn: Connection, *, schema: str) -> dict[str, int]:
    deleted: dict[str, int] = {}
    for table_name, column in DEMO_ID_COLUMNS.items():
        table = sa.table(table_name, sa.column(column), schema=schema)
        result = conn.execute(sa.delete(table).where(table.c[column] >= DEMO_ID_BASE))
        deleted[table_name] = result.rowcount or 0
    return deleted


def purge(tenant_source: TenantSourceConfig) -> None:
    with _standin_engine(tenant_source, TRANSACTION_DB_KEY).begin() as conn:
        print(f"Stand-in: deleted {_delete_demo_rows(conn, schema='dbo')}")
    with _warehouse_engine(tenant_source).begin() as conn:
        deleted = _delete_demo_rows(conn, schema=tenant_source.dataset_name)
        print(f"Warehouse {tenant_source.dataset_name}: deleted {deleted}")

    # Core and marts are incremental (merge / delete+insert on ingested_at), so deleted raw
    # rows only leave them on a full refresh of everything built from the HH source.
    selector = f"source:{DBT_SOURCE}+"
    print(f"dbt build --full-refresh --select {selector} ...")
    started = clock.monotonic()
    build_warehouse(tenant_warehouse(tenant_source.tenant_slug), ["--full-refresh", "--select", selector])
    print(f"Rebuilt in {clock.monotonic() - started:.0f}s; demo orders are gone from the Dashboard.")


# --- cli ---------------------------------------------------------------------


def _parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    commands = parser.add_subparsers(dest="command", required=True)

    commands.add_parser("seed", help="(Re)create the stand-in's databases from the warehouse's raw_hh_eios")

    orders = commands.add_parser("orders", help="Write demo orders into the stand-in")
    orders.add_argument("--count", type=int, default=40, help="Orders to write (default: 40)")
    when = orders.add_mutually_exclusive_group()
    when.add_argument(
        "--minutes",
        type=int,
        help="Place the orders in the last N minutes, instead of across today so far",
    )
    when.add_argument(
        "--date",
        type=date.fromisoformat,
        help="Day to write (YYYY-MM-DD, default today); a past day gets orders across the whole day",
    )
    orders.add_argument("--seed", type=int, help="Random seed, for a repeatable set of orders")

    commands.add_parser("purge", help="Delete demo orders from the stand-in and the warehouse, then rebuild")

    args = parser.parse_args()
    if args.command == "orders" and args.count < 1:
        parser.error("--count must be at least 1")
    if args.command == "orders" and args.minutes is not None and args.minutes < 1:
        parser.error("--minutes must be at least 1")
    return args


def main() -> None:
    args = _parse_args()
    tenant_source = resolve_tenant_source(TENANT_SLUG, SOURCE_SLUG)
    try:
        if args.command == "seed":
            seed(tenant_source)
        elif args.command == "orders":
            write_orders(tenant_source, args)
        else:
            purge(tenant_source)
    except (NoTemplateFits, ValueError) as error:
        print(f"error: {error}", file=sys.stderr)
        raise SystemExit(1) from error


if __name__ == "__main__":
    main()
