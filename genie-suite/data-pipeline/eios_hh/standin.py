"""Local SQL Server stand-in for HH's EIOS POS (eios_menu, eios_transaction).

Pure module — no database I/O. scripts/hh_eios_standin.py seeds the stand-in from the
warehouse copy (raw_hh_eios), writes demo orders into it and purges them.

Demo rows take ids from DEMO_ID_BASE up in every transaction table, which keeps them
clear of POS ids and is how they are told apart and purged.
"""

from __future__ import annotations

from dataclasses import dataclass

from ingestion.lineage import LINEAGE_COLUMNS

DEMO_ID_BASE = 900_000_000

# Where a stand-in can be: this machine (the dev stack publishes it), or the hh-eios service by its name on that stack's
# Docker network. Never the POS itself.
LOCAL_HOSTS = frozenset({"localhost", "127.0.0.1", "::1", "hh-eios"})

# Demo order tables and the id column that carries the demo range in each.
DEMO_ID_COLUMNS: dict[str, str] = {
    "txn_order": "order_id",
    "txn_order_item": "order_item_id",
    "txn_payment": "payment_id",
    "txn_payment_line": "payment_line_id",
}

# Warehouse varchar columns carry no length; the stand-in sizes them from the longest value.
SHORT_TEXT_LENGTH = 255
LONG_TEXT_LENGTH = 4000
KEY_TEXT_LENGTH = 450  # 900-byte index key limit

FIXED_TYPES: dict[str, str] = {
    "bigint": "BIGINT",
    "integer": "INT",
    "smallint": "SMALLINT",
    "boolean": "BIT",
    "date": "DATE",
    "time without time zone": "TIME",
    "timestamp without time zone": "DATETIME2",
    "timestamp with time zone": "DATETIMEOFFSET",
    "double precision": "FLOAT",
    "real": "REAL",
}
TEXT_TYPES = frozenset({"character varying", "text"})


@dataclass(frozen=True)
class WarehouseColumn:
    name: str
    data_type: str  # information_schema.columns.data_type
    nullable: bool
    numeric_precision: int | None = None
    numeric_scale: int | None = None
    longest_text: int | None = None


def is_source_column(name: str) -> bool:
    """False for the columns dlt and ingestion add on load (lineage, _dlt_*)."""
    return name not in LINEAGE_COLUMNS and not name.startswith("_dlt_")


def mssql_type(column: WarehouseColumn, *, is_key: bool = False) -> str:
    if column.data_type in FIXED_TYPES:
        return FIXED_TYPES[column.data_type]
    if column.data_type == "numeric":
        if column.numeric_precision is None:
            return "DECIMAL(38, 9)"
        return f"DECIMAL({column.numeric_precision}, {column.numeric_scale or 0})"
    if column.data_type in TEXT_TYPES:
        if is_key:
            return f"NVARCHAR({KEY_TEXT_LENGTH})"
        longest = column.longest_text or 0
        if longest <= SHORT_TEXT_LENGTH:
            return f"NVARCHAR({SHORT_TEXT_LENGTH})"
        if longest <= LONG_TEXT_LENGTH:
            return f"NVARCHAR({LONG_TEXT_LENGTH})"
        return "NVARCHAR(MAX)"
    raise ValueError(f"No SQL Server type for {column.name!r} ({column.data_type})")


def render_create_table(
    table_name: str,
    columns: list[WarehouseColumn],
    primary_key: tuple[str, ...],
    *,
    schema: str = "dbo",
) -> str:
    missing = set(primary_key) - {column.name for column in columns}
    if missing:
        raise ValueError(f"{table_name}: primary key columns {sorted(missing)} not in the warehouse")

    lines = [
        f"    [{column.name}] {mssql_type(column, is_key=column.name in primary_key)}"
        f"{'' if column.nullable and column.name not in primary_key else ' NOT NULL'}"
        for column in columns
    ]
    key = ", ".join(f"[{name}]" for name in primary_key)
    lines.append(f"    CONSTRAINT [PK_{table_name}] PRIMARY KEY ({key})")
    body = ",\n".join(lines)
    return f"CREATE TABLE [{schema}].[{table_name}] (\n{body}\n)"


def assert_local_host(host: str | None) -> None:
    """The stand-in scripts write and drop databases: refuse anything but a stand-in's host."""
    if (host or "").strip().lower() not in LOCAL_HOSTS:
        raise ValueError(
            f"HH EIOS credentials point at {host!r}, not a local stand-in. "
            "Point tenants.hh.sources.eios_hh.* at the hh-eios container "
            "(see docs/HH_EIOS_STANDIN.md)."
        )
