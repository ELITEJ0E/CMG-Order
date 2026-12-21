from __future__ import annotations

import pendulum
import pytest

from ingestion.lineage import LINEAGE_COLUMNS
from ingestion.tenant_config import resolve_tenant_source
from mp_db.source import (
    MP_DB_TABLE_CONFIGS,
    build_id_incremental,
    build_mp_db_source,
    build_sql_table_resource,
    credentials_secret_path,
    resolve_database_credentials,
    resolve_database_name,
)

DATABASES_CONFIG = {
    "sources.mp_db.databases.orders": "emp",
}


def _resource_by_name(source: object, table_name: str):
    return source.resources[table_name]


@pytest.mark.parametrize(
    ("table_name", "primary_key", "database_key", "incremental_cursor"),
    [
        ("ort_odr_order", ("ort_id",), "orders", "ort_id"),
        ("ORT_ODT_ORDERDTL", ("UNIQUE_ID",), "orders", "UNIQUE_ID"),
    ],
)
def test_build_mp_db_source_configures_merge_and_primary_keys(
    table_name: str,
    primary_key: tuple[str, ...],
    database_key: str,
    incremental_cursor: str | None,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(
        "mp_db.source.dlt.config.get",
        lambda key: DATABASES_CONFIG.get(key),
    )
    source = build_mp_db_source(
        tenant_id=7,
        data_source_id=301,
        credentials_overrides={"emp": "sqlite:///:memory:"},
        incremental_start_id=100,
        ingested_at=pendulum.parse("2026-06-29T08:00:00Z"),
    )
    resource = _resource_by_name(source, table_name)

    assert resource.write_disposition == "merge"
    assert resource._hints["primary_key"] == list(primary_key)
    assert resource._hints["columns"] == LINEAGE_COLUMNS

    table_config = next(
        config for config in MP_DB_TABLE_CONFIGS if config.table_name == table_name
    )
    assert table_config.database_key == database_key
    assert table_config.incremental_cursor == incremental_cursor


def test_credentials_secret_path_uses_database_name() -> None:
    assert credentials_secret_path("emp") == "sources.mp_db.credentials"


def test_credentials_secret_path_uses_tenant_mirrored_base() -> None:
    assert credentials_secret_path(
        "emp", secret_base_path="tenants.mk.sources.mp_db"
    ) == "tenants.mk.sources.mp_db.credentials"


def test_resolve_database_name_reads_config(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(
        "mp_db.source.dlt.config.get",
        lambda key: DATABASES_CONFIG.get(key),
    )
    assert resolve_database_name("orders") == "emp"


def test_resolve_database_name_reads_tenant_config() -> None:
    tenant_source = resolve_tenant_source("mk", "mp_db")

    assert resolve_database_name("orders", tenant_source=tenant_source) == "emp"


def test_order_detail_config_records_join_to_header() -> None:
    detail = next(
        config for config in MP_DB_TABLE_CONFIGS if config.table_name == "ORT_ODT_ORDERDTL"
    )

    assert detail.parent_table == "ort_odr_order"
    assert detail.parent_join_column == "ort_id"
    assert detail.join_column == "ODT_ORDERID"


def test_build_id_incremental_uses_start_id_when_set() -> None:
    incremental = build_id_incremental("ort_id", incremental_start_id=500)

    assert incremental.cursor_path == "ort_id"
    assert incremental.initial_value == 500


def test_build_id_incremental_defaults_to_zero() -> None:
    incremental = build_id_incremental("UNIQUE_ID")

    assert incremental.initial_value == 0


def test_build_id_incremental_sets_end_value_for_bounded_backfill() -> None:
    incremental = build_id_incremental(
        "ort_id",
        incremental_start_id=100,
        incremental_end_id=200,
    )

    assert incremental.initial_value == 100
    assert incremental.end_value == 200


def test_build_sql_table_resource_passes_resolved_schema(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}

    def fake_sql_table(**kwargs: object) -> object:
        captured.update(kwargs)
        return object()

    monkeypatch.setattr("mp_db.source.sql_table", fake_sql_table)
    table_config = MP_DB_TABLE_CONFIGS[0]

    build_sql_table_resource(
        table_config,
        credentials="mysql+pymysql://user:pass@host/emp",
        schema="emp",
    )

    assert captured["schema"] == "emp"
    assert captured["table"] == table_config.table_name


def test_resolve_database_credentials_reads_tenant_default(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    tenant_source = resolve_tenant_source("mk", "mp_db")
    monkeypatch.setattr(
        "mp_db.source.dlt.secrets",
        {
            "tenants.mk.sources.mp_db.credentials": {
                "drivername": "mysql+pymysql",
                "host": "127.0.0.1",
                "port": 3306,
                "database": "emp",
                "username": "readonly",
                "password": "secret",
            },
        },
    )

    cred = resolve_database_credentials("emp", tenant_source=tenant_source)

    assert cred["database"] == "emp"
    assert cred["drivername"] == "mysql+pymysql"
