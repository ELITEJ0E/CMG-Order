from __future__ import annotations

from collections.abc import Iterable
from typing import Any

import dlt

from cdp.source import CDP_TABLES, CdpTable, build_cdp_source, build_empty_table_resource
from ingestion.loader import LOADER_FILE_FORMAT
# The CDP's warehouse (genie_cdp_warehouse), by its name: dlt reads [destination.cdp_warehouse.credentials], the login
# cdp_raw_loader. The CDP's dbt project builds there through its target of the same name (dbt/profiles.yml).
from sync.cdp import WAREHOUSE

PIPELINE_NAME = "cdp_pipeline"
DATASET_NAME = "raw_cdp"


def load_cdp(credentials: dict[str, Any], *, destination: Any = None) -> Any:
    """Load the CDP's tables into `raw_cdp` in the CDP's warehouse, for every CDP Tenant at once."""
    pipeline = dlt.pipeline(
        pipeline_name=PIPELINE_NAME,
        destination=destination or dlt.destinations.postgres(destination_name=WAREHOUSE),
        dataset_name=DATASET_NAME,
    )
    load_info = pipeline.run(build_cdp_source(credentials), loader_file_format=LOADER_FILE_FORMAT)
    load_info.raise_on_failed_jobs()
    create_empty_tables(pipeline, credentials)
    return load_info


def create_empty_tables(pipeline: Any, credentials: dict[str, Any], tables: Iterable[CdpTable] = CDP_TABLES) -> None:
    """Create, with their columns, the tables no load has brought a row to yet: the CDP's staging views read each."""
    loaded = set(pipeline.default_schema.data_table_names(seen_data_only=True))
    missing = [table for table in tables if table.name not in loaded]
    if missing:
        pipeline.run(
            [build_empty_table_resource(table, credentials[table.database]) for table in missing]
        ).raise_on_failed_jobs()
