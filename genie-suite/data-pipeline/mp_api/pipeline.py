from __future__ import annotations

import json
from pathlib import Path
from typing import Any

import dlt
import pendulum
from dlt.common.normalizers.naming.direct import NamingConvention

from ingestion.loader import LOADER_FILE_FORMAT
from ingestion.naming import direct_naming_convention
from ingestion.destination import tenant_pipeline
from ingestion.tenant_config import TenantSourceConfig, get_setting, resolve_tenant_source
from mp_api.source import MP_API_RESOURCE_CONFIGS, build_mp_api_source


def _config_int(key: str, default: int) -> int:
    value = dlt.config.get(key)
    if value is None:
        return default
    return int(value)


def _config_str(key: str, default: str) -> str:
    value = dlt.config.get(key)
    if value is None:
        return default
    return str(value)


def _config_date(key: str) -> pendulum.Date | None:
    value = dlt.config.get(key)
    if value is None:
        return None
    return pendulum.parse(str(value)).date()


def _parse_date(value: str | pendulum.Date | None) -> pendulum.Date | None:
    if value is None:
        return None
    if isinstance(value, pendulum.Date):
        return value
    return pendulum.parse(str(value)).date()


def _resolve_mp_api_task(
    *,
    tenant_slug: str | None,
    tenant_id: int | None,
    data_source_id: int | None,
    lookback_days: int | None,
    incremental_start_date: pendulum.Date | None,
    dataset_name: str | None,
) -> tuple[TenantSourceConfig | None, int, int, int, pendulum.Date | None, str]:
    tenant_source = (
        resolve_tenant_source(tenant_slug, "mp_api") if tenant_slug else None
    )

    resolved_tenant_id = (
        tenant_id
        if tenant_id is not None
        else tenant_source.tenant_id
        if tenant_source is not None
        else _config_int("sources.mp_api.tenant_id", 1)
    )
    resolved_data_source_id = (
        data_source_id
        if data_source_id is not None
        else tenant_source.data_source_id
        if tenant_source is not None
        else _config_int("sources.mp_api.data_source_id", 2)
    )
    resolved_lookback_days = (
        lookback_days
        if lookback_days is not None
        else int(get_setting(tenant_source, "lookback_days", default=7))
        if tenant_source is not None
        else _config_int("sources.mp_api.lookback_days", 7)
    )
    resolved_incremental_start_date = (
        incremental_start_date
        if incremental_start_date is not None
        else _parse_date(get_setting(tenant_source, "incremental_start_date"))
        if tenant_source is not None
        else _config_date("sources.mp_api.incremental_start_date")
    )
    resolved_dataset_name = (
        dataset_name
        if dataset_name is not None
        else tenant_source.dataset_name
        if tenant_source is not None
        else _config_str("sources.mp_api.dataset_name", "raw_mp_api")
    )

    return (
        tenant_source,
        resolved_tenant_id,
        resolved_data_source_id,
        resolved_lookback_days,
        resolved_incremental_start_date,
        resolved_dataset_name,
    )


def load_mp_api(
    *,
    tenant_slug: str | None = None,
    tenant_id: int | None = None,
    data_source_id: int | None = None,
    lookback_days: int | None = None,
    incremental_start_date: pendulum.Date | None = None,
    dataset_name: str | None = None,
    destination: Any = None,
    pipeline_name: str | None = None,
    ingested_at: pendulum.DateTime | None = None,
    write_schema_handoff: bool = True,
) -> Any:
    (
        tenant_source,
        resolved_tenant_id,
        resolved_data_source_id,
        resolved_lookback_days,
        resolved_incremental_start_date,
        resolved_dataset_name,
    ) = _resolve_mp_api_task(
        tenant_slug=tenant_slug,
        tenant_id=tenant_id,
        data_source_id=data_source_id,
        lookback_days=lookback_days,
        incremental_start_date=incremental_start_date,
        dataset_name=dataset_name,
    )

    source = build_mp_api_source(
        tenant_id=resolved_tenant_id,
        data_source_id=resolved_data_source_id,
        lookback_days=resolved_lookback_days,
        incremental_start_date=resolved_incremental_start_date,
        ingested_at=ingested_at,
        tenant_source=tenant_source,
    )

    pipeline = tenant_pipeline(
        tenant_slug=tenant_source.tenant_slug if tenant_source is not None else None,
        source_slug="mp_api",
        dataset_name=resolved_dataset_name,
        destination=destination,
        pipeline_name=pipeline_name,
    )
    load_info = pipeline.run(source, loader_file_format=LOADER_FILE_FORMAT)
    if write_schema_handoff:
        write_normalized_schema_handoff(
            pipeline, resolved_dataset_name, naming=direct_naming_convention()
        )
    return load_info


def write_normalized_schema_handoff(
    pipeline: Any,
    dataset_name: str,
    *,
    naming: NamingConvention | None = None,
) -> Path:
    output_path = (
        Path(__file__).resolve().parent.parent
        / "docs"
        / "dlt_raw_mp_api_schema_handoff.json"
    )
    output_path.parent.mkdir(parents=True, exist_ok=True)
    resolved_naming = naming or direct_naming_convention()

    schema_names: dict[str, Any] = {
        "dataset_name": dataset_name,
        "generated_at": pendulum.now("UTC").to_iso8601_string(),
        "tables": {},
    }

    for resource_config in MP_API_RESOURCE_CONFIGS:
        normalized_name = resolved_naming.normalize_identifier(
            resource_config.resource_name
        )
        table_entry: dict[str, Any] = {
            "source_table": resource_config.resource_name,
            "normalized_table": normalized_name,
            "primary_key": [
                resolved_naming.normalize_identifier(key)
                for key in resource_config.primary_key
            ],
            "source_primary_key": list(resource_config.primary_key),
            "incremental_cursor": (
                resolved_naming.normalize_identifier(resource_config.incremental_cursor)
                if resource_config.incremental_cursor
                else None
            ),
            "source_incremental_cursor": resource_config.incremental_cursor,
        }

        if (
            pipeline.default_schema_name
            and pipeline.default_schema_name in pipeline.schemas
        ):
            table_schema = pipeline.default_schema.tables.get(normalized_name)
            if table_schema is not None:
                table_entry["columns"] = {
                    column_name: column.get("data_type")
                    for column_name, column in table_schema["columns"].items()
                    if not column_name.startswith("_dlt")
                }

        schema_names["tables"][resource_config.resource_name] = table_entry

    output_path.write_text(json.dumps(schema_names, indent=2) + "\n", encoding="utf-8")
    return output_path
