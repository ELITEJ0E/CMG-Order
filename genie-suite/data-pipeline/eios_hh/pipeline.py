from __future__ import annotations

import json
from collections.abc import Iterator
from pathlib import Path
from typing import Any

import dlt
import pendulum
from dlt.common.normalizers.naming.direct import NamingConvention
from sqlalchemy.engine import Engine

from eios_hh.source import (
    EIOS_HH_TABLE_CONFIGS,
    RAW_INDEXES,
    SOURCE_SLUG,
    build_eios_hh_source,
    normalize_outlet_ids,
)
from ingestion.loader import LOADER_FILE_FORMAT
from ingestion.naming import direct_naming_convention
from ingestion.raw_indexes import create_raw_indexes
from ingestion.destination import tenant_pipeline
from ingestion.tenant_config import get_setting, resolve_tenant_source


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


def _config_outlet_ids(key: str) -> tuple[str, ...] | None:
    return normalize_outlet_ids(dlt.config.get(key))


def _resolve_eios_hh_task(
    *,
    tenant_slug: str | None,
    tenant_id: int | None,
    data_source_id: int | None,
    lookback_days: int | None,
    incremental_start_date: pendulum.Date | None,
    outlet_ids: tuple[str, ...] | None,
    dataset_name: str | None,
) -> tuple[Any, int, int, int, pendulum.Date | None, tuple[str, ...] | None, str]:
    tenant_source = (
        resolve_tenant_source(tenant_slug, SOURCE_SLUG) if tenant_slug else None
    )

    resolved_tenant_id = (
        tenant_id
        if tenant_id is not None
        else tenant_source.tenant_id
        if tenant_source is not None
        else _config_int(f"sources.{SOURCE_SLUG}.tenant_id", 1)
    )
    resolved_data_source_id = (
        data_source_id
        if data_source_id is not None
        else tenant_source.data_source_id
        if tenant_source is not None
        else _config_int(f"sources.{SOURCE_SLUG}.data_source_id", 1)
    )
    resolved_lookback_days = (
        lookback_days
        if lookback_days is not None
        else int(get_setting(tenant_source, "lookback_days", default=7))
        if tenant_source is not None
        else _config_int(f"sources.{SOURCE_SLUG}.lookback_days", 7)
    )
    resolved_incremental_start_date = (
        incremental_start_date
        if incremental_start_date is not None
        else _parse_date(get_setting(tenant_source, "incremental_start_date"))
        if tenant_source is not None
        else _config_date(f"sources.{SOURCE_SLUG}.incremental_start_date")
    )
    resolved_outlet_ids = (
        outlet_ids
        if outlet_ids is not None
        else normalize_outlet_ids(get_setting(tenant_source, "outlet_ids"))
        if tenant_source is not None
        else _config_outlet_ids(f"sources.{SOURCE_SLUG}.outlet_ids")
    )
    resolved_dataset_name = (
        dataset_name
        if dataset_name is not None
        else tenant_source.dataset_name
        if tenant_source is not None
        else _config_str(f"sources.{SOURCE_SLUG}.dataset_name", "raw_eios_hh")
    )

    return (
        tenant_source,
        resolved_tenant_id,
        resolved_data_source_id,
        resolved_lookback_days,
        resolved_incremental_start_date,
        resolved_outlet_ids,
        resolved_dataset_name,
    )


def backfill_date_windows(
    start_date: pendulum.Date,
    end_date: pendulum.Date,
    chunk_days: int,
) -> Iterator[tuple[pendulum.Date, pendulum.Date]]:
    cursor = start_date
    while cursor < end_date:
        chunk_end = min(cursor.add(days=chunk_days), end_date)
        yield cursor, chunk_end
        cursor = chunk_end


def _normalized_table_names(
    tables: tuple[str, ...] | None,
    *,
    kind: str,
    known: set[str],
) -> tuple[str, ...]:
    if not tables:
        return ()

    names = tuple(table.strip() for table in tables if table.strip())
    if not names:
        return ()

    unknown = [table for table in names if table not in known]
    if unknown:
        raise ValueError(
            f"Unknown eios_hh table(s) in {kind}: "
            + ", ".join(unknown)
            + f". Known tables: {', '.join(sorted(known))}"
        )
    return names


def deselect_source_tables(source: Any, skip_tables: tuple[str, ...] | None) -> Any:
    if not skip_tables:
        return source

    resources = source.resources
    skip = _normalized_table_names(
        skip_tables, kind="skip_tables", known=set(resources.keys())
    )
    for table in skip:
        resources[table].selected = False
    return source


