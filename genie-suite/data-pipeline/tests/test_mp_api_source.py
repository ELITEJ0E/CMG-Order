from __future__ import annotations

from collections.abc import Iterator

import pendulum
import pytest

from ingestion.lineage import LINEAGE_COLUMNS
from ingestion.points_event_id import POINTS_EVENT_ID_COLUMN
from ingestion.source_document import PAYLOAD_COLUMN, wrap_source_document
from ingestion.tenant_config import resolve_tenant_source
from mp_api.source import (
    MP_API_RESOURCE_CONFIGS,
    build_mp_api_source,
    build_resource_spec,
    build_rest_api_config,
    incremental_initial_value,
    resolve_client_config,
    resolve_endpoint_params,
)


def test_mp_api_resource_configs_define_loyalty_tables() -> None:
    assert len(MP_API_RESOURCE_CONFIGS) == 2
    members = MP_API_RESOURCE_CONFIGS[0]
    assert members.resource_name == "loyalty_member_list"
    assert members.endpoint_path == "loyalty_member_list"
    assert members.primary_key == ("accountId",)
    assert members.incremental_cursor is None
    assert members.data_selector is None

    points = MP_API_RESOURCE_CONFIGS[1]
    assert points.resource_name == "loyalty_points_report"
    assert points.endpoint_path == "loyalty/points_report"
    assert points.primary_key == (POINTS_EVENT_ID_COLUMN,)
    assert points.incremental_cursor is None
    assert points.data_selector is None


def test_build_resource_spec_sets_merge_and_query_params() -> None:
    members = MP_API_RESOURCE_CONFIGS[0]

    spec = build_resource_spec(
        members,
        lookback_days=7,
        endpoint_params={"StoreBrand": "MK", "PageSize": 10},
    )

    assert spec["name"] == "loyalty_member_list"
    assert spec["primary_key"] == ["accountId"]
    assert spec["write_disposition"] == "merge"
    assert spec["endpoint"]["path"] == "loyalty_member_list"
    assert "data_selector" not in spec["endpoint"]
    assert spec["endpoint"]["params"] == {"StoreBrand": "MK", "PageSize": 10}
    assert "incremental" not in spec["endpoint"]


def test_build_resource_spec_for_loyalty_points_report() -> None:
    points = MP_API_RESOURCE_CONFIGS[1]

    spec = build_resource_spec(
        points,
        lookback_days=7,
        endpoint_params={"StoreBrand": "MK", "PageSize": 10},
    )

    assert spec["name"] == "loyalty_points_report"
    assert spec["primary_key"] == [POINTS_EVENT_ID_COLUMN]
    assert spec["write_disposition"] == "merge"
    assert spec["endpoint"]["path"] == "loyalty/points_report"
    assert "data_selector" not in spec["endpoint"]
    assert spec["endpoint"]["params"] == {"StoreBrand": "MK", "PageSize": 10}
    assert "incremental" not in spec["endpoint"]


