"""The raw indexes (ingestion/raw_indexes.py): the load makes exactly the ones the speed models read by.

Each index is declared once, on its table in the source's table configs; each speed model names the ones it relies on
in `meta.raw_indexes`, as `<dbt source>.<table>.<index>`. An index a model names that the load doesn't make, or one the
load makes that no model names, fails here, and so does an expression that isn't its staging view's (Postgres uses an
index on an expression only when the query has the same expression).
"""

from __future__ import annotations

import re
from typing import Any
from unittest.mock import MagicMock

import pytest

from eios.source import RAW_INDEXES as EIOS_RAW_INDEXES
from eios_hh.source import RAW_INDEXES as EIOS_HH_RAW_INDEXES
from genie.source import RAW_INDEXES as GENIE_RAW_INDEXES
from ingestion.raw_indexes import POSTGRES, RawIndex, create_raw_indexes
from sync.transform import DBT_DIR, SPEED_SELECTOR, project_dir
from test_speed_layer_tables import LIVE_MATERIALIZATIONS, discovered_tables

SPEED_TAG = SPEED_SELECTOR.removeprefix("tag:")
# The load's declarations, by the dbt source that reads each source's raw dataset, or for a source whose schemas dbt
# discovers (genie: one per Tenant, no dbt source), by the source's name (test_speed_layer_tables.DISCOVERED_SOURCES).
DECLARED: dict[str, dict[str, tuple[RawIndex, ...]]] = {
    "eios_source": EIOS_RAW_INDEXES,
    "eios_hh_source": EIOS_HH_RAW_INDEXES,
    "genie": GENIE_RAW_INDEXES,
}


@pytest.fixture(scope="module")
def manifest(tmp_path_factory: pytest.TempPathFactory) -> Any:
    from dbt.cli.main import dbtRunner

    result = dbtRunner().invoke(
        [
            "parse",
            "--project-dir", str(project_dir("dashboard")),
            "--profiles-dir", str(DBT_DIR),
            "--target-path", str(tmp_path_factory.mktemp("target")),
            "--quiet",
        ]
    )
    assert result.success, result.exception
    return result.result


def speed_models(manifest: Any) -> dict[str, Any]:
    return {
        unique_id: node
        for unique_id, node in manifest.nodes.items()
        if node.resource_type == "model" and SPEED_TAG in node.tags
    }


def expected(manifest: Any) -> dict[str, set[str]]:
    """Each speed model's `meta.raw_indexes`."""
    return {unique_id: set(node.config.meta.get("raw_indexes", [])) for unique_id, node in speed_models(manifest).items()}


def made() -> set[str]:
    return {
        f"{source}.{table}.{index.name}"
        for source, tables in DECLARED.items()
        for table, indexes in tables.items()
        for index in indexes
    }


def live_nodes_reading(manifest: Any, model_id: str, source_name: str, table: str) -> list[Any]:
    """The nodes the model reads live (views and ephemerals, down to raw) that select from the raw table."""
    found = []
    seen: set[str] = set()
    pending = list(manifest.nodes[model_id].depends_on.nodes)
    while pending:
        unique_id = pending.pop()
        if unique_id in seen or unique_id.startswith("source."):
            continue
        seen.add(unique_id)
        node = manifest.nodes[unique_id]
        if node.config.materialized not in LIVE_MATERIALIZATIONS:
            continue
        if table in discovered_tables(node, source_name) or any(
            dependency.startswith("source.")
            and manifest.sources[dependency].source_name == source_name
            and manifest.sources[dependency].name == table
            for dependency in node.depends_on.nodes
        ):
            found.append(node)
        pending.extend(node.depends_on.nodes)
    return found


def normalized(sql: str) -> str:
    """Lowercase, without whitespace or table aliases (`orders.created_at` is `created_at`)."""
    return re.sub(r"\b[a-z_][a-z0-9_]*\.(?=[a-z_\"])", "", re.sub(r"\s+", "", sql.lower()))


def test_every_raw_index_a_speed_model_reads_by_is_one_the_load_makes(manifest: Any) -> None:
    models = expected(manifest)
    assert len(models) >= 2, f"tag:{SPEED_TAG} selects too few models: {sorted(models)}"

    for model_id, names in models.items():
        assert names <= made(), (
            f"{model_id} reads by raw indexes the load doesn't make; declare them as raw_indexes= on the table in "
            f"eios/source.py, eios_hh/source.py or genie/source.py: {sorted(names - made())}"
        )


