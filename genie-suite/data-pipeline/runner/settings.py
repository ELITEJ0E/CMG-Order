"""The runner's settings, from the environment (and data-pipeline/.env in dev, which the environment overrides).

The runner signs in to each warehouse's queue with that warehouse's dbt target (runner/warehouses.py), so it has no
login settings of its own.

| Variable                    | Default             | Meaning                                                          |
|-----------------------------|---------------------|------------------------------------------------------------------|
| `PIPELINE_PRODUCTS`         | (required)          | The installed products: `dashboard`, `cdp` or both, by commas    |
| `PIPELINE_TENANTS`          | every tenants/*.toml| The installed Tenants' IDs, by commas                            |
|                             |                     | (each file names its warehouse; every file is checked at start)  |
| `PIPELINE_NIGHTLY_AT`       | (off)               | When the nightly is queued, `HH:MM` in `PIPELINE_TIMEZONE`       |
| `PIPELINE_REBUILD_ON_DEPLOY`| (none)              | The installed products whose build a start queues when their     |
|                             |                     | fingerprint changed, by commas (runner/deploy.py)                |
| `PIPELINE_TIMEZONE`         | `Asia/Kuala_Lumpur` |                                                                  |
| `PIPELINE_TIMEOUTS`         | 1800 s each         | A run's limit per kind, as `kind=seconds,...`                    |
| `PIPELINE_MAX_WAIT_SECONDS` | `21600`             | How long a run may wait in the queue before it is given up       |
| `PIPELINE_POLL_SECONDS`     | `5`                 | How often an idle runner looks for work                          |
| `PIPELINE_HEARTBEAT_SECONDS`| `10`                | How often the runner touches a running run's heartbeat           |
| `PIPELINE_STALE_SECONDS`    | `120`               | A running run whose heartbeat is older is failed (a crash)       |
"""

from __future__ import annotations

import os
from collections.abc import Mapping
from dataclasses import dataclass, field
from datetime import time
from pathlib import Path
from zoneinfo import ZoneInfo

from ingestion.tenant_config import TenantFileError
from runner.work import KINDS, PRODUCTS, installed_tenant_ids
from sync.transform import load_env_file

# Dev settings (data-pipeline/.env.example); a variable already set wins, and a deployment sets them all.
ENV_FILE = Path(__file__).resolve().parent.parent / ".env"

DEFAULT_TIMEOUT_SECONDS = 1800


class SettingsError(ValueError):
    pass


@dataclass(frozen=True)
class Settings:
    products: frozenset[str]
    tenants: frozenset[int]
    nightly_at: time | None = None
    rebuild_on_deploy: frozenset[str] = frozenset()
    timezone: ZoneInfo = field(default_factory=lambda: ZoneInfo("Asia/Kuala_Lumpur"))
    timeouts: Mapping[str, int] = field(default_factory=dict)
    max_wait_seconds: int = 21600
    poll_seconds: float = 5.0
    heartbeat_seconds: float = 10.0
    stale_seconds: int = 120

    def timeout_for(self, kind: str) -> int:
        return int(self.timeouts.get(kind, DEFAULT_TIMEOUT_SECONDS))


def load_env(path: Path = ENV_FILE) -> None:
    load_env_file(path)


def _items(value: str | None) -> list[str]:
    return [item.strip() for item in (value or "").split(",") if item.strip()]


def parse_products(value: str | None) -> frozenset[str]:
    products = frozenset(_items(value))
    if not products:
        raise SettingsError(f"Set PIPELINE_PRODUCTS to the installed products, any of {', '.join(PRODUCTS)}.")
    unknown = sorted(products - set(PRODUCTS))
    if unknown:
        raise SettingsError(f"PIPELINE_PRODUCTS names unknown products {unknown}; expected any of {list(PRODUCTS)}.")
    return products


def parse_tenants(value: str | None) -> frozenset[int]:
    try:
        known = installed_tenant_ids()
    except TenantFileError as error:
        raise SettingsError(str(error)) from error
    if not _items(value):
        return frozenset(known)
    try:
        tenants = frozenset(int(item) for item in _items(value))
    except ValueError as error:
        raise SettingsError(f"PIPELINE_TENANTS must be Tenant IDs separated by commas: {error}") from error
    unknown = sorted(tenants - set(known))
    if unknown:
        raise SettingsError(f"PIPELINE_TENANTS names Tenants with no tenants/*.toml: {unknown}.")
    return tenants


def parse_rebuild_on_deploy(value: str | None, products: frozenset[str]) -> frozenset[str]:
    rebuild = frozenset(_items(value))
    not_installed = sorted(rebuild - products)
    if not_installed:
        raise SettingsError(
            f"PIPELINE_REBUILD_ON_DEPLOY names products not installed (PIPELINE_PRODUCTS): {not_installed}."
        )
    return rebuild


def parse_nightly_at(value: str | None) -> time | None:
    if not (value or "").strip():
        return None
    try:
        return time.fromisoformat(value.strip())
    except ValueError as error:
        raise SettingsError(f"PIPELINE_NIGHTLY_AT must be HH:MM, got {value!r}.") from error


def parse_timeouts(value: str | None) -> dict[str, int]:
    kinds = {kind for _, kind in KINDS}
    timeouts: dict[str, int] = {}
    for item in _items(value):
        kind, separator, seconds = item.partition("=")
        if not separator or kind.strip() not in kinds or not seconds.strip().isdigit():
            raise SettingsError(f"PIPELINE_TIMEOUTS takes kind=seconds for kinds {sorted(kinds)}, got {item!r}.")
        timeouts[kind.strip()] = int(seconds)
    return timeouts


def from_env(env: Mapping[str, str] | None = None) -> Settings:
    env = os.environ if env is None else env
    products = parse_products(env.get("PIPELINE_PRODUCTS"))
    return Settings(
        products=products,
        tenants=parse_tenants(env.get("PIPELINE_TENANTS")),
        nightly_at=parse_nightly_at(env.get("PIPELINE_NIGHTLY_AT")),
        rebuild_on_deploy=parse_rebuild_on_deploy(env.get("PIPELINE_REBUILD_ON_DEPLOY"), products),
        timezone=ZoneInfo(env.get("PIPELINE_TIMEZONE") or "Asia/Kuala_Lumpur"),
        timeouts=parse_timeouts(env.get("PIPELINE_TIMEOUTS")),
        max_wait_seconds=int(env.get("PIPELINE_MAX_WAIT_SECONDS") or 21600),
        poll_seconds=float(env.get("PIPELINE_POLL_SECONDS") or 5),
        heartbeat_seconds=float(env.get("PIPELINE_HEARTBEAT_SECONDS") or 10),
        stale_seconds=int(env.get("PIPELINE_STALE_SECONDS") or 120),
    )
