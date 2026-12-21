"""Hungry House's catalogue and Archetype for the tenant generator, from raw_hh_eios.

Reads HH's EIOS data in its warehouse (tenants/hh.toml: pool_1, dev's genie_analytics), read-only, and writes the two
files the generator bundles (logic and rules in eios_hh/archetype.py):

    tools/tenant-generator/core/resources/catalogues/hungry-house.yaml   HH's menu at its lowest prices
    tools/tenant-generator/core/resources/archetypes/hungry-house.yaml   HH's Archetype: its stores, and measured fields

The stores' postcodes are not in raw_hh_eios: they come from dbt's seed_eios_hh_outlets.csv, by store name.

The files are committed; rerun only on purpose (the EIOS data changed, or a rule did), and review the diff. A rerun on
unchanged data writes the same bytes. Plan: docs/plans/tenant-generator/plan.md, "Hungry House Demo", slice 8a.

Examples::

    # Print both files and the figures behind them, writing nothing
    uv run python scripts/hh_eios_archetype.py --dry-run

    # Write both files
    uv run python scripts/hh_eios_archetype.py
"""

from __future__ import annotations

import argparse
import csv
import sys
from decimal import Decimal
from pathlib import Path

_ROOT = Path(__file__).resolve().parent.parent
if str(_ROOT) not in sys.path:
    sys.path.insert(0, str(_ROOT))

from sqlalchemy import text
from sqlalchemy.engine import Connection

from eios_hh.archetype import (
    CUSTOMERS,
    MEASURED_BEFORE,
    NAME,
    ItemRow,
    Measures,
    Menu,
    Outlet,
    ServiceTypeCharges,
    StoreRow,
    build_menu,
    build_outlets,
    render_archetype,
    render_catalogue,
)
from ingestion.destination import warehouse_engine
from ingestion.tenant_config import tenant_warehouse

TENANT_SLUG = "hh"
SCHEMA = "raw_hh_eios"
RESOURCES = _ROOT.parent / "tools" / "tenant-generator" / "core" / "resources"

OUTLETS_SEED = _ROOT / "dbt" / "dashboard" / "seeds" / "seed_eios_hh_outlets.csv"

STORES_SQL = f"""
select store_code, store_name, store_type, city, state from {SCHEMA}.mst_store where is_active order by store_code
"""

MENU_SQL = f"""
with recursive up as (
    select category_id as start_id, category_id, parent_id from {SCHEMA}.mst_category
    union all
    select up.start_id, c.category_id, c.parent_id
    from up join {SCHEMA}.mst_category c on c.category_id = up.parent_id
)
select i.item_id, ic.display_name, top.category_code, cc.category_name, top.display_seq, p.lowest_price,
       coalesce(s.lines, 0) as lines_sold
from {SCHEMA}.mst_item i
join {SCHEMA}.mst_item_content ic on ic.item_id = i.item_id and ic.language_id = 'en'
join up on up.start_id = i.category_id and up.parent_id is null
join {SCHEMA}.mst_category top on top.category_id = up.category_id
join {SCHEMA}.mst_category_content cc on cc.category_id = top.category_id and cc.language_id = 'en'
join (
    select item_id, min(price) as lowest_price from {SCHEMA}.item_variant_price where is_active group by item_id
) p on p.item_id = i.item_id
left join (select item_id, count(*) as lines from {SCHEMA}.txn_order_item group by item_id) s on s.item_id = i.item_id
where i.is_active and i.is_sellable and coalesce(ic.display_name, '') <> ''
"""

