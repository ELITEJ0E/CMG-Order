from __future__ import annotations

import random
from pathlib import Path

import dlt
import pendulum
import pytest

from eios.fake_source import (
    FakeDataConfig,
    _build_products,
    _build_stores,
    build_fake_eios_source,
    generate_master_store,
    generate_orders_and_items,
    generate_ort_product,
)

ALL_FAKE_TABLES = frozenset(
    {"ort_odr_order", "ort_odt_orderdtl", "MasterStore", "ORT_PRODUCT"}
)


@pytest.fixture
def pipeline(tmp_path: Path):
    duckdb_path = tmp_path / "warehouse.duckdb"
    return dlt.pipeline(
        pipeline_name="eios_fake_source_test",
        destination=dlt.destinations.duckdb(str(duckdb_path)),
        dataset_name="raw_eios_fake_test",
        pipelines_dir=str(tmp_path / "pipelines"),
    )


def test_build_fake_eios_source_yields_all_four_tables() -> None:
    source = build_fake_eios_source()
    assert set(source.resources.keys()) == ALL_FAKE_TABLES


def test_master_store_rows_use_pascal_case_columns() -> None:
    stores = _build_stores(random.Random(0), 3)
    rows = generate_master_store(stores)

    assert len(rows) == 3
    assert set(rows[0].keys()) == {
        "StoreID",
        "StoreName",
        "StoreAbb",
        "StoreActive",
        "StoreStartOperationDate",
        "StoreStopOperationDate",
    }
    assert rows[0]["StoreID"] == stores[0]["id"]
    assert rows[0]["StoreName"] == stores[0]["name"]
    assert rows[0]["StoreAbb"] == stores[0]["abbreviation"]
    assert rows[0]["StoreStartOperationDate"] == "2020-01-01T00:00:00"
    assert rows[0]["StoreStopOperationDate"] is None


def test_ort_product_rows_use_upper_snake_columns() -> None:
    products = _build_products()
    rows = generate_ort_product(products)

    assert len(rows) == len(products)
    assert set(rows[0].keys()) == {
        "PRODUCT_ID",
        "PRODUCT_CODE",
        "PRODUCT_TYPE",
        "PRODUCT_SUB",
        "PRODUCT_NAME",
        "PRODUCT_GROUP",
    }
    assert rows[0]["PRODUCT_ID"] == products[0]["id"]
    assert rows[0]["PRODUCT_CODE"] == products[0]["code"]
    assert rows[0]["PRODUCT_GROUP"] == products[0]["group"]


def test_orders_and_items_reference_shared_master_ids() -> None:
    cfg = FakeDataConfig(num_orders=20, num_stores=4, seed=7)
    rng = random.Random(cfg.seed)
    stores = _build_stores(rng, cfg.num_stores)
    products = _build_products()

    orders, items = generate_orders_and_items(
        cfg, stores=stores, products=products
    )
    store_ids = {row["StoreID"] for row in generate_master_store(stores)}
    product_ids = {row["PRODUCT_ID"] for row in generate_ort_product(products)}

    assert {order["ORT_STORE_ID"] for order in orders} <= store_ids
    assert {item["ODT_STORE_ID"] for item in items} <= store_ids
    assert {item["ODT_ITEMID"] for item in items} <= product_ids
    for item in items:
        product = next(p for p in products if p["id"] == item["ODT_ITEMID"])
        assert item["ODT_MENU_GRP"] == product["group"]
        assert item["ODT_ITEMID"] == product["code"]


def test_fake_source_load_preserves_table_and_column_case(pipeline) -> None:
    pipeline.run(
        build_fake_eios_source(
            FakeDataConfig(num_orders=10, num_stores=3, seed=1),
            ingested_at=pendulum.parse("2026-07-06T08:00:00Z"),
        )
    )

    schema = pipeline.default_schema
    for table_name in ALL_FAKE_TABLES:
        assert table_name in schema.tables

    master_store_cols = {
        name
        for name in schema.tables["MasterStore"]["columns"]
        if not name.startswith("_dlt")
    }
    ort_product_cols = {
        name
        for name in schema.tables["ORT_PRODUCT"]["columns"]
        if not name.startswith("_dlt")
    }

    assert "StoreID" in master_store_cols
    assert "store_id" not in master_store_cols
    assert "PRODUCT_ID" in ort_product_cols
    assert "product_id" not in ort_product_cols


def test_fake_source_load_has_referential_integrity(pipeline) -> None:
    pipeline.run(
        build_fake_eios_source(
            FakeDataConfig(num_orders=30, num_stores=5, seed=2),
            ingested_at=pendulum.parse("2026-07-06T08:00:00Z"),
        )
    )

    with pipeline.sql_client() as client:
        orphan_stores = client.execute_sql(
            """
            SELECT DISTINCT o."ORT_STORE_ID"
            FROM raw_eios_fake_test.ort_odr_order o
            LEFT JOIN raw_eios_fake_test."MasterStore" m
              ON m."StoreID" = o."ORT_STORE_ID"
            WHERE m."StoreID" IS NULL
            """
        )
        orphan_products = client.execute_sql(
            """
            SELECT DISTINCT i."ODT_ITEMID"
            FROM raw_eios_fake_test.ort_odt_orderdtl i
            LEFT JOIN raw_eios_fake_test."ORT_PRODUCT" p
              ON p."PRODUCT_ID" = i."ODT_ITEMID"
            WHERE p."PRODUCT_ID" IS NULL
            """
        )
        master_count = client.execute_sql(
            'SELECT COUNT(*) FROM raw_eios_fake_test."MasterStore"'
        )[0][0]
        product_count = client.execute_sql(
            'SELECT COUNT(*) FROM raw_eios_fake_test."ORT_PRODUCT"'
        )[0][0]

    assert orphan_stores == []
    assert orphan_products == []
    assert master_count == 5
    assert product_count == 10
