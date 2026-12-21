"""The genie source reading the POS (genie/pos_api.py, genie/source.py's build_genie_pos_source): a POS Tenant's
outlets, orders, refunds and menu into `raw_<slug>_genie`, as ADR-007 documents.

Against tests/fake_pos_api.py, which serves the POS's own example pages (apps/pos/resources/contracts/pipeline/), into
duckdb. Every page the fake serves is held to the POS's JSON Schemas, read in place, so the fake can't drift from the
contract. No POS, Keycloak or shared database is touched.
"""

from __future__ import annotations

import copy
import json
import re
from collections.abc import Iterator
from functools import partial
from pathlib import Path
from typing import Any
from unittest.mock import MagicMock

import dlt
import duckdb
import pendulum
import pytest
from dlt.pipeline.exceptions import PipelineStepFailed
from jsonschema import Draft202012Validator

import genie.pipeline
import ingestion.run
from fake_pos_api import CLIENT_ID, CLIENT_SECRET, CONTRACT_DIR, FakePosApi, example
from genie.pipeline import load_genie
from genie.pos_api import PosApiSettings
from genie.source import GENIE_TABLE_CONFIGS, SPEED_LAYER_TABLES, build_genie_pos_source
from ingestion.tenant_config import resolve_tenant_source

TENANT_ID = 403
DATASET = "raw_hh_genie"
PIPELINE = "hh_genie"
INGESTED_AT = pendulum.datetime(2026, 12, 12, 2, 0, 0, tz="UTC")
MVM = "0193a000-0000-7000-8000-000000000001"
SNW = "0193a000-0000-7000-8000-000000000002"
SCHEMAS = {"outlets": "outlet", "categories": "category", "items": "item", "orders": "order", "refunds": "refund"}
KEYS = {config.table_name: config.document_key for config in GENIE_TABLE_CONFIGS}
ORDERS = rf"outlets/{MVM}/orders"
REFUNDS = rf"outlets/{MVM}/refunds"


def validators() -> dict[str, Draft202012Validator]:
    return {
        resource: Draft202012Validator(json.loads((CONTRACT_DIR / f"{name}.schema.json").read_text(encoding="utf-8")))
        for resource, name in SCHEMAS.items()
    }