def test_incremental_initial_value_defaults_to_lookback(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(
        "mp_api.source.pendulum.today",
        lambda _tz: pendulum.datetime(2026, 7, 8, tz="UTC"),
    )

    value = incremental_initial_value(7)

    assert value == "2026-07-01T00:00:00Z"


def test_resolve_endpoint_params_reads_tenant_config() -> None:
    tenant_source = resolve_tenant_source("mk", "mp_api")

    assert resolve_endpoint_params(tenant_source=tenant_source) == {
        "StoreBrand": "MK",
        "PageSize": 10,
    }


def test_resolve_endpoint_params_reads_legacy_dlt_config(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(
        "mp_api.source.dlt.config.get",
        lambda key: {
            "sources.mp_api.client.params.page_size": 10,
            "sources.mp_api.client.params.store_name": "MK",
        }.get(key),
    )

    assert resolve_endpoint_params() == {
        "StoreBrand": "MK",
        "PageSize": 10,
    }


def test_resolve_client_config_reads_mirrored_secrets(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    tenant_source = resolve_tenant_source("mk", "mp_api")
    monkeypatch.setattr(
        "mp_api.source.dlt.secrets.get",
        lambda key, default=None: {
            "tenants.mk.sources.mp_api.loyalty.credentials.base_url": "https://mp.example/api/",
            "tenants.mk.sources.mp_api.client.auth.token": "secret-token",
        }.get(key, default),
    )

    client = resolve_client_config(tenant_source=tenant_source)

    assert client["base_url"] == "https://mp.example/api/"
    assert client["paginator"] == {"type": "single_page"}
    assert client["auth"] == {"type": "bearer", "token": "secret-token"}


def test_resolve_client_config_reads_legacy_secrets(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(
        "mp_api.source.dlt.config.get",
        lambda key: {
            "sources.mp_api.client.paginator.type": "offset",
        }.get(key),
    )
    monkeypatch.setattr(
        "mp_api.source.dlt.secrets.get",
        lambda key, default=None: {
            "sources.mp_api.loyalty.credentials.base_url": "https://mp.example/api/",
            "sources.mp_api.client.auth.token": "secret-token",
        }.get(key, default),
    )

    client = resolve_client_config()

    assert client["base_url"] == "https://mp.example/api/"
    assert client["paginator"] == {"type": "offset"}
    assert client["auth"] == {"type": "bearer", "token": "secret-token"}


def test_resolve_client_config_requires_base_url(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    tenant_source = resolve_tenant_source("mk", "mp_api")
    monkeypatch.setattr("mp_api.source.dlt.secrets.get", lambda key, default=None: None)

    with pytest.raises(
        ValueError,
        match="tenants.mk.sources.mp_api.loyalty.credentials.base_url",
    ):
        resolve_client_config(tenant_source=tenant_source)


def test_build_rest_api_config_includes_all_resources(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    tenant_source = resolve_tenant_source("mk", "mp_api")
    monkeypatch.setattr(
        "mp_api.source.dlt.secrets.get",
        lambda key, default=None: {
            "tenants.mk.sources.mp_api.loyalty.credentials.base_url": "https://mp.example/api/",
        }.get(key, default),
    )

    config = build_rest_api_config(lookback_days=3, tenant_source=tenant_source)

    assert config["client"]["base_url"] == "https://mp.example/api/"
    assert len(config["resources"]) == len(MP_API_RESOURCE_CONFIGS)
    assert config["resources"][0]["name"] == "loyalty_member_list"
    assert config["resources"][0]["endpoint"]["params"] == {
        "StoreBrand": "MK",
        "PageSize": 10,
    }
    assert config["resources"][1]["name"] == "loyalty_points_report"
    assert config["resources"][1]["endpoint"]["path"] == "loyalty/points_report"
    assert config["resources"][1]["primary_key"] == [POINTS_EVENT_ID_COLUMN]


def test_wrap_source_document_preserves_complete_payload() -> None:
    row = {
        "accountId": "6a4d023afa2a966f54736ca2",
        "name": "Tengku Wirda Liyana Raja Harun",
        "enrolledFrom": {
            "code": "STORE",
            "id": "110012",
            "name": "MADAM KWANS PAVILION BUKIT JALIL",
        },
    }

    wrapped = wrap_source_document(row, document_key="accountId")

    assert wrapped["accountId"] == "6a4d023afa2a966f54736ca2"
    assert wrapped[PAYLOAD_COLUMN] == row
    assert wrapped[PAYLOAD_COLUMN] is not row


def test_build_mp_api_source_configures_lineage(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    import dlt

    @dlt.resource(
        name="loyalty_member_list",
        write_disposition="merge",
        primary_key=["accountId"],
    )
    def loyalty_member_list() -> Iterator[dict[str, str]]:
        if False:
            yield {"accountId": "1"}

    @dlt.resource(
        name="loyalty_points_report",
        write_disposition="merge",
        primary_key=[POINTS_EVENT_ID_COLUMN],
    )
    def loyalty_points_report() -> Iterator[dict[str, str]]:
        if False:
            yield {POINTS_EVENT_ID_COLUMN: "abc"}

    monkeypatch.setattr(
        "mp_api.source.build_rest_api_config",
        lambda **kwargs: {"client": {"base_url": "https://mp.example/api/"}, "resources": []},
    )
    monkeypatch.setattr(
        "mp_api.source.rest_api_resources",
        lambda config: [loyalty_member_list(), loyalty_points_report()],
    )

    source = build_mp_api_source(
        tenant_id=3,
        data_source_id=9,
        lookback_days=5,
        ingested_at=pendulum.parse("2026-06-29T08:00:00Z"),
    )
    members = source.resources["loyalty_member_list"]
    points = source.resources["loyalty_points_report"]

    assert members.write_disposition == "merge"
    assert members._hints["primary_key"] == ["accountId"]
    members_columns = members._hints["columns"]
    assert members_columns[PAYLOAD_COLUMN]["data_type"] == "json"
    assert "accountId" in members_columns
    for key in LINEAGE_COLUMNS:
        assert key in members_columns

    assert points.write_disposition == "merge"
    assert points._hints["primary_key"] == [POINTS_EVENT_ID_COLUMN]
    points_columns = points._hints["columns"]
    assert points_columns[PAYLOAD_COLUMN]["data_type"] == "json"
    assert POINTS_EVENT_ID_COLUMN in points_columns
    for key in LINEAGE_COLUMNS:
        assert key in points_columns
