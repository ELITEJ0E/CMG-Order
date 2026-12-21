"""Faker-free mock EIOS source for local development and pipeline testing.

This produces synthetic ``ort_odr_order`` (orders), ``ort_odt_orderdtl``
(order items), ``MasterStore`` (store master) and ``ORT_PRODUCT`` (product
master) rows keyed by their *original* MSSQL column names, then routes them
through the exact same ``configure_resource`` + ``dlt.pipeline`` path as the
real ingestion (see ``eios/source.py``). Going through dlt means the mock data
inherits the same identifier normalization, lineage stamping, and primary-key
shape as production — mock loads use ``replace`` for a clean reproducible
warehouse snapshot on each run (see ``eios/source.py`` for production ``merge``).

The four tables are internally consistent: each item belongs to a generated order
(order totals equal the sum of their items), every ``ORT_STORE_ID`` /
``ODT_STORE_ID`` resolves to a ``MasterStore.StoreID`` row, and every
``ODT_ITEMID`` resolves to an ``ORT_PRODUCT.PRODUCT_ID`` row — so the
raw -> staging -> core -> marts chain produces sensible numbers and joins hold.
"""

from __future__ import annotations

import random
from dataclasses import dataclass
from typing import Any, Iterator

import dlt
import pendulum
from dlt.extract import DltResource

from eios.source import EIOS_TABLE_CONFIGS, EiosTableConfig
from ingestion.lineage import configure_resource

ORDERS_TABLE = "ort_odr_order"
ORDER_ITEMS_TABLE = "ort_odt_orderdtl"
MASTER_STORE_TABLE = "MasterStore"
ORT_PRODUCT_TABLE = "ORT_PRODUCT"

# (name, menu group, base unit price) — kept small on purpose; enough variety for
# the menu-performance marts without pretending to be a real catalog.
_PRODUCTS: tuple[tuple[str, str, float], ...] = (
    ("Classic Pepperoni", "PIZZA", 29.90),
    ("Hawaiian Chicken", "PIZZA", 31.90),
    ("Super Supreme", "PIZZA", 35.90),
    ("Veggie Delight", "PIZZA", 27.90),
    ("BBQ Meltdown", "PIZZA", 33.90),
    ("Garlic Bread", "SIDES", 8.90),
    ("Chicken Wings", "SIDES", 15.90),
    ("Potato Wedges", "SIDES", 9.90),
    ("Cola 1.5L", "BEVERAGE", 7.50),
    ("Chocolate Lava Cake", "DESSERT", 11.90),
)

