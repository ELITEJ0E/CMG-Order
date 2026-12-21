"""The `genie` source (Genie POS): a Tenant's sales, outlets and menu as ADR-007 documents in its own `raw_<slug>_genie`.

Two readers fill the same tables:

- **The POS** (`build_genie_pos_source`, a Tenant's `[sources.genie]` without `demo_directory`): apps/pos's read API for
  the data pipeline (genie/pos_api.py; its contract in apps/pos/resources/contracts/pipeline/). The POS builds every
  document with the code that builds the CDP's events, so the CDP and the warehouse agree on each sale. Orders and
  refunds are read per outlet after a cursor (the outlet's change numbers, exact: ADR-050), kept in dlt's state; the
  outlets and the menu are read whole each time.
- **A Demo Tenant's files** (`build_genie_source`, with `demo_directory`; genie/demo.py): its outlets and orders only,
  with IDs as the CDP's (genie/ids.py).

The tables, each with its document key (merged: ADR-007's latest only), the lineage columns and `payload jsonb`, the
document as served:

- `orders`: `pos_order_id`, and `business_date` promoted beside it so the speed layer reads raw by date through the raw
  index below. The order as the CDP's `OrderCompleted` v1 `data` has it, without `member` (personal data stays in the
  CDP: docs/PRODUCT.md), with `placed_at` and `voided_at`. Money in sen. Sold and voided orders only; an order is served
  again whenever the POS writes it again (a refund, a payment paid back, a member linked), with a higher `order_version`.
- `refunds` (the POS only): (`pos_order_id`, `refund_id`), a refund ID being unique only within its order, and
  `business_date`, the day the refund was made on, not the sale's.
- `outlets`: `outlet_id`; `categories`: `category_id`; `items`: `item_id` (the last two, the POS only).

The Dashboard's staging reads every `raw_%_genie` schema (dbt/dashboard/macros/genie_raw.sql).
"""

from __future__ import annotations

from collections.abc import Callable, Iterator, Mapping
from dataclasses import dataclass
from datetime import datetime, timedelta
from functools import cache
from pathlib import Path
from typing import Any

import dlt
import pendulum
from dlt.extract import DltResource

from genie import ids
from genie.demo import DemoTenant, open_demo
from genie.pos_api import PAGE_LIMIT, CursorAhead, PosApiSettings, PosPage, pages, pos_client
from ingestion.lineage import configure_resource
from ingestion.raw_indexes import RawIndex, raw_indexes_of
from ingestion.source_document import PAYLOAD_COLUMN, PAYLOAD_COLUMN_HINT

SOURCE_NAME = "genie"

# A voided order was voided this long after it completed, as the CDP's DemoTenantSeeder has it (VOIDED_AFTER_MINUTES),
# and is the order's second version, as POS sends a void.
VOIDED_AFTER = timedelta(minutes=20)


@dataclass(frozen=True)
class GenieTableConfig:
    table_name: str
    # The document key: the merge's primary key, its columns promoted from the document.
    document_key: tuple[str, ...]
    # Columns beside the key and the payload, with their dlt hints.
    promoted: Mapping[str, Mapping[str, Any]]
    raw_indexes: tuple[RawIndex, ...] = ()


GENIE_TABLE_CONFIGS: tuple[GenieTableConfig, ...] = (
    GenieTableConfig("outlets", ("outlet_id",), promoted={}),
    GenieTableConfig(
        "orders",
        ("pos_order_id",),
        promoted={"business_date": {"data_type": "date"}},
        # fct_speed_orders reads open days by `business_date > speed_floor()`, through stg_genie_raw_orders.
        raw_indexes=(RawIndex("business_date", "business_date"),),
    ),
    GenieTableConfig(
        "refunds",
        ("pos_order_id", "refund_id"),
        promoted={"business_date": {"data_type": "date"}},
        raw_indexes=(RawIndex("business_date", "business_date"),),
    ),
    GenieTableConfig("categories", ("category_id",), promoted={}),
    GenieTableConfig("items", ("item_id",), promoted={}),
)

TABLES: dict[str, GenieTableConfig] = {config.table_name: config for config in GENIE_TABLE_CONFIGS}

RAW_INDEXES = raw_indexes_of(GENIE_TABLE_CONFIGS)

# What the speed layer reads, so what a Sync ingests (tests/test_speed_layer_tables.py): stated, not derived. The other
# tables load in the nightly Sync (`--all-tables`).
SPEED_LAYER_TABLES: tuple[str, ...] = ("outlets", "orders", "items", "categories", "refunds")


def outlet_document(outlet: Mapping[str, Any]) -> dict[str, Any]:
    """An outlet of `outlets.jsonl` as the genie raw's payload: what the file has, null for what it lacks."""
    address = outlet.get("address") or {}
    return {
        "outlet_id": ids.outlet_id(outlet["name"]),
        "name": outlet["name"],
        "code": outlet.get("code"),
        "address": address.get("line1"),
        "city": address.get("city"),
        "state": address.get("state"),
        "postcode": address.get("postcode"),
        "country": address.get("country"),
        "phone": outlet.get("phone"),
        "timezone": outlet.get("timezone"),
        "opened_on": outlet.get("opened_on"),
        "closed_on": outlet.get("closed_on"),
    }


