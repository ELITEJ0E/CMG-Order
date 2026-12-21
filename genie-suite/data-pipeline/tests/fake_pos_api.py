"""A fake of the POS's read API for the data pipeline (apps/pos `/api/pipeline/v1`) and its Keycloak token endpoint.

Standard library only: a ThreadingHTTPServer on 127.0.0.1, port chosen by the OS. Its documents start from the POS's
own example pages (apps/pos/resources/contracts/pipeline/examples/, read in place), and every page it serves is kept,
so a test can hold them to the POS's JSON Schemas. Not infra/fake-pos, which plays the POS to the CDP.

As the POS does, it numbers each outlet's changes from 1: writing an order or making a refund is the outlet's next
change, and an order carries the number of the change that last wrote it, so the orders and refunds after a cursor are
those with a higher number. Cursors are opaque (base64url of `v1:<resource>:<scope>:<position>`, as the POS makes
them) and bound to their resource and outlet. A cursor past the outlet's last change is 409 `cursor_ahead`.
"""

from __future__ import annotations

import base64
import copy
import json
import re
import threading
from collections.abc import Iterator
from dataclasses import dataclass, field
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any
from urllib.parse import parse_qs, urlsplit

CONTRACT_DIR = Path(__file__).resolve().parents[2] / "apps" / "pos" / "resources" / "contracts" / "pipeline"
EXAMPLES_DIR = CONTRACT_DIR / "examples"

API_PREFIX = "/api/pipeline/v1"
TOKEN_PATH = "/realms/genie/protocol/openid-connect/token"
CLIENT_ID = "data-pipeline"
CLIENT_SECRET = "test-data-pipeline-secret"
DEFAULT_LIMIT = 100
MAX_LIMIT = 500
LIST_KEYS = {"outlets": "outlet_id", "categories": "category_id", "items": "item_id"}
# A list starts after the nil UUID, as the POS's do.
FIRST_ID = "00000000-0000-0000-0000-000000000000"
UUID = r"[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}"


def example(resource: str) -> list[dict[str, Any]]:
    """The documents of the POS's example page of `resource`."""
    return json.loads((EXAMPLES_DIR / f"{resource}.json").read_text(encoding="utf-8"))[resource]


def encode_cursor(resource: str, scope: str, position: int | str) -> str:
    return base64.urlsafe_b64encode(f"v1:{resource}:{scope}:{position}".encode()).decode().rstrip("=")


def decode_cursor(cursor: str, resource: str, scope: str) -> str | None:
    """The cursor's position, or None when it is malformed or another resource's or outlet's."""
    try:
        text = base64.urlsafe_b64decode(cursor + "=" * (-len(cursor) % 4)).decode()
    except (ValueError, UnicodeDecodeError):
        return None
    parts = text.split(":", 3)
    if len(parts) != 4 or parts[:3] != ["v1", resource, scope]:
        return None
    return parts[3]


@dataclass
class FakeTenant:
    outlets: list[dict[str, Any]] = field(default_factory=list)
    categories: list[dict[str, Any]] = field(default_factory=list)
    items: list[dict[str, Any]] = field(default_factory=list)
    # Per outlet: each order by its ID, with the change that last wrote it; each refund with the change that made it.
    orders: dict[str, dict[str, tuple[int, dict[str, Any]]]] = field(default_factory=dict)
    refunds: dict[str, list[tuple[int, dict[str, Any]]]] = field(default_factory=dict)
    heads: dict[str, int] = field(default_factory=dict)

    def _next_change(self, outlet_id: str) -> int:
        self.heads[outlet_id] = self.heads.get(outlet_id, 0) + 1
        return self.heads[outlet_id]

    def write_order(self, document: dict[str, Any]) -> int:
        """The order as its outlet's next change (a sale, or a later write of it). Returns the change's number."""
        outlet_id = document["outlet_id"]
        change = self._next_change(outlet_id)
        self.orders.setdefault(outlet_id, {})[document["pos_order_id"]] = (change, copy.deepcopy(document))
        return change

    def make_refund(self, document: dict[str, Any]) -> int:
        outlet_id = document["outlet_id"]
        change = self._next_change(outlet_id)
        self.refunds.setdefault(outlet_id, []).append((change, copy.deepcopy(document)))
        return change

    def restore(self, outlet_id: str, head: int) -> None:
        """As after the POS's database is restored to when the outlet's last change was `head`."""
        self.heads[outlet_id] = head
        self.orders[outlet_id] = {key: entry for key, entry in self.orders.get(outlet_id, {}).items() if entry[0] <= head}
        self.refunds[outlet_id] = [entry for entry in self.refunds.get(outlet_id, []) if entry[0] <= head]

    def changes(self, resource: str, outlet_id: str) -> list[tuple[int, dict[str, Any]]]:
        entries = self.orders.get(outlet_id, {}).values() if resource == "orders" else self.refunds.get(outlet_id, [])
        return sorted(entries, key=lambda entry: entry[0])


@dataclass(frozen=True)
class Recorded:
    method: str
    path: str
    query: dict[str, str]
    headers: dict[str, str]
    form: dict[str, str]
    status: int


