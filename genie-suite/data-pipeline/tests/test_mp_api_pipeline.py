from __future__ import annotations

import json
from pathlib import Path
from unittest.mock import MagicMock

import dlt
import pendulum
import pytest

from mp_api.fake_source import FakeMpApiDataConfig, build_fake_mp_api_source
from mp_api.pipeline import load_mp_api, write_normalized_schema_handoff


def test_load_mp_api_runs_pipeline_with_tenant_config(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    load_info = MagicMock()
    fake_pipeline = MagicMock()
    fake_pipeline.run.return_value = load_info

    def fake_pipeline_ctor(**kwargs: object) -> MagicMock:
        captured["pipeline_kwargs"] = kwargs
        return fake_pipeline

    def fake_build_mp_api_source(**kwargs: object) -> MagicMock:
        captured["source_kwargs"] = kwargs
        return MagicMock()

    monkeypatch.setattr("mp_api.pipeline.dlt.pipeline", fake_pipeline_ctor)
    monkeypatch.setattr(
        "ingestion.destination.carry_over_state",
        lambda pipeline, legacy: captured.setdefault("carried_over_from", legacy),
    )
    monkeypatch.setattr("mp_api.pipeline.build_mp_api_source", fake_build_mp_api_source)

    result = load_mp_api(tenant_slug="mk", write_schema_handoff=False)

    assert result is load_info
    # The Tenant's own pipeline, in its warehouse by name (tenants/*.toml), carrying the legacy state over.
    pipeline_kwargs = captured["pipeline_kwargs"]
    assert pipeline_kwargs["pipeline_name"] == "mk_mp_api"
    assert pipeline_kwargs["dataset_name"] == "raw_mk_mp_api"
    assert pipeline_kwargs["destination"].destination_name == "pool_1"
    assert captured["carried_over_from"] == "mp_api_pipeline"
    assert captured["source_kwargs"] == {
        "tenant_id": 1,
        "data_source_id": 201,
        "lookback_days": 7,
        "incremental_start_date": None,
        "ingested_at": None,
        "tenant_source": captured["source_kwargs"]["tenant_source"],
    }
    tenant_source = captured["source_kwargs"]["tenant_source"]
    assert tenant_source.tenant_slug == "mk"
    assert tenant_source.secret_base_path == "tenants.mk.sources.mp_api"
    fake_pipeline.run.assert_called_once()


def test_load_mp_api_direct_overrides_still_work(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    fake_pipeline = MagicMock()
    fake_pipeline.run.return_value = MagicMock()

    def fake_pipeline_ctor(**kwargs: object) -> MagicMock:
        captured["pipeline_kwargs"] = kwargs
        return fake_pipeline

    def fake_build_mp_api_source(**kwargs: object) -> MagicMock:
        captured["source_kwargs"] = kwargs
        return MagicMock()

    monkeypatch.setattr("mp_api.pipeline.dlt.pipeline", fake_pipeline_ctor)
    monkeypatch.setattr("mp_api.pipeline.build_mp_api_source", fake_build_mp_api_source)

    load_mp_api(
        tenant_id=3,
        data_source_id=9,
        lookback_days=5,
        dataset_name="raw_custom_mp_api",
        destination="postgres",
        pipeline_name="custom_mp_api",
        write_schema_handoff=False,
    )

    assert captured["pipeline_kwargs"]["dataset_name"] == "raw_custom_mp_api"
    assert captured["source_kwargs"] == {
        "tenant_id": 3,
        "data_source_id": 9,
        "lookback_days": 5,
        "incremental_start_date": None,
        "ingested_at": None,
        "tenant_source": None,
    }


def test_write_normalized_schema_handoff_uses_verbatim_identifiers(
    tmp_path: Path,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setenv("SCHEMA__NAMING", "direct")

    duckdb_path = tmp_path / "warehouse.duckdb"
    pipeline = dlt.pipeline(
        pipeline_name="mp_api_handoff_test",
        destination=dlt.destinations.duckdb(str(duckdb_path)),
        dataset_name="raw_mp_api_handoff_test",
        pipelines_dir=str(tmp_path / "pipelines"),
    )

    pipeline.run(
        build_fake_mp_api_source(
            FakeMpApiDataConfig(
                num_members=1,
                num_points_transactions=1,
                seed=1,
                store_brand="MK",
            ),
            ingested_at=pendulum.parse("2026-06-29T08:00:00Z"),
        )
    )

    output_path = write_normalized_schema_handoff(pipeline, "raw_mp_api_handoff_test")
    handoff = json.loads(output_path.read_text(encoding="utf-8"))

    members = handoff["tables"]["loyalty_member_list"]
    assert members["normalized_table"] == "loyalty_member_list"
    assert members["primary_key"] == ["accountId"]
    assert members["source_primary_key"] == ["accountId"]
    assert members["incremental_cursor"] is None
    assert members["columns"] == {
        "tenant_id": "bigint",
        "data_source_id": "bigint",
        "ingested_at": "timestamp",
        "accountId": "text",
        "payload": "json",
    }
    assert "account_id" not in members["columns"]
    assert "enrolledFrom▶code" not in members["columns"]

    points = handoff["tables"]["loyalty_points_report"]
    assert points["normalized_table"] == "loyalty_points_report"
    assert points["primary_key"] == ["pointsEventId"]
    assert points["source_primary_key"] == ["pointsEventId"]
    assert points["incremental_cursor"] is None
    assert points["columns"] == {
        "tenant_id": "bigint",
        "data_source_id": "bigint",
        "ingested_at": "timestamp",
        "pointsEventId": "text",
        "payload": "json",
    }
    assert "points_reference" not in points["columns"]
    assert "pointsReference" not in points["columns"]