def voided_at(order: Mapping[str, Any]) -> str | None:
    if order["status"] != "voided":
        return None
    return (datetime.fromisoformat(order["completed_at"]) + VOIDED_AFTER).isoformat()


def order_document(
    order: Mapping[str, Any],
    *,
    outlet_ids: Mapping[str, str],
    category_ids: Mapping[str, str],
) -> dict[str, Any]:
    """An order of `orders.jsonl` as the genie raw's payload: `OrderCompleted` v1's `data`, without `member`, with
    `placed_at` and `voided_at`. Field for field as the CDP's DemoTenantSeeder writes `pos_orders` and its lines and
    payments: the Demo's one `discount` is the promotion discount, and its `net` and `rounding` totals, which the
    contract lacks, are left out."""
    totals = order["totals"]
    return {
        "pos_order_id": ids.pos_order_id(order["order_ref"]),
        "order_version": 2 if order["status"] == "voided" else 1,
        "outlet_id": outlet_ids[order["outlet_ref"]],
        "business_date": order["business_date"],
        "placed_at": order.get("placed_at"),
        "completed_at": order["completed_at"],
        "voided_at": voided_at(order),
        "captured_offline": False,
        "channel": order["channel"],
        "order_type": order["order_type"],
        "lines": [
            {
                "line_id": line["line_ref"],
                "item_id": ids.item_id(line["item_ref"]),
                "category_id": category_ids.get(line["item_ref"]),
                "combo_id": None,
                "qty": line["quantity"],
                "unit_price": line["unit_price"],
                "promotion_discount": line["discount"],
                "voucher_discount": 0,
                "net": line["net"],
            }
            for line in order["lines"]
        ],
        "totals": {
            "gross": totals["gross"],
            "promotion_discount": totals["discount"],
            "voucher_discount": 0,
            "service_charge": totals["service_charge"],
            "tax": totals["tax"],
            "collected": totals["collected"],
            "currency": totals["currency"],
        },
        "payments": [
            {"method": payment["method"], "provider": None, "amount": payment["amount"]}
            for payment in order["payments"]
        ],
    }


def outlet_ids_of(demo: DemoTenant) -> dict[str, str]:
    """Each outlet's ID by its `outlet_ref`. Two outlets with one ID would merge into one row, so they are refused."""
    found = {outlet["outlet_ref"]: ids.outlet_id(outlet["name"]) for outlet in demo.outlets()}
    if len(set(found.values())) != len(found):
        raise ValueError(f"Two outlets of {demo.directory} have the same name, so their IDs would clash: {found}")
    return found


def category_ids_of(demo: DemoTenant) -> dict[str, str]:
    return {item["item_ref"]: ids.category_id(item["category"]["category_ref"]) for item in demo.menu_items()}


def _resource(config: GenieTableConfig, rows: Iterator[Any]) -> DltResource:
    """The table's resource over `rows` (rows, or lists of rows), merged by its document key."""
    return dlt.resource(
        rows,
        name=config.table_name,
        write_disposition="merge",
        primary_key=list(config.document_key),
        columns={
            **{key: {"data_type": "text", "nullable": False} for key in config.document_key},
            **config.promoted,
            PAYLOAD_COLUMN: PAYLOAD_COLUMN_HINT,
        },
    )


def _row(config: GenieTableConfig, document: Mapping[str, Any]) -> dict[str, Any]:
    """A document as its table's row: the key and promoted columns from it, and the document itself as the payload."""
    return {
        **{column: document[column] for column in (*config.document_key, *config.promoted)},
        PAYLOAD_COLUMN: document,
    }