def select_only_source_tables(source: Any, only_tables: tuple[str, ...] | None) -> Any:
    if not only_tables:
        return source

    resources = source.resources
    keep = set(
        _normalized_table_names(
            only_tables, kind="only_tables", known=set(resources.keys())
        )
    )
    if not keep:
        return source
    for table in resources:
        if table not in keep:
            resources[table].selected = False
    return source


def load_eios_hh(
    *,
    tenant_slug: str | None = None,
    tenant_id: int | None = None,
    data_source_id: int | None = None,
    lookback_days: int | None = None,
    incremental_start_date: pendulum.Date | None = None,
    incremental_end_date: pendulum.Date | None = None,
    outlet_ids: tuple[str, ...] | None = None,
    skip_tables: tuple[str, ...] | None = None,
    only_tables: tuple[str, ...] | None = None,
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
        resolved_outlet_ids,
        resolved_dataset_name,
    ) = _resolve_eios_hh_task(
        tenant_slug=tenant_slug,
        tenant_id=tenant_id,
        data_source_id=data_source_id,
        lookback_days=lookback_days,
        incremental_start_date=incremental_start_date,
        outlet_ids=outlet_ids,
        dataset_name=dataset_name,
    )

    if skip_tables and only_tables:
        raise ValueError("skip_tables and only_tables cannot be used together")

    naming = direct_naming_convention()
    engines: dict[str, Engine] = {}
    source = build_eios_hh_source(
        tenant_id=resolved_tenant_id,
        data_source_id=resolved_data_source_id,
        lookback_days=resolved_lookback_days,
        incremental_start_date=resolved_incremental_start_date,
        incremental_end_date=incremental_end_date,
        outlet_ids=resolved_outlet_ids,
        ingested_at=ingested_at,
        naming=naming,
        tenant_source=tenant_source,
        engines=engines,
    )
    source = deselect_source_tables(source, skip_tables)
    source = select_only_source_tables(source, only_tables)

    pipeline = tenant_pipeline(
        tenant_slug=tenant_source.tenant_slug if tenant_source is not None else None,
        source_slug=SOURCE_SLUG,
        dataset_name=resolved_dataset_name,
        destination=destination,
        pipeline_name=pipeline_name,
    )

    resolved_tenant_slug = (
        tenant_slug
        if tenant_slug is not None
        else tenant_source.tenant_slug
        if tenant_source is not None
        else None
    )

    try:
        load_info = pipeline.run(source, loader_file_format=LOADER_FILE_FORMAT)
    finally:
        for engine in engines.values():
            engine.dispose()
    create_raw_indexes(pipeline, RAW_INDEXES)
    if write_schema_handoff:
        if resolved_tenant_slug is None:
            raise ValueError(
                "tenant_slug is required to write schema handoff; pass --tenant or tenant_slug="
            )
        write_normalized_schema_handoff(
            pipeline,
            resolved_dataset_name,
            resolved_tenant_slug,
            naming=naming,
        )
    return load_info


def backfill_eios_hh(
    start_date: pendulum.Date,
    end_date: pendulum.Date | None = None,
    *,
    chunk_days: int = 7,
    **load_kwargs: Any,
) -> list[Any]:
    resolved_end_date = end_date or pendulum.today("UTC").date()
    if start_date >= resolved_end_date:
        raise ValueError(
            f"backfill start_date {start_date} must be before end_date {resolved_end_date}"
        )

    windows = list(backfill_date_windows(start_date, resolved_end_date, chunk_days))
    load_infos: list[Any] = []
    for index, (chunk_start, chunk_end) in enumerate(windows):
        is_last = index == len(windows) - 1
        load_info = load_eios_hh(
            incremental_start_date=chunk_start,
            incremental_end_date=chunk_end,
            write_schema_handoff=is_last,
            **load_kwargs,
        )
        load_infos.append(load_info)
    return load_infos


def write_normalized_schema_handoff(
    pipeline: Any,
    dataset_name: str,
    tenant_slug: str,
    *,
    naming: NamingConvention | None = None,
) -> Path:
    output_path = (
        Path(__file__).resolve().parent.parent
        / "docs"
        / f"dlt_raw_{tenant_slug}_{SOURCE_SLUG}_schema_handoff.json"
    )
    output_path.parent.mkdir(parents=True, exist_ok=True)
    resolved_naming = naming or direct_naming_convention()

    schema_names: dict[str, Any] = {
        "dataset_name": dataset_name,
        "generated_at": pendulum.now("UTC").to_iso8601_string(),
        "tables": {},
    }

    for table_config in EIOS_HH_TABLE_CONFIGS:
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
