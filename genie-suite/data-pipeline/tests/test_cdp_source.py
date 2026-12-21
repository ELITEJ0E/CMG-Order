from __future__ import annotations

import re
from pathlib import Path
from typing import Any

import pytest
import sqlalchemy as sa
import yaml

import cdp.pipeline
import cdp.source
from cdp.source import (
    CDP_RESET_TABLES,
    CDP_TABLES,
    PERSONAL_COLUMNS,
    PERSONAL_TABLES,
    CdpCredentialsIncomplete,
    configured_credentials,
)
from sync import cdp as cdp_step
from sync import transform

DBT_DIR = Path(__file__).resolve().parents[1] / "dbt"

# The grants of cdp_source_reader, the login the cdp source signs in as, on each CDP database (ADR-022).
SOURCE_READER_GRANTS = Path(__file__).resolve().parents[2] / "infra" / "postgres" / "grants"
SOURCE_READER_FILES = [("customer", "cdp-customer.sql"), ("cdp", "cdp.sql")]

ALLOWED_MEMBER_COLUMNS = (
    "id",
    "tenant_id",
    "join_source",
    "joined_outlet_id",
    "birthday",
    "created_at",
    "updated_at",
    # Anonymised Members (ADR-043): the marts keep their figures and flag them, so the CDP leaves them out of Segments.
    "deleted_at",
    # Computed by the Customer API's database (CDP slice 13g, D20): whether the profile is complete, not its fields.
    "profile_complete",
)


def test_no_personal_column_is_ever_read() -> None:
    for table in CDP_TABLES:
        assert not PERSONAL_COLUMNS & set(table.columns), table.name


def test_no_personal_table_is_ever_loaded() -> None:
    assert not PERSONAL_TABLES & {table.name for table in CDP_TABLES}


def test_a_demo_tenant_s_reset_empties_the_loaded_tables_the_cdp_s_reset_does() -> None:
    """`cdp reset_tenant` (runner/work.py) deletes the Tenant's rows from these, and only these: the CDP's own reset
    deletes them in the CDP, and the CDP keeps the Tenant's other rows."""
    tables = {table.name: table for table in CDP_TABLES}

    assert CDP_RESET_TABLES == (
        "members",
        "member_consents",
        "pos_orders",
        "pos_order_lines",
        "pos_order_payments",
        "segment_memberships",
    )
    for name in CDP_RESET_TABLES:
        assert "tenant_id" in tables[name].columns, name


def test_members_bring_only_the_listed_columns() -> None:
    members = next(table for table in CDP_TABLES if table.name == "members")

    # A column added here is a decision about personal data (ADR-022): change this test only with it.
    assert members.columns == ALLOWED_MEMBER_COLUMNS


def test_point_entries_never_bring_staff_notes_or_users() -> None:
    entries = next(table for table in CDP_TABLES if table.name == "point_entries")

    assert not {"note", "user_id"} & set(entries.columns)


def test_payments_bring_only_how_an_order_was_paid() -> None:
    payments = next(table for table in CDP_TABLES if table.name == "pos_order_payments")

    # A Member's Preferred Payment needs the method and amount only (CDP v1.1 gaps W6).
    assert not {"provider", "reservation_id"} & set(payments.columns)


def test_push_devices_never_bring_their_token() -> None:
    devices = next(table for table in CDP_TABLES if table.name == "push_devices")

    # The warehouse needs only whether a Member has an active phone (CDP slice 9c, D17).
    assert not {"token", "device_id", "environment"} & set(devices.columns)


def test_only_point_lots_with_points_left_are_loaded() -> None:
    lots = next(table for table in CDP_TABLES if table.name == "point_lots")
    query = sa.select(sa.table("point_lots", sa.column("id")))

    adapted = cdp.source._only_where(lots.where)(query, None)

    assert (lots.write_disposition, lots.cursor) == ("replace", None)
    assert str(adapted.compile()).endswith("WHERE remaining > 0")


