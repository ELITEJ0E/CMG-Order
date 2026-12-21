"""Adds the dev realm's clients, and its Tenants' entitlements, that a running Keycloak does not have yet.

Keycloak imports realm-genie.json only when the realm does not exist, so a client added to the file later never reaches
a Keycloak whose data survived (it lives in Postgres). This script creates each client in the file that the realm is
missing, together with its service account's client roles. Of a client that exists, it only adds the file's redirect
URIs, web origins and attributes it lacks (the CDP's UI tests sign in to their own server, the CDP's API docs page
fetches service tokens from the browser, and the dev service clients' tokens last an hour); it changes nothing else,
and keeps an attribute already set. Of an Organization that exists (found by its tenant_id), it only adds the
entitlements in the file that it lacks (Hungry House's `pos`, for the POS); it never removes one, and never creates an
Organization: a re-import does. Safe to re-run; bin/setup runs it.
Uses only the standard library.

    python3 infra/keycloak/ensure_clients.py
"""

from __future__ import annotations

import json
import os
import pathlib
import sys
import urllib.error
import urllib.parse
import urllib.request

KEYCLOAK = os.environ.get("KEYCLOAK_URL", "http://localhost:8180")
REALM_FILE = pathlib.Path(__file__).with_name("realm-genie.json")


def call(method: str, path: str, token: str | None = None, body: object = None, form: dict | None = None) -> object:
    headers = {}
    data = None
    if form is not None:
        data = urllib.parse.urlencode(form).encode()
        headers["Content-Type"] = "application/x-www-form-urlencoded"
    if body is not None:
        data = json.dumps(body).encode()
        headers["Content-Type"] = "application/json"
    if token:
        headers["Authorization"] = f"Bearer {token}"
    request = urllib.request.Request(f"{KEYCLOAK}{path}", data=data, headers=headers, method=method)
    try:
        with urllib.request.urlopen(request) as response:
            text = response.read()
    except urllib.error.HTTPError as error:
        sys.exit(f"{method} {path} failed with {error.code}: {error.read().decode()[:300]}")
    return json.loads(text) if text else None


def main() -> None:
    realm = json.loads(REALM_FILE.read_text())
    admin = f"/admin/realms/{realm['realm']}"
    token = call(
        "POST",
        "/realms/master/protocol/openid-connect/token",
        form={"client_id": "admin-cli", "username": "admin", "password": "admin", "grant_type": "password"},
    )["access_token"]

    existing_clients = {client["clientId"]: client for client in call("GET", f"{admin}/clients?max=1000", token)}
    existing = set(existing_clients)
    service_account_roles = {
        user["serviceAccountClientId"]: user.get("clientRoles", {})
        for user in realm.get("users", [])
        if "serviceAccountClientId" in user
    }

    for client in realm["clients"]:
        client_id = client["clientId"]
        if client_id in existing:
            add_missing(admin, token, existing_clients[client_id], client)
            continue
        call("POST", f"{admin}/clients", token, client)
        print(f"{client_id}: created")

        roles = service_account_roles.get(client_id, {})
        if not roles:
            continue
        created = call("GET", f"{admin}/clients?clientId={urllib.parse.quote(client_id)}", token)[0]
        account = call("GET", f"{admin}/clients/{created['id']}/service-account-user", token)
        for owner_client_id, role_names in roles.items():
            owner = call("GET", f"{admin}/clients?clientId={urllib.parse.quote(owner_client_id)}", token)[0]
            role_list = [call("GET", f"{admin}/clients/{owner['id']}/roles/{urllib.parse.quote(name)}", token) for name in role_names]
            call("POST", f"{admin}/users/{account['id']}/role-mappings/clients/{owner['id']}", token, role_list)
            print(f"{client_id}: service account granted {owner_client_id} {', '.join(role_names)}")

    if existing >= {client["clientId"] for client in realm["clients"]}:
        print("Every client in realm-genie.json exists.")

    add_missing_entitlements(admin, token, realm.get("organizations", []))


def add_missing(admin: str, token: str, current: dict, wanted: dict) -> None:
    redirects = [uri for uri in wanted.get("redirectUris", []) if uri not in current.get("redirectUris", [])]
    origins = [origin for origin in wanted.get("webOrigins", []) if origin not in current.get("webOrigins", [])]
    attributes = {key: value for key, value in wanted.get("attributes", {}).items() if key not in current.get("attributes", {})}
    if not redirects and not origins and not attributes:
        return
    call("PUT", f"{admin}/clients/{current['id']}", token, {
        **current,
        "redirectUris": current.get("redirectUris", []) + redirects,
        "webOrigins": current.get("webOrigins", []) + origins,
        "attributes": {**current.get("attributes", {}), **attributes},
    })
    if redirects:
        print(f"{current['clientId']}: redirect URIs added {', '.join(redirects)}")
    if origins:
        print(f"{current['clientId']}: web origins added {', '.join(origins)}")
    if attributes:
        print(f"{current['clientId']}: attributes added {', '.join(attributes)}")


def add_missing_entitlements(admin: str, token: str, organizations: list[dict]) -> None:
    for wanted in organizations:
        attributes = wanted.get("attributes", {})
        tenant_id = (attributes.get("tenant_id") or [None])[0]
        entitlements = attributes.get("entitlements", [])
        if tenant_id is None or not entitlements:
            continue
        query = urllib.parse.urlencode({"q": f"tenant_id:{tenant_id}", "briefRepresentation": "false"})
        # The search matches attribute values loosely (tenant_id:3 finds Tenant 30), so only an exact ID counts.
        found = [
            organization
            for organization in call("GET", f"{admin}/organizations?{query}", token)
            if organization.get("attributes", {}).get("tenant_id") == [tenant_id]
        ]
        if not found:
            continue
        current = found[0]
        have = current.get("attributes", {}).get("entitlements", [])
        missing = [entitlement for entitlement in entitlements if entitlement not in have]
        if not missing:
            continue
        call("PUT", f"{admin}/organizations/{current['id']}", token, {
            **current,
            "attributes": {**current.get("attributes", {}), "entitlements": have + missing},
        })
        print(f"{current.get('alias', tenant_id)}: entitlements added {', '.join(missing)}")


if __name__ == "__main__":
    main()
