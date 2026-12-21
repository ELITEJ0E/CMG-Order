from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Iterator

import dlt
import pendulum
from dlt.extract import DltResource
from dlt.sources.rest_api import RESTAPIConfig, rest_api_resources

from ingestion.lineage import configure_resource
from ingestion.points_event_id import (
    POINTS_EVENT_ID_COLUMN,
    make_points_event_id_mapper,
)
from ingestion.source_document import configure_source_document_resource
from ingestion.tenant_config import TenantSourceConfig, get_setting

LOYALTY_POINTS_REPORT = "loyalty_points_report"


@dataclass(frozen=True)
class MpApiResourceConfig:
    resource_name: str
    endpoint_path: str
    primary_key: tuple[str, ...]
    incremental_cursor: str | None = None
    incremental_param: str = "updated_since"
    data_selector: str | None = "data"


MP_API_RESOURCE_CONFIGS: tuple[MpApiResourceConfig, ...] = (
    MpApiResourceConfig(
        resource_name="loyalty_member_list",
        endpoint_path="loyalty_member_list",
        primary_key=("accountId",),
        incremental_cursor=None,
        data_selector=None,
    ),
    MpApiResourceConfig(
        resource_name=LOYALTY_POINTS_REPORT,
        endpoint_path="loyalty/points_report",
        primary_key=(POINTS_EVENT_ID_COLUMN,),
        incremental_cursor=None,
        data_selector=None,
    ),
)

DEFAULT_PAGE_SIZE = 10
DEFAULT_PAGINATOR_TYPE = "single_page"


def _config_int(key: str, default: int) -> int:
    value = dlt.config.get(key)
    if value is None:
        return default
    return int(value)


def _config_str(key: str, default: str | None = None) -> str | None:
    value = dlt.config.get(key)
    if value is None:
        return default
    return str(value)


def incremental_initial_value(
    lookback_days: int,
    *,
    incremental_start_date: pendulum.Date | None = None,
) -> str:
    if incremental_start_date is not None:
        return incremental_start_date.isoformat()
    return (
        pendulum.today("UTC")
        .subtract(days=lookback_days)
        .start_of("day")
        .to_iso8601_string()
    )


def build_resource_spec(
    resource_config: MpApiResourceConfig,
    *,
    lookback_days: int,
    incremental_start_date: pendulum.Date | None = None,
    endpoint_params: dict[str, Any] | None = None,
) -> dict[str, Any]:
    endpoint: dict[str, Any] = {
        "path": resource_config.endpoint_path,
        "params": dict(endpoint_params or {}),
    }
    if resource_config.data_selector:
        endpoint["data_selector"] = resource_config.data_selector

    spec: dict[str, Any] = {
        "name": resource_config.resource_name,
        "primary_key": list(resource_config.primary_key),
        "write_disposition": "merge",
        "endpoint": endpoint,
    }

    if resource_config.incremental_cursor is not None:
        endpoint["params"][resource_config.incremental_param] = (
            "{incremental.start_value}"
        )
        endpoint["incremental"] = {
            "cursor_path": resource_config.incremental_cursor,
            "initial_value": incremental_initial_value(
                lookback_days,
                incremental_start_date=incremental_start_date,
            ),
        }

    return spec


def resolve_endpoint_params(
    *,
    tenant_source: TenantSourceConfig | None = None,
) -> dict[str, Any]:
    if tenant_source is not None:
        page_size = get_setting(
            tenant_source, "client", "params", "page_size", default=DEFAULT_PAGE_SIZE
        )
        store_name = get_setting(tenant_source, "client", "params", "store_name")
    else:
        page_size = _config_int(
            "sources.mp_api.client.params.page_size", DEFAULT_PAGE_SIZE
        )
        store_name = _config_str("sources.mp_api.client.params.store_name")

    params: dict[str, Any] = {"PageSize": int(page_size)}
    if store_name:
        params["StoreBrand"] = str(store_name)
    return params


def resolve_client_config(
    *,
    tenant_source: TenantSourceConfig | None = None,
) -> dict[str, Any]:
    secret_base = (
        tenant_source.secret_base_path
        if tenant_source is not None
        else "sources.mp_api"
    )
    base_url_key = f"{secret_base}.loyalty.credentials.base_url"
    base_url = dlt.secrets.get(base_url_key)
    if not base_url:
        raise ValueError(
            f"Missing secret {base_url_key} "
            "(JSON API base URL for the marketplace source)."
        )

    client: dict[str, Any] = {"base_url": str(base_url)}

    if tenant_source is not None:
        paginator_type = get_setting(
            tenant_source,
            "client",
            "paginator",
            "type",
            default=DEFAULT_PAGINATOR_TYPE,
        )
    else:
        paginator_type = _config_str(
            "sources.mp_api.client.paginator.type", DEFAULT_PAGINATOR_TYPE
        )
    if paginator_type:
        client["paginator"] = {"type": paginator_type}

    token = dlt.secrets.get(f"{secret_base}.client.auth.token")
    if token:
        client["auth"] = {"type": "bearer", "token": token}

    api_key = dlt.secrets.get(f"{secret_base}.client.auth.api_key")
    if api_key:
        if tenant_source is not None:
            location = get_setting(
                tenant_source, "client", "auth", "location", default="header"
            )
            name = get_setting(
                tenant_source, "client", "auth", "name", default="X-API-Key"
            )
        else:
            location = _config_str("sources.mp_api.client.auth.location", "header")
            name = _config_str("sources.mp_api.client.auth.name", "X-API-Key")
        client["auth"] = {
            "type": "api_key",
            "api_key": api_key,
            "location": location,
            "name": name,
        }

    return client


def build_rest_api_config(
    *,
    lookback_days: int,
    incremental_start_date: pendulum.Date | None = None,
    tenant_source: TenantSourceConfig | None = None,
) -> RESTAPIConfig:
    endpoint_params = resolve_endpoint_params(tenant_source=tenant_source)
    return {
        "client": resolve_client_config(tenant_source=tenant_source),
        "resources": [
            build_resource_spec(
                resource_config,
                lookback_days=lookback_days,
                incremental_start_date=incremental_start_date,
                endpoint_params=endpoint_params,
            )
            for resource_config in MP_API_RESOURCE_CONFIGS
        ],
    }


def build_mp_api_source(
    tenant_id: int,
    data_source_id: int,
    *,
    lookback_days: int = 7,
    incremental_start_date: pendulum.Date | None = None,
    ingested_at: pendulum.DateTime | None = None,
    tenant_source: TenantSourceConfig | None = None,
) -> Any:
    run_ingested_at = ingested_at or pendulum.now("UTC")
    rest_config = build_rest_api_config(
        lookback_days=lookback_days,
        incremental_start_date=incremental_start_date,
        tenant_source=tenant_source,
    )

    @dlt.source(name="mp_api")
    def mp_api() -> Iterator[DltResource]:
        for resource_config, resource in zip(
            MP_API_RESOURCE_CONFIGS,
            rest_api_resources(rest_config),
            strict=True,
        ):
            if resource_config.resource_name == LOYALTY_POINTS_REPORT:
                resource = resource.add_map(make_points_event_id_mapper())
            yield configure_resource(
                configure_source_document_resource(
                    resource,
                    document_key=resource_config.primary_key[0],
                ),
                tenant_id=tenant_id,
                data_source_id=data_source_id,
                ingested_at=run_ingested_at,
            )

    return mp_api()
