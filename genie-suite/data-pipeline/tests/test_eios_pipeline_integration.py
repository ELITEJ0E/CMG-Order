from __future__ import annotations

from typing import Iterator

import dlt
import pendulum
import pytest

from ingestion.lineage import LINEAGE_COLUMNS, configure_resource, stamp_lineage_row


@dlt.resource(
    name="ort_odr_order",
    write_disposition="merge",
    primary_key=["ORT_DATE", "ORT_STORE_ID", "ORT_ORDER_ID"],
)
def sample_orders() -> Iterator[list[dict]]:
    yield [
        {
            "ORT_DATE": "2026-06-28",
            "ORT_STORE_ID": "S1",
            "ORT_ORDER_ID": "O1",
            "ORT_GRANDTOTAL": 10.0,
        },
        {
            "ORT_DATE": "2026-06-28",
            "ORT_STORE_ID": "S1",
            "ORT_ORDER_ID": "O2",
            "ORT_GRANDTOTAL": 20.0,
        },
    ]


def _configured_orders_resource(
    data_source_id: int,
    ingested_at: pendulum.DateTime,
    tenant_id: int = 7,
):
    return configure_resource(
        sample_orders(),
        data_source_id=data_source_id,
        tenant_id=tenant_id,
        ingested_at=ingested_at,
    )


@pytest.fixture
def pipeline(tmp_path):
    duckdb_path = tmp_path / "warehouse.duckdb"
    return dlt.pipeline(
        pipeline_name="eios_integration",
        destination=dlt.destinations.duckdb(str(duckdb_path)),
        dataset_name="raw_eios_test",
        pipelines_dir=str(tmp_path / "pipelines"),
    )


def test_merge_dedups_rows_and_stamps_lineage_columns(pipeline) -> None:
    first_run_at = pendulum.parse("2026-06-29T08:00:00Z")
    second_run_at = pendulum.parse("2026-06-29T09:00:00Z")

    pipeline.run(_configured_orders_resource(42, first_run_at))

    with pipeline.sql_client() as client:
        first_count = client.execute_sql(
            "SELECT COUNT(*) FROM raw_eios_test.ort_odr_order"
        )[0][0]
        first_ingested_at = client.execute_sql(
            "SELECT ingested_at FROM raw_eios_test.ort_odr_order WHERE ort_order_id = 'O1'"
        )[0][0]

    assert first_count == 2
    assert first_ingested_at is not None

    @dlt.resource(
        name="ort_odr_order",
        write_disposition="merge",
        primary_key=["ORT_DATE", "ORT_STORE_ID", "ORT_ORDER_ID"],
    )
    def updated_orders() -> Iterator[list[dict]]:
        yield [
            {
                "ORT_DATE": "2026-06-28",
                "ORT_STORE_ID": "S1",
                "ORT_ORDER_ID": "O1",
                "ORT_GRANDTOTAL": 99.0,
            },
            {
                "ORT_DATE": "2026-06-28",
                "ORT_STORE_ID": "S1",
                "ORT_ORDER_ID": "O3",
                "ORT_GRANDTOTAL": 30.0,
            },
        ]

    resource = configure_resource(
        updated_orders(),
        data_source_id=42,
        tenant_id=7,
        ingested_at=second_run_at,
    )
    pipeline.run(resource)

    with pipeline.sql_client() as client:
        total_count = client.execute_sql(
            "SELECT COUNT(*) FROM raw_eios_test.ort_odr_order"
        )[0][0]
        updated_amount = client.execute_sql(
            "SELECT ort_grandtotal FROM raw_eios_test.ort_odr_order WHERE ort_order_id = 'O1'"
        )[0][0]
        updated_ingested_at = client.execute_sql(
            "SELECT ingested_at FROM raw_eios_test.ort_odr_order WHERE ort_order_id = 'O1'"
        )[0][0]
        unchanged_ingested_at = client.execute_sql(
            "SELECT ingested_at FROM raw_eios_test.ort_odr_order WHERE ort_order_id = 'O2'"
        )[0][0]
        data_source_ids = client.execute_sql(
            "SELECT DISTINCT data_source_id FROM raw_eios_test.ort_odr_order"
        )
        tenant_ids = client.execute_sql(
            "SELECT DISTINCT tenant_id FROM raw_eios_test.ort_odr_order"
        )

    assert total_count == 3
    assert float(updated_amount) == 99.0
    assert updated_ingested_at != first_ingested_at
    assert unchanged_ingested_at == first_ingested_at
    assert data_source_ids == [(42,)]
    assert tenant_ids == [(7,)]


def test_stamp_lineage_row_matches_column_hints() -> None:
    ingested_at = pendulum.parse("2026-06-29T08:00:00Z")
    row = stamp_lineage_row(
        tenant_id=7, data_source_id=1, ingested_at=ingested_at
    )({"ORT_ORDER_ID": "O1"})

    assert set(row.keys()) >= {"data_source_id", "tenant_id", "ingested_at", "ORT_ORDER_ID"}
    assert LINEAGE_COLUMNS["data_source_id"]["data_type"] == "bigint"
    assert LINEAGE_COLUMNS["tenant_id"]["data_type"] == "bigint"
    assert LINEAGE_COLUMNS["ingested_at"]["timezone"] is True