# Malaysia outlets (malls + neighbourhoods). Abbreviations must stay unique —
# they become StoreAbb as SB{code}.
_STORE_NAMES: tuple[tuple[str, str], ...] = (
    ("Pavilion KL", "PAVKL"),
    ("Suria KLCC", "KLCC"),
    ("Mid Valley Megamall", "MVM"),
    ("The Gardens Mall", "TGM"),
    ("1 Utama", "1U"),
    ("Sunway Pyramid", "SPY"),
    ("IOI City Mall", "IOIC"),
    ("IOI Mall Puchong", "IOIP"),
    ("Aeon Mall Shah Alam", "AMSA"),
    ("Aeon Mall Bukit Tinggi", "AMBT"),
    ("Aeon Mall Metro Prima", "AMMP"),
    ("Aeon Mall Cheras Selatan", "AMCS"),
    ("MyTOWN Shopping Centre", "MYTN"),
    ("Quill City Mall", "QCM"),
    ("Fahrenheit88", "F88"),
    ("Lot 10", "LOT10"),
    ("Sungei Wang Plaza", "SWP"),
    ("Berjaya Times Square", "BTS"),
    ("Nu Sentral", "NUS"),
    ("Publika Shopping Gallery", "PUB"),
    ("Bangsar Village", "BGV"),
    ("Bangsar Shopping Centre", "BSC"),
    ("The Curve", "CRV"),
    ("IPC Shopping Centre", "IPC"),
    ("Tropicana Gardens Mall", "TGG"),
    ("Setia City Mall", "SCM"),
    ("Central i-City", "ICIT"),
    ("Subang Parade", "SBP"),
    ("Empire Shopping Gallery", "ESG"),
    ("SS2 Mall", "SS2"),
    ("Paradigm Mall PJ", "PDPJ"),
    ("Paradigm Mall JB", "PDJB"),
    ("Citta Mall", "CTTA"),
    ("Atria Shopping Gallery", "ATRIA"),
    ("The Starling Mall", "STRL"),
    ("Jaya Shopping Centre", "JSC"),
    ("Amcorp Mall", "AMC"),
    ("EkoCheras Mall", "EKOC"),
    ("Cheras Leisure Mall", "CLM"),
    ("Sunway Velocity Mall", "SVM"),
    ("Melawati Mall", "MLW"),
    ("Wangsa Walk Mall", "WWM"),
    ("Kepong Village Mall", "KVM"),
    ("Damansara City Mall", "DCM"),
    ("Pavilion Damansara Heights", "PDH"),
    ("Pavilion Bukit Jalil", "PBJ"),
    ("KL East Mall", "KLEM"),
    ("Genting Highlands Premium Outlets", "GHPO"),
    ("Johor Premium Outlets", "JPO"),
    ("Mitsui Outlet Park KLIA", "MOP"),
    ("Design Village Outlet", "DVO"),
    ("Gurney Plaza", "GNP"),
    ("Gurney Paragon", "GPG"),
    ("Queensbay Mall", "QBM"),
    ("1st Avenue Mall", "1AV"),
    ("Penang Times Square", "PTS"),
    ("Aeon Mall Bukit Mertajam", "AMBM"),
    ("Sunway Carnival Mall", "SCN"),
    ("Ipoh Parade", "IPH"),
    ("Aeon Mall Ipoh Station 18", "AMIS"),
    ("Aeon Mall Kinta City", "AMKC"),
    ("Ipoh Garden Mall", "IGM"),
    ("Aeon Mall Tebrau City", "AMTC"),
    ("City Square JB", "CSJB"),
    ("KOMTAR JBCC", "JBCC"),
    ("Toppen Shopping Centre", "TPN"),
    ("Mid Valley Southkey", "MVS"),
    ("Dataran Pahlawan Melaka", "DPM"),
    ("Aeon Mall Bandaraya Melaka", "AMBMK"),
    ("Freeport A'Famosa Outlet", "FAO"),
    ("Aeon Mall Seremban 2", "AMS2"),
    ("Palm Mall Seremban", "PMS"),
    ("East Coast Mall", "ECM"),
    ("Berjaya Megamall Kuantan", "BMK"),
    ("KB Mall", "KBM"),
    ("Aeon Mall Kota Bharu", "AMKB"),
    ("The Spring Kuching", "SPR"),
    ("Vivacity Megamall", "VIVA"),
    ("Imago Shopping Mall", "IMGO"),
    ("Suria Sabah", "SSBH"),
)

_ORDER_TYPES: tuple[str, ...] = ("DINEIN NOW", "PICK UP NOW", "TAKEAWAY NOW", "DELIVERY NOW", "DELIVERY TIMED", "PICK UP TIMED", "TAKEAWAY TIMED")
_CHANNELS: tuple[str, ...] = ("0", "GRAB", "MOBILE")
_PAYMENTS: tuple[str, ...] = ("CASH", "VISA", "MASTER", "TNG", "GRABPAY")

_TAX_RATE = 0.06


@dataclass(frozen=True)
class FakeDataConfig:
    """Knobs for the synthetic dataset. Defaults give a small, useful sample."""

    num_orders: int = 200
    max_items_per_order: int = 5
    days_back: int = 30
    num_stores: int = 5
    seed: int = 42
    tenant_id: int = 1
    data_source_id: int = 1
    # Fraction of orders marked VOID (mapped to voided in dbt) and items not stamped 'ADD'
    # (dbt keeps only 'ADD') — small on purpose so the filters have something to do.
    void_order_ratio: float = 0.05
    non_add_item_ratio: float = 0.05


def _table_config(table_name: str) -> EiosTableConfig:
    for config in EIOS_TABLE_CONFIGS:
        if config.table_name == table_name:
            return config
    raise KeyError(f"No EiosTableConfig for {table_name!r}")


