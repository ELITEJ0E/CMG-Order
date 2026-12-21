from __future__ import annotations

from pathlib import Path

import pytest

from ingestion.tenant_config import (
    TenantFileError,
    dashboard_warehouses,
    default_dataset_name,
    get_setting,
    load_tenant_toml,
    pipeline_name,
    read_tenants,
    resolve_tenant_source,
    same_source_type_warnings,
    tenant_warehouse,
)


def test_default_dataset_name() -> None:
    assert default_dataset_name("mk", "mp_api") == "raw_mk_mp_api"
    assert default_dataset_name("mk", "eios") == "raw_mk_eios"
    assert default_dataset_name("mk", "mp_db") == "raw_mk_mp_db"


def test_load_tenant_toml_reads_mk_config() -> None:
    data = load_tenant_toml("mk")

    assert data["tenant"]["tenant_id"] == 1
    assert data["sources"]["mp_api"]["data_source_id"] == 201
    assert data["sources"]["mp_api"]["client"]["params"]["store_name"] == "MK"
    assert data["sources"]["mp_db"]["data_source_id"] == 301
    assert data["sources"]["mp_db"]["databases"]["orders"] == "emp"
    assert data["sources"]["eios"]["databases"]["orders"] == "MK"


def test_load_tenant_toml_reads_sb_mock_config() -> None:
    data = load_tenant_toml("sb")

    assert data["tenant"]["tenant_id"] == 2
    assert data["sources"]["eios"]["dataset_name"] == "raw_sb_eios_mock"
    assert data["sources"]["mp_api"]["dataset_name"] == "raw_sb_mp_api_mock"
    assert data["sources"]["mp_api"]["client"]["params"]["store_name"] == "SB"


def test_resolve_tenant_source_sb_mock_datasets() -> None:
    eios = resolve_tenant_source("sb", "eios")
    mp_api = resolve_tenant_source("sb", "mp_api")

    assert eios.tenant_id == 2
    assert eios.data_source_id == 102
    assert eios.dataset_name == "raw_sb_eios_mock"
    assert get_setting(eios, "num_orders") == 1000

    assert mp_api.tenant_id == 2
    assert mp_api.data_source_id == 202
    assert mp_api.dataset_name == "raw_sb_mp_api_mock"
    assert get_setting(mp_api, "client", "params", "store_name") == "SB"


def test_resolve_tenant_source_derives_dataset_and_secret_base() -> None:
    config = resolve_tenant_source("mk", "mp_api")

    assert config.tenant_slug == "mk"
    assert config.source_slug == "mp_api"
    assert config.tenant_id == 1
    assert config.data_source_id == 201
    assert config.dataset_name == "raw_mk_mp_api"
    assert config.secret_base_path == "tenants.mk.sources.mp_api"
    assert get_setting(config, "client", "params", "page_size") == 10


def test_resolve_tenant_source_allows_dataset_override(tmp_path: Path) -> None:
    tenant_file = tmp_path / "acme.toml"
    tenant_file.write_text(
        """
[tenant]
tenant_id = 9

[sources.mp_api]
data_source_id = 501
dataset_name = "raw_acme_mp_api_custom"
""".strip(),
        encoding="utf-8",
    )

    config = resolve_tenant_source("acme", "mp_api", tenants_dir=tmp_path)

    assert config.dataset_name == "raw_acme_mp_api_custom"


def test_resolve_tenant_source_requires_tenant_id(tmp_path: Path) -> None:
    tenant_file = tmp_path / "bad.toml"
    tenant_file.write_text(
        """
[sources.mp_api]
data_source_id = 1
""".strip(),
        encoding="utf-8",
    )

    with pytest.raises(ValueError, match="Missing \\[tenant\\].tenant_id"):
        resolve_tenant_source("bad", "mp_api", tenants_dir=tmp_path)


def test_resolve_tenant_source_requires_source_block(tmp_path: Path) -> None:
    tenant_file = tmp_path / "bad.toml"
    tenant_file.write_text(
        """
[tenant]
tenant_id = 1
""".strip(),
        encoding="utf-8",
    )

    with pytest.raises(ValueError, match="Missing \\[sources.mp_api\\]"):
        resolve_tenant_source("bad", "mp_api", tenants_dir=tmp_path)


def test_resolve_tenant_source_requires_data_source_id(tmp_path: Path) -> None:
    tenant_file = tmp_path / "bad.toml"
    tenant_file.write_text(
        """
[tenant]
tenant_id = 1

[sources.mp_api]
lookback_days = 7
""".strip(),
        encoding="utf-8",
    )

    with pytest.raises(ValueError, match="Missing data_source_id"):
        resolve_tenant_source("bad", "mp_api", tenants_dir=tmp_path)


