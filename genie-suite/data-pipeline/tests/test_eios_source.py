from __future__ import annotations

import pendulum
import pytest

from eios.source import (
    DEFAULT_MSSQL_SCHEMA,
    EIOS_TABLE_CONFIGS,
    build_eios_source,
    build_sql_table_resource,
    credentials_secret_path,
    normalize_outlet_ids,
    resolve_database_credentials,
    resolve_database_name,
)
from ingestion.lineage import LINEAGE_COLUMNS, stamp_lineage_row
from ingestion.tenant_config import resolve_tenant_source

DATABASES_CONFIG = {
    "sources.eios.databases.boh_menu": "EIOS_BOH_MENU_MK",
    "sources.eios.databases.boh": "EIOS_BOH_MK",
    "sources.eios.databases.orders": "MK",
}


def _resource_by_name(source: object, table_name: str):
    return source.resources[table_name]


@pytest.mark.parametrize(
    ("table_name", "primary_key", "database_key", "incremental_cursor"),
    [
        ("MasterStore", ("StoreID",), "boh", None),
        ("ORT_PRODUCT", ("PRODUCT_ID",), "boh_menu", None),
        (
            "ort_odr_order",
            ("ORT_DATE", "ORT_STORE_ID", "ORT_ORDER_ID"),
            "orders",
            "ORT_DATE",
        ),
        (
            "ort_odt_orderdtl",
            (
                "ODT_DATE",
                "ODT_STORE_ID",
                "ODT_ORDERID",
                "ODT_SEQ",
                "ODT_SEQ_SUB",
            ),
            "orders",
            "ODT_DATE",
        ),
    ],
)
def test_build_eios_source_configures_merge_and_primary_keys(
    table_name: str,
    primary_key: tuple[str, ...],
    database_key: str,
    incremental_cursor: str | None,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(
        "eios.source.dlt.config.get",
        lambda key: DATABASES_CONFIG.get(key),
    )
    source = build_eios_source(
        tenant_id=7,
        data_source_id=42,
        credentials_overrides={
            "MK": "sqlite:///:memory:",
            "EIOS_BOH_MK": "sqlite:///:memory:",
            "EIOS_BOH_MENU_MK": "sqlite:///:memory:",
        },
        lookback_days=3,
        ingested_at=pendulum.parse("2026-06-29T08:00:00Z"),
    )
    resource = _resource_by_name(source, table_name)

    assert resource.write_disposition == "merge"
    assert resource._hints["primary_key"] == list(primary_key)
    assert resource._hints["columns"] == LINEAGE_COLUMNS

    table_config = next(
        config for config in EIOS_TABLE_CONFIGS if config.table_name == table_name
    )
    assert table_config.database_key == database_key
    assert table_config.incremental_cursor == incremental_cursor


def test_credentials_secret_path_uses_database_name() -> None:
    assert credentials_secret_path("MK") == "sources.eios.credentials"
    assert credentials_secret_path("EIOS_BOH_MK") == "sources.eios.boh.credentials"
    assert credentials_secret_path("EIOS_BOH_MENU_MK") == "sources.eios.boh_menu.credentials"


def test_credentials_secret_path_uses_tenant_mirrored_base() -> None:
    assert credentials_secret_path(
        "MK", secret_base_path="tenants.mk.sources.eios"
    ) == "tenants.mk.sources.eios.credentials"
    assert credentials_secret_path(
        "EIOS_BOH_MK", secret_base_path="tenants.mk.sources.eios"
    ) == "tenants.mk.sources.eios.boh.credentials"


def test_resolve_database_name_reads_config(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(
        "eios.source.dlt.config.get",
        lambda key: DATABASES_CONFIG.get(key),
    )
    assert resolve_database_name("orders") == "MK"
    assert resolve_database_name("boh") == "EIOS_BOH_MK"
    assert resolve_database_name("boh_menu") == "EIOS_BOH_MENU_MK"


def test_fact_table_configs_define_incremental_cursors() -> None:
    fact_tables = {
        config.table_name: config.incremental_cursor
        for config in EIOS_TABLE_CONFIGS
        if config.incremental_cursor is not None
    }

    assert fact_tables == {
        "ort_odr_order": "ORT_DATE",
        "ort_odt_orderdtl": "ODT_DATE",
        "MasterInventory": "UpdatedDate",
        "StoreInventoryEndingFinal": "CreatedDate",
    }


def test_build_sql_table_resource_uses_dbo_schema(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}

    def fake_sql_table(**kwargs: object) -> object:
        captured.update(kwargs)
        return object()

    monkeypatch.setattr("eios.source.sql_table", fake_sql_table)
    table_config = next(
        config
        for config in EIOS_TABLE_CONFIGS
        if config.table_name == "MasterStoreRegion1"
    )

    build_sql_table_resource(
        table_config,
        credentials="mssql+pyodbc://user:pass@host/EIOS_BOH_MK",
        lookback_days=7,
    )

    assert captured["schema"] == DEFAULT_MSSQL_SCHEMA
    assert captured["table"] == "MasterStoreRegion1"


def test_dimension_table_configs_use_boh_database_keys() -> None:
    dimension_tables = {
        config.table_name: config.database_key
        for config in EIOS_TABLE_CONFIGS
        if config.incremental_cursor is None
    }

    assert dimension_tables == {
        "MasterStoreRegion1": "boh",
        "MasterStore": "boh",
        "ORT_PRODUCT": "boh_menu",
        "MasterRecipe": "boh",
        "MasterRecipeDetail": "boh",
    }


def test_resolve_database_name_reads_tenant_config() -> None:
    tenant_source = resolve_tenant_source("mk", "eios")

    assert resolve_database_name("orders", tenant_source=tenant_source) == "MK"
    assert resolve_database_name("boh", tenant_source=tenant_source) == "EIOS_BOH_MK"
    assert resolve_database_name("boh_menu", tenant_source=tenant_source) == "EIOS_BOH_MENU_MK"


def test_resolve_database_credentials_merges_tenant_named_section_database(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    tenant_source = resolve_tenant_source("mk", "eios")
    monkeypatch.setattr(
        "eios.source.dlt.secrets",
        {
            "tenants.mk.sources.eios.credentials": {
                "drivername": "mssql+pyodbc",
                "host": "10.5.1.12",
                "port": 1433,
                "database": "MK",
                "username": "sa",
                "password": "secret",
            },
            "tenants.mk.sources.eios.boh_menu.credentials": {
                "drivername": "mssql+pyodbc",
                "host": "127.0.0.1",
                "port": 1433,
                "database": "EIOS_BOH_MENU_MK",
                "username": "sa",
                "password": "secret",
            },
        },
    )

    cred = resolve_database_credentials(
        "EIOS_BOH_MENU_MK",
        tenant_source=tenant_source,
    )

    assert cred["host"] == "10.5.1.12"
    assert cred["database"] == "EIOS_BOH_MENU_MK"


def test_normalize_outlet_ids_accepts_scalar_and_list() -> None:
    assert normalize_outlet_ids("110008") == ("110008",)
    assert normalize_outlet_ids(["110008", "110009"]) == ("110008", "110009")
    assert normalize_outlet_ids(None) is None
    assert normalize_outlet_ids([]) is None


def test_build_sql_table_resource_applies_outlet_filter_on_store_scoped_tables(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}

    def fake_sql_table(**kwargs: object) -> object:
        captured.update(kwargs)
        return object()

    monkeypatch.setattr("eios.source.sql_table", fake_sql_table)
    table_config = next(
        config for config in EIOS_TABLE_CONFIGS if config.table_name == "ort_odr_order"
    )

    build_sql_table_resource(
        table_config,
        credentials="mssql+pyodbc://user:pass@host/MK",
        lookback_days=7,
        outlet_ids=("110008",),
    )

    adapter = captured["query_adapter_callback"]
    assert adapter is not None

    class FakeColumn:
        def in_(self, values: tuple[str, ...]) -> str:
            return f"{values}"

    class FakeTable:
        c = {"ORT_STORE_ID": FakeColumn()}

    class FakeQuery:
        def where(self, clause: str) -> str:
            return clause

    assert adapter(FakeQuery(), FakeTable()) == "('110008',)"


def test_build_sql_table_resource_skips_outlet_filter_on_reference_tables(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}

    def fake_sql_table(**kwargs: object) -> object:
        captured.update(kwargs)
        return object()

    monkeypatch.setattr("eios.source.sql_table", fake_sql_table)
    table_config = next(
        config for config in EIOS_TABLE_CONFIGS if config.table_name == "ORT_PRODUCT"
    )

    build_sql_table_resource(
        table_config,
        credentials="mssql+pyodbc://user:pass@host/EIOS_BOH_MENU_MK",
        lookback_days=7,
        outlet_ids=("110008",),
    )

    assert captured["query_adapter_callback"] is None


def test_stamp_lineage_row_adds_data_source_id_tenant_id_and_ingested_at() -> None:
    ingested_at = pendulum.parse("2026-06-29T08:00:00Z")
    stamped = stamp_lineage_row(
        tenant_id=7, data_source_id=99, ingested_at=ingested_at
    )({"PRODUCT_ID": 1})

    assert stamped["data_source_id"] == 99
    assert stamped["tenant_id"] == 7
    assert stamped["ingested_at"] == ingested_at.to_iso8601_string()
    assert stamped["PRODUCT_ID"] == 1
