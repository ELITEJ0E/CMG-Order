"""The Hungry House Demo's outlets take Hungry House's regions by name (dbt's int_outlet_display_aliases), so each
store its Archetype lists must be in the seed with a region. The Demo data test assert_demo_outlets_have_regions sees
one name missing; only this sees every name changed, which would leave the Demo with no region at all."""

import csv
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
ARCHETYPE = ROOT / "tools" / "tenant-generator" / "core" / "resources" / "archetypes" / "hungry-house.yaml"
SEED = ROOT / "data-pipeline" / "dbt" / "dashboard" / "seeds" / "seed_eios_hh_outlets.csv"


def test_every_hungry_house_store_has_a_region_by_its_name() -> None:
    stores = [outlet["name"] for outlet in yaml.safe_load(ARCHETYPE.read_text())["business"]["outlets"]]
    with SEED.open(newline="") as seed:
        regions = {row["outlet_name"].strip().upper(): row["region_name"].strip() for row in csv.DictReader(seed)}

    assert stores, "hungry-house.yaml lists no stores"
    assert [name for name in stores if not regions.get(name.strip().upper())] == []