# --- Placement: each Tenant's warehouse (read_tenants) ---


def write_tenant(directory: Path, slug: str, body: str) -> None:
    (directory / f"{slug}.toml").write_text(body.strip() + "\n", encoding="utf-8")


def test_every_tenant_today_is_in_the_first_pool() -> None:
    tenants = read_tenants()

    assert [(tenant.slug, tenant.tenant_id, tenant.warehouse) for tenant in tenants] == [
        ("mk", 1, "pool_1"),
        ("sb", 2, "pool_1"),
        ("hh", 3, "pool_1"),
        ("kopitiam", 9001, "pool_1"),
        ("hungry_house", 9003, "pool_1"),
    ]
    assert tenant_warehouse("hh") == "pool_1"


def test_the_warehouses_are_the_dashboard_profiles_targets() -> None:
    assert dashboard_warehouses() == {"pool_1"}


def test_pipeline_names_are_per_tenant_and_never_name_the_warehouse() -> None:
    assert pipeline_name("hh", "eios_hh") == "hh_eios_hh"
    assert pipeline_name("mk", "eios") == "mk_eios"
    assert "pool" not in pipeline_name("mk", "mp_api")


def test_an_unknown_warehouse_fails_loudly(tmp_path: Path) -> None:
    write_tenant(tmp_path, "hh", '[tenant]\ntenant_id = 3\nwarehouse = "pool_9"')

    with pytest.raises(TenantFileError, match=r"tenants/hh.toml: warehouse 'pool_9' is unknown.*\['pool_1'\]"):
        read_tenants(tmp_path, warehouses={"pool_1"})
    with pytest.raises(TenantFileError, match="pool_9"):
        tenant_warehouse("hh", tenants_dir=tmp_path)


def test_a_tenant_without_a_warehouse_fails_loudly(tmp_path: Path) -> None:
    write_tenant(tmp_path, "hh", "[tenant]\ntenant_id = 3")

    with pytest.raises(TenantFileError, match=r"tenants/hh.toml: \[tenant\] has no warehouse"):
        read_tenants(tmp_path, warehouses={"pool_1"})


def test_a_warehouse_name_is_lower_case_digits_and_underscores(tmp_path: Path) -> None:
    write_tenant(tmp_path, "hh", '[tenant]\ntenant_id = 3\nwarehouse = "Pool-1"')

    with pytest.raises(TenantFileError, match="is not a warehouse name"):
        read_tenants(tmp_path, warehouses={"Pool-1"})


def test_every_problem_is_reported_at_once(tmp_path: Path) -> None:
    write_tenant(tmp_path, "aa", '[tenant]\ntenant_id = 5\nwarehouse = "pool_1"')
    write_tenant(tmp_path, "bb", '[tenant]\ntenant_id = 5\nwarehouse = "pool_1"')
    write_tenant(tmp_path, "cc", '[tenant]\ntenant_id = 6\nwarehouse = "nowhere"')

    with pytest.raises(TenantFileError) as raised:
        read_tenants(tmp_path, warehouses={"pool_1"})

    message = str(raised.value)
    assert "Tenant ID 5 is in more than one file: aa, bb." in message
    assert "tenants/cc.toml: warehouse 'nowhere' is unknown" in message


def test_two_tenants_may_not_load_into_one_dataset_of_one_warehouse(tmp_path: Path) -> None:
    def source(data_source_id: int) -> str:
        return f'[sources.eios]\ndata_source_id = {data_source_id}\ndataset_name = "raw_x"'

    write_tenant(tmp_path, "aa", f'[tenant]\ntenant_id = 1\nwarehouse = "pool_1"\n{source(1)}')
    write_tenant(tmp_path, "bb", f'[tenant]\ntenant_id = 2\nwarehouse = "pool_1"\n{source(2)}')

    with pytest.raises(TenantFileError, match="Tenants aa, bb load into the same dataset, raw_x, in warehouse pool_1"):
        read_tenants(tmp_path, warehouses={"pool_1", "silo_bb"})

    # The same dataset name in another warehouse is another schema.
    write_tenant(tmp_path, "bb", f'[tenant]\ntenant_id = 2\nwarehouse = "silo_bb"\n{source(2)}')
    assert [tenant.warehouse for tenant in read_tenants(tmp_path, warehouses={"pool_1", "silo_bb"})] == [
        "pool_1",
        "silo_bb",
    ]