def _build_stores(rng: random.Random, count: int) -> list[dict[str, str]]:
    stores: list[dict[str, str]] = []
    for index in range(count):
        name = f"Space Burger {_STORE_NAMES[index][0]}"
        abbreviation = f"SB{_STORE_NAMES[index][1]}"
        stores.append({"id": f"S{index + 1:03d}", "name": name, "abbreviation": abbreviation})
    return stores


_PRODUCT_TYPE_BY_GROUP: dict[str, str] = {
    "BURGER": "FOOD",
    "SIDES": "FOOD",
    "BEVERAGE": "BEV",
    "DESSERT": "FOOD",
}


def _build_products() -> list[dict[str, Any]]:
    return [
        {
            "id": f"PRD{index + 1:04d}",
            "code": f"PRD{index + 1:04d}",
            "name": name,
            "group": group,
            "type": _PRODUCT_TYPE_BY_GROUP.get(group, "FOOD"),
            "sub": group,
            "price": price,
        }
        for index, (name, group, price) in enumerate(_PRODUCTS)
    ]


def generate_master_store(stores: list[dict[str, str]]) -> list[dict[str, Any]]:
    """MasterStore rows in their original PascalCase MSSQL column shape.

    ``StoreID`` matches the ``ORT_STORE_ID`` / ``ODT_STORE_ID`` values emitted on
    orders and order items, so raw->staging joins hold.
    """
    return [
        {
            "StoreID": store["id"],
            "StoreName": store["name"],
            "StoreAbb": store["abbreviation"],
            "StoreActive": "Y",
            "StoreStartOperationDate": store.get(
                "start_operation_date", "2020-01-01T00:00:00"
            ),
            "StoreStopOperationDate": store.get("stop_operation_date"),
        }
        for store in stores
    ]


