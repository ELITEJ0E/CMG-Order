"""The Tenants' files, `tenants/<slug>.toml`: each Tenant's ID, the warehouse its data lives in, and its sources.

Imports no dlt, so the runner reads the files with it too (runner/work.py, runner/warehouses.py).

    [tenant]
    tenant_id = 3
    warehouse = "pool_1"        # the warehouse database, by name: a target of the `dashboard` profile in dbt/profiles.yml

    [sources.eios_hh]
    data_source_id = 103
    dataset_name = "raw_hh_eios"   # optional; raw_<slug>_<source> by default

A warehouse name is how every tool reaches the database without credentials in the file: dlt as a named destination
(`[destination.<name>.credentials]`, ingestion/destination.py), dbt as a target of the `dashboard` profile, the
Dashboard as a connection of its own (`WAREHOUSE_<NAME>_*`). `read_tenants` checks every file at once and fails on the
first load or the runner's start, before anything is loaded.
"""

from __future__ import annotations

import logging
import re
import tomllib
from collections.abc import Iterable, Mapping
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any

logger = logging.getLogger(__name__)

PIPELINE_DIR = Path(__file__).resolve().parent.parent
TENANTS_DIR = PIPELINE_DIR / "tenants"

# The Dashboard's warehouses are the targets of its dbt profile: a name dbt can't build in is no warehouse.
DBT_PROFILES = PIPELINE_DIR / "dbt" / "profiles.yml"
WAREHOUSE_PROFILE = "dashboard"
# Lower case, digits and underscores, starting with a letter: the name goes into dlt's and the Dashboard's environment
# variables (DESTINATION__POOL_1__CREDENTIALS__HOST, WAREHOUSE_POOL_1_HOST) as it is, upper-cased.
WAREHOUSE_NAME = re.compile(r"[a-z][a-z0-9_]*")


# Source types whose Dashboard staging reads every Tenant's raw schema (found by schema discovery: `raw_%_genie`,
# dbt/dashboard/macros/genie_raw.sql), so two Tenants of one of these types in a warehouse both reach the marts.
DISCOVERED_SOURCE_TYPES = frozenset({"genie"})


class TenantFileError(ValueError):
    """A Tenant's file is wrong: nothing is loaded until it is fixed."""


@dataclass(frozen=True)
class TenantSourceConfig:
    tenant_slug: str
    source_slug: str
    tenant_id: int
    data_source_id: int
    dataset_name: str
    secret_base_path: str
    settings: dict[str, Any]


@dataclass(frozen=True)
class Tenant:
    slug: str
    tenant_id: int
    warehouse: str
    # Each source's raw dataset (schema), in file order.
    datasets: Mapping[str, str] = field(default_factory=dict)
    # Each source's data_source_id, where the file gives an integer one, in file order.
    data_source_ids: Mapping[str, int] = field(default_factory=dict)


def default_dataset_name(tenant_slug: str, source_slug: str) -> str:
    return f"raw_{tenant_slug}_{source_slug}"


def pipeline_name(tenant_slug: str, source_slug: str) -> str:
    """The dlt pipeline that loads one Tenant's source, such as `hh_eios_hh`: per Tenant, so two Tenants' loads never
    share dlt's state, and without the warehouse's name, so a Tenant that moves keeps its state (it travels with the
    raw dataset)."""
    return f"{tenant_slug}_{source_slug}"


def load_tenant_toml(tenant_slug: str, *, tenants_dir: Path | None = None) -> dict[str, Any]:
    base_dir = tenants_dir or TENANTS_DIR
    path = base_dir / f"{tenant_slug}.toml"
    if not path.is_file():
        raise ValueError(f"Missing tenant config {path}")
    with path.open("rb") as handle:
        return tomllib.load(handle)


def get_setting(config: TenantSourceConfig, *keys: str, default: Any = None) -> Any:
    node: Any = config.settings
    for key in keys:
        if not isinstance(node, dict) or key not in node:
            return default
        node = node[key]
    return node