def test_tenants_sharing_a_source_type_in_one_warehouse_are_warned_about() -> None:
    warnings = same_source_type_warnings(read_tenants())

    assert warnings == [
        "Warehouse pool_1: Tenants mk (raw_mk_eios), sb (raw_sb_eios_mock) each load a eios source, but the "
        "Dashboard's build reads one raw schema per source type, so only one of them reaches the marts.",
        "Warehouse pool_1: Tenants mk (raw_mk_mp_api), sb (raw_sb_mp_api_mock) each load a mp_api source, but the "
        "Dashboard's build reads one raw schema per source type, so only one of them reaches the marts.",
    ]


def test_a_data_source_id_is_used_once_across_every_file(tmp_path: Path) -> None:
    write_tenant(tmp_path, "aa", '[tenant]\ntenant_id = 1\nwarehouse = "pool_1"\n[sources.eios]\ndata_source_id = 101')
    write_tenant(
        tmp_path,
        "bb",
        '[tenant]\ntenant_id = 2\nwarehouse = "pool_1"\n[sources.genie]\ndata_source_id = 101\n'
        '[sources.mp_api]\ndata_source_id = 201',
    )

    with pytest.raises(
        TenantFileError,
        match=r"data_source_id 101 is used more than once: tenants/aa.toml \[sources.eios\], "
        r"tenants/bb.toml \[sources.genie\]\.",
    ):
        read_tenants(tmp_path, warehouses={"pool_1"})

    # In one file too: every key leads with it (ADR-004), so two sources would share one key space.
    write_tenant(tmp_path, "bb", '[tenant]\ntenant_id = 2\nwarehouse = "pool_1"\n[sources.mp_api]\ndata_source_id = 201')
    write_tenant(
        tmp_path,
        "cc",
        '[tenant]\ntenant_id = 3\nwarehouse = "pool_1"\n[sources.eios_hh]\ndata_source_id = 103\n'
        '[sources.mp_db]\ndata_source_id = 103',
    )
    with pytest.raises(TenantFileError, match="data_source_id 103 is used more than once"):
        read_tenants(tmp_path, warehouses={"pool_1"})


def test_two_genie_tenants_in_one_warehouse_are_not_warned_about(tmp_path: Path) -> None:
    """The genie staging reads every raw_%_genie schema, so both Tenants reach the marts."""
    for slug, tenant_id in (("kopitiam", 9001), ("cafe", 9002)):
        write_tenant(
            tmp_path,
            slug,
            f'[tenant]\ntenant_id = {tenant_id}\nwarehouse = "pool_1"\n'
            f'[sources.genie]\ndata_source_id = {tenant_id}\ndemo_directory = ".demo-tenants/{slug}"',
        )

    tenants = read_tenants(tmp_path, warehouses={"pool_1"})

    assert [tenant.datasets for tenant in tenants] == [{"genie": "raw_kopitiam_genie"}, {"genie": "raw_cafe_genie"}]
    assert same_source_type_warnings(tenants) == []


def test_each_genie_tenant_file_is_a_demo_tenant_of_the_registry_and_each_demo_has_its_file() -> None:
    """A Tenant file with a genie source reads a Demo Tenant, until a real loader replaces it: its Tenant ID is the
    Registry entry's (demo-tenants.yaml at the repo root), its slug the entry's name with underscores, and its
    directory the entry's `.demo-tenants/<name>`. An entry without its file would generate and seed a Demo that the
    runner can't load."""
    import yaml

    from genie.demo import REGISTRY

    registry = yaml.safe_load(REGISTRY.read_text(encoding="utf-8"))
    by_tenant_id = {entry["tenant_id"]: name for name, entry in registry.items()}
    genie_tenants = [tenant for tenant in read_tenants() if "genie" in tenant.datasets]

    assert {tenant.slug for tenant in genie_tenants} == {name.replace("-", "_") for name in registry}
    for tenant in genie_tenants:
        assert tenant.tenant_id in by_tenant_id, (
            f"tenants/{tenant.slug}.toml has a genie source, but Tenant {tenant.tenant_id} is no entry of "
            f"{REGISTRY.name}"
        )
        name = by_tenant_id[tenant.tenant_id]
        source = resolve_tenant_source(tenant.slug, "genie")
        assert tenant.slug == name.replace("-", "_")
        assert source.dataset_name == f"raw_{tenant.slug}_genie"
        assert source.data_source_id == tenant.tenant_id
        assert get_setting(source, "demo_directory") == f".demo-tenants/{name}"
