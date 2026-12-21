"""Generate mock EIOS raw data (orders, order items, store & product masters) into the warehouse.

Runs a synthetic dlt source through the same pipeline machinery as real ingestion,
landing tables in the ``raw_eios_mock`` schema (separate from production ``raw_eios``).
Use it to develop and test pipelines without a live MSSQL.

Examples::

    # Seed Postgres: warehouse pool_1 ([destination.pool_1.credentials] in secrets.toml)
    uv run python generate_mock_eios.py

    # Self-contained local DuckDB file (no Postgres needed)
    uv run python generate_mock_eios.py --destination duckdb --duckdb-path mock_eios.duckdb

    # More data, reproducible with a fixed seed
    uv run python generate_mock_eios.py --num-orders 1000 --days-back 90 --seed 7

    # Tenant config from tenants/<slug>.toml (Postgres -> the Tenant's warehouse, raw_<slug>_eios_mock)
    uv run python generate_mock_eios.py --tenant sb
"""

from __future__ import annotations

import argparse
from typing import Any

import dlt

from eios.fake_source import FakeDataConfig, build_fake_eios_source
from ingestion.destination import warehouse_destination
from ingestion.tenant_config import get_setting, resolve_tenant_source, tenant_warehouse

# Mock data lands in its own schema so it never overwrites production raw_eios.
# A distinct pipeline name keeps this generator's dlt state separate from real ingestion.
DEFAULT_DATASET_NAME = "raw_eios_mock"
DEFAULT_PIPELINE_NAME = "eios_mock"


def generate_mock_eios(
    *,
    num_orders: int = 200,
    days_back: int = 30,
    seed: int = 1,
    tenant_id: int = 1,
    data_source_id: int = 1,
    destination: str = "postgres",
    warehouse: str = "pool_1",
    dataset_name: str = DEFAULT_DATASET_NAME,
    pipeline_name: str = DEFAULT_PIPELINE_NAME,
    duckdb_path: str | None = None,
) -> Any:
    config = FakeDataConfig(
        num_orders=num_orders,
        days_back=days_back,
        seed=seed,
        tenant_id=tenant_id,
        data_source_id=data_source_id,
    )
    source = build_fake_eios_source(config)

    resolved_destination: Any
    if destination == "duckdb":
        resolved_destination = dlt.destinations.duckdb(duckdb_path or "mock_eios.duckdb")
    else:
        resolved_destination = warehouse_destination(warehouse)

    pipeline = dlt.pipeline(
        pipeline_name=pipeline_name,
        destination=resolved_destination,
        dataset_name=dataset_name,
    )
    return pipeline.run(source)


def _tenant_defaults(tenant_slug: str) -> dict[str, Any]:
    config = resolve_tenant_source(tenant_slug, "eios")
    return {
        "num_orders": int(get_setting(config, "num_orders", default=200)),
        "days_back": int(get_setting(config, "days_back", default=30)),
        "seed": int(get_setting(config, "seed", default=1)),
        "tenant_id": config.tenant_id,
        "data_source_id": config.data_source_id,
        "dataset_name": config.dataset_name,
        "pipeline_name": f"{tenant_slug}_eios_mock",
        "warehouse": tenant_warehouse(tenant_slug),
    }


def _parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--tenant",
        metavar="SLUG",
        help="Tenant slug (loads tenants/<slug>.toml for mock settings).",
    )
    parser.add_argument("--num-orders", type=int, default=None)
    parser.add_argument("--days-back", type=int, default=None)
    parser.add_argument("--seed", type=int, default=None)
    parser.add_argument("--tenant-id", type=int, default=None)
    parser.add_argument("--data-source-id", type=int, default=None)
    parser.add_argument("--destination", default="postgres", choices=["postgres", "duckdb"])
    parser.add_argument(
        "--warehouse",
        default=None,
        help="The warehouse to seed, by name, when --destination postgres (default: the Tenant's, else pool_1)",
    )
    parser.add_argument("--dataset-name", default=None)
    parser.add_argument("--pipeline-name", default=None)
    parser.add_argument("--duckdb-path", default=None, help="Path for the DuckDB file when --destination duckdb")
    return parser.parse_args()


def main() -> None:
    args = _parse_args()
    tenant_defaults = _tenant_defaults(args.tenant) if args.tenant else {}
    load_info = generate_mock_eios(
        num_orders=args.num_orders
        if args.num_orders is not None
        else tenant_defaults.get("num_orders", 200),
        days_back=args.days_back
        if args.days_back is not None
        else tenant_defaults.get("days_back", 30),
        seed=args.seed if args.seed is not None else tenant_defaults.get("seed", 1),
        tenant_id=args.tenant_id
        if args.tenant_id is not None
        else tenant_defaults.get("tenant_id", 1),
        data_source_id=args.data_source_id
        if args.data_source_id is not None
        else tenant_defaults.get("data_source_id", 1),
        destination=args.destination,
        warehouse=args.warehouse or tenant_defaults.get("warehouse", "pool_1"),
        dataset_name=args.dataset_name
        or tenant_defaults.get("dataset_name", DEFAULT_DATASET_NAME),
        pipeline_name=args.pipeline_name
        or tenant_defaults.get("pipeline_name", DEFAULT_PIPELINE_NAME),
        duckdb_path=args.duckdb_path,
    )
    print(load_info)


if __name__ == "__main__":
    main()
