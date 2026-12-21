from __future__ import annotations

import json
from pathlib import Path

import dlt
import pendulum
import pytest
from dlt.common.normalizers.naming.snake_case import NamingConvention as SnakeCaseNaming

from ingestion.naming import direct_naming_convention
from eios.fake_source import build_fake_eios_source
from eios.pipeline import write_normalized_schema_handoff
from eios.source import (
    EIOS_TABLE_CONFIGS,
    EiosTableConfig,
    assert_no_table_collisions,
)


def test_direct_naming_convention_is_case_sensitive() -> None:
    naming = direct_naming_convention()
    assert naming.is_case_sensitive is True
    assert naming.normalize_identifier("MasterStore") == "MasterStore"
    assert naming.normalize_identifier("StoreID") == "StoreID"
    assert naming.normalize_identifier("ORT_ORDER_ID") == "ORT_ORDER_ID"


def test_assert_no_table_collisions_passes_for_configured_tables() -> None:
    assert_no_table_collisions(direct_naming_convention())


def test_assert_no_table_collisions_detects_snake_case_collapse(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(
        "eios.source.EIOS_TABLE_CONFIGS",
        (
            EiosTableConfig("MasterStore", ("StoreID",), "boh"),
            EiosTableConfig("master_store", ("StoreID",), "boh"),
        ),
    )
    with pytest.raises(ValueError, match="table-name collision"):
        assert_no_table_collisions(SnakeCaseNaming())


def test_write_normalized_schema_handoff_uses_verbatim_identifiers(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setenv("SCHEMA__NAMING", "direct")

    duckdb_path = tmp_path / "warehouse.duckdb"
    pipeline = dlt.pipeline(
        pipeline_name="eios_handoff_test",
        destination=dlt.destinations.duckdb(str(duckdb_path)),
        dataset_name="raw_eios_handoff_test",
        pipelines_dir=str(tmp_path / "pipelines"),
    )
    pipeline.run(build_fake_eios_source(ingested_at=pendulum.parse("2026-06-29T08:00:00Z")))

    output_path = write_normalized_schema_handoff(
        pipeline,
        "raw_eios_handoff_test",
        "handoff_test",
        naming=direct_naming_convention(),
    )
    assert output_path.name == "dlt_raw_handoff_test_eios_schema_handoff.json"
    handoff = json.loads(output_path.read_text(encoding="utf-8"))

    master_store = handoff["tables"]["MasterStore"]
    assert master_store["normalized_table"] == "MasterStore"
    assert master_store["primary_key"] == ["StoreID"]
    assert "StoreName" in master_store["columns"]
    assert "store_name" not in master_store["columns"]

    ort_product = handoff["tables"]["ORT_PRODUCT"]
    assert ort_product["normalized_table"] == "ORT_PRODUCT"
    assert ort_product["primary_key"] == ["PRODUCT_ID"]
    assert "PRODUCT_NAME" in ort_product["columns"]
    assert "product_name" not in ort_product["columns"]

    orders = handoff["tables"]["ort_odr_order"]
    assert orders["normalized_table"] == "ort_odr_order"
    assert orders["primary_key"] == ["ORT_DATE", "ORT_STORE_ID", "ORT_ORDER_ID"]
    assert orders["incremental_cursor"] == "ORT_DATE"
    assert "ORT_ORDER_ID" in orders["columns"]
    assert "ort_order_id" not in orders["columns"]

    for table_config in EIOS_TABLE_CONFIGS:
        entry = handoff["tables"][table_config.table_name]
        assert entry["normalized_table"] == table_config.table_name
        assert entry["source_primary_key"] == list(table_config.primary_key)
