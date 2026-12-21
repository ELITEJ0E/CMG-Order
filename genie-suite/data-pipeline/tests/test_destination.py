"""Where a Tenant's source loads (ingestion/destination.py): its warehouse by name, its own pipeline name, and the legacy
pipeline's state carried over so the first load under the new name carries on from the same cursors.

The carry-over runs real dlt loads against pool_1's test database for the queues' tests (tests/queues.py), in a schema
of its own; skipped when the dev Postgres can't be reached.
"""

from __future__ import annotations

from collections.abc import Iterator
from pathlib import Path
from typing import Any

import dlt
import psycopg2
import pytest

from ingestion.destination import carry_over_state, tenant_pipeline, warehouse_destination
from queues import SERVER, TEST_DATABASE

DATASET = "raw_test_carry_over"


def test_a_warehouse_is_a_named_postgres_destination() -> None:
    destination = warehouse_destination("pool_1")

    assert destination.destination_name == "pool_1"
    assert destination.destination_type == "dlt.destinations.postgres"


def test_a_load_without_a_tenant_names_its_destination_and_pipeline() -> None:
    with pytest.raises(ValueError, match="needs destination= and pipeline_name="):
        tenant_pipeline(tenant_slug=None, source_slug="mp_api", dataset_name="raw_x")


def test_an_unknown_tenant_fails_before_any_pipeline(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr("ingestion.destination.dlt.pipeline", lambda **kwargs: pytest.fail("made a pipeline"))

    with pytest.raises(ValueError, match="tenants/nobody.toml"):
        tenant_pipeline(tenant_slug="nobody", source_slug="eios", dataset_name="raw_nobody_eios")


def _sql(statement: str) -> list[tuple[Any, ...]]:
    connection = psycopg2.connect(**SERVER, dbname=TEST_DATABASE)
    try:
        with connection, connection.cursor() as cursor:
            cursor.execute(statement)
            return cursor.fetchall() if cursor.description else []
    finally:
        connection.close()


@pytest.fixture
def warehouse(test_database: None) -> Iterator[Any]:
    _sql(f"drop schema if exists {DATASET} cascade")
    yield dlt.destinations.postgres(
        credentials=f"postgresql://{SERVER['user']}:{SERVER['password']}@{SERVER['host']}:{SERVER['port']}/{TEST_DATABASE}"
    )
    _sql(f"drop schema if exists {DATASET} cascade")


@dlt.source(name="eios")
def orders(rows: list[dict[str, int]]) -> Any:
    @dlt.resource(primary_key="id", write_disposition="merge")
    def txn_order(n: dlt.sources.incremental[int] = dlt.sources.incremental("n")) -> Iterator[dict[str, int]]:
        yield from rows

    return txn_order


def _rows(upto: int) -> list[dict[str, int]]:
    return [{"id": n, "n": n} for n in range(1, upto + 1)]


def test_the_first_load_under_the_tenant_s_name_carries_on_from_the_legacy_cursor(
    warehouse: Any, tmp_path: Path
) -> None:
    legacy = dlt.pipeline(
        pipeline_name="eios_pipeline", destination=warehouse, dataset_name=DATASET, pipelines_dir=str(tmp_path / "a")
    )
    legacy.run(orders(_rows(5))).raise_on_failed_jobs()

    # The Tenant's pipeline, with no local state (another working folder, as on a new name).
    tenant = dlt.pipeline(
        pipeline_name="t_eios", destination=warehouse, dataset_name=DATASET, pipelines_dir=str(tmp_path / "b")
    )
    assert carry_over_state(tenant, "eios_pipeline") is True
    assert carry_over_state(tenant, "eios_pipeline") is False  # once

    info = tenant.run(orders(_rows(8)))
    info.raise_on_failed_jobs()

    new_load = info.loads_ids[0]
    loaded_now = _sql(f"select id from {DATASET}.txn_order where _dlt_load_id = '{new_load}' order by id")
    # Only what came after the legacy cursor (5, the boundary, is deduplicated), not all eight rows again.
    assert [row[0] for row in loaded_now] == [6, 7, 8]
    assert _sql(f"select count(*), count(distinct id) from {DATASET}.txn_order") == [(8, 8)]
    assert _sql(
        f"select pipeline_name, count(*) from {DATASET}._dlt_pipeline_state group by 1 order by 1"
    ) == [("eios_pipeline", 1), ("t_eios", 2)]
    assert tenant.state["pipeline_name"] == "t_eios"


def test_nothing_is_carried_over_without_a_completed_legacy_state(warehouse: Any, tmp_path: Path) -> None:
    tenant = dlt.pipeline(
        pipeline_name="t_eios", destination=warehouse, dataset_name=DATASET, pipelines_dir=str(tmp_path)
    )
    # No dataset yet.
    assert carry_over_state(tenant, "eios_pipeline") is False

    tenant.run(orders(_rows(3))).raise_on_failed_jobs()
    # A dataset with the pipeline's own state and none of the legacy one's.
    assert carry_over_state(tenant, "eios_pipeline") is False
