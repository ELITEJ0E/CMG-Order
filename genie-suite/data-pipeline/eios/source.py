from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Iterator

import dlt
import pendulum
from dlt.common.normalizers.naming.direct import NamingConvention
from dlt.extract import DltResource
from dlt.extract.incremental import Incremental
from dlt.sources.sql_database import sql_table
from dlt.sources.sql_database.helpers import TQueryAdapter

from ingestion.incremental import lookback_incremental
from ingestion.lineage import configure_resource
from ingestion.naming import direct_naming_convention
from ingestion.raw_indexes import RawIndex, raw_indexes_of
from ingestion.tenant_config import TenantSourceConfig


@dataclass(frozen=True)
class EiosTableConfig:
    table_name: str
    primary_key: tuple[str, ...]
    database_key: str
    incremental_cursor: str | None = None
    cursor_is_date: bool = False
    outlet_column: str | None = None
    # The indexes the speed layer (dbt tag:speed models) reads it by, which the
    # load makes (ingestion/raw_indexes.py).
    raw_indexes: tuple[RawIndex, ...] = ()


EIOS_TABLE_CONFIGS: tuple[EiosTableConfig, ...] = (
    EiosTableConfig(
        table_name="MasterStoreRegion1",
        primary_key=("StoreRegionID",),
        database_key="boh",
    ),
    EiosTableConfig(
        table_name="MasterStore",
        primary_key=("StoreID",),
        database_key="boh",
        outlet_column="StoreID",
    ),
    EiosTableConfig(
        table_name="ORT_PRODUCT",
        primary_key=("PRODUCT_ID",),
        database_key="boh_menu",
    ),
    EiosTableConfig(
        table_name="ort_odr_order",
        primary_key=("ORT_DATE", "ORT_STORE_ID", "ORT_ORDER_ID"),
        database_key="orders",
        incremental_cursor="ORT_DATE",
        outlet_column="ORT_STORE_ID",
        # stg_eios_orders' business_date.
        raw_indexes=(RawIndex("business_date", 'cast("ORT_DATE" as date)'),),
    ),
    EiosTableConfig(
        table_name="ort_odt_orderdtl",
        primary_key=("ODT_DATE", "ODT_STORE_ID", "ODT_ORDERID", "ODT_SEQ", "ODT_SEQ_SUB"),
        database_key="orders",
        incremental_cursor="ODT_DATE",
        outlet_column="ODT_STORE_ID",
        # stg_eios_order_items' business_date.
        raw_indexes=(RawIndex("business_date", 'cast("ODT_DATE" as date)'),),
    ),
    EiosTableConfig(
        table_name="MasterInventory",
        primary_key=("MasterInventoryID",),
        database_key="boh",
        incremental_cursor="UpdatedDate",
    ),
    EiosTableConfig(
        table_name="StoreInventoryEndingFinal",
        primary_key=("StoreInventoryEndingFinalID",),
        database_key="boh",
        incremental_cursor="CreatedDate",
        outlet_column="StoreID",
    ),
    EiosTableConfig(
        table_name="SupplierInventory",
        primary_key=("SupplierInventoryID",),
        database_key="boh",
    ),
    EiosTableConfig(
        table_name="MasterRecipe",
        primary_key=("MasterRecipeID",),
        database_key="boh",
    ),
    EiosTableConfig(
        table_name="MasterRecipeDetail",
        primary_key=("MasterRecipeDetailID",),
        database_key="boh",
    ),
)

# The indexes the load makes on its tables (ingestion/raw_indexes.py).
RAW_INDEXES: dict[str, tuple[RawIndex, ...]] = raw_indexes_of(EIOS_TABLE_CONFIGS)


# Maps resolved MSSQL database names to secrets.toml section keys when they differ.
# None = use the default source credentials at [sources.eios.credentials].
CREDENTIALS_SECTION_BY_DATABASE: dict[str, str | None] = {
    "MK": None,
    "EIOS_BOH_MK": "boh",
    "EIOS_BOH_MENU_MK": "boh_menu",
}