# Completed orders before MEASURED_BEFORE with a line of a menu item. Each one's ticket is its grand total times its
# menu lines' share of taxable_amount (sum(line_total) = taxable_amount on every EIOS order), so a gift card bought
# with a burger takes its share of the service charge and tax with it.
FOOD_ORDERS = f"""
with menu_lines as (
    select order_id, sum(line_total) as food, count(*) as lines, sum(quantity) as items
    from {SCHEMA}.txn_order_item
    where item_id = any(:items)
    group by order_id
), food_orders as (
    select o.order_id, o.service_type_id, o.channel_id, o.taxable_amount, o.service_charge, o.tax_amount,
           o.grand_total * m.food / o.taxable_amount as ticket, m.lines, m.items
    from {SCHEMA}.txn_order o
    join menu_lines m on m.order_id = o.order_id
    where o.order_status = 'COMPLETED' and o.created_at < :before and o.taxable_amount > 0
)
"""


def _rows(connection: Connection, sql: str, **params: object) -> list[tuple]:
    return [tuple(row) for row in connection.execute(text(sql), params)]


def read_menu(connection: Connection) -> Menu:
    return build_menu(
        ItemRow(int(r[0]), str(r[1]).strip(), str(r[2]), str(r[3]).strip(), int(r[4]), Decimal(r[5]), int(r[6]))
        for r in _rows(connection, MENU_SQL)
    )


def read_outlets(connection: Connection) -> list[Outlet]:
    with OUTLETS_SEED.open(encoding="utf-8", newline="") as seed:
        postcodes = {row["outlet_name"]: row["postcode"] for row in csv.DictReader(seed)}
    return build_outlets((StoreRow(*(str(v or "").strip() for v in row)) for row in _rows(connection, STORES_SQL)), postcodes)


def read_measures(connection: Connection, menu: Menu) -> Measures:
    params = {"items": menu.item_ids, "before": MEASURED_BEFORE}
    food_orders, ticket, lines, items = _rows(
        connection, FOOD_ORDERS + "select count(*), avg(ticket), avg(lines), avg(items) from food_orders", **params
    )[0]
    charges = {
        str(code): ServiceTypeCharges(int(n), Decimal(sc), Decimal(tax))
        for code, n, sc, tax in _rows(
            connection,
            FOOD_ORDERS + "select service_type_id, count(*), avg(100 * service_charge / taxable_amount),"
            " avg(100 * tax_amount / taxable_amount) from food_orders group by 1",
            **params,
        )
    }
    channels: dict[str, dict[str, int]] = {}
    for service_type, channel, n in _rows(
        connection, FOOD_ORDERS + "select service_type_id, channel_id, count(*) from food_orders group by 1, 2", **params
    ):
        channels.setdefault(str(service_type), {})[str(channel)] = int(n)
    payments: dict[str, dict[str, int]] = {}
    for service_type, method, n in _rows(
        connection,
        FOOD_ORDERS + f"""select f.service_type_id, l.method_code, count(*) from food_orders f
        join {SCHEMA}.txn_payment p on p.order_id = f.order_id
        join {SCHEMA}.txn_payment_line l on l.payment_id = p.payment_id
        group by 1, 2""",
        **params,
    ):
        payments.setdefault(str(service_type), {})[str(method)] = int(n)
    orders, voided, ticket_all_lines = _rows(
        connection,
        f"""select count(*), count(*) filter (where order_status = 'VOID'),
        avg(grand_total) filter (where order_status = 'COMPLETED')
        from {SCHEMA}.txn_order where created_at < :before""",
        before=MEASURED_BEFORE,
    )[0]
    (customers,) = _rows(connection, f"select count(*) from {SCHEMA}.mst_customer")[0]
    (loaded_on,) = _rows(connection, f"select (max(ingested_at) at time zone 'UTC')::date from {SCHEMA}.txn_order")[0]
    sc_rates = _rows(connection, f"select charge_rate from {SCHEMA}.mst_service_charge_profile where is_active")
    tax_rates = _rows(connection, f"select tax_rate from {SCHEMA}.mst_tax_profile where is_active")
    if not food_orders:
        raise ValueError(f"{SCHEMA} has no completed order with a menu line before {MEASURED_BEFORE}")
    return Measures(
        loaded_on=loaded_on,
        orders=int(orders),
        voided=int(voided),
        food_orders=int(food_orders),
        average_ticket=Decimal(ticket),
        service_types={code: c.orders for code, c in charges.items()},
        channels=channels,
        payments=payments,
        charges=charges,
        service_charge_rates=[Decimal(rate) for (rate,) in sc_rates],
        tax_rates=[Decimal(rate) for (rate,) in tax_rates],
        customers=int(customers),
        ticket_all_lines=Decimal(ticket_all_lines),
        lines_per_order=Decimal(lines),
        items_per_order=Decimal(items),
    )


