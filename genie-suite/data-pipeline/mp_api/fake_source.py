"""Faker-backed mock MP API source for local development and pipeline testing.

Produces synthetic ``loyalty_member_list`` and ``loyalty_points_report`` rows in the
API's camelCase shape, then routes them through the same source-document envelope
and ``configure_resource`` path as real ingestion (see ``mp_api/source.py``). Mock
loads use ``replace`` for a clean reproducible snapshot on each run.
"""

from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Iterator

import dlt
import pendulum
from dlt.extract import DltResource
from faker import Faker

from ingestion.lineage import configure_resource
from ingestion.points_event_id import make_points_event_id_mapper
from ingestion.source_document import configure_source_document_resource
from mp_api.source import LOYALTY_POINTS_REPORT, MP_API_RESOURCE_CONFIGS, MpApiResourceConfig

LOYALTY_MEMBER_LIST = MP_API_RESOURCE_CONFIGS[0].resource_name
DEFAULT_STORE_BRAND = "SB"
_TIER_BY_BRAND: dict[str, str] = {
    "SB": "Space Burger Rewards",
    "MK": "Madam Kwan's Rewards",
}
_LOCATIONS = ("Johor", "Selangor", "Kuala Lumpur", "Penang", "Sabah")
_STORE_NAMES = (
    "KLCC",
    "QUEENSBAY MALL",
    "MID VALLEY SOUTHKEY",
    "SUNWAY 163 MALL",
    "PAVILION KL",
)
_EXCHANGE_TYPES = ("ORDER", "ADJUSTMENT", "REDEMPTION")


@dataclass(frozen=True)
class FakeMpApiDataConfig:
    """Knobs for the synthetic marketplace API dataset."""

    num_members: int = 100
    num_points_transactions: int = 50
    seed: int = 42
    tenant_id: int = 1
    data_source_id: int = 2
    store_brand: str = DEFAULT_STORE_BRAND


def generate_loyalty_member_list(config: FakeMpApiDataConfig) -> list[dict[str, Any]]:
    """Return ``loyalty_member_list`` rows in the API's camelCase shape."""

    fake = Faker()
    Faker.seed(config.seed)

    rows: list[dict[str, Any]] = []
    seen: set[str] = set()
    brand = config.store_brand.upper()
    tier = _TIER_BY_BRAND.get(brand, f"{brand} Rewards")

    while len(rows) < config.num_members:
        # ponytail: bothify + uuid suffix is enough for mock uniqueness; swap to
        # sequential IDs if you need deterministic ordering across runs.
        account_id = (
            f"{brand}-{fake.bothify(text='??####')}-{fake.hexify(text='^^^^^^^^')}".upper()
        )
        if account_id in seen:
            continue
        seen.add(account_id)
        enroll_date = pendulum.instance(
            fake.date_time_between(start_date="-1y", end_date="now", tzinfo=pendulum.UTC)
        )
        rows.append(
            {
                "accountId": account_id,
                "name": fake.name() if fake.boolean(chance_of_getting_true=35) else "",
                "contactNo": f"60{fake.numerify('#########')}",
                "defaultAddressLocation": (
                    fake.random_element(_LOCATIONS)
                    if fake.boolean(chance_of_getting_true=15)
                    else ""
                ),
                "tier": tier,
                "enrollDate": enroll_date.to_iso8601_string(),
                "enrolledFrom": {
                    "code": "STORE",
                    "id": fake.numerify("######"),
                    "name": f"{brand} {fake.city().upper()}",
                },
                "status": "Active",
            }
        )

    return rows


def generate_loyalty_points_report(
    config: FakeMpApiDataConfig,
) -> list[dict[str, Any]]:
    """Return ``loyalty_points_report`` rows in the API's camelCase shape."""

    fake = Faker()
    Faker.seed(config.seed + 1)

    rows: list[dict[str, Any]] = []
    seen: set[str] = set()
    brand = config.store_brand.upper()
    brand_label = "MADAM KWANS" if brand == "MK" else brand

    while len(rows) < config.num_points_transactions:
        store_id = fake.numerify("11####")
        seq = fake.numerify("#####")
        txn_at = pendulum.instance(
            fake.date_time_between(start_date="-30d", end_date="now", tzinfo=pendulum.UTC)
        )
        exchange_type = fake.random_element(_EXCHANGE_TYPES)
        date_token = txn_at.format("YYYYMMDD")
        points_reference = f"{brand}-{store_id}-{seq}_{date_token}"
        if exchange_type == "ADJUSTMENT":
            points_reference = f"{points_reference}-ADJUSTMENT"
        if points_reference in seen:
            continue
        seen.add(points_reference)

        points_collected = (
            fake.random_int(min=0, max=200) if exchange_type != "REDEMPTION" else 0
        )
        points_redeemed = (
            fake.random_int(min=1, max=150) if exchange_type == "REDEMPTION" else 0
        )
        store_name = f"{brand_label} {fake.random_element(_STORE_NAMES)}"

        rows.append(
            {
                "accName": (
                    fake.name() if fake.boolean(chance_of_getting_true=60) else ""
                ),
                "accContact": f"60{fake.numerify('#########')}",
                "storeName": store_name,
                "pointsReference": points_reference,
                "pointsCollected": points_collected,
                "pointsRedeemed": points_redeemed,
                "transactionDateTime": txn_at.to_iso8601_string(),
                "exchangeType": exchange_type,
                "exchangeProcess": "Yes",
                "adminID": (
                    fake.first_name()
                    if exchange_type == "ADJUSTMENT"
                    else None
                ),
                "source": "POS",
                "loyaltyPointsConfigID": exchange_type,
                "loyaltyPointsCustomerId": fake.hexify(text="^^^^^^^^^^^^^^^^^^^^^^^^"),
            }
        )

    rows.sort(key=lambda row: row["transactionDateTime"], reverse=True)
    return rows


def _rows_for_resource(
    resource_config: MpApiResourceConfig,
    config: FakeMpApiDataConfig,
) -> list[dict[str, Any]]:
    if resource_config.resource_name == LOYALTY_MEMBER_LIST:
        return generate_loyalty_member_list(config)
    if resource_config.resource_name == LOYALTY_POINTS_REPORT:
        return generate_loyalty_points_report(config)
    raise ValueError(f"No fake generator for resource {resource_config.resource_name}")


def build_fake_mp_api_source(
    config: FakeMpApiDataConfig | None = None,
    *,
    ingested_at: pendulum.DateTime | None = None,
) -> Any:
    """A ``@dlt.source`` (named ``mp_api``) yielding synthetic marketplace tables."""

    cfg = config or FakeMpApiDataConfig()
    run_ingested_at = ingested_at or pendulum.now("UTC")

    @dlt.source(name="mp_api")
    def mp_api() -> Iterator[DltResource]:
        for resource_config in MP_API_RESOURCE_CONFIGS:
            rows = _rows_for_resource(resource_config, cfg)
            resource = dlt.resource(
                rows,
                name=resource_config.resource_name,
                write_disposition="replace",
                primary_key=list(resource_config.primary_key),
            )
            if resource_config.resource_name == LOYALTY_POINTS_REPORT:
                resource = resource.add_map(make_points_event_id_mapper())
            yield configure_resource(
                configure_source_document_resource(
                    resource,
                    document_key=resource_config.primary_key[0],
                ),
                tenant_id=cfg.tenant_id,
                data_source_id=cfg.data_source_id,
                ingested_at=run_ingested_at,
            )

    return mp_api()
