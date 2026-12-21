from __future__ import annotations

from collections.abc import MutableMapping
from dataclasses import dataclass
from typing import Any, Iterator

import dlt
import pendulum
from dlt.common.normalizers.naming.direct import NamingConvention
from dlt.extract import DltResource
from dlt.extract.incremental import Incremental
from dlt.sources.sql_database import sql_table
from dlt.sources.sql_database.helpers import TQueryAdapter
from sqlalchemy.engine import Engine

from ingestion.incremental import lookback_incremental
from ingestion.lineage import configure_resource
from ingestion.naming import direct_naming_convention
from ingestion.raw_indexes import RawIndex, raw_indexes_of
from ingestion.sql_engine import create_database_engine
from ingestion.tenant_config import TenantSourceConfig

SOURCE_SLUG = "eios_hh"


@dataclass(frozen=True)
class EiosHhTableConfig:
    table_name: str
    primary_key: tuple[str, ...]
    database_key: str
    incremental_cursor: str | None = None
    cursor_is_date: bool = False
    outlet_column: str | None = None
    # Read by the speed layer (dbt tag:speed models), so a Sync ingests it; the
    # rest only change history and are ingested by the nightly Sync.
    speed_layer: bool = False
    # The indexes the speed layer reads it by, which the load makes
    # (ingestion/raw_indexes.py).
    raw_indexes: tuple[RawIndex, ...] = ()