@dataclass
class Failure:
    path: re.Pattern[str]
    status: int
    times: int | None
    code: str


class FakePosApi:
    def __init__(self) -> None:
        self.tenants: dict[int, FakeTenant] = {}
        self.requests: list[Recorded] = []
        # (resource, page body) of every 200 the API answered.
        self.served: list[tuple[str, dict[str, Any]]] = []
        self.tokens: set[str] = set()
        self._failures: list[Failure] = []
        self._lock = threading.Lock()
        self._server = ThreadingHTTPServer(("127.0.0.1", 0), self._handler())
        self._thread = threading.Thread(target=self._server.serve_forever, daemon=True)

    # --- Running -------------------------------------------------------------------------------------------------

    def __enter__(self) -> FakePosApi:
        self._thread.start()
        return self

    def __exit__(self, *args: object) -> None:
        self._server.shutdown()
        self._server.server_close()

    @property
    def origin(self) -> str:
        host, port = self._server.server_address[:2]
        return f"http://{host}:{port}"

    @property
    def base_url(self) -> str:
        return self.origin + API_PREFIX

    @property
    def token_url(self) -> str:
        return self.origin + TOKEN_PATH

    # --- Arranging -----------------------------------------------------------------------------------------------

    def tenant(self, tenant_id: int) -> FakeTenant:
        return self.tenants.setdefault(tenant_id, FakeTenant())

    def seed_examples(self, tenant_id: int) -> FakeTenant:
        """The Tenant with the POS's example pages: its outlets, menu, orders and refunds, in the pages' order."""
        tenant = self.tenant(tenant_id)
        tenant.outlets.extend(example("outlets"))
        tenant.categories.extend(example("categories"))
        tenant.items.extend(example("items"))
        for order in example("orders"):
            tenant.write_order(order)
        for refund in example("refunds"):
            tenant.make_refund(refund)
        return tenant

    def fail(self, path: str, status: int, *, times: int | None = 1, code: str | None = None) -> None:
        """Answer `status` to the next `times` requests (None: every one) whose path, under the API, matches `path`
        (a regex, matched in full)."""
        default_code = {409: "cursor_ahead", 429: "too_many_requests", 503: "service_unavailable"}
        self._failures.append(Failure(re.compile(path), status, times, code or default_code.get(status, "server_error")))

    def clear_failures(self) -> None:
        self._failures.clear()

    # --- Reading what happened -----------------------------------------------------------------------------------

    def api_requests(self, path: str | None = None, since: int = 0) -> list[Recorded]:
        """The requests to the API (not the token endpoint) from the `since`-th request on, those whose path under the
        API matches `path` in full if given."""
        return [
            request for request in self.requests[since:]
            if request.path.startswith(API_PREFIX + "/")
            and (path is None or re.fullmatch(path, request.path.removeprefix(API_PREFIX + "/")))
        ]

    def token_requests(self) -> list[Recorded]:
        return [request for request in self.requests if request.path == TOKEN_PATH]

    def served_documents(self) -> Iterator[tuple[str, dict[str, Any]]]:
        for resource, body in self.served:
            for document in body[resource]:
                yield resource, document

    # --- Answering -----------------------------------------------------------------------------------------------

    def _handler(self) -> type[BaseHTTPRequestHandler]:
        api = self

        class Handler(BaseHTTPRequestHandler):
            def log_message(self, format: str, *args: Any) -> None:
                return None

            def do_GET(self) -> None:
                api._answer(self, "GET")

            def do_POST(self) -> None:
                api._answer(self, "POST")

        return Handler

    def _answer(self, handler: BaseHTTPRequestHandler, method: str) -> None:
        url = urlsplit(handler.path)
        query = {key: values[-1] for key, values in parse_qs(url.query).items()}
        form: dict[str, str] = {}
        if method == "POST":
            length = int(handler.headers.get("Content-Length") or 0)
            form = {key: values[-1] for key, values in parse_qs(handler.rfile.read(length).decode()).items()}
        with self._lock:
            status, body, headers = self._route(method, url.path, query, dict(handler.headers), form)
            self.requests.append(Recorded(method, url.path, query, dict(handler.headers), form, status))
        payload = json.dumps(body).encode()
        handler.send_response(status)
        content_type = "application/json" if status < 400 or url.path == TOKEN_PATH else "application/problem+json"
        handler.send_header("Content-Type", content_type)
        handler.send_header("Content-Length", str(len(payload)))
        for name, value in headers.items():
            handler.send_header(name, value)
        handler.end_headers()
        handler.wfile.write(payload)

    def _route(
        self, method: str, path: str, query: dict[str, str], headers: dict[str, str], form: dict[str, str]
    ) -> tuple[int, dict[str, Any], dict[str, str]]:
        if path == TOKEN_PATH:
            return self._token(method, form)
        if not path.startswith(API_PREFIX + "/"):
            return self._problem(404, "not_found", "No such route.")
        route = path.removeprefix(API_PREFIX + "/")

        for failure in self._failures:
            if failure.times != 0 and failure.path.fullmatch(route):
                if failure.times is not None:
                    failure.times -= 1
                extra = {"Retry-After": "0"} if failure.status == 429 else {}
                return (*self._problem(failure.status, failure.code, f"The fake answers {failure.status}.")[:2], extra)

        if method != "GET":
            return self._problem(405, "method_not_allowed", "Every route is a GET.")
        authorization = headers.get("Authorization", "")
        if not authorization.startswith("Bearer ") or authorization.removeprefix("Bearer ") not in self.tokens:
            return self._problem(401, "invalid_token", "No valid service token.")
        tenant_header = headers.get("Genie-Tenant-Id", "")
        if not re.fullmatch(r"[1-9][0-9]{0,17}", tenant_header):
            return self._problem(400, "invalid_request", "Genie-Tenant-Id must name the Tenant.")
        tenant = self.tenants.get(int(tenant_header))
        if tenant is None:
            return self._problem(403, "pos_not_entitled", "The Tenant has no POS.")

        try:
            limit = int(query.get("limit", DEFAULT_LIMIT))
        except ValueError:
            limit = 0
        if not 1 <= limit <= MAX_LIMIT:
            return self._problem(422, "validation_failed", "limit must be 1 to 500.")
        cursor = query.get("cursor")

        if route in LIST_KEYS:
            return self._list(tenant, route, cursor, limit)
        match = re.fullmatch(rf"outlets/({UUID})/(orders|refunds)", route)
        if match is None:
            return self._problem(404, "not_found", "No such route.")
        outlet_id, resource = match.groups()
        if outlet_id not in {outlet["outlet_id"] for outlet in tenant.outlets}:
            return self._problem(404, "not_found", "No such outlet.")
        return self._changes(tenant, resource, outlet_id, cursor, limit)

    def _token(self, method: str, form: dict[str, str]) -> tuple[int, dict[str, Any], dict[str, str]]:
        if method != "POST" or form.get("grant_type") != "client_credentials":
            return 400, {"error": "unsupported_grant_type"}, {}
        if (form.get("client_id"), form.get("client_secret")) != (CLIENT_ID, CLIENT_SECRET):
            return 401, {"error": "invalid_client", "error_description": "Invalid client credentials"}, {}
        token = f"fake-token-{len(self.tokens) + 1}"
        self.tokens.add(token)
        return 200, {"access_token": token, "expires_in": 3600, "token_type": "Bearer"}, {}

    def _list(
        self, tenant: FakeTenant, resource: str, cursor: str | None, limit: int
    ) -> tuple[int, dict[str, Any], dict[str, str]]:
        key = LIST_KEYS[resource]
        after = FIRST_ID
        if cursor is not None:
            position = decode_cursor(cursor, resource, "-")
            if position is None:
                return self._problem(422, "invalid_cursor", "The cursor is not one of this list's.")
            after = position
        rows = sorted((row for row in getattr(tenant, resource) if row[key] > after), key=lambda row: row[key])
        page, has_more = rows[:limit], len(rows) > limit
        next_cursor = encode_cursor(resource, "-", page[-1][key] if page else after)
        return self._page(resource, copy.deepcopy(page), next_cursor, has_more)

    def _changes(
        self, tenant: FakeTenant, resource: str, outlet_id: str, cursor: str | None, limit: int
    ) -> tuple[int, dict[str, Any], dict[str, str]]:
        after = 0
        if cursor is not None:
            position = decode_cursor(cursor, resource, outlet_id)
            if position is None or not position.isdigit():
                return self._problem(422, "invalid_cursor", "The cursor is not one of this outlet's.")
            after = int(position)
            if after > tenant.heads.get(outlet_id, 0):
                return self._problem(409, "cursor_ahead", "The cursor is past the outlet's last change.")
        entries = [entry for entry in tenant.changes(resource, outlet_id) if entry[0] > after]
        page, has_more = entries[:limit], len(entries) > limit
        next_cursor = encode_cursor(resource, outlet_id, page[-1][0] if page else after)
        return self._page(resource, [copy.deepcopy(document) for _, document in page], next_cursor, has_more)

    def _page(
        self, resource: str, documents: list[dict[str, Any]], cursor: str, has_more: bool
    ) -> tuple[int, dict[str, Any], dict[str, str]]:
        body = {resource: documents, "cursor": cursor, "has_more": has_more}
        self.served.append((resource, copy.deepcopy(body)))
        return 200, body, {}

    @staticmethod
    def _problem(status: int, code: str, detail: str) -> tuple[int, dict[str, Any], dict[str, str]]:
        titles = {400: "Bad Request", 401: "Unauthorized", 403: "Forbidden", 404: "Not Found", 405: "Method Not Allowed",
                  409: "Conflict", 422: "Unprocessable Content", 429: "Too Many Requests", 500: "Internal Server Error",
                  503: "Service Unavailable"}
        body = {
            "type": "about:blank",
            "title": titles.get(status, "Error"),
            "status": status,
            "detail": detail,
            "code": code,
            "request_id": "00000000-0000-4000-8000-000000000000",
        }
        return status, body, {}
