"""The POS's read API for the data pipeline: `/api/pipeline/v1` of apps/pos, its settings, sign-in and pages.

The contract is apps/pos/resources/contracts/pipeline/ (its README, `openapi.json` and one JSON Schema per document).
The POS is one service for every Tenant, read by one Keycloak client, `data-pipeline` (ADR-044), so its settings are
global, not per Tenant, and each request names its Tenant in `Genie-Tenant-Id`:

    # .dlt/config.toml (or SOURCES__GENIE__POS__BASE_URL, SOURCES__GENIE__POS__TOKEN_URL)
    [sources.genie.pos]
    base_url = "http://localhost:8004/api/pipeline/v1"
    token_url = "http://localhost:8180/realms/genie/protocol/openid-connect/token"

    # .dlt/secrets.toml (or SOURCES__GENIE__POS__CLIENT_ID, SOURCES__GENIE__POS__CLIENT_SECRET)
    [sources.genie.pos]
    client_id = "data-pipeline"
    client_secret = "..."

Requests are retried on 429, 5xx and connection errors by dlt's client (`[runtime] request_max_attempts`,
`request_backoff_factor`; a 429's `Retry-After` is respected). A 409 `cursor_ahead` raises CursorAhead, for the caller to
read that outlet again from the start; any other error fails the load with the POS's problem `code` and `detail`.
"""

from __future__ import annotations

import uuid
from collections.abc import Iterator
from dataclasses import dataclass, field
from typing import Any

import dlt
from dlt.common.configuration import resolve_configuration
from dlt.common.configuration.specs import RuntimeConfiguration
from dlt.sources.helpers.requests.retry import Client
from dlt.sources.helpers.rest_client import RESTClient
from dlt.sources.helpers.rest_client.auth import OAuth2ClientCredentials
from requests import Response

SETTINGS_SECTION = "sources.genie.pos"

# The most the API serves in one page (its `limit` is 1 to 500).
PAGE_LIMIT = 500

# A token is renewed this long before Keycloak says it expires, so no request carries one that lapses on the way.
TOKEN_RENEWAL_MARGIN_SECONDS = 30

TENANT_HEADER = "Genie-Tenant-Id"
REQUEST_ID_HEADER = "Genie-Request-Id"


@dataclass(frozen=True)
class PosApiSettings:
    base_url: str
    token_url: str
    client_id: str
    client_secret: str = field(repr=False)

    @classmethod
    def resolve(cls) -> PosApiSettings:
        """The settings from dlt's config and secrets. Raises ValueError naming every key that is missing or empty."""
        values = {
            "base_url": dlt.config.get(f"{SETTINGS_SECTION}.base_url"),
            "token_url": dlt.config.get(f"{SETTINGS_SECTION}.token_url"),
            "client_id": dlt.secrets.get(f"{SETTINGS_SECTION}.client_id"),
            "client_secret": dlt.secrets.get(f"{SETTINGS_SECTION}.client_secret"),
        }
        missing = [f"{SETTINGS_SECTION}.{name}" for name, value in values.items() if not value]
        if missing:
            raise ValueError(
                f"Reading the POS needs {', '.join(missing)}: base_url and token_url in .dlt/config.toml, client_id "
                "and client_secret in .dlt/secrets.toml, or each as SOURCES__GENIE__POS__<NAME> in the environment."
            )
        return cls(**{name: str(value) for name, value in values.items()})


class CursorAhead(Exception):
    """The POS answered 409 `cursor_ahead`: the cursor is past the outlet's last change, as after a restore."""


class PosApiError(Exception):
    """The POS refused a request, or kept failing it after the retries."""


@dataclass(frozen=True)
class PosPage:
    documents: list[dict[str, Any]]
    # The position after the page's last document, or the one sent when the page is empty: send it next time.
    cursor: str


class _ServiceToken(OAuth2ClientCredentials):
    """The client credentials grant, renewing the token a little before it expires."""

    def parse_expiration_in_seconds(self, response_json: Any) -> int:
        return max(0, super().parse_expiration_in_seconds(response_json) - TOKEN_RENEWAL_MARGIN_SECONDS)


def _session() -> Any:
    """dlt's retrying session, with `[runtime]`'s request settings, answering every status to the caller."""
    client = Client(raise_for_status=False)
    client.update_from_config(resolve_configuration(RuntimeConfiguration()))
    return client.session


def pos_client(settings: PosApiSettings, tenant_id: int) -> RESTClient:
    """A client of the POS's pipeline API for one Tenant, signed in as the settings' client."""
    session = _session()
    auth = _ServiceToken(
        access_token_url=settings.token_url,
        client_id=settings.client_id,
        client_secret=settings.client_secret,
        session=session,
    )
    return RESTClient(
        base_url=settings.base_url,
        headers={TENANT_HEADER: str(tenant_id), "Accept": "application/json"},
        auth=auth,
        session=session,
    )


def _problem(response: Response) -> dict[str, Any]:
    try:
        body = response.json()
    except ValueError:
        return {}
    return body if isinstance(body, dict) else {}


def pages(client: RESTClient, path: str, cursor: str | None = None, limit: int = PAGE_LIMIT) -> Iterator[PosPage]:
    """Each page of `path` (`outlets`, `outlets/<id>/orders`, …) after `cursor` (none: from the start), until the POS
    says there is no more. The documents are under the path's last segment, as the API names them."""
    resource = path.rstrip("/").rsplit("/", 1)[-1]
    while True:
        params: dict[str, Any] = {"limit": limit}
        if cursor is not None:
            params["cursor"] = cursor
        response = client.get(path, params=params, headers={REQUEST_ID_HEADER: str(uuid.uuid4())})
        if not response.ok:
            problem = _problem(response)
            if response.status_code == 409 and problem.get("code") == "cursor_ahead" and cursor is not None:
                raise CursorAhead(f"GET {path}: {problem.get('detail', 'the cursor is past the last change')}")
            raise PosApiError(
                f"The POS answered {response.status_code} {problem.get('code', response.reason)} to GET {path}: "
                f"{problem.get('detail', response.text[:200])} (request {response.request.headers.get(REQUEST_ID_HEADER)})"
            )
        body = response.json()
        page = PosPage(documents=body[resource], cursor=body["cursor"])
        yield page
        if not body["has_more"]:
            return
        cursor = page.cursor
