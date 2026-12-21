from __future__ import annotations

import re
from pathlib import Path

from eios_hh.source import SPEED_LAYER_TABLES
from genie.source import SPEED_LAYER_TABLES as GENIE_SPEED_LAYER_TABLES
from ingestion.run import SPEED_LAYER_TABLES as SYNC_SPEED_LAYER_TABLES
from sync.transform import DBT_DIR, SPEED_SELECTOR, WATERMARK_SELECTOR, project_dir

SPEED_TAG = SPEED_SELECTOR.removeprefix("tag:")
EIOS_HH_SOURCE = "eios_hh_source"
# Read live from raw on every refresh; tables and incremental models are only as
# fresh as the nightly build, so the walk stops at them.
LIVE_MATERIALIZATIONS = {"view", "ephemeral"}

# Sources whose raw schemas dbt finds when a model compiles (one per Tenant), so no dbt `source()` names them: a model
# reads such a table by calling the source's discovery macro with the table's name (dbt/dashboard/macros/genie_raw.sql).
DISCOVERED_SOURCES = {"genie": re.compile(r"\bgenie_raw_(?:union|relations)\(\s*'(\w+)'")}


def discovered_tables(node, source_name: str) -> set[str]:
    """The raw tables of a discovered source that the node selects from itself."""
    pattern = DISCOVERED_SOURCES.get(source_name)
    return set(pattern.findall(node.raw_code)) if pattern is not None else set()


def discovered_tables_read_live(manifest, model_id: str, source_name: str) -> set[str]:
    tables: set[str] = set()
    seen: set[str] = set()
    pending = list(manifest.nodes[model_id].depends_on.nodes)
    while pending:
        unique_id = pending.pop()
        if unique_id in seen or unique_id.startswith("source."):
            continue
        seen.add(unique_id)
        node = manifest.nodes[unique_id]
        if node.config.materialized in LIVE_MATERIALIZATIONS:
            tables |= discovered_tables(node, source_name)
            pending.extend(node.depends_on.nodes)
    return tables


def raw_tables_read_live(manifest, model_id: str, source_name: str) -> set[str]:
    tables: set[str] = set()
    seen: set[str] = set()
    pending = list(manifest.nodes[model_id].depends_on.nodes)
    while pending:
        unique_id = pending.pop()
        if unique_id in seen:
            continue
        seen.add(unique_id)
        if unique_id.startswith("source."):
            source = manifest.sources[unique_id]
            if source.source_name == source_name:
                tables.add(source.name)
            continue
        node = manifest.nodes[unique_id]
        if node.config.materialized in LIVE_MATERIALIZATIONS:
            pending.extend(node.depends_on.nodes)
    return tables


def parse(tmp_path: Path):
    from dbt.cli.main import dbtRunner

    result = dbtRunner().invoke(
        [
            "parse",
            "--project-dir", str(project_dir("dashboard")),
            "--profiles-dir", str(DBT_DIR),
            "--target-path", str(tmp_path),
            "--quiet",
        ]
    )
    assert result.success, result.exception
    return result.result


def speed_models(manifest) -> list[str]:
    models = sorted(
        unique_id
        for unique_id, node in manifest.nodes.items()
        if node.resource_type == "model" and SPEED_TAG in node.tags
    )
    assert len(models) >= 2, f"tag:{SPEED_TAG} selects too few models: {models}"
    return models


def test_sync_ingests_every_raw_table_the_speed_layer_reads(tmp_path: Path) -> None:
    manifest = parse(tmp_path)

    for model_id in speed_models(manifest):
        read_live = raw_tables_read_live(manifest, model_id, EIOS_HH_SOURCE)

        assert read_live, f"{model_id} reads no eios_hh raw table: is the walk broken?"
        assert read_live <= set(SPEED_LAYER_TABLES), (
            f"{model_id} reads raw tables a Sync does not ingest; mark them "
            f"speed_layer=True in eios_hh/source.py: {sorted(read_live - set(SPEED_LAYER_TABLES))}"
        )


def test_sync_ingests_every_genie_table_the_speed_layer_reads(tmp_path: Path) -> None:
    """genie's raw schemas are discovered (one per Tenant), so the walk follows the discovery macro, not `source()`."""
    manifest = parse(tmp_path)
    read_live = {model_id: discovered_tables_read_live(manifest, model_id, "genie") for model_id in speed_models(manifest)}

    assert read_live["model.dashboard.fct_speed_orders"] == {"orders", "outlets", "refunds"}, "is the walk broken?"
    for model_id, tables in read_live.items():
        assert tables <= set(GENIE_SPEED_LAYER_TABLES), (
            f"{model_id} reads genie raw tables a Sync does not ingest; add them to SPEED_LAYER_TABLES in "
            f"genie/source.py: {sorted(tables - set(GENIE_SPEED_LAYER_TABLES))}"
        )
    assert SYNC_SPEED_LAYER_TABLES["genie"] == GENIE_SPEED_LAYER_TABLES


def ancestors(manifest, unique_id: str) -> set[str]:
    found: set[str] = set()
    pending = list(manifest.nodes[unique_id].depends_on.nodes)
    while pending:
        parent = pending.pop()
        if parent in found or parent.startswith("source."):
            continue
        found.add(parent)
        # A seed depends on macros only: its depends_on has no nodes.
        pending.extend(getattr(manifest.nodes[parent].depends_on, "nodes", []))
    return found


def test_the_batch_build_refreshes_the_speed_layer_after_the_watermark(tmp_path: Path) -> None:
    """build_batch_layer builds what reads the watermark (batch_watermark+) only after it moved. A speed model that did
    not read it would be built with the batch layer instead, before the watermark, and keep the days that just closed."""
    manifest = parse(tmp_path)
    watermark = "model.dashboard." + WATERMARK_SELECTOR.removesuffix("+")

    for model_id in speed_models(manifest):
        assert watermark in ancestors(manifest, model_id), f"{model_id} does not read {watermark}"