def test_the_cdp_step_is_skipped_without_credentials(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(cdp.source.dlt.secrets, "get", lambda path, *args: None)
    calls: list[str] = []
    monkeypatch.setattr(cdp_step, "run_dbt", lambda *args, **kwargs: calls.append("dbt"))

    assert configured_credentials() is None
    assert cdp_step.build_cdp_layer() is False
    assert calls == []


def test_the_cdp_step_fails_when_only_some_cdp_databases_have_credentials(monkeypatch: pytest.MonkeyPatch) -> None:
    only_customer = {"sources.cdp.customer.credentials": {"database": "genie_cdp_customer"}}
    monkeypatch.setattr(cdp.source.dlt.secrets, "get", lambda path, *args: only_customer.get(path))
    calls: list[str] = []
    monkeypatch.setattr(cdp_step, "run_dbt", lambda *args, **kwargs: calls.append("dbt"))

    with pytest.raises(CdpCredentialsIncomplete, match=r"\[sources\.cdp\.cdp\.credentials\]"):
        cdp_step.build_cdp_layer()
    assert cdp_step.main() == 1
    assert calls == []


def test_the_segment_history_comes_from_the_cdp_database() -> None:
    tables = {table.name: (table.database, table.write_disposition, table.cursor) for table in CDP_TABLES}

    assert tables["segment_runs"] == ("cdp", "merge", "ran_at")
    assert tables["segment_memberships"] == ("cdp", "merge", "updated_at")


def test_campaign_results_load_what_changes_by_its_updated_at() -> None:
    tables = {table.name: (table.database, table.write_disposition, table.cursor) for table in CDP_TABLES}

    assert tables["offer_issues"] == ("customer", "merge", "issued_at")
    assert tables["member_vouchers"] == ("customer", "merge", "issued_at")
    assert tables["offer_members"] == ("customer", "merge", "offer_issue_id")
    assert tables["reservations"] == ("customer", "merge", "updated_at")
    assert tables["sms_deliveries"] == ("customer", "merge", "updated_at")
    assert tables["broadcasts"] == ("cdp", "merge", "updated_at")
    assert tables["automation_runs"] == ("cdp", "merge", "created_at")
    assert tables["cost_settings"] == ("cdp", "merge", "updated_at")


def test_campaign_results_leave_out_test_sends_and_points_holds() -> None:
    tables = {table.name: table for table in CDP_TABLES}

    assert tables["sms_messages"].where == "broadcast_id is not null"
    assert tables["sms_deliveries"].where == "member_id is not null"
    assert "sent_to" not in tables["sms_deliveries"].columns
    assert tables["reservations"].where == "kind = 'voucher'"


def test_the_cdp_step_loads_then_builds_the_cdp_models(monkeypatch: pytest.MonkeyPatch) -> None:
    calls: list[Any] = []
    monkeypatch.setattr("cdp.configured_credentials", lambda: {"customer": "postgresql://x"})
    monkeypatch.setattr("cdp.load_cdp", lambda credentials: calls.append(("load", credentials)))
    monkeypatch.setattr(
        cdp_step, "run_dbt", lambda project, command, args=(), *, target: calls.append((target, project, command, list(args)))
    )

    assert cdp_step.build_cdp_layer() is True
    assert calls == [
        ("load", {"customer": "postgresql://x"}),
        ("cdp_warehouse", "cdp", "build", ["--exclude", "tag:demo"]),
    ]


def test_the_cdp_s_demo_data_tests_run_on_their_own_in_its_warehouse(monkeypatch: pytest.MonkeyPatch) -> None:
    calls: list[Any] = []
    def fake_run_dbt(project: str, command: str, args: Any = (), *, target: str) -> None:
        calls.append((target, project, command, list(args)))

    monkeypatch.setattr(transform, "run_dbt", fake_run_dbt)

    cdp_step.check_cdp_demo_data()

    assert calls == [("cdp_warehouse", "cdp", "test", ["--select", "tag:demo"])]


def test_the_cdp_loads_into_and_builds_in_its_own_warehouse() -> None:
    """dlt's destination and dbt's target share one name, so the load and the build reach one database."""
    profiles = yaml.safe_load((DBT_DIR / "profiles.yml").read_text())
    cdp_profile = yaml.safe_load((DBT_DIR / "cdp" / "dbt_project.yml").read_text())["profile"]
    dashboard_profile = yaml.safe_load((DBT_DIR / "dashboard" / "dbt_project.yml").read_text())["profile"]

    assert cdp_profile != dashboard_profile
    assert profiles[cdp_profile]["target"] == cdp.pipeline.WAREHOUSE
    assert list(profiles[cdp_profile]["outputs"]) == [cdp.pipeline.WAREHOUSE]
    assert not set(profiles[cdp_profile]["outputs"]) & set(profiles[dashboard_profile]["outputs"])


@pytest.mark.parametrize(("database", "file"), SOURCE_READER_FILES)
def test_the_source_reader_can_read_exactly_the_listed_columns(database: str, file: str) -> None:
    sql = (SOURCE_READER_GRANTS / file).read_text()
    granted = {
        table: tuple(column.strip() for column in columns.split(","))
        for columns, table in re.findall(
            r"^grant select \(([^)]*)\) on (\w+) to cdp_source_reader;$", sql, re.MULTILINE
        )
    }

    assert granted == {table.name: table.columns for table in CDP_TABLES if table.database == database}


@pytest.mark.parametrize(("database", "file"), SOURCE_READER_FILES)
def test_the_source_reader_is_granted_its_database_s_own_schema(database: str, file: str) -> None:
    """Each CDP database keeps its tables in its own schema, and has no `public` (ADR-038)."""
    sql = (SOURCE_READER_GRANTS / file).read_text()
    schema = cdp.source.SCHEMAS[database]

    assert f"set search_path = {schema};" in sql
    assert f"grant usage on schema {schema} to cdp_source_reader;" in sql
    assert f"revoke all on all tables in schema {schema} from cdp_source_reader;" in sql
    assert "public" not in sql


def test_every_table_loaded_by_a_cursor_merges_on_its_id() -> None:
    """An append would load a row read twice in the lookback twice."""
    for table in CDP_TABLES:
        assert (table.write_disposition, table.cursor is None) in {("merge", False), ("replace", True)}, table.name


def test_whom_a_points_offer_reached_merges_on_its_issue_and_member() -> None:
    """offer_members has no id or time of its own: its rows are written with their issue, so the issue's id is the
    cursor, re-read like an id, by fewer ids."""
    members = next(table for table in CDP_TABLES if table.name == "offer_members")

    assert members.primary_key == ("offer_issue_id", "member_id")
    assert cdp.source._incremental(members).lag == float(cdp.source.LOOKBACK_ISSUES)


def test_tables_whose_old_rows_gained_a_column_load_in_full_once_more() -> None:
    """Slice 13g renamed voucher_issue_id in copies and Broadcasts, and added profile_complete to Members; slice 06b
    added returned_at to reservations; K3 loads when each SMS and push was queued and sent; CDP v1.1 gaps W10 added
    member_voucher_id to point entries: rows the cursor would never read again."""
    reloaded = {table.name: table.resource_name for table in CDP_TABLES if table.reload}

    assert reloaded == {
        "members": "members__reload_1",
        "member_vouchers": "member_vouchers__reload_1",
        "broadcasts": "broadcasts__reload_1",
        "reservations": "reservations__reload_1",
        "sms_deliveries": "sms_deliveries__reload_1",
        "push_deliveries": "push_deliveries__reload_1",
        "point_entries": "point_entries__reload_1",
    }


def _source_engine(path: Path) -> sa.Engine:
    """A SQLite stand-in for the Customer API's database, with its tables in schema `cdp_customer` as in Postgres."""
    engine = sa.create_engine(f"sqlite:///{path / 'main.db'}")
    schema = path / "cdp_customer.db"

    @sa.event.listens_for(engine, "connect")
    def attach(connection: Any, _record: Any) -> None:
        connection.execute(f"attach database '{schema}' as cdp_customer")

    return engine


def test_a_row_whose_id_commits_after_a_later_one_is_still_loaded_once(tmp_path: Path) -> None:
    """Postgres hands out ids before transactions commit, so id 2 can commit after id 3 was loaded.

    The tables loaded by a timestamp re-read their last hour the same way (LOOKBACK_SECONDS); SQLite's timestamps have
    no time zone, so this test covers the `id` cursor.
    """
    import dlt

    engine = _source_engine(tmp_path)
    with engine.begin() as connection:
        connection.execute(
            sa.text("create table cdp_customer.entries (id integer primary key, tenant_id integer, recorded_at timestamp)")
        )
        connection.execute(
            sa.text("insert into cdp_customer.entries values (1, 3, '2026-10-29 03:00:00'), (3, 3, '2026-10-29 04:00:00')")
        )

    table = cdp.source.CdpTable("entries", "customer", ("id", "tenant_id", "recorded_at"), "merge", "id")
    pipeline = dlt.pipeline(
        pipeline_name="cdp_lookback",
        destination=dlt.destinations.duckdb(str(tmp_path / "raw.duckdb")),
        dataset_name="raw_cdp",
        pipelines_dir=str(tmp_path / "pipelines"),
    )
    pipeline.run(cdp.source.build_table_resource(table, engine)).raise_on_failed_jobs()

    with engine.begin() as connection:
        connection.execute(sa.text("insert into cdp_customer.entries values (2, 3, '2026-10-29 03:30:00')"))
    pipeline.run(cdp.source.build_table_resource(table, engine)).raise_on_failed_jobs()

    with pipeline.sql_client() as client:
        ids = [row[0] for row in client.execute_sql("select id from entries order by id")]
    assert ids == [1, 2, 3]


def test_a_table_with_no_rows_yet_is_created_and_takes_a_later_load(tmp_path: Path) -> None:
    """dlt creates a table once rows reach it; a new CDP has tables with none, which the staging views read."""
    import dlt

    from cdp.pipeline import create_empty_tables

    engine = _source_engine(tmp_path)
    with engine.begin() as connection:
        connection.execute(sa.text("create table cdp_customer.pushes (id integer primary key, tenant_id integer, cost numeric(10, 2), phone text)"))

    table = cdp.source.CdpTable("pushes", "customer", ("id", "tenant_id", "cost"), "merge", "id")
    pipeline = dlt.pipeline(
        pipeline_name="cdp_empty",
        destination=dlt.destinations.duckdb(str(tmp_path / "raw.duckdb")),
        dataset_name="raw_cdp",
        pipelines_dir=str(tmp_path / "pipelines"),
    )
    pipeline.run(cdp.source.build_table_resource(table, engine)).raise_on_failed_jobs()
    create_empty_tables(pipeline, {"customer": engine}, [table])

    with pipeline.sql_client() as client:
        columns = client.execute_sql(
            "select column_name, data_type from information_schema.columns"
            " where table_schema = 'raw_cdp' and table_name = 'pushes' and column_name not like '\\_dlt%' escape '\\'"
            " order by ordinal_position"
        )
    assert [tuple(row) for row in columns] == [("id", "BIGINT"), ("tenant_id", "BIGINT"), ("cost", "DECIMAL(10,2)")]

    with engine.begin() as connection:
        connection.execute(sa.text("insert into cdp_customer.pushes values (1, 3, 0.05, '+60100000001')"))
    pipeline.run(cdp.source.build_table_resource(table, engine)).raise_on_failed_jobs()
    create_empty_tables(pipeline, {"customer": engine}, [table])

    with pipeline.sql_client() as client:
        rows = client.execute_sql("select id, tenant_id from pushes")
    assert [tuple(row) for row in rows] == [(1, 3)]


def test_raising_reload_loads_every_row_again_into_the_same_table(tmp_path: Path) -> None:
    """A row the cursor has passed gains a column; raising `reload` reads it again, and merges it in place."""
    import dataclasses

    import dlt

    engine = _source_engine(tmp_path)
    with engine.begin() as connection:
        connection.execute(sa.text("create table cdp_customer.copies (id integer primary key, tenant_id integer)"))
        connection.execute(sa.text("insert into cdp_customer.copies values (1, 3), (5001, 3)"))

    table = cdp.source.CdpTable("copies", "customer", ("id", "tenant_id"), "merge", "id")
    pipeline = dlt.pipeline(
        pipeline_name="cdp_reload",
        destination=dlt.destinations.duckdb(str(tmp_path / "raw.duckdb")),
        dataset_name="raw_cdp",
        pipelines_dir=str(tmp_path / "pipelines"),
    )
    pipeline.run(cdp.source.build_table_resource(table, engine)).raise_on_failed_jobs()

    with engine.begin() as connection:
        connection.execute(sa.text("alter table cdp_customer.copies add column offer_issue_id integer"))
        connection.execute(sa.text("update cdp_customer.copies set offer_issue_id = 10"))
    table = dataclasses.replace(table, columns=(*table.columns, "offer_issue_id"))
    pipeline.run(cdp.source.build_table_resource(table, engine)).raise_on_failed_jobs()

    with pipeline.sql_client() as client:
        before = client.execute_sql("select id, offer_issue_id from copies order by id")
    # The lookback re-reads the last LOOKBACK_IDS ids only.
    assert [tuple(row) for row in before] == [(1, None), (5001, 10)]

    pipeline.run(
        cdp.source.build_table_resource(dataclasses.replace(table, reload=1), engine)
    ).raise_on_failed_jobs()

    with pipeline.sql_client() as client:
        after = client.execute_sql("select id, offer_issue_id from copies order by id")
        tables = client.execute_sql(
            "select table_name from information_schema.tables where table_schema = 'raw_cdp' and table_name like 'copies%'"
        )
    assert [tuple(row) for row in after] == [(1, 10), (5001, 10)]
    assert [row[0] for row in tables] == ["copies"]
