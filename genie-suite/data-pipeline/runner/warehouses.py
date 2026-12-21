"""The warehouses the runner serves, where each Tenant's data lives, and how the runner signs in to each one's queue.

| Product     | Its warehouses                                                                              |
|-------------|---------------------------------------------------------------------------------------------|
| `dashboard` | those the installed Tenants' files name (`warehouse = "pool_1"` in tenants/<slug>.toml)     |
| `cdp`       | `cdp_warehouse`, its one shared warehouse (sync/cdp.py)                                     |

Placement is the Tenants' files and nothing else: the runner reads them at its start (checking every one,
ingestion/tenant_config.py), and the Dashboard reads the same files to choose a Tenant's warehouse. Each warehouse holds
its own run queue, schema `pipeline` (runner/db.py), so a run's warehouse is the database it is queued in.

The runner signs in to a warehouse as its product's transform login (`dashboard_transform`, `cdp_transform`), which
owns the queue there as it owns the schemas dbt builds: with the credentials of the warehouse's dbt target, the one
place they already are (dbt/profiles.yml, a target per warehouse; DBT_<NAME>_* in the environment, else dbt/.env).
There is no login of the pipeline's own (ADR-044). The profile is read here without dbt, which the runner never
imports: each field is rendered as dbt renders it, with `env_var`.
"""

from __future__ import annotations

import logging
import os
from collections.abc import Collection, Mapping
from dataclasses import dataclass
from pathlib import Path
from typing import Any

import yaml
from jinja2.sandbox import SandboxedEnvironment

from ingestion.tenant_config import read_tenants, same_source_type_warnings
from sync.cdp import WAREHOUSE as CDP_WAREHOUSE
from sync.transform import DBT_DIR, read_env_file

logger = logging.getLogger(__name__)

PROFILES_FILE = DBT_DIR / "profiles.yml"
DBT_ENV_FILE = DBT_DIR / ".env"


class UnknownWarehouse(ValueError):
    """A warehouse the runner serves that it can't sign in to: no dbt target of that name, or one missing a setting."""


@dataclass(frozen=True)
class Warehouse:
    name: str
    # The product whose runs it queues, and whose dbt profile has its target: `dashboard` or `cdp`.
    product: str


@dataclass(frozen=True)
class Database:
    """Where to connect, and as whom."""

    host: str
    port: int
    dbname: str
    user: str
    password: str | None = None

    def connect_kwargs(self) -> dict[str, object]:
        kwargs: dict[str, object] = {"host": self.host, "port": self.port, "dbname": self.dbname, "user": self.user}
        if self.password:
            kwargs["password"] = self.password
        return kwargs


def read_placements() -> dict[int, str]:
    """Each Tenant's warehouse by Tenant ID, from every Tenant's file, checked (TenantFileError when any is wrong), with
    a warning for each source type that more than one Tenant loads into one warehouse (not solved yet)."""
    tenants = read_tenants()
    for warning in same_source_type_warnings(tenants):
        logger.warning("%s", warning)
    return {tenant.tenant_id: tenant.warehouse for tenant in tenants}


def named(name: str) -> Warehouse:
    """A warehouse by its name: the CDP's one, else one of the Dashboard's."""
    return Warehouse(name, "cdp" if name == CDP_WAREHOUSE else "dashboard")


def served(products: Collection[str], tenants: Collection[int], placements: Mapping[int, str]) -> tuple[Warehouse, ...]:
    """The warehouses an install serves, in name order: the Dashboard's that hold an installed Tenant, and the CDP's."""
    warehouses = []
    if "dashboard" in products:
        names = {placements[tenant_id] for tenant_id in tenants if tenant_id in placements}
        warehouses += [named(name) for name in names]
    if "cdp" in products:
        warehouses.append(named(CDP_WAREHOUSE))
    return tuple(sorted(warehouses, key=lambda warehouse: warehouse.name))


def credentials(
    warehouse: Warehouse,
    env: Mapping[str, str] | None = None,
    profiles: Path = PROFILES_FILE,
    env_file: Path = DBT_ENV_FILE,
) -> Database:
    """The warehouse's database, signed in as its transform: its target in its product's dbt profile, rendered with the
    environment (then dbt/.env, as dbt reads it, sync/transform.py)."""
    values = {**read_env_file(env_file), **(os.environ if env is None else env)}
    with profiles.open() as handle:
        target = (yaml.safe_load(handle) or {}).get(warehouse.product, {}).get("outputs", {}).get(warehouse.name)
    if not isinstance(target, dict):
        raise UnknownWarehouse(
            f"Warehouse {warehouse.name} has no target in dbt profile {warehouse.product} (dbt/profiles.yml)."
        )

    def env_var(name: str, default: str | None = None) -> str:
        if name in values:
            return values[name]
        if default is None:
            raise UnknownWarehouse(f"Warehouse {warehouse.name}'s dbt target needs {name}, which is not set.")
        return default

    renderer = SandboxedEnvironment()

    def field(key: str) -> Any:
        value = target.get(key)
        return renderer.from_string(value).render(env_var=env_var) if isinstance(value, str) else value

    host, dbname, user = field("host"), field("dbname"), field("user")
    if not host or not dbname or not user:
        raise UnknownWarehouse(f"Warehouse {warehouse.name}'s dbt target has no host, dbname or user.")
    return Database(str(host), int(field("port") or 5432), str(dbname), str(user), field("password") or None)