def resolve_tenant_source(
    tenant_slug: str,
    source_slug: str,
    *,
    tenants_dir: Path | None = None,
) -> TenantSourceConfig:
    data = load_tenant_toml(tenant_slug, tenants_dir=tenants_dir)

    tenant_section = data.get("tenant")
    if not isinstance(tenant_section, dict) or "tenant_id" not in tenant_section:
        raise ValueError(
            f"Missing [tenant].tenant_id in tenants/{tenant_slug}.toml"
        )

    sources = data.get("sources")
    if not isinstance(sources, dict) or source_slug not in sources:
        raise ValueError(
            f"Missing [sources.{source_slug}] in tenants/{tenant_slug}.toml"
        )

    source_section = sources[source_slug]
    if not isinstance(source_section, dict) or "data_source_id" not in source_section:
        raise ValueError(
            f"Missing data_source_id in [sources.{source_slug}] "
            f"for tenant {tenant_slug!r}"
        )

    dataset_name = source_section.get("dataset_name") or default_dataset_name(
        tenant_slug, source_slug
    )
    settings = {
        key: value
        for key, value in source_section.items()
        if key not in {"data_source_id", "dataset_name"}
    }

    return TenantSourceConfig(
        tenant_slug=tenant_slug,
        source_slug=source_slug,
        tenant_id=int(tenant_section["tenant_id"]),
        data_source_id=int(source_section["data_source_id"]),
        dataset_name=str(dataset_name),
        secret_base_path=f"tenants.{tenant_slug}.sources.{source_slug}",
        settings=settings,
    )


def find_tenant_slug(tenant_id: int, *, tenants_dir: Path | None = None) -> str:
    base_dir = tenants_dir or TENANTS_DIR
    for path in sorted(base_dir.glob("*.toml")):
        tenant_section = load_tenant_toml(path.stem, tenants_dir=base_dir).get("tenant")
        if isinstance(tenant_section, dict) and tenant_section.get("tenant_id") == tenant_id:
            return path.stem
    raise ValueError(f"No tenants/*.toml has [tenant].tenant_id = {tenant_id}")


def tenant_source_slugs(tenant_slug: str, *, tenants_dir: Path | None = None) -> tuple[str, ...]:
    sources = load_tenant_toml(tenant_slug, tenants_dir=tenants_dir).get("sources")
    return tuple(sources) if isinstance(sources, dict) else ()


def dashboard_warehouses(profiles: Path = DBT_PROFILES) -> frozenset[str]:
    """The Dashboard's warehouse names: the targets of the `dashboard` profile in dbt/profiles.yml."""
    import yaml

    with profiles.open() as handle:
        profile = (yaml.safe_load(handle) or {}).get(WAREHOUSE_PROFILE)
    outputs = profile.get("outputs") if isinstance(profile, dict) else None
    if not isinstance(outputs, dict) or not outputs:
        raise TenantFileError(f"{profiles} has no `{WAREHOUSE_PROFILE}` profile with targets: no warehouse is known.")
    return frozenset(outputs)