EIOS_HH_TABLE_CONFIGS: tuple[EiosHhTableConfig, ...] = (
    EiosHhTableConfig(
        table_name="mst_item",
        primary_key=("item_id",),
        database_key="eios_menu",
        incremental_cursor="created_at",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="txn_order",
        primary_key=("order_id",),
        database_key="eios_transaction",
        incremental_cursor="created_at",
        outlet_column="store_id",
        speed_layer=True,
        # stg_eios_hh_orders' business_date.
        raw_indexes=(RawIndex("business_date", "coalesce(submitted_at, created_at)::date"),),
    ),
    EiosHhTableConfig(
        table_name="txn_order_item",
        primary_key=("order_item_id",),
        database_key="eios_transaction",
        incremental_cursor="created_at",
        speed_layer=True,
        # The lines of the open days' orders, joined from txn_order.
        raw_indexes=(RawIndex("order_id", "order_id"),),
    ),
    EiosHhTableConfig(
        table_name="mst_category",
        primary_key=("category_id",),
        database_key="eios_menu",
        incremental_cursor="created_at",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="mst_category_content",
        primary_key=("content_id",),
        database_key="eios_menu",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="mst_channel",
        primary_key=("channel_id",),
        database_key="eios_menu",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="mst_combo_header",
        primary_key=("combo_id",),
        database_key="eios_menu",
        incremental_cursor="created_at",
    ),
    EiosHhTableConfig(
        table_name="mst_combo_slot",
        primary_key=("slot_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_combo_slot_item",
        primary_key=("slot_item_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_item_content",
        primary_key=("content_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_item_modifier_group",
        primary_key=("item_group_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_language",
        primary_key=("language_id",),
        database_key="eios_menu",
        incremental_cursor="created_at",
    ),
    EiosHhTableConfig(
        table_name="mst_menu_setting",
        primary_key=("setting_key",),
        database_key="eios_menu",
        incremental_cursor="updated_at",
    ),
    EiosHhTableConfig(
        table_name="mst_modifier_group",
        primary_key=("group_id",),
        database_key="eios_menu",
        incremental_cursor="created_at",
    ),
    EiosHhTableConfig(
        table_name="mst_modifier_group_content",
        primary_key=("content_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_modifier_group_item",
        primary_key=("group_item_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_modifier_item",
        primary_key=("modifier_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_modifier_item_content",
        primary_key=("content_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_price_tier",
        primary_key=("tier_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_product_variant",
        primary_key=("variant_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_service_charge_profile",
        primary_key=("sc_profile_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_service_type",
        primary_key=("service_type_id",),
        database_key="eios_menu",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="mst_store",
        primary_key=("store_id",),
        database_key="eios_menu",
        incremental_cursor="created_at",
        outlet_column="store_id",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="mst_tax_profile",
        primary_key=("tax_profile_id",),
        database_key="eios_menu",
    ),
    EiosHhTableConfig(
        table_name="mst_customer",
        primary_key=("customer_id",),
        database_key="eios_transaction",
        incremental_cursor="joined_at",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="mst_payment_method",
        primary_key=("method_id",),
        database_key="eios_transaction",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="mst_transaction_store",
        primary_key=("store_id",),
        database_key="eios_transaction",
        outlet_column="store_id",
    ),
    EiosHhTableConfig(
        table_name="txn_payment",
        primary_key=("payment_id",),
        database_key="eios_transaction",
        incremental_cursor="paid_at",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="txn_payment_line",
        primary_key=("payment_line_id",),
        database_key="eios_transaction",
        speed_layer=True,
    ),
    EiosHhTableConfig(
        table_name="item_variant_price",
        primary_key=("price_id",),
        database_key="eios_menu",
        incremental_cursor="effective_from",
        cursor_is_date=True,
        outlet_column="store_id",
    ),
    EiosHhTableConfig(
        table_name="promo_campaign",
        primary_key=("campaign_id",),
        database_key="eios_menu",
        incremental_cursor="created_at",
    ),
    EiosHhTableConfig(
        table_name="promo_campaign_type",
        primary_key=("type_code",),
        database_key="eios_menu",
        incremental_cursor="updated_at",
    ),
    EiosHhTableConfig(
        table_name="promo_discount_rule",
        primary_key=("discount_id",),
        database_key="eios_menu",
        incremental_cursor="created_at",
    ),
)


# The indexes the load makes on its tables (ingestion/raw_indexes.py).
RAW_INDEXES: dict[str, tuple[RawIndex, ...]] = raw_indexes_of(EIOS_HH_TABLE_CONFIGS)


# What a Sync ingests (today's figures); the nightly Sync ingests every table.
SPEED_LAYER_TABLES: tuple[str, ...] = tuple(
    table_config.table_name
    for table_config in EIOS_HH_TABLE_CONFIGS
    if table_config.speed_layer
)


def credentials_secret_path(
    database_name: str,
    *,
    secret_base_path: str | None = None,
) -> str:
    prefix = secret_base_path or f"sources.{SOURCE_SLUG}"
    return f"{prefix}.{database_name}.credentials"


def default_credentials_secret_path(*, secret_base_path: str | None = None) -> str:
    prefix = secret_base_path or f"sources.{SOURCE_SLUG}"
    return f"{prefix}.credentials"


def resolve_database_name(
    database_key: str,
    *,
    tenant_source: TenantSourceConfig | None = None,
) -> str:
    if tenant_source is not None:
        databases = tenant_source.settings.get("databases")
        if not isinstance(databases, dict) or database_key not in databases:
            raise ValueError(
                f"Missing [sources.{SOURCE_SLUG}.databases.{database_key}] "
                f"for tenant {tenant_source.tenant_slug!r}"
            )
        return str(databases[database_key])

    value = dlt.config.get(f"sources.{SOURCE_SLUG}.databases.{database_key}")
    if value is None:
        raise ValueError(
            f"Missing config sources.{SOURCE_SLUG}.databases.{database_key} "
            f"(maps a logical key to the database name used in secrets.toml)."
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
    default_path = default_credentials_secret_path(secret_base_path=secret_base)

    try:
        if secret_path == default_path:
            return dlt.secrets[secret_path]

        default_cred = dlt.secrets[default_path]
        section_cred = dlt.secrets[secret_path]
        if isinstance(default_cred, dict) and isinstance(section_cred, dict):
            merged = dict(default_cred)
            section_database = section_cred.get("database")
            if section_database:
                merged["database"] = section_database
            for key, value in section_cred.items():
                if key != "database" and value is not None:
                    merged[key] = value
            return merged

        return section_cred
    except Exception:
        return dlt.secrets[secret_path]


def normalize_outlet_ids(value: Any) -> tuple[str, ...] | None:
    if value is None:
        return None
    if isinstance(value, str):
        outlet_id = value.strip()
        return (outlet_id,) if outlet_id else None
    if isinstance(value, (list, tuple)):
        outlet_ids = tuple(
            str(outlet_id).strip() for outlet_id in value if str(outlet_id).strip()
        )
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
    for cfg in EIOS_HH_TABLE_CONFIGS:
        norm = naming.normalize_identifier(cfg.table_name)
        if norm in seen:
            raise ValueError(
                f"EIOS HH table-name collision under {naming}: "
                f"{cfg.table_name!r} and {seen[norm]!r} both normalize to {norm!r}"
            )
        seen[norm] = cfg.table_name


DEFAULT_MSSQL_SCHEMA = "dbo"


def build_sql_table_resource(
    table_config: EiosHhTableConfig,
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


def build_eios_hh_source(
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
    engines: MutableMapping[str, Engine] | None = None,
) -> Any:
    """Every EIOS HH table, each database's tables sharing one engine.

    `engines` receives those engines, keyed by database name, so the caller can
    dispose them after the run. The `eios_hh` config section reads the tables one
    at a time (`next_item_mode = "fifo"` in .dlt/config.toml), which a shared
    engine needs.
    """
    resolved_naming = naming or direct_naming_convention()
    assert_no_table_collisions(resolved_naming)
    run_ingested_at = ingested_at or pendulum.now("UTC")
    database_engines: MutableMapping[str, Engine] = {} if engines is None else engines

    def engine_for(database_name: str) -> Engine:
        if database_name not in database_engines:
            database_engines[database_name] = create_database_engine(
                resolve_database_credentials(
                    database_name,
                    credentials_overrides=credentials_overrides,
                    tenant_source=tenant_source,
                )
            )
        return database_engines[database_name]

    @dlt.source(name=SOURCE_SLUG, section=SOURCE_SLUG)
    def eios_hh() -> Iterator[DltResource]:
        for table_config in EIOS_HH_TABLE_CONFIGS:
            database_name = resolve_database_name(
                table_config.database_key,
                tenant_source=tenant_source,
            )
            resource = build_sql_table_resource(
                table_config,
                credentials=engine_for(database_name),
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

    return eios_hh()