def credentials_secret_path(
    database_name: str,
    *,
    secret_base_path: str | None = None,
) -> str:
    prefix = secret_base_path or "sources.eios"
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
                f"Missing [sources.eios.databases.{database_key}] "
                f"for tenant {tenant_source.tenant_slug!r}"
            )
        return str(databases[database_key])

    value = dlt.config.get(f"sources.eios.databases.{database_key}")
    if value is None:
        raise ValueError(
            f"Missing config sources.eios.databases.{database_key} "
            f"(maps a logical key to the MSSQL database name used in secrets.toml)."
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
        "MK", secret_base_path=secret_base
    )
    if secret_path == default_path:
        return dlt.secrets[secret_path]

    # Named sections select the database on the shared MSSQL server; connection
    # settings come from the default section so host/port are not duplicated.
    default_cred = dlt.secrets[default_path]
    section_cred = dlt.secrets[secret_path]
    if isinstance(default_cred, dict) and isinstance(section_cred, dict):
        merged = dict(default_cred)
        section_database = section_cred.get("database")
        if section_database:
            merged["database"] = section_database
        return merged

    return section_cred


def normalize_outlet_ids(value: Any) -> tuple[str, ...] | None:
    if value is None:
        return None
    if isinstance(value, str):
        outlet_id = value.strip()
        return (outlet_id,) if outlet_id else None
    if isinstance(value, (list, tuple)):
        outlet_ids = tuple(str(outlet_id).strip() for outlet_id in value if str(outlet_id).strip())
        return outlet_ids or None
    outlet_id = str(value).strip()
    return (outlet_id,) if outlet_id else None


def build_outlet_query_adapter(
    outlet_ids: tuple[str, ...],
    store_column: str,
) -> TQueryAdapter:
    def adapter(
        query: Any,
        table: Any,
        incremental: Incremental[Any] | None = None,
        engine: Any = None,
    ) -> Any:
        column = table.c[store_column]
        return query.where(column.in_(outlet_ids))

    return adapter


def assert_no_table_collisions(naming: NamingConvention) -> None:
    seen: dict[str, str] = {}
    for cfg in EIOS_TABLE_CONFIGS:
        norm = naming.normalize_identifier(cfg.table_name)
        if norm in seen:
            raise ValueError(
                f"EIOS table-name collision under {naming}: "
                f"{cfg.table_name!r} and {seen[norm]!r} both normalize to {norm!r}"
            )
        seen[norm] = cfg.table_name


# MSSQL schema within each database (credentials select the database itself).
DEFAULT_MSSQL_SCHEMA = "dbo"


def build_sql_table_resource(
    table_config: EiosTableConfig,
    *,
    credentials: str | Any,
    schema: str = DEFAULT_MSSQL_SCHEMA,
    lookback_days: int,
    incremental_start_date: pendulum.Date | None = None,
    incremental_end_date: pendulum.Date | None = None,
    outlet_ids: tuple[str, ...] | None = None,
) -> DltResource:
    incremental: Incremental[Any] | None = None
    if table_config.incremental_cursor is not None:
        incremental = lookback_incremental(
            table_config.incremental_cursor,
            lookback_days,
            start_date=incremental_start_date,
            end_date=incremental_end_date,
            cursor_is_date=table_config.cursor_is_date,
        )

    query_adapter_callback: TQueryAdapter | None = None
    if outlet_ids and table_config.outlet_column is not None:
        query_adapter_callback = build_outlet_query_adapter(
            outlet_ids,
            table_config.outlet_column,
        )

    return sql_table(
        credentials=credentials,
        schema=schema,
        table=table_config.table_name,
        write_disposition="merge",
        primary_key=list(table_config.primary_key),
        incremental=incremental,
        defer_table_reflect=True,
        query_adapter_callback=query_adapter_callback,
    )


def build_eios_source(
    tenant_id: int,
    data_source_id: int,
    *,
    credentials_overrides: dict[str, Any] | None = None,
    lookback_days: int = 7,
    incremental_start_date: pendulum.Date | None = None,
    incremental_end_date: pendulum.Date | None = None,
    outlet_ids: tuple[str, ...] | None = None,
    ingested_at: pendulum.DateTime | None = None,
    naming: NamingConvention | None = None,
    tenant_source: TenantSourceConfig | None = None,
) -> Any:
    resolved_naming = naming or direct_naming_convention()
    assert_no_table_collisions(resolved_naming)
    run_ingested_at = ingested_at or pendulum.now("UTC")

    @dlt.source(name="eios")
    def eios() -> Iterator[DltResource]:
        for table_config in EIOS_TABLE_CONFIGS:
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
                lookback_days=lookback_days,
                incremental_start_date=incremental_start_date,
                incremental_end_date=incremental_end_date,
                outlet_ids=outlet_ids,
            )
            yield configure_resource(
                resource,
                tenant_id=tenant_id,
                data_source_id=data_source_id,
                ingested_at=run_ingested_at,
            )

    return eios()