def build_genie_source(
    directory: Path | str,
    tenant_id: int,
    data_source_id: int,
    ingested_at: pendulum.DateTime | None = None,
    completed_through: pendulum.DateTime | None = None,
) -> Any:
    """The `genie` source over the Demo Tenant in `directory`: `outlets` and `orders`, each row stamped with the
    Tenant's lineage and one `ingested_at` for the run.

    A Demo runs through today, but a load takes only what has happened: the orders whose `completed_at` is at or before
    `completed_through` (an order reaches POS's outputs when it completes; a voided one with its final status). It
    defaults to the run's now, taken once as `ingested_at` is, so a Sync loads the orders completed since the last one
    and the merge adds them. Outlets load in full.

    The Demo is checked here (genie/demo.py: its format and every file's sha256), so a bad one fails before anything
    is extracted. Raises InvalidDemoTenant, naming the file and the command that generates the Demo again.
    """
    demo = open_demo(directory)
    run_now = pendulum.now("UTC")
    run_ingested_at = ingested_at or run_now
    cutoff = completed_through or run_now
    outlet_ids = outlet_ids_of(demo)
    category_ids = category_ids_of(demo)
    outlets_config, orders_config = TABLES["outlets"], TABLES["orders"]

    def outlet_rows() -> Iterator[dict[str, Any]]:
        for outlet in demo.outlets():
            yield _row(outlets_config, outlet_document(outlet))

    def order_rows() -> Iterator[dict[str, Any]]:
        for order in demo.orders():
            if datetime.fromisoformat(order["completed_at"]) > cutoff:
                continue
            yield _row(orders_config, order_document(order, outlet_ids=outlet_ids, category_ids=category_ids))

    @dlt.source(name=SOURCE_NAME)
    def genie() -> Iterator[DltResource]:
        for config, rows in ((outlets_config, outlet_rows), (orders_config, order_rows)):
            yield configure_resource(
                _resource(config, rows()),
                tenant_id=tenant_id,
                data_source_id=data_source_id,
                ingested_at=run_ingested_at,
            )

    return genie()


# The resources read per outlet after a cursor, by the path under `outlets/<id>/`.
CURSOR_TABLES: tuple[str, ...] = ("orders", "refunds")
# The resources read whole each time, by their path.
LIST_TABLES: tuple[str, ...] = ("categories", "items")


def build_genie_pos_source(
    tenant_id: int,
    data_source_id: int,
    *,
    settings: PosApiSettings,
    ingested_at: pendulum.DateTime | None = None,
    full_reload: bool = False,
    page_limit: int = PAGE_LIMIT,
) -> Any:
    """The `genie` source over the Tenant's POS: `outlets`, `orders`, `refunds`, `categories` and `items`, each row
    stamped with the Tenant's lineage and one `ingested_at` for the run.

    The outlets are read once (every page) and give the outlets whose orders and refunds are read. Those are read after
    each outlet's cursor in the resource's state (`{"cursors": {outlet_id: cursor}}`), and the cursor the POS answers
    is stored after each page. dlt keeps the state with the load, so a load that fails keeps the cursors it started
    with, and the next reads again from them (the merge by key makes that harmless). An outlet without a cursor (a new
    one) is read from its start, as is one whose cursor the POS finds ahead of it (a restore). `full_reload` reads every
    outlet from its start and stores new cursors. A resource left out (`with_resources`) keeps its cursors.
    """
    client = pos_client(settings, tenant_id)
    run_ingested_at = ingested_at or pendulum.now("UTC")

    def read(path: str, cursor: str | None = None) -> Iterator[PosPage]:
        return pages(client, path, cursor, limit=page_limit)

    @cache
    def outlets() -> tuple[dict[str, Any], ...]:
        return tuple(document for page in read("outlets") for document in page.documents)

    def outlet_rows() -> Iterator[list[dict[str, Any]]]:
        yield [_row(TABLES["outlets"], document) for document in outlets()]

    def list_rows(table: str) -> Callable[[], Iterator[list[dict[str, Any]]]]:
        def rows() -> Iterator[list[dict[str, Any]]]:
            for page in read(table):
                yield [_row(TABLES[table], document) for document in page.documents]

        return rows

    def read_outlet(table: str, outlet_id: str, cursors: dict[str, str]) -> Iterator[list[dict[str, Any]]]:
        for page in read(f"outlets/{outlet_id}/{table}", cursors.get(outlet_id)):
            cursors[outlet_id] = page.cursor
            if page.documents:
                yield [_row(TABLES[table], document) for document in page.documents]

    def cursor_rows(table: str) -> Callable[[], Iterator[list[dict[str, Any]]]]:
        def rows() -> Iterator[list[dict[str, Any]]]:
            state = dlt.current.resource_state()
            if full_reload or "cursors" not in state:
                state["cursors"] = {}
            cursors: dict[str, str] = state["cursors"]
            for outlet in outlets():
                outlet_id = outlet["outlet_id"]
                try:
                    yield from read_outlet(table, outlet_id, cursors)
                except CursorAhead:
                    # The POS is behind the cursor (restored from a backup): read the outlet again from its start.
                    cursors.pop(outlet_id, None)
                    yield from read_outlet(table, outlet_id, cursors)

        return rows

    readers: dict[str, Callable[[], Iterator[list[dict[str, Any]]]]] = {
        "outlets": outlet_rows,
        **{table: cursor_rows(table) for table in CURSOR_TABLES},
        **{table: list_rows(table) for table in LIST_TABLES},
    }

    @dlt.source(name=SOURCE_NAME)
    def genie() -> Iterator[DltResource]:
        for config in GENIE_TABLE_CONFIGS:
            yield configure_resource(
                _resource(config, readers[config.table_name]()),
                tenant_id=tenant_id,
                data_source_id=data_source_id,
                ingested_at=run_ingested_at,
            )

    return genie()
