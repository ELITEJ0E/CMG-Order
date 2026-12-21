from __future__ import annotations

import json
from collections.abc import Iterator
from pathlib import Path
from typing import Any

import dlt
import pendulum
from dlt.common.normalizers.naming.direct import NamingConvention

from ingestion.loader import LOADER_FILE_FORMAT
from ingestion.naming import direct_naming_convention
from ingestion.destination import tenant_pipeline
from ingestion.tenant_config import get_setting, resolve_tenant_source
from mp_db.source import MP_DB_TABLE_CONFIGS, build_mp_db_source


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


def _parse_int(value: str | int | None) -> int | None:
    if value is None:
        return None
    return int(value)


def _resolve_mp_db_task(
    *,
    tenant_slug: str | None,
    tenant_id: int | None,
    data_source_id: int | None,
    incremental_start_id: int | None,
    dataset_name: str | None,
) -> tuple[Any, int, int, int | None, str]:
    tenant_source = (
        resolve_tenant_source(tenant_slug, "mp_db") if tenant_slug else None
    )

    resolved_tenant_id = (
        tenant_id
        if tenant_id is not None
        else tenant_source.tenant_id
        if tenant_source is not None
        else _config_int("sources.mp_db.tenant_id", 1)
    )
    resolved_data_source_id = (
        data_source_id
        if data_source_id is not None
        else tenant_source.data_source_id
        if tenant_source is not None
        else _config_int("sources.mp_db.data_source_id", 301)
    )
    resolved_incremental_start_id = (
        incremental_start_id
        if incremental_start_id is not None
        else _parse_int(get_setting(tenant_source, "incremental_start_id"))
        if tenant_source is not None
        else _parse_int(dlt.config.get("sources.mp_db.incremental_start_id"))
    )
    resolved_dataset_name = (
        dataset_name
        if dataset_name is not None
        else tenant_source.dataset_name
        if tenant_source is not None
        else _config_str("sources.mp_db.dataset_name", "raw_mp_db")
    )

    return (
        tenant_source,
        resolved_tenant_id,
        resolved_data_source_id,
        resolved_incremental_start_id,
        resolved_dataset_name,
    )


def backfill_id_windows(
    start_id: int,
    end_id: int,
    chunk_size: int,
) -> Iterator[tuple[int, int]]:
    cursor = start_id
    while cursor < end_id:
        chunk_end = min(cursor + chunk_size, end_id)
        yield cursor, chunk_end
        cursor = chunk_end


def load_mp_db(
    *,
    tenant_slug: str | None = None,
    tenant_id: int | None = None,
    data_source_id: int | None = None,
    incremental_start_id: int | None = None,
    incremental_end_id: int | None = None,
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
        resolved_incremental_start_id,
        resolved_dataset_name,
    ) = _resolve_mp_db_task(
        tenant_slug=tenant_slug,
        tenant_id=tenant_id,
        data_source_id=data_source_id,
        incremental_start_id=incremental_start_id,
        dataset_name=dataset_name,
    )

    naming = direct_naming_convention()
    source = build_mp_db_source(
        tenant_id=resolved_tenant_id,
        data_source_id=resolved_data_source_id,
        incremental_start_id=resolved_incremental_start_id,
        incremental_end_id=incremental_end_id,
        ingested_at=ingested_at,
        naming=naming,
        tenant_source=tenant_source,
    )

    pipeline = tenant_pipeline(
        tenant_slug=tenant_source.tenant_slug if tenant_source is not None else None,
        source_slug="mp_db",
        dataset_name=resolved_dataset_name,
        destination=destination,
        pipeline_name=pipeline_name,
    )

    load_info = pipeline.run(source, loader_file_format=LOADER_FILE_FORMAT)
    if write_schema_handoff:
        write_normalized_schema_handoff(pipeline, resolved_dataset_name, naming=naming)
    return load_info


def backfill_mp_db(
    start_id: int,
    end_id: int | None = None,
    *,
    chunk_size: int = 100_000,
    **load_kwargs: Any,
) -> list[Any]:
    if end_id is None:
        raise ValueError("backfill end_id is required for mp_db ID-based backfill")
    if start_id >= end_id:
        raise ValueError(
            f"backfill start_id {start_id} must be before end_id {end_id}"
        )

    windows = list(backfill_id_windows(start_id, end_id, chunk_size))
    load_infos: list[Any] = []
    for index, (chunk_start, chunk_end) in enumerate(windows):
        is_last = index == len(windows) - 1
        load_info = load_mp_db(
            incremental_start_id=chunk_start,
            incremental_end_id=chunk_end,
            write_schema_handoff=is_last,
            **load_kwargs,
        )
        load_infos.append(load_info)
    return load_infos


def write_normalized_schema_handoff(
    pipeline: Any,
    dataset_name: str,
    *,
    naming: NamingConvention | None = None,
) -> Path:
    output_path = (
        Path(__file__).resolve().parent.parent
        / "docs"
        / "dlt_raw_mp_db_schema_handoff.json"
    )
    output_path.parent.mkdir(parents=True, exist_ok=True)
    resolved_naming = naming or direct_naming_convention()

    schema_names: dict[str, Any] = {
        "dataset_name": dataset_name,
        "generated_at": pendulum.now("UTC").to_iso8601_string(),
        "tables": {},
    }

    for table_config in MP_DB_TABLE_CONFIGS:
        normalized_name = resolved_naming.normalize_identifier(table_config.table_name)
        table_entry: dict[str, Any] = {
            "source_table": table_config.table_name,
            "normalized_table": normalized_name,
            "primary_key": [
                resolved_naming.normalize_identifier(key)
                for key in table_config.primary_key
            ],
            "source_primary_key": list(table_config.primary_key),
            "incremental_cursor": (
                resolved_naming.normalize_identifier(table_config.incremental_cursor)
                if table_config.incremental_cursor
                else None
            ),
            "source_incremental_cursor": table_config.incremental_cursor,
        }
        if table_config.parent_table and table_config.join_column:
            table_entry["join"] = {
                "parent_table": table_config.parent_table,
                "parent_column": table_config.parent_join_column,
                "column": table_config.join_column,
            }

        if pipeline.default_schema_name and pipeline.default_schema_name in pipeline.schemas:
            table_schema = pipeline.default_schema.tables.get(normalized_name)
            if table_schema is not None:
                table_entry["columns"] = {
                    column_name: column.get("data_type")
                    for column_name, column in table_schema["columns"].items()
                    if not column_name.startswith("_dlt")
                }

        schema_names["tables"][table_config.table_name] = table_entry

    output_path.write_text(json.dumps(schema_names, indent=2) + "\n", encoding="utf-8")
    return output_path
