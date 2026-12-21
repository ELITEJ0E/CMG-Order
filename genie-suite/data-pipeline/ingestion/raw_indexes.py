"""The indexes on raw tables that the Dashboard's speed models read by, made by the load right after it loads.

The speed models (dbt `tag:speed`) read each Tenant's open days straight from raw, through the staging views, from a
literal floor (`speed_floor()`). Postgres reads only those days when an index on the raw table has the staging view's
expression exactly; without one it scans the table's whole history on every Sync. dlt makes no such index, and only a
table's owner may index it, so the load makes them, signed in as the loader that owns the tables
(`dashboard_raw_loader`), after each load and before any transform that follows it.

Each index is declared once, on its table in the source's table configs (`raw_indexes=` in eios/source.py,
eios_hh/source.py and genie/source.py), and named `<table>__<name>`. The speed models name the ones they rely on in
their `meta.raw_indexes`; tests/test_raw_indexes.py fails when the two disagree, or when an expression is not its
staging view's.
"""

from __future__ import annotations

import logging
from collections.abc import Iterable, Mapping, Sequence
from dataclasses import dataclass
from typing import Any

logger = logging.getLogger(__name__)

POSTGRES = "dlt.destinations.postgres"


@dataclass(frozen=True)
class RawIndex:
    # The index's name after its table's: `<table>__<name>`.
    name: str
    # Exactly the staging view's expression for the column it filters on, over the raw table's columns.
    expression: str


def index_name(table: str, index: RawIndex) -> str:
    return f"{table}__{index.name}"


def raw_indexes_of(table_configs: Iterable[Any]) -> dict[str, tuple[RawIndex, ...]]:
    """Each table with indexes, from a source's table configs (each with `table_name` and `raw_indexes`)."""
    return {config.table_name: tuple(config.raw_indexes) for config in table_configs if config.raw_indexes}


def create_raw_indexes(pipeline: Any, indexes: Mapping[str, Sequence[RawIndex]]) -> list[str]:
    """Make each missing index on the pipeline's dataset, as the pipeline's destination login, and analyze each table that
    got one: without statistics on the expression, Postgres guesses its selectivity and keeps scanning the table.

    A table dlt has not made yet (it makes one only once it has rows) is passed over: its indexes come with the load that
    makes it. An index already there is left as it is. A destination other than Postgres (a test's duckdb) gets none.
    Returns the indexes made.
    """
    made: list[str] = []
    if pipeline.destination.destination_type != POSTGRES:
        return made
    with pipeline.sql_client() as client:
        escape = client.capabilities.escape_identifier
        for table, table_indexes in indexes.items():
            qualified = client.make_qualified_table_name(table)
            if client.execute_sql("select to_regclass(%s)", qualified)[0][0] is None:
                continue
            missing = [
                index
                for index in table_indexes
                if client.execute_sql(
                    "select to_regclass(%s)", f"{client.fully_qualified_dataset_name()}.{escape(index_name(table, index))}"
                )[0][0]
                is None
            ]
            for index in missing:
                client.execute_sql(
                    f"create index if not exists {escape(index_name(table, index))} on {qualified} (({index.expression}))"
                )
                made.append(f"{client.fully_qualified_dataset_name(quote=False)}.{index_name(table, index)}")
            if missing:
                client.execute_sql(f"analyze {qualified}")
    for name in made:
        logger.info("made raw index %s", name)
    return made