def read_tenants(
    tenants_dir: Path | None = None, *, warehouses: Iterable[str] | None = None
) -> tuple[Tenant, ...]:
    """Every Tenant's file, checked together, in ID order. Raises TenantFileError naming every problem found:

    - `[tenant]` has no integer `tenant_id`, or two files have the same one;
    - `[tenant]` has no `warehouse`, or one that isn't a warehouse's name (`warehouses`, by default the targets of the
      `dashboard` profile in dbt/profiles.yml);
    - two Tenants load into the same dataset of the same warehouse;
    - two sources, in one file or in two, have the same `data_source_id`: every key leads with it (ADR-004), so they
      would merge into one key space.

    Two Tenants with a source of the same type in one warehouse only log a warning (`same_source_type_warnings`).
    """
    base_dir = tenants_dir or TENANTS_DIR
    known = frozenset(dashboard_warehouses() if warehouses is None else warehouses)
    problems: list[str] = []
    tenants: list[Tenant] = []
    for path in sorted(base_dir.glob("*.toml")):
        where = f"tenants/{path.name}"
        try:
            with path.open("rb") as handle:
                data = tomllib.load(handle)
        except tomllib.TOMLDecodeError as error:
            problems.append(f"{where} is not valid TOML: {error}")
            continue
        section = data.get("tenant")
        if not isinstance(section, dict):
            problems.append(f"{where} has no [tenant].")
            continue
        tenant_id = section.get("tenant_id")
        if not isinstance(tenant_id, int) or isinstance(tenant_id, bool) or tenant_id <= 0:
            problems.append(f"{where}: [tenant].tenant_id must be a positive integer, got {tenant_id!r}.")
            continue
        warehouse = section.get("warehouse")
        if not isinstance(warehouse, str) or not warehouse:
            problems.append(f'{where}: [tenant] has no warehouse; set warehouse = "<name>", any of {sorted(known)}.')
            continue
        if not WAREHOUSE_NAME.fullmatch(warehouse):
            problems.append(
                f"{where}: warehouse {warehouse!r} is not a warehouse name (lower case, digits and underscores)."
            )
            continue
        if warehouse not in known:
            problems.append(
                f"{where}: warehouse {warehouse!r} is unknown: the warehouses are the targets of the "
                f"`{WAREHOUSE_PROFILE}` profile in dbt/profiles.yml, {sorted(known)}."
            )
            continue
        sources = data.get("sources")
        datasets = {
            source: str(settings.get("dataset_name") or default_dataset_name(path.stem, source))
            for source, settings in (sources.items() if isinstance(sources, dict) else ())
            if isinstance(settings, dict)
        }
        data_source_ids = {
            source: settings["data_source_id"]
            for source, settings in (sources.items() if isinstance(sources, dict) else ())
            if isinstance(settings, dict)
            and isinstance(settings.get("data_source_id"), int)
            and not isinstance(settings.get("data_source_id"), bool)
        }
        tenants.append(Tenant(path.stem, tenant_id, warehouse, datasets, data_source_ids))

    by_id: dict[int, list[str]] = {}
    by_dataset: dict[tuple[str, str], list[str]] = {}
    by_data_source_id: dict[int, list[str]] = {}
    for tenant in tenants:
        by_id.setdefault(tenant.tenant_id, []).append(tenant.slug)
        for dataset in tenant.datasets.values():
            by_dataset.setdefault((tenant.warehouse, dataset), []).append(tenant.slug)
        for source, data_source_id in tenant.data_source_ids.items():
            by_data_source_id.setdefault(data_source_id, []).append(f"tenants/{tenant.slug}.toml [sources.{source}]")
    for tenant_id, slugs in sorted(by_id.items()):
        if len(slugs) > 1:
            problems.append(f"Tenant ID {tenant_id} is in more than one file: {', '.join(sorted(slugs))}.")
    for (warehouse, dataset), slugs in sorted(by_dataset.items()):
        if len(set(slugs)) > 1:
            problems.append(
                f"Tenants {', '.join(sorted(set(slugs)))} load into the same dataset, {dataset}, in warehouse "
                f"{warehouse}."
            )

    for data_source_id, users in sorted(by_data_source_id.items()):
        if len(users) > 1:
            problems.append(f"data_source_id {data_source_id} is used more than once: {', '.join(sorted(users))}.")

    if problems:
        raise TenantFileError("The Tenants' files are wrong, so nothing is loaded:\n- " + "\n- ".join(problems))
    return tuple(sorted(tenants, key=lambda tenant: tenant.tenant_id))


def same_source_type_warnings(tenants: Iterable[Tenant]) -> list[str]:
    """One line per warehouse and source type that more than one Tenant loads.

    The Dashboard's dbt project reads one raw schema per source type (`eios_raw_schema: raw_mk_eios` in
    dbt/dashboard/dbt_project.yml), so only one of those Tenants' rows reach the marts. Not solved yet
    (docs/plans/data-pipeline/README.md, "Follow-ups"); a warning keeps it in view. A type in DISCOVERED_SOURCE_TYPES
    (`genie`) gets none: its staging reads every Tenant's schema.
    """
    by_type: dict[tuple[str, str], list[Tenant]] = {}
    for tenant in tenants:
        for source in tenant.datasets:
            if source not in DISCOVERED_SOURCE_TYPES:
                by_type.setdefault((tenant.warehouse, source), []).append(tenant)
    return [
        f"Warehouse {warehouse}: Tenants {', '.join(f'{t.slug} ({t.datasets[source]})' for t in sharing)} each load "
        f"a {source} source, but the Dashboard's build reads one raw schema per source type, so only one of them "
        f"reaches the marts."
        for (warehouse, source), sharing in sorted(by_type.items())
        if len(sharing) > 1
    ]


def tenant_warehouse(tenant_slug: str, *, tenants_dir: Path | None = None) -> str:
    """The Tenant's warehouse name, after checking every Tenant's file (read_tenants)."""
    for tenant in read_tenants(tenants_dir):
        if tenant.slug == tenant_slug:
            return tenant.warehouse
    raise TenantFileError(f"Missing tenant config tenants/{tenant_slug}.toml")
