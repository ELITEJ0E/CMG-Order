from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Iterator

import dlt
import pendulum
from dlt.common.normalizers.naming.direct import NamingConvention
from dlt.extract import DltResource
from dlt.extract.incremental import Incremental
from dlt.sources.sql_database import sql_table

from ingestion.lineage import configure_resource
from ingestion.naming import direct_naming_convention
from ingestion.tenant_config import TenantSourceConfig

DEFAULT_DATABASE_NAME = "emp"


@dataclass(frozen=True)
class MpDbTableConfig:
    table_name: str
    primary_key: tuple[str, ...]
    database_key: str
    incremental_cursor: str | None = None
    parent_table: str | None = None
    parent_join_column: str | None = None
    join_column: str | None = None


MP_DB_TABLE_CONFIGS: tuple[MpDbTableConfig, ...] = (
    MpDbTableConfig(
        "ort_odr_order",
        ("ort_id",),
        database_key="orders",
        incremental_cursor="ort_id",
    ),
    MpDbTableConfig(
        "ORT_ODT_ORDERDTL",
        ("UNIQUE_ID",),
        database_key="orders",
        incremental_cursor="UNIQUE_ID",
        parent_table="ort_odr_order",
        parent_join_column="ort_id",
        join_column="ODT_ORDERID",
    ),
)

# Maps resolved MySQL database names to secrets.toml section keys when they differ.
CREDENTIALS_SECTION_BY_DATABASE: dict[str, str | None] = {
    DEFAULT_DATABASE_NAME: None,
}


def credentials_secret_path(
    database_name: str,
    *,
    secret_base_path: str | None = None,
) -> str:
    prefix = secret_base_path or "sources.mp_db"
    if database_name in CREDENTIALS_SECTION_BY_DATABASE:
        section = CREDENTIALS_SECTION_BY_DATABASE[database_name]
        if section is None:
            return f"{prefix}.credentials"
        return f"{prefix}.{section}.credentials"
    return f"{prefix}.{database_name}.credentials"


def resolve_database_name(
    database_key: str,
    *,
    tenant_source: TenantSourceConfig | None = None,
) -> str:
    if tenant_source is not None:
        databases = tenant_source.settings.get("databases")
        if not isinstance(databases, dict) or database_key not in databases:
            raise ValueError(
                f"Missing [sources.mp_db.databases.{database_key}] "
                f"for tenant {tenant_source.tenant_slug!r}"
            )
        return str(databases[database_key])

    value = dlt.config.get(f"sources.mp_db.databases.{database_key}")
    if value is None:
        raise ValueError(
            f"Missing config sources.mp_db.databases.{database_key} "
            f"(maps a logical key to the MySQL database name used in secrets.toml)."
        )
    return str(value)


def resolve_database_credentials(
    database_name: str,
    *,
    credentials_overrides: dict[str, Any] | None = None,
    tenant_source: TenantSourceConfig | None = None,
) -> str | Any:
    if credentials_overrides is not None and database_name in credentials_overrides:
        return credentials_overrides[database_name]

    secret_base = (
        tenant_source.secret_base_path if tenant_source is not None else None
    )
    secret_path = credentials_secret_path(
        database_name, secret_base_path=secret_base
    )
    default_path = credentials_secret_path(
        DEFAULT_DATABASE_NAME, secret_base_path=secret_base
    )
    if secret_path == default_path:
        return dlt.secrets[secret_path]

    default_cred = dlt.secrets[default_path]
    section_cred = dlt.secrets[secret_path]
    if isinstance(default_cred, dict) and isinstance(section_cred, dict):
        merged = dict(default_cred)
        section_database = section_cred.get("database")
        if section_database:
            merged["database"] = section_database
        return merged

    return section_cred


def build_id_incremental(
    cursor_column: str,
    *,
    incremental_start_id: int | None = None,
    incremental_end_id: int | None = None,
) -> Incremental[Any]:
    kwargs: dict[str, Any] = {
        "initial_value": 0 if incremental_start_id is None else incremental_start_id
    }
    if incremental_end_id is not None:
        kwargs["end_value"] = incremental_end_id
    return dlt.sources.incremental(cursor_column, **kwargs)


def assert_no_table_collisions(naming: NamingConvention) -> None:
    seen: dict[str, str] = {}
    for cfg in MP_DB_TABLE_CONFIGS:
        norm = naming.normalize_identifier(cfg.table_name)
        if norm in seen:
            raise ValueError(
                f"mp_db table-name collision under {naming}: "
                f"{cfg.table_name!r} and {seen[norm]!r} both normalize to {norm!r}"
            )
        seen[norm] = cfg.table_name


def build_sql_table_resource(
    table_config: MpDbTableConfig,
    *,
    credentials: str | Any,
    schema: str,
    incremental_start_id: int | None = None,
    incremental_end_id: int | None = None,
) -> DltResource:
    incremental: Incremental[Any] | None = None
    if table_config.incremental_cursor is not None:
        incremental = build_id_incremental(
            table_config.incremental_cursor,
            incremental_start_id=incremental_start_id,
            incremental_end_id=incremental_end_id,
        )

    return sql_table(
        credentials=credentials,
        schema=schema,
        table=table_config.table_name,
        write_disposition="merge",
        primary_key=list(table_config.primary_key),
        incremental=incremental,
        defer_table_reflect=True,
    )


def build_mp_db_source(
    tenant_id: int,
    data_source_id: int,
    *,
    credentials_overrides: dict[str, Any] | None = None,
    incremental_start_id: int | None = None,
    incremental_end_id: int | None = None,
    ingested_at: pendulum.DateTime | None = None,
    naming: NamingConvention | None = None,
    tenant_source: TenantSourceConfig | None = None,
) -> Any:
    resolved_naming = naming or direct_naming_convention()
    assert_no_table_collisions(resolved_naming)
    run_ingested_at = ingested_at or pendulum.now("UTC")

    @dlt.source(name="mp_db")
    def mp_db() -> Iterator[DltResource]:
        for table_config in MP_DB_TABLE_CONFIGS:
            database_name = resolve_database_name(
                table_config.database_key,
                tenant_source=tenant_source,
            )
            table_credentials = resolve_database_credentials(
                database_name,
                credentials_overrides=credentials_overrides,
                tenant_source=tenant_source,
            )
            resource = build_sql_table_resource(
                table_config,
                credentials=table_credentials,
                schema=database_name,
                incremental_start_id=incremental_start_id,
                incremental_end_id=incremental_end_id,
            )
            yield configure_resource(
                resource,
                tenant_id=tenant_id,
                data_source_id=data_source_id,
                ingested_at=run_ingested_at,
            )

    return mp_db()
