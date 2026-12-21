from __future__ import annotations

from unittest.mock import MagicMock

import pytest

from eios_hh.pipeline import (
    deselect_source_tables,
    load_eios_hh,
    select_only_source_tables,
)
from ingestion.run import load_tenant_source


def test_load_eios_hh_runs_pipeline_with_tenant_config(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    load_info = MagicMock()
    fake_pipeline = MagicMock()
    fake_pipeline.run.return_value = load_info
    fake_pipeline.default_schema_name = None
    fake_pipeline.schemas = {}

    def fake_pipeline_ctor(**kwargs: object) -> MagicMock:
        captured["pipeline_kwargs"] = kwargs
        return fake_pipeline

    def fake_build_eios_hh_source(**kwargs: object) -> MagicMock:
        captured["source_kwargs"] = kwargs
        return MagicMock()

    monkeypatch.setattr("eios_hh.pipeline.dlt.pipeline", fake_pipeline_ctor)
    monkeypatch.setattr(
        "ingestion.destination.carry_over_state",
        lambda pipeline, legacy: captured.setdefault("carried_over_from", legacy),
    )
    monkeypatch.setattr(
        "eios_hh.pipeline.build_eios_hh_source", fake_build_eios_hh_source
    )
    monkeypatch.setattr(
        "eios_hh.pipeline.write_normalized_schema_handoff",
        lambda *args, **kwargs: None,
    )

    result = load_eios_hh(tenant_slug="hh")

    assert result is load_info
    # The Tenant's own pipeline, in its warehouse by name (tenants/*.toml), carrying the legacy state over.
    pipeline_kwargs = captured["pipeline_kwargs"]
    assert pipeline_kwargs["pipeline_name"] == "hh_eios_hh"
    assert pipeline_kwargs["dataset_name"] == "raw_hh_eios"
    assert pipeline_kwargs["destination"].destination_name == "pool_1"
    assert captured["carried_over_from"] == "eios_hh_pipeline"
    assert captured["source_kwargs"]["tenant_id"] == 3
    assert captured["source_kwargs"]["data_source_id"] == 103
    assert captured["source_kwargs"]["lookback_days"] == 7
    tenant_source = captured["source_kwargs"]["tenant_source"]
    assert tenant_source.tenant_slug == "hh"
    assert tenant_source.settings["databases"]["eios_menu"] == "eios_menu"
    assert tenant_source.settings["databases"]["eios_transaction"] == "eios_transaction"


def test_load_tenant_source_dispatches_to_eios_hh(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    sentinel = MagicMock()

    def fake_load_eios_hh(**kwargs: object) -> MagicMock:
        captured["kwargs"] = kwargs
        return sentinel

    monkeypatch.setattr("ingestion.run.load_eios_hh", fake_load_eios_hh)

    assert (
        load_tenant_source(
            "hh",
            "eios_hh",
            outlet_ids=("store-1",),
        )
        is sentinel
    )
    assert captured["kwargs"] == {
        "tenant_slug": "hh",
        "incremental_start_date": None,
        "outlet_ids": ("store-1",),
        "skip_tables": None,
        "only_tables": None,
    }


class _FakeResource:
    def __init__(self) -> None:
        self.selected = True


class _FakeSource:
    def __init__(self, tables: tuple[str, ...]) -> None:
        self.resources = {name: _FakeResource() for name in tables}


def test_deselect_source_tables_leaves_destination_table_unselected() -> None:
    source = _FakeSource(("txn_order", "txn_payment_line", "mst_customer"))

    deselect_source_tables(source, ("txn_payment_line",))

    assert source.resources["txn_payment_line"].selected is False
    assert source.resources["txn_order"].selected is True
    assert source.resources["mst_customer"].selected is True


def test_deselect_source_tables_rejects_unknown_names() -> None:
    source = _FakeSource(("txn_order",))

    with pytest.raises(ValueError, match="txn_payment_line"):
        deselect_source_tables(source, ("txn_payment_line",))


def test_select_only_source_tables_keeps_named_resources() -> None:
    source = _FakeSource(("txn_order", "txn_payment_line", "mst_customer"))

    select_only_source_tables(source, ("txn_order", "mst_customer"))

    assert source.resources["txn_order"].selected is True
    assert source.resources["mst_customer"].selected is True
    assert source.resources["txn_payment_line"].selected is False


def test_select_only_source_tables_rejects_unknown_names() -> None:
    source = _FakeSource(("txn_order",))

    with pytest.raises(ValueError, match="mst_customer"):
        select_only_source_tables(source, ("mst_customer",))


def test_load_eios_hh_rejects_skip_and_only_tables_together() -> None:
    with pytest.raises(ValueError, match="cannot be used together"):
        load_eios_hh(
            tenant_slug="hh",
            skip_tables=("txn_payment_line",),
            only_tables=("txn_order",),
        )
