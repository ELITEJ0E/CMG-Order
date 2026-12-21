from __future__ import annotations

from unittest.mock import MagicMock

import pendulum
import pytest

from eios.pipeline import load_eios
from ingestion.run import load_tenant_source, main
from ingestion.tenant_config import resolve_tenant_source


def test_load_eios_runs_pipeline_with_tenant_config(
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

    def fake_build_eios_source(**kwargs: object) -> MagicMock:
        captured["source_kwargs"] = kwargs
        return MagicMock()

    monkeypatch.setattr("eios.pipeline.dlt.pipeline", fake_pipeline_ctor)
    monkeypatch.setattr(
        "ingestion.destination.carry_over_state",
        lambda pipeline, legacy: captured.setdefault("carried_over_from", legacy),
    )
    monkeypatch.setattr("eios.pipeline.build_eios_source", fake_build_eios_source)
    monkeypatch.setattr(
        "eios.pipeline.write_normalized_schema_handoff",
        lambda *args, **kwargs: None,
    )

    result = load_eios(tenant_slug="mk")

    assert result is load_info
    # The Tenant's own pipeline, in its warehouse by name (tenants/*.toml), carrying the legacy state over.
    pipeline_kwargs = captured["pipeline_kwargs"]
    assert pipeline_kwargs["pipeline_name"] == "mk_eios"
    assert pipeline_kwargs["dataset_name"] == "raw_mk_eios"
    assert pipeline_kwargs["destination"].destination_name == "pool_1"
    assert captured["carried_over_from"] == "eios_pipeline"
    assert captured["source_kwargs"]["tenant_id"] == 1
    assert captured["source_kwargs"]["data_source_id"] == 101
    assert captured["source_kwargs"]["lookback_days"] == 7
    assert captured["source_kwargs"]["incremental_start_date"] == pendulum.date(
        2026, 3, 1
    )
    assert captured["source_kwargs"]["outlet_ids"] is None
    tenant_source = captured["source_kwargs"]["tenant_source"]
    assert tenant_source.tenant_slug == "mk"
    assert tenant_source.settings["databases"]["orders"] == "MK"


def test_load_tenant_source_dispatches_to_mp_api(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    sentinel = MagicMock()

    def fake_load_mp_api(**kwargs: object) -> MagicMock:
        captured["kwargs"] = kwargs
        return sentinel

    monkeypatch.setattr("ingestion.run.load_mp_api", fake_load_mp_api)

    assert (
        load_tenant_source(
            "mk",
            "mp_api",
            incremental_start_date=pendulum.date(2026, 7, 1),
        )
        is sentinel
    )
    assert captured["kwargs"] == {
        "tenant_slug": "mk",
        "incremental_start_date": pendulum.date(2026, 7, 1),
    }


def test_load_tenant_source_dispatches_to_mp_db(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    sentinel = MagicMock()

    def fake_load_mp_db(**kwargs: object) -> MagicMock:
        captured["kwargs"] = kwargs
        return sentinel

    monkeypatch.setattr("ingestion.run.load_mp_db", fake_load_mp_db)

    assert load_tenant_source("mk", "mp_db") is sentinel
    assert captured["kwargs"] == {"tenant_slug": "mk"}


def test_load_tenant_source_dispatches_to_genie(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    sentinel = MagicMock()

    def fake_load_genie(**kwargs: object) -> MagicMock:
        captured["kwargs"] = kwargs
        return sentinel

    monkeypatch.setattr("ingestion.run.load_genie", fake_load_genie)

    assert load_tenant_source("kopitiam", "genie") is sentinel
    assert captured["kwargs"] == {"tenant_slug": "kopitiam", "only_tables": None, "full_reload": False}
    load_tenant_source("kopitiam", "genie", only_tables=("orders",))
    assert captured["kwargs"] == {"tenant_slug": "kopitiam", "only_tables": ("orders",), "full_reload": False}


def test_load_tenant_source_dispatches_to_eios(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    sentinel = MagicMock()

    def fake_load_eios(**kwargs: object) -> MagicMock:
        captured["kwargs"] = kwargs
        return sentinel

    monkeypatch.setattr("ingestion.run.load_eios", fake_load_eios)

    assert (
        load_tenant_source(
            "mk",
            "eios",
            incremental_start_date=pendulum.date(2026, 4, 1),
            outlet_ids=("110008",),
        )
        is sentinel
    )
    assert captured["kwargs"] == {
        "tenant_slug": "mk",
        "incremental_start_date": pendulum.date(2026, 4, 1),
        "outlet_ids": ("110008",),
    }


def test_load_tenant_source_rejects_unknown_source() -> None:
    with pytest.raises(ValueError, match="Unsupported source"):
        load_tenant_source("mk", "unknown")


def test_main_dispatches_mp_api_without_double_tenant_slug(
    monkeypatch: pytest.MonkeyPatch,
    capsys: pytest.CaptureFixture[str],
) -> None:
    captured: dict[str, object] = {}
    sentinel = MagicMock(name="mp_api_load_info")

    def fake_load_mp_api(**kwargs: object) -> MagicMock:
        captured["kwargs"] = kwargs
        return sentinel

    monkeypatch.setattr("ingestion.run.load_mp_api", fake_load_mp_api)

    main(["--tenant", "mk", "--source", "mp_api"])

    assert captured["kwargs"] == {
        "tenant_slug": "mk",
        "incremental_start_date": None,
    }
    assert "mp_api_load_info" in capsys.readouterr().out


def test_main_dispatches_eios(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    sentinel = MagicMock()

    def fake_load_eios(**kwargs: object) -> MagicMock:
        captured["kwargs"] = kwargs
        return sentinel

    monkeypatch.setattr("ingestion.run.load_eios", fake_load_eios)

    main(["--tenant", "mk", "--source", "eios", "--outlets", "110008", "110009"])

    assert captured["kwargs"] == {
        "tenant_slug": "mk",
        "incremental_start_date": None,
        "outlet_ids": ("110008", "110009"),
    }


def test_main_dispatches_eios_backfill(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}
    sentinel = [MagicMock(name="chunk1"), MagicMock(name="chunk2")]

    def fake_backfill_eios(*args: object, **kwargs: object) -> list[MagicMock]:
        captured["args"] = args
        captured["kwargs"] = kwargs
        return sentinel

    monkeypatch.setattr("ingestion.run.backfill_eios", fake_backfill_eios)

    main(
        [
            "--tenant",
            "mk",
            "--source",
            "eios",
            "--backfill-start",
            "2026-01-01",
            "--backfill-end",
            "2026-05-01",
            "--chunk-days",
            "14",
        ]
    )

    assert captured["args"] == (
        pendulum.date(2026, 1, 1),
        pendulum.date(2026, 5, 1),
    )
    assert captured["kwargs"] == {
        "chunk_days": 14,
        "tenant_slug": "mk",
        "outlet_ids": None,
    }


def test_main_dispatches_eios_hh_backfill_with_skip_tables(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}

    def fake_backfill_eios_hh(*args: object, **kwargs: object) -> list[MagicMock]:
        captured["args"] = args
        captured["kwargs"] = kwargs
        return [MagicMock()]

    monkeypatch.setattr("ingestion.run.backfill_eios_hh", fake_backfill_eios_hh)

    main(
        [
            "--tenant",
            "hh",
            "--source",
            "eios_hh",
            "--backfill-start",
            "2025-05-13",
            "--backfill-end",
            "2026-07-31",
            "--skip-tables",
            "txn_payment_line",
        ]
    )

    assert captured["args"] == (
        pendulum.date(2025, 5, 13),
        pendulum.date(2026, 7, 31),
    )
    assert captured["kwargs"] == {
        "chunk_days": 7,
        "tenant_slug": "hh",
        "outlet_ids": None,
        "skip_tables": ("txn_payment_line",),
        "only_tables": None,
    }


def test_main_dispatches_eios_hh_with_only_tables(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    captured: dict[str, object] = {}

    def fake_load_eios_hh(**kwargs: object) -> MagicMock:
        captured["kwargs"] = kwargs
        return MagicMock()

    monkeypatch.setattr("ingestion.run.load_eios_hh", fake_load_eios_hh)

    main(
        [
            "--tenant",
            "hh",
            "--source",
            "eios_hh",
            "--only-tables",
            "txn_order",
            "mst_customer",
        ]
    )

    assert captured["kwargs"] == {
        "tenant_slug": "hh",
        "incremental_start_date": None,
        "outlet_ids": None,
        "skip_tables": None,
        "only_tables": ("txn_order", "mst_customer"),
    }


def test_main_rejects_only_tables_with_skip_tables() -> None:
    with pytest.raises(SystemExit):
        main(
            [
                "--tenant",
                "hh",
                "--source",
                "eios_hh",
                "--skip-tables",
                "txn_payment_line",
                "--only-tables",
                "txn_order",
            ]
        )


def test_main_rejects_only_tables_for_non_eios_hh() -> None:
    with pytest.raises(SystemExit):
        main(
            [
                "--tenant",
                "mk",
                "--source",
                "eios",
                "--only-tables",
                "txn_order",
            ]
        )


def test_main_requires_tenant() -> None:
    with pytest.raises(SystemExit):
        main(["--source", "mp_api"])


def test_main_rejects_outlets_for_non_eios() -> None:
    with pytest.raises(SystemExit):
        main(["--tenant", "mk", "--source", "mp_api", "--outlets", "110008"])


def test_resolve_tenant_source_eios_has_mirrored_secret_base() -> None:
    config = resolve_tenant_source("mk", "eios")

    assert config.dataset_name == "raw_mk_eios"
    assert config.secret_base_path == "tenants.mk.sources.eios"


def test_resolve_tenant_source_mp_db_has_mirrored_secret_base() -> None:
    config = resolve_tenant_source("mk", "mp_db")

    assert config.dataset_name == "raw_mk_mp_db"
    assert config.secret_base_path == "tenants.mk.sources.mp_db"
    assert config.data_source_id == 301