def summary(menu: Menu, measures: Measures, outlets: list[Outlet]) -> str:
    def counts(mix: dict[str, int]) -> str:
        return ", ".join(f"{code} {n:,}" for code, n in sorted(mix.items(), key=lambda kv: -kv[1]))

    charges = ", ".join(
        f"{code} {c.service_charge_percent:.2f}% / {c.tax_percent:.2f}%" for code, c in sorted(measures.charges.items())
    )
    rounded = [item for items in menu.categories.values() for item in items if item.rounded_from is not None]
    return "\n".join(
        [
            f"{SCHEMA} as loaded on {measures.loaded_on}; orders before {MEASURED_BEFORE}",
            f"menu: {menu.size} items in {len(menu.categories)} categories; left out: "
            + (", ".join(f"{row.name} ({row.lines_sold:,} lines)" for row in menu.left_out) or "nothing"),
            "rounded to 10 sen: " + (", ".join(f"{i.name} {i.rounded_from} → {i.price}" for i in rounded) or "none"),
            f"orders {measures.orders:,}, voided {measures.voided:,}; food orders {measures.food_orders:,}",
            f"ticket: food and drink {measures.average_ticket:.4f}, every line {measures.ticket_all_lines:.4f}",
            f"per food order: {measures.lines_per_order:.3f} lines, {measures.items_per_order:.3f} items",
            f"service types: {counts(measures.service_types)}",
            *(f"channels, {code}: {counts(mix)}" for code, mix in sorted(measures.channels.items())),
            *(f"payments, {code}: {counts(mix)}" for code, mix in sorted(measures.payments.items())),
            f"service charge / tax by service type: {charges}",
            f"profiles: service charge {sorted(measures.service_charge_rates)}, tax {sorted(measures.tax_rates)}",
            f"customers: {measures.customers} in mst_customer, {CUSTOMERS:,} in the Archetype",
            f"outlets: {len(outlets)}, volumes {min(o.volume for o in outlets)} to {max(o.volume for o in outlets)},"
            f" mean {sum(o.volume for o in outlets) / len(outlets):.4f}",
        ]
    )


def _parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--dry-run", action="store_true", help="Print both files and the figures; write nothing")
    return parser.parse_args()


def main() -> None:
    args = _parse_args()
    engine = warehouse_engine(tenant_warehouse(TENANT_SLUG))
    try:
        with engine.connect() as connection:
            connection.execute(text("set transaction read only"))
            menu = read_menu(connection)
            measures = read_measures(connection, menu)
            outlets = read_outlets(connection)
            connection.rollback()
        files = {
            RESOURCES / "catalogues" / f"{NAME}.yaml": render_catalogue(menu, measures),
            RESOURCES / "archetypes" / f"{NAME}.yaml": render_archetype(menu, measures, outlets),
        }
    except ValueError as error:
        print(f"error: {error}", file=sys.stderr)
        raise SystemExit(1) from error
    finally:
        engine.dispose()

    print(summary(menu, measures, outlets), file=sys.stderr)
    for path, content in files.items():
        if args.dry_run:
            print(f"--- {path.relative_to(_ROOT.parent)}\n{content}", end="")
        else:
            path.write_text(content, encoding="utf-8")
            print(f"wrote {path.relative_to(_ROOT.parent)}", file=sys.stderr)


if __name__ == "__main__":
    main()
