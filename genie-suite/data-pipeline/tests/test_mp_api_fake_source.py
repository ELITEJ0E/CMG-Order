from __future__ import annotations

import json
from pathlib import Path

import dlt
import pendulum
import pytest

from ingestion.points_event_id import POINTS_EVENT_ID_COLUMN
from ingestion.source_document import PAYLOAD_COLUMN
from mp_api.fake_source import (
    DEFAULT_STORE_BRAND,
    FakeMpApiDataConfig,
    build_fake_mp_api_source,
    generate_loyalty_member_list,
    generate_loyalty_points_report,
)


@pytest.fixture
def pipeline(tmp_path: Path):
    duckdb_path = tmp_path / "warehouse.duckdb"
    return dlt.pipeline(
        pipeline_name="mp_api_fake_source_test",
        destination=dlt.destinations.duckdb(str(duckdb_path)),
        dataset_name="raw_mp_api_fake_test",
        pipelines_dir=str(tmp_path / "pipelines"),
    )


_LOYALTY_MEMBER_COLUMNS = {
    "accountId",
    "name",
    "contactNo",
    "defaultAddressLocation",
    "tier",
    "enrollDate",
    "enrolledFrom",
    "status",
}

_LOYALTY_POINTS_COLUMNS = {
    "accName",
    "accContact",
    "storeName",
    "pointsReference",
    "pointsCollected",
    "pointsRedeemed",
    "transactionDateTime",
    "exchangeType",
    "exchangeProcess",
    "adminID",
    "source",
    "loyaltyPointsConfigID",
    "loyaltyPointsCustomerId",
}


def test_generate_loyalty_member_list_uses_sb_branded_account_ids() -> None:
    rows = generate_loyalty_member_list(
        FakeMpApiDataConfig(num_members=5, seed=7, store_brand="SB")
    )

    assert len(rows) == 5
    assert all(set(row.keys()) == _LOYALTY_MEMBER_COLUMNS for row in rows)
    assert all(row["accountId"].startswith("SB-") for row in rows)
    assert all(row["tier"] == "Space Burger Rewards" for row in rows)
    assert all(row["contactNo"].startswith("60") for row in rows)
    assert all(row["status"] == "Active" for row in rows)
    assert len({row["accountId"] for row in rows}) == 5


def test_generate_loyalty_points_report_uses_points_reference() -> None:
    rows = generate_loyalty_points_report(
        FakeMpApiDataConfig(num_points_transactions=5, seed=7, store_brand="MK")
    )

    assert len(rows) == 5
    assert all(set(row.keys()) == _LOYALTY_POINTS_COLUMNS for row in rows)
    assert all(row["pointsReference"].startswith("MK-") for row in rows)
    assert all(row["accContact"].startswith("60") for row in rows)
    assert all(row["source"] == "POS" for row in rows)
    assert len({row["pointsReference"] for row in rows}) == 5
    assert [row["transactionDateTime"] for row in rows] == sorted(
        (row["transactionDateTime"] for row in rows), reverse=True
    )


def test_build_fake_mp_api_source_yields_loyalty_tables() -> None:
    source = build_fake_mp_api_source(
        FakeMpApiDataConfig(store_brand=DEFAULT_STORE_BRAND)
    )
    assert set(source.resources.keys()) == {
        "loyalty_member_list",
        "loyalty_points_report",
    }


def test_fake_mp_api_source_load_preserves_column_case(pipeline) -> None:
    pipeline.run(
        build_fake_mp_api_source(
            FakeMpApiDataConfig(
                num_members=10,
                num_points_transactions=5,
                seed=1,
                store_brand="SB",
            ),
            ingested_at=pendulum.parse("2026-07-06T08:00:00Z"),
        )
    )

    schema = pipeline.default_schema
    assert "loyalty_member_list" in schema.tables
    assert "loyalty_points_report" in schema.tables

    members_columns = {
        name
        for name in schema.tables["loyalty_member_list"]["columns"]
        if not name.startswith("_dlt")
    }
    assert members_columns == {
        "tenant_id",
        "data_source_id",
        "ingested_at",
        "accountId",
        PAYLOAD_COLUMN,
    }
    assert "account_id" not in members_columns
    assert "name" not in members_columns
    assert "enrolledFrom▶code" not in members_columns

    points_columns = {
        name
        for name in schema.tables["loyalty_points_report"]["columns"]
        if not name.startswith("_dlt")
    }
    assert points_columns == {
        "tenant_id",
        "data_source_id",
        "ingested_at",
        POINTS_EVENT_ID_COLUMN,
        PAYLOAD_COLUMN,
    }
    assert "points_reference" not in points_columns
    assert "pointsReference" not in points_columns
    assert "pointsCollected" not in points_columns


def test_fake_mp_api_source_load_preserves_nested_payload(pipeline) -> None:
    pipeline.run(
        build_fake_mp_api_source(
            FakeMpApiDataConfig(
                num_members=1,
                num_points_transactions=1,
                seed=1,
                store_brand="SB",
            ),
            ingested_at=pendulum.parse("2026-07-06T08:00:00Z"),
        )
    )

    with pipeline.sql_client() as client:
        member_row = client.execute_sql(
            """
            SELECT accountId, payload
            FROM raw_mp_api_fake_test.loyalty_member_list
            LIMIT 1
            """
        )[0]
        points_row = client.execute_sql(
            """
            SELECT "pointsEventId", payload
            FROM raw_mp_api_fake_test.loyalty_points_report
            LIMIT 1
            """
        )[0]

    account_id, member_payload = member_row
    if isinstance(member_payload, str):
        member_payload = json.loads(member_payload)
    assert account_id.startswith("SB-")
    assert member_payload["accountId"] == account_id
    assert member_payload["enrolledFrom"]["code"] == "STORE"
    assert "id" in member_payload["enrolledFrom"]
    assert "name" in member_payload["enrolledFrom"]

    points_event_id, points_payload = points_row
    if isinstance(points_payload, str):
        points_payload = json.loads(points_payload)
    assert isinstance(points_event_id, str)
    assert len(points_event_id) == 64
    assert points_payload[POINTS_EVENT_ID_COLUMN] == points_event_id
    assert points_payload["pointsReference"].startswith("SB-")
    assert "loyaltyPointsCustomerId" in points_payload
    assert "pointsCollected" in points_payload
    assert "transactionDateTime" in points_payload


def test_fake_mp_api_source_load_row_count(pipeline) -> None:
    pipeline.run(
        build_fake_mp_api_source(
            FakeMpApiDataConfig(
                num_members=25,
                num_points_transactions=12,
                seed=3,
                store_brand="SB",
            ),
            ingested_at=pendulum.parse("2026-07-06T08:00:00Z"),
        )
    )

    with pipeline.sql_client() as client:
        members_count = client.execute_sql(
            "SELECT COUNT(*) FROM raw_mp_api_fake_test.loyalty_member_list"
        )[0][0]
        points_count = client.execute_sql(
            "SELECT COUNT(*) FROM raw_mp_api_fake_test.loyalty_points_report"
        )[0][0]

    assert members_count == 25
    assert points_count == 12
