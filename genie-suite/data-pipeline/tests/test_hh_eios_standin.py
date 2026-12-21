from __future__ import annotations

import pytest

from eios_hh.standin import (
    WarehouseColumn,
    assert_local_host,
    is_source_column,
    mssql_type,
    render_create_table,
)


def test_is_source_column_drops_lineage_and_dlt_columns() -> None:
    assert is_source_column("order_id")
    assert not is_source_column("tenant_id")
    assert not is_source_column("ingested_at")
    assert not is_source_column("_dlt_load_id")


@pytest.mark.parametrize(
    ("column", "expected"),
    [
        (WarehouseColumn("order_id", "bigint", False), "BIGINT"),
        (WarehouseColumn("is_voided", "boolean", False), "BIT"),
        (WarehouseColumn("created_at", "timestamp without time zone", False), "DATETIME2"),
        (WarehouseColumn("start_time", "time without time zone", True), "TIME"),
        (WarehouseColumn("grand_total", "numeric", False, numeric_precision=14, numeric_scale=2), "DECIMAL(14, 2)"),
        (WarehouseColumn("ratio", "numeric", True), "DECIMAL(38, 9)"),
        (WarehouseColumn("order_no", "character varying", False, longest_text=24), "NVARCHAR(255)"),
        (WarehouseColumn("notes", "character varying", True, longest_text=1200), "NVARCHAR(4000)"),
        (WarehouseColumn("blob", "text", True, longest_text=9000), "NVARCHAR(MAX)"),
        (WarehouseColumn("empty", "character varying", True), "NVARCHAR(255)"),
    ],
)
def test_mssql_type(column: WarehouseColumn, expected: str) -> None:
    assert mssql_type(column) == expected


def test_mssql_type_keeps_text_keys_indexable() -> None:
    column = WarehouseColumn("store_id", "character varying", False, longest_text=6)
    assert mssql_type(column, is_key=True) == "NVARCHAR(450)"


def test_mssql_type_rejects_unknown_types() -> None:
    with pytest.raises(ValueError, match="jsonb"):
        mssql_type(WarehouseColumn("payload", "jsonb", True))


def test_render_create_table_marks_keys_not_null() -> None:
    sql = render_create_table(
        "mst_store",
        [
            WarehouseColumn("store_id", "character varying", True),
            WarehouseColumn("store_name", "character varying", True, longest_text=30),
            WarehouseColumn("created_at", "timestamp without time zone", False),
        ],
        ("store_id",),
    )
    assert sql == (
        "CREATE TABLE [dbo].[mst_store] (\n"
        "    [store_id] NVARCHAR(450) NOT NULL,\n"
        "    [store_name] NVARCHAR(255),\n"
        "    [created_at] DATETIME2 NOT NULL,\n"
        "    CONSTRAINT [PK_mst_store] PRIMARY KEY ([store_id])\n"
        ")"
    )


def test_render_create_table_requires_key_columns() -> None:
    with pytest.raises(ValueError, match="order_id"):
        render_create_table("txn_order", [WarehouseColumn("order_no", "character varying", False)], ("order_id",))


@pytest.mark.parametrize("host", ["localhost", "127.0.0.1", " LOCALHOST "])
def test_assert_local_host_accepts_this_machine(host: str) -> None:
    assert_local_host(host)


def test_assert_local_host_accepts_the_stand_in_container_on_staging() -> None:
    # Staging's runner container reaches the stand-in by its Compose service name.
    assert_local_host("hh-eios")


@pytest.mark.parametrize("host", ["54.242.135.83", "pos.example.com", "hh-eios.example.com", "", None])
def test_assert_local_host_refuses_anything_else(host: str | None) -> None:
    with pytest.raises(ValueError, match="not a local stand-in"):
        assert_local_host(host)
