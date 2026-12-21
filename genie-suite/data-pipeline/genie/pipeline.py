"""Loading a Tenant's `genie` source into its warehouse: tenants/<slug>.toml's `[sources.genie]`.

A Tenant on the Genie POS (its file names no Demo) is read from the POS's API (genie/pos_api.py), with the POS's
global settings, `[sources.genie.pos]` in dlt's config and secrets:

    [sources.genie]
    data_source_id = 403              # a real genie source: 400 + the Tenant ID, clear of 101–301 and the Demos' 9xxx
    dataset_name = "raw_hh_genie"     # raw_<slug>_genie; the Dashboard's staging reads every raw_%_genie

Its orders and refunds are read after each outlet's cursor, kept in dlt's state with the raw dataset, so a load adds
what the POS wrote since the last one; `full_reload` reads everything again.

A Demo Tenant names its files:

    [sources.genie]
    data_source_id = 9001                     # a Demo's genie source uses its Tenant ID: clear of the real ones
    dataset_name = "raw_kopitiam_genie"
    demo_directory = ".demo-tenants/kopitiam" # the Demo Tenant to read, from the repo root (genie/demo.py)

A Demo keeps no cursor: every load reads the whole Demo, takes the orders completed by the load's own now (the Demo
runs through today) and merges them by key, so a Sync adds the orders completed since the last load.
"""

from __future__ import annotations

from pathlib import Path
from typing import Any

import pendulum

from genie.demo import REPO_ROOT
from genie.pos_api import PosApiSettings
from genie.source import RAW_INDEXES, SOURCE_NAME, build_genie_pos_source, build_genie_source
from ingestion.destination import tenant_pipeline
from ingestion.loader import LOADER_FILE_FORMAT
from ingestion.raw_indexes import create_raw_indexes
from ingestion.tenant_config import TenantSourceConfig, get_setting, resolve_tenant_source


def demo_directory_of(setting: str | Path) -> Path:
    """A `demo_directory` setting as a path: relative to the repo root unless absolute."""
    path = Path(setting)
    return path if path.is_absolute() else REPO_ROOT / path


def _resolve_genie_task(
    *,
    tenant_slug: str | None,
    tenant_id: int | None,
    data_source_id: int | None,
    dataset_name: str | None,
    demo_directory: str | Path | None,
) -> tuple[TenantSourceConfig | None, int, int, str, Path | None]:
    """The Tenant's file, its IDs, its dataset and its Demo's directory: None for a Tenant read from the POS."""
    tenant_source = resolve_tenant_source(tenant_slug, SOURCE_NAME) if tenant_slug else None

    def resolved(name: str, given: Any, from_file: Any) -> Any:
        value = given if given is not None else from_file
        if value is None:
            raise ValueError(
                f"Loading genie needs {name}: from tenants/<slug>.toml's [sources.genie], or given without a Tenant."
            )
        return value

    demo_setting = demo_directory if demo_directory is not None else (
        tenant_source and get_setting(tenant_source, "demo_directory")
    )
    return (
        tenant_source,
        int(resolved("tenant_id", tenant_id, tenant_source and tenant_source.tenant_id)),
        int(resolved("data_source_id", data_source_id, tenant_source and tenant_source.data_source_id)),
        str(resolved("dataset_name", dataset_name, tenant_source and tenant_source.dataset_name)),
        demo_directory_of(demo_setting) if demo_setting else None,
    )


def load_genie(
    *,
    tenant_slug: str | None = None,
    tenant_id: int | None = None,
    data_source_id: int | None = None,
    dataset_name: str | None = None,
    demo_directory: str | Path | None = None,
    only_tables: tuple[str, ...] | None = None,
    destination: Any = None,
    pipeline_name: str | None = None,
    ingested_at: pendulum.DateTime | None = None,
    completed_through: pendulum.DateTime | None = None,
    full_reload: bool = False,
) -> Any:
    """Load the Tenant's genie source, merged by key into its raw dataset, then the raw indexes the speed models read
    by. Arguments override the Tenant's file (a test's duckdb, a second Demo).

    From the POS (no Demo): what it wrote since the last load, or everything with `full_reload`. Raises ValueError
    before anything loads when a `[sources.genie.pos]` setting is missing, and PosApiError (in dlt's
    PipelineStepFailed) when the POS refuses a request, keeping the cursors of the last load.

    From a Demo: its outlets and the orders completed by `completed_through` (default: now); `full_reload` changes
    nothing, as every load reads the whole Demo. Raises InvalidDemoTenant before anything loads when the Demo's
    directory is missing, of another format or changed.
    """
    tenant_source, tenant_id, data_source_id, dataset_name, directory = _resolve_genie_task(
        tenant_slug=tenant_slug,
        tenant_id=tenant_id,
        data_source_id=data_source_id,
        dataset_name=dataset_name,
        demo_directory=demo_directory,
    )
    if directory is not None:
        source = build_genie_source(directory, tenant_id, data_source_id, ingested_at, completed_through)
    elif completed_through is not None:
        raise ValueError("completed_through is a Demo Tenant's cutoff: the POS serves only what has happened.")
    else:
        source = build_genie_pos_source(
            tenant_id,
            data_source_id,
            settings=PosApiSettings.resolve(),
            ingested_at=ingested_at,
            full_reload=full_reload,
        )
    if only_tables is not None:
        source = source.with_resources(*only_tables)

    pipeline = tenant_pipeline(
        tenant_slug=tenant_source.tenant_slug if tenant_source is not None else None,
        source_slug=SOURCE_NAME,
        dataset_name=dataset_name,
        destination=destination,
        pipeline_name=pipeline_name,
    )
    load_info = pipeline.run(source, loader_file_format=LOADER_FILE_FORMAT)
    create_raw_indexes(pipeline, RAW_INDEXES)
    return load_info
