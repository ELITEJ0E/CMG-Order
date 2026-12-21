from __future__ import annotations

import pendulum
import pytest
from dlt.common.configuration import resolve_configuration
from dlt.common.configuration.specs import ConfigSectionContext, known_sections
from dlt.common.configuration.resolve import inject_section
from dlt.extract.pipe_iterator import PipeIterator
from sqlalchemy.engine import Engine

from eios_hh.source import (
    EIOS_HH_TABLE_CONFIGS,
    SOURCE_SLUG,
    build_eios_hh_source,
    credentials_secret_path,
    default_credentials_secret_path,
    resolve_database_name,
)
from ingestion.lineage import LINEAGE_COLUMNS
from ingestion.tenant_config import resolve_tenant_source


def _resource_by_name(source: object, table_name: str):
    return source.resources[table_name]


def test_eios_hh_table_configs_count() -> None:
    assert len(EIOS_HH_TABLE_CONFIGS) == 33


@pytest.mark.parametrize(
    ("table_name", "primary_key", "database_key", "incremental_cursor"),
    [
        ("mst_item", ("item_id",), "eios_menu", "created_at"),
        ("txn_order", ("order_id",), "eios_transaction", "created_at"),
        ("txn_order_item", ("order_item_id",), "eios_transaction", "created_at"),
    ],
)
def test_build_eios_hh_source_configures_merge_and_primary_keys(
    table_name: str,
    primary_key: tuple[str, ...],
    database_key: str,
    incremental_cursor: str | None,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(
        "eios_hh.source.dlt.config.get",
        lambda key: {
            f"sources.{SOURCE_SLUG}.databases.eios_menu": "eios_menu",
            f"sources.{SOURCE_SLUG}.databases.eios_transaction": "eios_transaction",
        }.get(key),
    )
    source = build_eios_hh_source(
        tenant_id=3,
        data_source_id=103,
        credentials_overrides={
            "eios_menu": "sqlite:///:memory:",
            "eios_transaction": "sqlite:///:memory:",
        },
        lookback_days=7,
        ingested_at=pendulum.parse("2026-06-29T08:00:00Z"),
    )
    resource = _resource_by_name(source, table_name)

    assert resource.write_disposition == "merge"
    assert resource._hints["primary_key"] == list(primary_key)
    assert resource._hints["columns"] == LINEAGE_COLUMNS

    table_config = next(
        config for config in EIOS_HH_TABLE_CONFIGS if config.table_name == table_name
    )
    assert table_config.database_key == database_key
    assert table_config.incremental_cursor == incremental_cursor


def test_credentials_secret_path_uses_database_name() -> None:
    assert credentials_secret_path("eios_menu") == (
        f"sources.{SOURCE_SLUG}.eios_menu.credentials"
    )
    assert credentials_secret_path(
        "eios_transaction", secret_base_path="tenants.hh.sources.eios_hh"
    ) == "tenants.hh.sources.eios_hh.eios_transaction.credentials"


def test_default_credentials_secret_path() -> None:
    assert default_credentials_secret_path() == f"sources.{SOURCE_SLUG}.credentials"
    assert default_credentials_secret_path(
        secret_base_path="tenants.hh.sources.eios_hh"
    ) == "tenants.hh.sources.eios_hh.credentials"


def test_resolve_database_name_from_tenant_toml() -> None:
    tenant_source = resolve_tenant_source("hh", "eios_hh")
    assert resolve_database_name("eios_menu", tenant_source=tenant_source) == "eios_menu"
    assert (
        resolve_database_name("eios_transaction", tenant_source=tenant_source)
        == "eios_transaction"
    )


def test_resolve_tenant_source_eios_hh_has_mirrored_secret_base() -> None:
    config = resolve_tenant_source("hh", "eios_hh")
    assert config.tenant_slug == "hh"
    assert config.data_source_id == 103
    assert config.dataset_name == "raw_hh_eios"
    assert config.secret_base_path == "tenants.hh.sources.eios_hh"


def _tenant_hh_source(engines: dict[str, Engine] | None = None):
    return build_eios_hh_source(
        tenant_id=3,
        data_source_id=103,
        credentials_overrides={
            "eios_menu": "sqlite:///:memory:",
            "eios_transaction": "sqlite:///:memory:",
        },
        tenant_source=resolve_tenant_source("hh", "eios_hh"),
        engines=engines,
    )


def test_tables_in_one_database_share_one_engine() -> None:
    engines: dict[str, Engine] = {}

    _tenant_hh_source(engines)

    assert sorted(engines) == ["eios_menu", "eios_transaction"]
    assert engines["eios_menu"] is not engines["eios_transaction"]


def test_source_reads_one_table_at_a_time() -> None:
    # A shared engine holds one connection per open table; round-robin opens them all.
    source = _tenant_hh_source()

    with inject_section(
        ConfigSectionContext(
            sections=(known_sections.SOURCES, source.section, source.name)
        )
    ):
        config = resolve_configuration(PipeIterator.PipeIteratorConfiguration())

    assert config.next_item_mode == "fifo"