@pytest.fixture(autouse=True)
def dlt_in_tmp(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    """dlt's pipelines folder in tmp, rows to duckdb as INSERTs (as tests/test_genie_source.py), and retries with no
    wait, three attempts."""
    monkeypatch.setenv("DLT_DATA_DIR", str(tmp_path / "dlt"))
    monkeypatch.setattr(genie.pipeline, "LOADER_FILE_FORMAT", "insert_values")
    monkeypatch.setenv("RUNTIME__REQUEST_BACKOFF_FACTOR", "0")
    monkeypatch.setenv("RUNTIME__REQUEST_MAX_ATTEMPTS", "3")


@pytest.fixture
def api(monkeypatch: pytest.MonkeyPatch) -> Iterator[FakePosApi]:
    """The fake POS, seeded with the example pages for the Tenant, and the pipeline's settings pointing at it. On the
    way out, every page it served is held to the POS's schemas."""
    with FakePosApi() as fake:
        fake.seed_examples(TENANT_ID)
        monkeypatch.setenv("SOURCES__GENIE__POS__BASE_URL", fake.base_url)
        monkeypatch.setenv("SOURCES__GENIE__POS__TOKEN_URL", fake.token_url)
        monkeypatch.setenv("SOURCES__GENIE__POS__CLIENT_ID", CLIENT_ID)
        monkeypatch.setenv("SOURCES__GENIE__POS__CLIENT_SECRET", CLIENT_SECRET)
        yield fake
    by_resource = validators()
    for resource, body in fake.served:
        assert set(body) == {resource, "cursor", "has_more"}, f"a {resource} page has other keys: {sorted(body)}"
        for document in body[resource]:
            errors = [error.message for error in by_resource[resource].iter_errors(document)]
            assert not errors, f"the fake served a {resource} document the POS's schema refuses: {errors}"


@pytest.fixture
def warehouse(tmp_path: Path) -> Path:
    return tmp_path / "warehouse.duckdb"


def load(warehouse: Path, **overrides: Any) -> Any:
    return load_genie(
        tenant_id=TENANT_ID,
        data_source_id=TENANT_ID,
        dataset_name=DATASET,
        destination=dlt.destinations.duckdb(str(warehouse)),
        pipeline_name=PIPELINE,
        **{"ingested_at": INGESTED_AT, **overrides},
    )


def rows(warehouse: Path, sql: str) -> list[dict[str, Any]]:
    with duckdb.connect(str(warehouse), read_only=True) as connection:
        cursor = connection.execute(sql)
        names = [column[0] for column in cursor.description]
        return [dict(zip(names, row)) for row in cursor.fetchall()]


def payloads(warehouse: Path, table: str) -> list[dict[str, Any]]:
    return [json.loads(row["payload"]) for row in rows(warehouse, f"select payload from {DATASET}.{table}")]


def by_key(warehouse: Path, table: str) -> dict[tuple[str, ...], dict[str, Any]]:
    return {tuple(document[key] for key in KEYS[table]): document for document in payloads(warehouse, table)}


def cursors(table: str) -> dict[str, str]:
    """The cursors the pipeline keeps for `table`, by outlet."""
    state = dlt.attach(pipeline_name=PIPELINE).state
    return copy.deepcopy(state["sources"]["genie"]["resources"][table]["cursors"])


def statuses(api: FakePosApi, path: str, since: int = 0) -> list[int]:
    """What the API answered each request to `path`, from the `since`-th request on."""
    return [request.status for request in api.api_requests(path, since)]


def sent_cursors(api: FakePosApi, path: str, since: int = 0) -> list[str | None]:
    """The cursor each request to `path` sent, from the `since`-th request on."""
    return [request.query.get("cursor") for request in api.api_requests(path, since)]


def uuid(n: int) -> str:
    return f"0193b000-0000-7000-8000-{n:012x}"


def an_order(n: int, outlet_id: str = MVM, **changes: Any) -> dict[str, Any]:
    """The example takeaway as another order of `outlet_id`."""
    order = copy.deepcopy(example("orders")[0])
    order.update({"pos_order_id": uuid(0xC000 + n), "outlet_id": outlet_id, "order_version": 4})
    for number, line in enumerate(order["lines"], start=1):
        line["line_id"] = uuid(0xC000 + n * 16 + number)
    order.update(changes)
    return order


def a_refund(pos_order_id: str, refund_id: str, **changes: Any) -> dict[str, Any]:
    refund = copy.deepcopy(example("refunds")[0])
    refund.update({"pos_order_id": pos_order_id, "refund_id": refund_id, **changes})
    return refund


# --- One load --------------------------------------------------------------------------------------------------------


def test_each_table_loads_one_row_per_key_with_lineage_and_the_document_as_served(
    api: FakePosApi, warehouse: Path
) -> None:
    load(warehouse)

    for table in SCHEMAS:
        loaded = rows(warehouse, f"select * from {DATASET}.{table}")
        assert len(loaded) == len(example(table)) > 0, table
        assert by_key(warehouse, table) == {
            tuple(document[key] for key in KEYS[table]): document for document in example(table)
        }, f"{table} is not the documents as served"
        for row in loaded:
            assert (row["tenant_id"], row["data_source_id"], row["ingested_at"]) == (TENANT_ID, TENANT_ID, INGESTED_AT)
            assert tuple(row[key] for key in KEYS[table]) == tuple(json.loads(row["payload"])[key] for key in KEYS[table])

    columns = rows(
        warehouse,
        "select column_name, data_type, is_nullable from information_schema.columns "
        f"where table_schema = '{DATASET}' and table_name = 'refunds' and column_name not like '_dlt%' "
        "order by ordinal_position",
    )
    assert {row["column_name"]: (row["data_type"], row["is_nullable"]) for row in columns} == {
        "pos_order_id": ("VARCHAR", "NO"),
        "refund_id": ("VARCHAR", "NO"),
        "business_date": ("DATE", "YES"),
        "payload": ("JSON", "YES"),
        "tenant_id": ("BIGINT", "YES"),
        "data_source_id": ("BIGINT", "YES"),
        "ingested_at": ("TIMESTAMP WITH TIME ZONE", "YES"),
    }
    [order_dates] = rows(warehouse, f"select count(*) as n from {DATASET}.orders where business_date is null")
    assert order_dates["n"] == 0
    # The outlets are read once, for their rows and for the outlets whose orders and refunds are read.
    assert len(api.api_requests("outlets")) == 1
    assert len(api.api_requests(ORDERS)) == len(api.api_requests(rf"outlets/{SNW}/orders")) == 1


def test_the_schemas_refuse_a_document_with_personal_data() -> None:
    """The check every test's served pages pass through has teeth."""
    order = example("orders")[0] | {"member": {"phone": "+60123456789"}}

    assert any("member" in error.message for error in validators()["orders"].iter_errors(order))


def test_the_token_is_the_client_s_and_every_request_names_the_tenant(api: FakePosApi, warehouse: Path) -> None:
    load(warehouse)

    [token] = api.token_requests()
    assert token.method == "POST"
    assert token.form == {"grant_type": "client_credentials", "client_id": CLIENT_ID, "client_secret": CLIENT_SECRET}
    requests = api.api_requests()
    assert len(requests) == 1 + 2 * 2 + 2  # the outlets, each outlet's orders and refunds, the menu's two lists
    for request in requests:
        assert request.headers["Genie-Tenant-Id"] == str(TENANT_ID)
        assert request.headers["Authorization"] == "Bearer fake-token-1"
        assert request.headers["Accept"] == "application/json"
        assert re.fullmatch(r"[0-9a-f-]{36}", request.headers["Genie-Request-Id"])
        assert request.query["limit"] == "500"
    assert len({request.headers["Genie-Request-Id"] for request in requests}) == len(requests)


def test_no_personal_data_key_is_loaded(api: FakePosApi, warehouse: Path) -> None:
    load(warehouse)

    def keys(node: Any) -> Iterator[str]:
        if isinstance(node, dict):
            for key, value in node.items():
                yield key
                yield from keys(value)
        elif isinstance(node, list):
            for value in node:
                yield from keys(value)

    for table in SCHEMAS:
        for document in payloads(warehouse, table):
            if table == "outlets":
                # The outlet's own business phone, which the POS keeps none of yet.
                assert document.pop("phone") is None
            found = set(keys(document)) & {"member", "phone", "email", "first_name", "note"}
            assert not found, f"{table} has {found}"


def test_paging_walks_every_page(api: FakePosApi, warehouse: Path) -> None:
    pipeline = dlt.pipeline(
        pipeline_name=PIPELINE, destination=dlt.destinations.duckdb(str(warehouse)), dataset_name=DATASET
    )
    settings = PosApiSettings.resolve()
    pipeline.run(
        build_genie_pos_source(TENANT_ID, TENANT_ID, settings=settings, ingested_at=INGESTED_AT, page_limit=2),
        loader_file_format="insert_values",
    )

    for table in SCHEMAS:
        assert len(by_key(warehouse, table)) == len(example(table)), table
    # 5 orders in pages of 2; each page asks after the one before.
    order_pages = [body for resource, body in api.served if resource == "orders" and body["orders"]]
    assert [len(body["orders"]) for body in order_pages] == [2, 2, 1]
    assert sent_cursors(api, ORDERS) == [None, order_pages[0]["cursor"], order_pages[1]["cursor"]]
    assert len(api.api_requests("categories")) == 2 and len(api.api_requests("items")) == 3
    assert all(request.query["limit"] == "2" for request in api.api_requests())


# --- Later loads: the cursors ---------------------------------------------------------------------------------------


def test_a_second_load_reads_after_each_outlet_s_cursor(api: FakePosApi, warehouse: Path) -> None:
    load(warehouse)
    first = cursors("orders")
    assert set(first) == {MVM, SNW}

    tenant = api.tenant(TENANT_ID)
    # The takeaway again, after RM 5 of its cash was paid back as a payment.
    rewritten = copy.deepcopy(example("orders")[0])
    rewritten["order_version"] += 1
    rewritten["totals"]["collected"] -= 500
    rewritten["payments"][0]["amount"] -= 500
    tenant.write_order(rewritten)
    tenant.write_order(an_order(1))
    new_outlet = example("outlets")[0] | {"outlet_id": "0193a000-0000-7000-8000-000000000003", "code": "KLC"}
    tenant.outlets.append(new_outlet)
    tenant.write_order(an_order(2, outlet_id=new_outlet["outlet_id"]))
    since = len(api.requests)
    load(warehouse, ingested_at=INGESTED_AT.add(hours=1))

    assert sent_cursors(api, ORDERS, since) == [first[MVM]]
    assert sent_cursors(api, rf"outlets/{SNW}/orders", since) == [first[SNW]]
    assert sent_cursors(api, rf"outlets/{new_outlet['outlet_id']}/orders", since) == [None]
    orders = by_key(warehouse, "orders")
    assert len(orders) == 7
    # Served again with a higher order_version: the row is the latest.
    assert orders[(rewritten["pos_order_id"],)] == rewritten
    stamps = {
        row["pos_order_id"]: row["ingested_at"]
        for row in rows(warehouse, f"select pos_order_id, ingested_at from {DATASET}.orders")
    }
    later = {key for key, stamp in stamps.items() if stamp == INGESTED_AT.add(hours=1)}
    assert later == {rewritten["pos_order_id"], uuid(0xC001), uuid(0xC002)}
    # The cursor stored is the last page's.
    [*_, last_page] = [body for resource, body in api.served if resource == "orders" and body["orders"]]
    assert cursors("orders")[new_outlet["outlet_id"]] == last_page["cursor"]
    assert cursors("orders")[MVM] != first[MVM]


def test_two_refunds_of_one_order_and_one_refund_id_on_two_orders_are_each_a_row(
    api: FakePosApi, warehouse: Path
) -> None:
    [refund] = example("refunds")
    tenant = api.tenant(TENANT_ID)
    tenant.make_refund(a_refund(refund["pos_order_id"], uuid(0xE002)))
    other_order = example("orders")[3]["pos_order_id"]
    tenant.make_refund(a_refund(other_order, refund["refund_id"]))
    load(warehouse)

    assert set(by_key(warehouse, "refunds")) == {
        (refund["pos_order_id"], refund["refund_id"]),
        (refund["pos_order_id"], uuid(0xE002)),
        (other_order, refund["refund_id"]),
    }


def test_a_cursor_the_pos_finds_ahead_reads_that_outlet_again(api: FakePosApi, warehouse: Path) -> None:
    load(warehouse)
    before = cursors("orders")[MVM]
    tenant = api.tenant(TENANT_ID)
    # Restored to its second change: two orders left, the refund gone. Then a sale.
    tenant.restore(MVM, 2)
    tenant.write_order(an_order(3))
    since = len(api.requests)
    load(warehouse, ingested_at=INGESTED_AT.add(hours=1))

    assert sent_cursors(api, ORDERS, since) == [before, None]
    assert statuses(api, ORDERS, since) == statuses(api, REFUNDS, since) == [409, 200]
    assert len(by_key(warehouse, "orders")) == 6
    assert cursors("orders")[MVM] != before


def test_a_load_failing_on_refunds_keeps_every_cursor_and_the_next_reads_from_them(
    api: FakePosApi, warehouse: Path
) -> None:
    load(warehouse)
    kept = {table: cursors(table) for table in ("orders", "refunds")}
    api.tenant(TENANT_ID).write_order(an_order(4))
    api.fail(r"outlets/.*/refunds", 500, times=None)

    with pytest.raises(PipelineStepFailed, match=r"500 server_error to GET outlets/.*/refunds"):
        load(warehouse, ingested_at=INGESTED_AT.add(hours=1))

    assert {table: cursors(table) for table in ("orders", "refunds")} == kept
    assert len(by_key(warehouse, "orders")) == 5
    api.clear_failures()
    since = len(api.requests)
    load(warehouse, ingested_at=INGESTED_AT.add(hours=2))

    assert sent_cursors(api, ORDERS, since) == [kept["orders"][MVM]]
    assert sent_cursors(api, REFUNDS, since) == [kept["refunds"][MVM]]
    assert (uuid(0xC004),) in by_key(warehouse, "orders")


def test_the_tables_named_alone_leave_the_other_cursors_alone(api: FakePosApi, warehouse: Path) -> None:
    load(warehouse)
    kept = cursors("refunds")
    tenant = api.tenant(TENANT_ID)
    tenant.write_order(an_order(5))
    tenant.make_refund(a_refund(uuid(0xC005), uuid(0xE005)))
    since = len(api.requests)
    load(warehouse, only_tables=("outlets", "orders"), ingested_at=INGESTED_AT.add(hours=1))

    assert {request.path.rsplit("/", 1)[-1] for request in api.api_requests(since=since)} == {"outlets", "orders"}
    assert (uuid(0xC005),) in by_key(warehouse, "orders")
    assert (uuid(0xC005), uuid(0xE005)) not in by_key(warehouse, "refunds")
    assert cursors("refunds") == kept

    since = len(api.requests)
    load(warehouse, ingested_at=INGESTED_AT.add(hours=2))
    assert sent_cursors(api, REFUNDS, since) == [kept[MVM]]
    assert (uuid(0xC005), uuid(0xE005)) in by_key(warehouse, "refunds")


def test_a_full_reload_sends_no_cursor_and_stores_new_ones(api: FakePosApi, warehouse: Path) -> None:
    load(warehouse)
    first = cursors("orders")
    since = len(api.requests)
    load(warehouse, full_reload=True, ingested_at=INGESTED_AT.add(hours=1))

    assert set(sent_cursors(api, r"outlets/.*/(orders|refunds)", since)) == {None}
    assert cursors("orders") == first
    assert len(by_key(warehouse, "orders")) == 5
    [stamp] = rows(warehouse, f"select distinct ingested_at from {DATASET}.orders")
    assert stamp["ingested_at"] == INGESTED_AT.add(hours=1)


# --- The POS answering otherwise -------------------------------------------------------------------------------------


def test_429_and_503_are_retried(api: FakePosApi, warehouse: Path) -> None:
    api.fail("outlets", 429)
    api.fail(ORDERS, 503)
    load(warehouse)

    assert statuses(api, "outlets") == [429, 200]
    assert statuses(api, ORDERS) == [503, 200]
    assert len(by_key(warehouse, "orders")) == 5


def test_a_tenant_without_the_pos_fails_naming_the_problem(api: FakePosApi, warehouse: Path) -> None:
    with pytest.raises(PipelineStepFailed, match=r"403 pos_not_entitled to GET outlets: The Tenant has no POS"):
        load_genie(
            tenant_id=404, data_source_id=404, dataset_name=DATASET,
            destination=dlt.destinations.duckdb(str(warehouse)), pipeline_name=PIPELINE,
        )


def test_a_wrong_client_secret_is_refused_by_the_token_endpoint(
    api: FakePosApi, warehouse: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.setenv("SOURCES__GENIE__POS__CLIENT_SECRET", "wrong")

    with pytest.raises(PipelineStepFailed, match=r"401 Client Error"):
        load(warehouse)
    assert api.api_requests() == []


@pytest.mark.parametrize("missing", ["base_url", "token_url", "client_id", "client_secret"])
def test_a_missing_setting_fails_naming_its_key_before_anything_loads(
    api: FakePosApi, warehouse: Path, monkeypatch: pytest.MonkeyPatch, missing: str
) -> None:
    monkeypatch.setenv(f"SOURCES__GENIE__POS__{missing.upper()}", "")

    with pytest.raises(ValueError, match=rf"Reading the POS needs sources\.genie\.pos\.{missing}:"):
        load(warehouse)
    assert not warehouse.exists()
    assert api.requests == []


def test_a_demo_s_cutoff_is_refused_for_the_pos(api: FakePosApi, warehouse: Path) -> None:
    with pytest.raises(ValueError, match="completed_through is a Demo Tenant's cutoff"):
        load(warehouse, completed_through=INGESTED_AT)


# --- The Tenant's file and the runner -------------------------------------------------------------------------------


def test_a_tenant_file_without_demo_directory_reads_the_pos(
    api: FakePosApi, tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    tenants = tmp_path / "tenants"
    tenants.mkdir()
    (tenants / "possum.toml").write_text(
        '[tenant]\ntenant_id = 3\nwarehouse = "pool_1"\n\n'
        '[sources.genie]\ndata_source_id = 403\ndataset_name = "raw_possum_genie"\n'
    )
    captured: dict[str, Any] = {}
    fake_pipeline = MagicMock()

    def fake_tenant_pipeline(**kwargs: object) -> MagicMock:
        captured["pipeline"] = kwargs
        return fake_pipeline

    def fake_build(*args: object, **kwargs: object) -> MagicMock:
        captured["source"] = (args, kwargs)
        return MagicMock()

    monkeypatch.setattr("genie.pipeline.resolve_tenant_source", partial(resolve_tenant_source, tenants_dir=tenants))
    monkeypatch.setattr("genie.pipeline.tenant_pipeline", fake_tenant_pipeline)
    monkeypatch.setattr("genie.pipeline.build_genie_pos_source", fake_build)
    monkeypatch.setattr("genie.pipeline.build_genie_source", lambda *args: pytest.fail("read a Demo"))
    monkeypatch.setattr("genie.pipeline.create_raw_indexes", lambda pipeline, indexes: [])

    load_genie(tenant_slug="possum", full_reload=True)

    args, kwargs = captured["source"]
    assert args == (3, 403)
    assert kwargs == {
        "settings": PosApiSettings(api.base_url, api.token_url, CLIENT_ID, CLIENT_SECRET),
        "ingested_at": None,
        "full_reload": True,
    }
    assert captured["pipeline"] | {"destination": None} == {
        "tenant_slug": "possum",
        "source_slug": "genie",
        "dataset_name": "raw_possum_genie",
        "destination": None,
        "pipeline_name": None,
    }
    fake_pipeline.run.assert_called_once()


@pytest.mark.parametrize(
    ("incremental_start_date", "full_reload"), [(None, False), (pendulum.date(2026, 12, 1), True)]
)
def test_a_backfill_from_any_date_reads_the_pos_again_in_full(
    monkeypatch: pytest.MonkeyPatch, incremental_start_date: pendulum.Date | None, full_reload: bool
) -> None:
    captured: dict[str, Any] = {}
    monkeypatch.setattr(ingestion.run, "load_genie", lambda **kwargs: captured.update(kwargs))

    ingestion.run.load_tenant_source(
        "possum", "genie", incremental_start_date=incremental_start_date, only_tables=SPEED_LAYER_TABLES
    )

    assert captured == {"tenant_slug": "possum", "only_tables": SPEED_LAYER_TABLES, "full_reload": full_reload}


def test_the_settings_secret_is_kept_out_of_its_repr() -> None:
    assert "s3cret" not in repr(PosApiSettings("http://pos", "http://token", "data-pipeline", "s3cret"))


# --- The Dashboard's staging still reads it -------------------------------------------------------------------------

STAGING = Path(__file__).resolve().parent.parent / "dbt" / "dashboard" / "models" / "staging"
# Read by staging, not served by the POS: each read through coalesce(…, 0), so a POS order counts it as nothing. The
# Demo's documents have it; the POS has no vouchers yet.
NOT_SERVED = {("totals", "voucher_discount")}


def staging_reads(model: str) -> set[tuple[str, str]]:
    """Each (`payload`, `totals` or `payment`, key) the model reads with `->` or `->>`."""
    sql = (STAGING / f"{model}.sql").read_text(encoding="utf-8")
    found = set()
    for base, key in re.findall(r"\b(payload|totals|payment\.value)\s*->>?\s*'(\w+)'", sql):
        found.add(("payment" if base == "payment.value" else base, key))
    return found


def test_every_key_the_staging_reads_is_in_the_pos_s_documents() -> None:
    order, outlet = example("orders")[0], example("outlets")[0]
    order_reads, outlet_reads = staging_reads("stg_genie_orders"), staging_reads("stg_genie_outlets")
    assert {("payload", "outlet_id"), ("totals", "collected"), ("payment", "method")} <= order_reads, "is the regex broken?"
    assert ("payload", "closed_on") in outlet_reads

    served = {
        "payload": set(order),
        "totals": set(order["totals"]),
        "payment": set().union(*(payment.keys() for payment in order["payments"])),
    }
    missing = {(base, key) for base, key in order_reads if key not in served[base]}
    assert missing == NOT_SERVED
    sql = (STAGING / "stg_genie_orders.sql").read_text(encoding="utf-8")
    for base, key in NOT_SERVED:
        assert re.search(rf"coalesce\(cast\(orders\.{base} ->> '{key}' as numeric\), 0\)", sql), f"{key} not coalesced"
    assert {key for _, key in outlet_reads} <= set(outlet)