def generate_ort_product(products: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """ORT_PRODUCT rows in their original UPPER_SNAKE MSSQL column shape.

    ``PRODUCT_ID`` / ``PRODUCT_CODE`` match ``ODT_ITEMID`` on order items (dbt joins
    items to products on ``PRODUCT_CODE``), and ``PRODUCT_GROUP`` mirrors
    ``ODT_MENU_GRP`` for menu-performance marts.
    """
    return [
        {
            "PRODUCT_ID": product["id"],
            "PRODUCT_CODE": product["code"],
            "PRODUCT_TYPE": product["type"],
            "PRODUCT_SUB": product["sub"],
            "PRODUCT_NAME": product["name"],
            "PRODUCT_GROUP": product["group"],
            "DATA_STAMP": "ADD",
            "UPD_DATE": "2024-01-01 00:00:00",
        }
        for product in products
    ]


def _round2(value: float) -> float:
    return round(value + 1e-9, 2)


def generate_orders_and_items(
    config: FakeDataConfig,
    *,
    stores: list[dict[str, str]] | None = None,
    products: list[dict[str, Any]] | None = None,
) -> tuple[list[dict[str, Any]], list[dict[str, Any]]]:
    """Return ``(orders, items)`` as raw-EIOS-shaped dicts (uppercase MSSQL keys).

    Deterministic for a given ``config.seed`` so runs are reproducible. Pass shared
    ``stores`` / ``products`` to keep them consistent with ``MasterStore`` and
    ``ORT_PRODUCT`` rows; when omitted they are rebuilt from ``config.seed``.
    """

    rng = random.Random(config.seed)
    stores = stores if stores is not None else _build_stores(rng, config.num_stores)
    products = products if products is not None else _build_products()
    today = pendulum.today("UTC")

    orders: list[dict[str, Any]] = []
    items: list[dict[str, Any]] = []

    for order_index in range(config.num_orders):
        store = rng.choice(stores)
        order_date = today.subtract(days=rng.randint(0, config.days_back))
        order_time = f"{rng.randint(10, 22):02d}:{rng.randint(0, 59):02d}:00"
        order_timestamp = order_date.format("YYYY-MM-DD") + f"T{order_time}"
        order_id = f"O{order_index + 1:06d}"
        is_void = rng.random() < config.void_order_ratio

        subtotal = 0.0
        line_count = rng.randint(1, config.max_items_per_order)
        for line_seq in range(1, line_count + 1):
            product = rng.choice(products)
            quantity = rng.randint(1, 3)
            unit_price = float(product["price"])
            line_total = _round2(unit_price * quantity)
            subtotal += line_total

            data_stamp = "ADD" if rng.random() >= config.non_add_item_ratio else "VOID"

            items.append(
                {
                    "ODT_ORDERID": order_id,
                    "ODT_STORE_ID": store["id"],
                    "ODT_DATE": order_timestamp,
                    "ODT_SEQ": line_seq,
                    "ODT_SEQ_SUB": 0,
                    "ODT_ITEMID": product["id"],
                    "ODT_ITEM_ID_STATUS": "OK",
                    "ODT_MENU_GRP": product["group"],
                    "ODT_QTY": str(quantity),
                    "ODT_PRICE": unit_price,
                    "ODT_TOTAL": line_total,
                    "DATA_STAMP": data_stamp,
                }
            )

        subtotal = _round2(subtotal)
        tax_amount = _round2(subtotal * _TAX_RATE)
        total_before_rounding = _round2(subtotal + tax_amount)
        grand_total = round(total_before_rounding * 20) / 20  # nearest 0.05

        orders.append(
            {
                "ORT_ORDER_ID": order_id,
                "ORT_STORE_ID": store["id"],
                "ORT_STORENAME": store["name"],
                "ORT_DATE": order_timestamp,
                "ORT_TIME": order_time,
                "ORT_SUBTOTAL": subtotal,
                "ORT_TAX1": 0.0,  # service charge
                "ORT_TAX2": tax_amount,
                "ORT_TOTAL_BEF_ROUND": total_before_rounding,
                "ORT_GRANDTOTAL": grand_total,
                "ORT_PAYBY": rng.choice(_PAYMENTS),
                "ORT_STATUS": "VOID" if is_void else "PAID",
                "ORT_CUSTID": rng.choice(_CHANNELS),
                "ORT_ORDER_TYPE": rng.choice(_ORDER_TYPES),
            }
        )

    return orders, items


def build_fake_eios_source(
    config: FakeDataConfig | None = None,
    *,
    ingested_at: pendulum.DateTime | None = None,
) -> Any:
    """A ``@dlt.source`` (named ``eios``) yielding synthetic EIOS tables.

    Resources reuse the real table names and primary keys with ``replace``
    disposition so each run yields a clean snapshot. Wrapped by
    ``configure_resource`` so lineage columns are stamped like production.
    """

    cfg = config or FakeDataConfig()
    run_ingested_at = ingested_at or pendulum.now("UTC")

    rng = random.Random(cfg.seed)
    stores = _build_stores(rng, cfg.num_stores)
    products = _build_products()

    orders, items = generate_orders_and_items(
        cfg, stores=stores, products=products
    )
    master_store_rows = generate_master_store(stores)
    ort_product_rows = generate_ort_product(products)

    orders_cfg = _table_config(ORDERS_TABLE)
    items_cfg = _table_config(ORDER_ITEMS_TABLE)
    master_store_cfg = _table_config(MASTER_STORE_TABLE)
    ort_product_cfg = _table_config(ORT_PRODUCT_TABLE)

    @dlt.source(name="eios")
    def eios() -> Iterator[DltResource]:
        orders_resource = dlt.resource(
            orders,
            name=orders_cfg.table_name,
            write_disposition="replace",
            primary_key=list(orders_cfg.primary_key),
        )
        items_resource = dlt.resource(
            items,
            name=items_cfg.table_name,
            write_disposition="replace",
            primary_key=list(items_cfg.primary_key),
        )
        master_store_resource = dlt.resource(
            master_store_rows,
            name=master_store_cfg.table_name,
            write_disposition="replace",
            primary_key=list(master_store_cfg.primary_key),
        )
        ort_product_resource = dlt.resource(
            ort_product_rows,
            name=ort_product_cfg.table_name,
            write_disposition="replace",
            primary_key=list(ort_product_cfg.primary_key),
        )
        for resource in (
            orders_resource,
            items_resource,
            master_store_resource,
            ort_product_resource,
        ):
            yield configure_resource(
                resource,
                tenant_id=cfg.tenant_id,
                data_source_id=cfg.data_source_id,
                ingested_at=run_ingested_at,
            )

    return eios()
