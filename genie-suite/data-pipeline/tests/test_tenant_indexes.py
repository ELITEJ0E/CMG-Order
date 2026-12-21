"""Every fact and mart table is indexed by Tenant first (dbt `indexes=` config).

The warehouse is shared by its Tenants, so every read of a fact or mart table names one Tenant, and the Dashboard's reads
a date range too. Without an index that starts with `tenant_id`, Postgres reads every Tenant's rows to answer one's.

A `delete+insert` mart needs more: dbt's delete (`where (unique_key) in (select distinct ... from new rows)`) runs on
every incremental build, so its index starts with the first two columns of its `unique_key`, the Tenant and the period
(`business_date` or `month`). Otherwise each build reads the whole mart to delete a few days.

dbt makes an incremental model's indexes only when it creates the table (a first build or `--full-refresh`): a table
built before its index was configured gets it from the index migration (docs/plans/warehouse-indexes/).
"""

from __future__ import annotations

from typing import Any

from test_raw_indexes import manifest  # noqa: F401  (the parsed Dashboard project, a module fixture)

BUILT = ("table", "incremental")


def tenant_tables(manifest: Any) -> dict[str, Any]:  # noqa: F811
    """The facts in core and the marts, as tables dbt builds (not the serving views over them)."""
    return {
        node.name: node
        for node in manifest.nodes.values()
        if node.resource_type == "model"
        and node.config.materialized in BUILT
        and (node.name.startswith("fct_") or node.name.startswith("mart_"))
    }


def index_columns(node: Any) -> list[list[str]]:
    """`indexes` is dbt-postgres's own config, kept among the config's extras, not as an attribute."""
    return [list(index["columns"]) for index in node.config.get("indexes") or []]


def unique_key(node: Any) -> list[str]:
    key = node.config.unique_key
    return [key] if isinstance(key, str) else list(key or [])


def test_the_rule_covers_the_facts_and_the_marts(manifest: Any) -> None:  # noqa: F811
    tables = tenant_tables(manifest)

    assert {"fct_orders", "fct_order_items", "mart_daily_sales_by_outlet"} <= tables.keys()
    assert len([name for name in tables if name.startswith("mart_")]) >= 40, sorted(tables)


def test_every_fact_and_mart_table_has_an_index_that_starts_with_the_tenant(manifest: Any) -> None:  # noqa: F811
    missing = sorted(
        name
        for name, node in tenant_tables(manifest).items()
        if not any(columns[:1] == ["tenant_id"] for columns in index_columns(node))
    )

    assert not missing, (
        "These tables have no index starting with tenant_id; add indexes=[{'columns': ['tenant_id', <period>]}] "
        f"to their config: {missing}"
    )


def test_every_fact_is_indexed_by_tenant_and_business_date(manifest: Any) -> None:  # noqa: F811
    """The batch marts read the facts by Tenant and period (macros/layers.sql, batch_orders and batch_order_items)."""
    missing = sorted(
        name
        for name, node in tenant_tables(manifest).items()
        if name.startswith("fct_")
        and not any(columns[:2] == ["tenant_id", "business_date"] for columns in index_columns(node))
    )

    assert not missing, f"These facts have no (tenant_id, business_date, ...) index: {missing}"


def test_every_delete_insert_mart_is_indexed_by_the_columns_its_delete_leads_with(manifest: Any) -> None:  # noqa: F811
    wrong = {}
    for name, node in tenant_tables(manifest).items():
        if node.config.incremental_strategy != "delete+insert":
            continue
        lead = unique_key(node)[:2]
        if lead[:1] != ["tenant_id"] or not any(columns[:2] == lead for columns in index_columns(node)):
            wrong[name] = {"unique_key starts": lead, "indexes": index_columns(node)}

    assert not wrong, f"Index each on the first two columns of its unique_key, Tenant then period: {wrong}"


def test_the_member_identity_links_are_an_analyzed_table(manifest: Any) -> None:  # noqa: F811
    """About twenty models join orders to these links by phone. As an ephemeral CTE their rows were guessed at 3 (real:
    tens of thousands), and once fct_orders had its (tenant_id, business_date) index the planner merge-joined on the
    Tenant alone, matching every order against every link of its Tenant: a 3 s mart ran past 11 minutes on a shared
    pool. A table with fresh statistics plans a hash join on (Tenant, phone)."""
    node = next(node for node in manifest.nodes.values() if node.name == "int_member_identity_links")

    assert node.config.materialized == "table"
    assert any("analyze" in hook.sql for hook in node.config.post_hook), node.config.post_hook
