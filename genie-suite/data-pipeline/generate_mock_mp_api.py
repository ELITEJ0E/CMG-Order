"""Generate mock MP API raw data (loyalty member list) into the warehouse.

Runs a synthetic dlt source through the same pipeline machinery as real ingestion,
landing tables in the ``raw_mp_api_mock`` schema (separate from production ``raw_mp_api``).
Use it to develop and test pipelines without a live marketplace API.

Examples::

    # Seed Postgres: warehouse pool_1 ([destination.pool_1.credentials] in secrets.toml)
    uv run python generate_mock_mp_api.py

    # Self-contained local DuckDB file (no Postgres needed)
    uv run python generate_mock_mp_api.py --destination duckdb --duckdb-path mock_mp_api.duckdb

    # More members, reproducible with a fixed seed
    uv run python generate_mock_mp_api.py --num-members 500 --seed 7

    # Tenant config from tenants/<slug>.toml (Postgres -> the Tenant's warehouse, raw_<slug>_mp_api_mock)
    uv run python generate_mock_mp_api.py --tenant sb
"""

from __future__ import annotations

import argparse
from typing import Any

import dlt

from ingestion.destination import warehouse_destination
from ingestion.tenant_config import get_setting, resolve_tenant_source, tenant_warehouse
from mp_api.fake_source import (
    DEFAULT_STORE_BRAND,
    FakeMpApiDataConfig,
    build_fake_mp_api_source,
)

DEFAULT_DATASET_NAME = "raw_mp_api_mock"
DEFAULT_PIPELINE_NAME = "mp_api_mock"


def generate_mock_mp_api(
    *,
    num_members: int = 100,
    seed: int = 1,
    tenant_id: int = 1,
    data_source_id: int = 2,
    store_brand: str = DEFAULT_STORE_BRAND,
    destination: str = "postgres",
    warehouse: str = "pool_1",
    dataset_name: str = DEFAULT_DATASET_NAME,
    pipeline_name: str = DEFAULT_PIPELINE_NAME,
    duckdb_path: str | None = None,
) -> Any:
    config = FakeMpApiDataConfig(
        num_members=num_members,
        seed=seed,
        tenant_id=tenant_id,
        data_source_id=data_source_id,
        store_brand=store_brand,
    )
    source = build_fake_mp_api_source(config)

    resolved_destination: Any
    if destination == "duckdb":
        resolved_destination = dlt.destinations.duckdb(duckdb_path or "mock_mp_api.duckdb")
    else:
        resolved_destination = warehouse_destination(warehouse)

    pipeline = dlt.pipeline(
        pipeline_name=pipeline_name,
        destination=resolved_destination,
        dataset_name=dataset_name,
    )
    return pipeline.run(source)


def _tenant_defaults(tenant_slug: str) -> dict[str, Any]:
    config = resolve_tenant_source(tenant_slug, "mp_api")
    store_brand = get_setting(config, "store_brand")
    if store_brand is None:
        store_brand = get_setting(config, "client", "params", "store_name")
    return {
        "num_members": int(get_setting(config, "num_members", default=100)),
        "seed": int(get_setting(config, "seed", default=1)),
        "tenant_id": config.tenant_id,
        "data_source_id": config.data_source_id,
        "store_brand": str(store_brand or DEFAULT_STORE_BRAND),
        "dataset_name": config.dataset_name,
        "pipeline_name": f"{tenant_slug}_mp_api_mock",
        "warehouse": tenant_warehouse(tenant_slug),
    }


def _parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--tenant",
        metavar="SLUG",
        help="Tenant slug (loads tenants/<slug>.toml for mock settings).",
    )
    parser.add_argument("--num-members", type=int, default=None)
    parser.add_argument("--seed", type=int, default=None)
    parser.add_argument("--tenant-id", type=int, default=None)
    parser.add_argument("--data-source-id", type=int, default=None)
    parser.add_argument(
        "--store-brand",
        default=None,
        help="StoreBrand query param for Space Burger (default: SB)",
    )
    parser.add_argument("--destination", default="postgres", choices=["postgres", "duckdb"])
    parser.add_argument(
        "--warehouse",
        default=None,
        help="The warehouse to seed, by name, when --destination postgres (default: the Tenant's, else pool_1)",
    )
    parser.add_argument("--dataset-name", default=None)
    parser.add_argument("--pipeline-name", default=None)
    parser.add_argument(
        "--duckdb-path",
        default=None,
        help="Path for the DuckDB file when --destination duckdb",
    )
    return parser.parse_args()


def main() -> None:
    args = _parse_args()
    tenant_defaults = _tenant_defaults(args.tenant) if args.tenant else {}
    load_info = generate_mock_mp_api(
        num_members=args.num_members
        if args.num_members is not None
        else tenant_defaults.get("num_members", 100),
        seed=args.seed if args.seed is not None else tenant_defaults.get("seed", 1),
        tenant_id=args.tenant_id
        if args.tenant_id is not None
        else tenant_defaults.get("tenant_id", 1),
        data_source_id=args.data_source_id
        if args.data_source_id is not None
        else tenant_defaults.get("data_source_id", 2),
        store_brand=args.store_brand
        or tenant_defaults.get("store_brand", DEFAULT_STORE_BRAND),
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