def test_every_raw_index_the_load_makes_is_one_a_speed_model_reads_by(manifest: Any) -> None:
    named = set().union(*expected(manifest).values())

    assert made() <= named, (
        f"The load makes raw indexes no speed model names in its meta.raw_indexes: {sorted(made() - named)}"
    )


def test_each_raw_index_is_its_staging_view_s_expression(manifest: Any) -> None:
    for model_id, names in expected(manifest).items():
        for name in sorted(names):
            source, table, index_name = name.split(".")
            [index] = [index for index in DECLARED[source][table] if index.name == index_name]
            readers = live_nodes_reading(manifest, model_id, source, table)

            assert readers, f"{model_id} names {name}, but reads {source}.{table} through no view"
            assert any(normalized(index.expression) in normalized(node.raw_code) for node in readers), (
                f"{name}'s expression {index.expression!r} is in none of {[node.name for node in readers]}, which "
                f"{model_id} reads {table} through: Postgres would not use the index"
            )


def test_a_discovered_source_s_raw_index_is_a_column_its_union_selects_as_it_is(manifest: Any) -> None:
    """genie's staging selects every raw_%_genie table's columns unchanged (genie_raw_union), so an index there serves
    the speed layer's filter only when its expression is one of those columns, listed in the model's call."""
    for table, indexes in GENIE_RAW_INDEXES.items():
        [reader] = [node for node in manifest.nodes.values() if table in discovered_tables(node, "genie")]
        for index in indexes:
            assert re.fullmatch(r"[a-z_][a-z0-9_]*", index.expression), f"{index} is not a plain column"
            assert re.search(rf"\(\s*'{index.expression}'\s*,", reader.raw_code), (
                f"{reader.name} doesn't select {index.expression} from raw_%_genie.{table}"
            )


# --- Making them ----------------------------------------------------------------------------------------------------


class FakeClient:
    """dlt's sql_client, on a dataset where `existing` relations exist; records every statement."""

    def __init__(self, existing: set[str]) -> None:
        self.existing = existing
        self.statements: list[str] = []
        self.capabilities = MagicMock(escape_identifier=lambda name: f'"{name}"')

    def __enter__(self) -> FakeClient:
        return self

    def __exit__(self, *args: object) -> None:
        return None

    def fully_qualified_dataset_name(self, quote: bool = True) -> str:
        return '"raw_hh_eios"' if quote else "raw_hh_eios"

    def make_qualified_table_name(self, table: str) -> str:
        return f'"raw_hh_eios"."{table}"'

    def execute_sql(self, sql: str, *args: Any) -> Any:
        if sql.startswith("select to_regclass"):
            return [[args[0] if args[0] in self.existing else None]]
        self.statements.append(sql)
        return None


def pipeline_with(client: FakeClient, destination_type: str = POSTGRES) -> Any:
    pipeline = MagicMock()
    pipeline.destination.destination_type = destination_type
    pipeline.sql_client.return_value = client
    return pipeline


def test_the_load_makes_the_missing_indexes_on_the_tables_it_has_and_analyzes_them() -> None:
    client = FakeClient({'"raw_hh_eios"."txn_order"', '"raw_hh_eios"."txn_order_item"', '"raw_hh_eios"."txn_order_item__order_id"'})

    made_indexes = create_raw_indexes(pipeline_with(client), EIOS_HH_RAW_INDEXES)

    assert made_indexes == ["raw_hh_eios.txn_order__business_date"]
    assert client.statements == [
        'create index if not exists "txn_order__business_date" on "raw_hh_eios"."txn_order" '
        "((coalesce(submitted_at, created_at)::date))",
        'analyze "raw_hh_eios"."txn_order"',
    ]


def test_a_table_not_loaded_yet_gets_its_index_with_the_load_that_makes_it() -> None:
    client = FakeClient(set())

    assert create_raw_indexes(pipeline_with(client), EIOS_HH_RAW_INDEXES) == []
    assert client.statements == []


def test_a_destination_other_than_postgres_gets_none() -> None:
    client = FakeClient({'"raw_hh_eios"."txn_order"'})

    assert create_raw_indexes(pipeline_with(client, "dlt.destinations.duckdb"), EIOS_HH_RAW_INDEXES) == []
    assert client.statements == []

