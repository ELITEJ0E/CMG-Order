"""End-to-end SSO smoke test against the dev Keycloak realm (infra/keycloak/realm-genie.json).

Needs running: Keycloak (docker compose -f infra/docker/docker-compose.dev.yml up keycloak), the Dashboard on :8000 with
GENIE_AUTH_MODE=sso, and the CDP on :8002. Uses only the standard library.

    python3 infra/keycloak/sso_smoke.py

Each run adds a user "smoke-<run>@smoke.test" to Hungry House through Keycloak's Admin API (master realm admin), as a
Genie admin does in the console until the Back Office can (ADR-047), and deletes it at the end. The Dashboard and the
CDP keep their copies of it.
"""

from __future__ import annotations

import html
import http.cookiejar
import json
import os
import re
import secrets
import sys
import urllib.error
import urllib.parse
import urllib.request

DASHBOARD = os.environ.get("SMOKE_DASHBOARD_URL", "http://localhost:8000")
CDP = os.environ.get("SMOKE_CDP_URL", "http://localhost:8002")
KEYCLOAK = os.environ.get("SMOKE_KEYCLOAK_URL", "http://localhost:8180")
KEYCLOAK_ADMIN = ("admin", "admin")
DEV_PASSWORD = "password"


class LocalhostIsSecure(http.cookiejar.DefaultCookiePolicy):
    """Browsers treat http://localhost as a secure context and send Secure cookies to it; urllib does not."""

    def return_ok_secure(self, cookie, request):  # noqa: ANN001, ANN201
        return urllib.parse.urlsplit(request.get_full_url()).hostname == "localhost" or super().return_ok_secure(cookie, request)


class Browser:
    def __init__(self) -> None:
        self.jar = http.cookiejar.CookieJar(policy=LocalhostIsSecure())
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def get(self, url: str) -> tuple[int, str, str]:
        return self._open(urllib.request.Request(url))

    def post(self, url: str, data: dict[str, str], headers: dict[str, str] | None = None) -> tuple[int, str, str, dict]:
        request = urllib.request.Request(url, data=urllib.parse.urlencode(data).encode(), headers=headers or {}, method="POST")
        try:
            with self.opener.open(request) as response:
                return response.status, response.url, response.read().decode(), dict(response.headers)
        except urllib.error.HTTPError as error:
            return error.code, error.url, error.read().decode(), dict(error.headers)

    def sign_in(self, start_url: str, username: str, password: str = DEV_PASSWORD) -> tuple[int, str, str]:
        """With Organizations on, Keycloak signs in identity-first: a username page, then a password page."""
        status, url, body = self.get(start_url)

        for _ in range(3):
            form = re.search(r'<form[^>]*id="kc-form-login"[^>]*action="([^"]+)"', body)
            if not url.startswith(KEYCLOAK) or form is None:
                break
            fields = {"credentialId": ""}
            if 'name="username"' in body:
                fields["username"] = username
            if 'name="password"' in body:
                fields["password"] = password
            status, url, body, _ = self.post(html.unescape(form.group(1)), fields)

        return status, url, body

    def cookie(self, name: str, host: str) -> str:
        for cookie in self.jar:
            if cookie.name == name and cookie.domain.startswith(host):
                return urllib.parse.unquote(cookie.value)
        raise AssertionError(f"no {name} cookie for {host}")

    def _open(self, request: urllib.request.Request) -> tuple[int, str, str]:
        try:
            with self.opener.open(request) as response:
                return response.status, response.url, response.read().decode()
        except urllib.error.HTTPError as error:
            return error.code, error.url, error.read().decode()


def inertia_page(body: str) -> dict:
    match = re.search(r'<script data-page="app" type="application/json">(.*?)</script>', body, re.S) or re.search(
        r'data-page="([^"]+)"', body
    )
    title = re.search(r"<title>(.*?)</title>", body, re.S)
    expect(match is not None, f"response is not an Inertia page: {title.group(1).strip() if title else body[:200]}")
    return json.loads(html.unescape(match.group(1)))


class KeycloakAdmin:
    """Keycloak's Admin API for realm genie, as the master realm's admin: what a Genie admin does in the console."""

    def __init__(self) -> None:
        token = self._call(
            "POST",
            f"{KEYCLOAK}/realms/master/protocol/openid-connect/token",
            form={"client_id": "admin-cli", "username": KEYCLOAK_ADMIN[0], "password": KEYCLOAK_ADMIN[1], "grant_type": "password"},
        )
        self.token = token["access_token"]

    def create_member(self, organization_alias: str, email: str, password: str) -> str:
        """A user with a password, in the Organization: the console's Users > Add user, then Organizations > Members."""
        self.call(
            "POST",
            "/users",
            {
                "username": email,
                "email": email,
                "emailVerified": True,
                "firstName": "Smoke",
                "lastName": "User",
                "enabled": True,
                "credentials": [{"type": "password", "value": password, "temporary": False}],
            },
        )
        user_id = self.call("GET", f"/users?exact=true&username={urllib.parse.quote(email)}")[0]["id"]
        organization = next(o for o in self.call("GET", "/organizations?max=1000") if o["alias"] == organization_alias)
        self.call("POST", f"/organizations/{organization['id']}/members", user_id)
        return user_id

    def grant(self, user_id: str, client_id: str, role: str) -> None:
        client = self.call("GET", f"/clients?clientId={urllib.parse.quote(client_id)}")[0]
        role_representation = self.call("GET", f"/clients/{client['id']}/roles/{urllib.parse.quote(role)}")
        self.call("POST", f"/users/{user_id}/role-mappings/clients/{client['id']}", [role_representation])

    def sign_out(self, user_id: str) -> None:
        """Ends every session of the user; Keycloak sends each app a back-channel logout."""
        self.call("POST", f"/users/{user_id}/logout")

    def delete(self, user_id: str) -> None:
        self.call("DELETE", f"/users/{user_id}")

    def call(self, method: str, path: str, body: object = None) -> object:
        return self._call(method, f"{KEYCLOAK}/admin/realms/genie{path}", body=body, token=self.token)

    @staticmethod
    def _call(method: str, url: str, body: object = None, form: dict | None = None, token: str | None = None) -> object:
        headers = {"Authorization": f"Bearer {token}"} if token else {}
        data = None
        if form is not None:
            data = urllib.parse.urlencode(form).encode()
            headers["Content-Type"] = "application/x-www-form-urlencoded"
        elif body is not None:
            data = json.dumps(body).encode()
            headers["Content-Type"] = "application/json"
        try:
            with urllib.request.urlopen(urllib.request.Request(url, data=data, headers=headers, method=method)) as response:
                text = response.read()
        except urllib.error.HTTPError as error:
            raise AssertionError(f"{method} {url}: {error.code} {error.read().decode()[:300]}") from error
        return json.loads(text) if text else None


def expect(condition: bool, message: str) -> None:
    if not condition:
        raise AssertionError(message)


def step(name: str) -> None:
    print(f"  ok  {name}")


def single_sign_on() -> None:
    owner = Browser()

    status, url, body = owner.sign_in(f"{DASHBOARD}/", "owner@genie.test")
    page = inertia_page(body)
    expect(status == 200 and url.rstrip("/") == DASHBOARD, f"dashboard home: {status} {url}")
    expect(page["props"]["auth"]["mode"] == "sso", "dashboard should be in sso mode")
    user = page["props"]["auth"]["user"]
    expect(user["tenantName"] == "Hungry House" and user["role"] == "Admin", f"dashboard user: {user}")
    step("signing in at the Dashboard puts the user on the right Tenant and role")

    status, url, body = owner.get(f"{CDP}/")
    page = inertia_page(body)
    expect(status == 200 and url == f"{CDP}/members" and page["component"] == "Members/Index", f"CDP home: {status} {url}")
    expect(page["props"]["auth"]["tenantName"] == "Hungry House", f"CDP tenant: {page['props']['auth']}")
    step("the CDP opens without a password prompt, at Members on the right Tenant")

    owner.get(f"{DASHBOARD}/")
    xsrf = owner.cookie("XSRF-TOKEN", "localhost")
    status, _, _, headers = owner.post(f"{DASHBOARD}/logout", {}, {"X-Inertia": "true", "X-XSRF-TOKEN": xsrf})
    location = headers.get("X-Inertia-Location", "")
    expect(status == 409 and location.startswith(f"{KEYCLOAK}/realms/genie/protocol/openid-connect/logout"), f"logout: {status} {location}")
    status, url, _ = owner.get(location)
    expect(url.rstrip("/") == DASHBOARD or url.startswith(KEYCLOAK), f"after Keycloak logout: {url}")
    status, url, _ = owner.get(f"{DASHBOARD}/")
    expect(url.startswith(KEYCLOAK), f"Dashboard after sign-out should ask Keycloak for a password again, got {url}")
    step("signing out of the Dashboard ends the Keycloak session")

    status, url, _ = owner.get(f"{CDP}/members")
    expect(url.startswith(KEYCLOAK), f"CDP after signing out of the Dashboard should be signed out too, got {url}")
    step("back-channel logout signed the CDP out as well")

    analyst = Browser()
    status, url, body = analyst.sign_in(f"{DASHBOARD}/", "analyst@spaceburger.test")
    expect(status == 403 and "does not have access" in body, f"unentitled Tenant: {status} {url}")
    step("a Tenant without the dashboard entitlement is refused")

    status, url, body = analyst.get(f"{CDP}/")
    page = inertia_page(body)
    expect(url == f"{CDP}/members" and page["props"]["auth"]["tenantName"] == "Space Burger", f"CDP-only Tenant: {status} {url}")
    step("a CDP-only Tenant's analyst opens the CDP")


def roles_in_keycloak() -> None:
    run = secrets.token_hex(3)
    email = f"smoke-{run}@smoke.test"
    password = f"Smoke-{run}-pass!"

    admin = KeycloakAdmin()
    user_id = admin.create_member("hungry-house", email, password)
    try:
        admin.grant(user_id, "dashboard", "viewer")
        step(f"a Genie admin adds {email} to Hungry House with Dashboard Viewer in Keycloak")

        user = Browser()
        status, url, body = user.sign_in(f"{DASHBOARD}/", email, password)
        signed_in = inertia_page(body)["props"]["auth"]["user"]
        expect(url.rstrip("/") == DASHBOARD and signed_in["tenantName"] == "Hungry House" and signed_in["role"] == "Viewer", f"new user's Dashboard: {url} {signed_in}")
        step("the new user signs in to the Dashboard as a Viewer")

        status, url, body = user.get(f"{CDP}/")
        expect(status == 403 and "do not have a role" in body, f"a user without a CDP role should be refused: {status} {url}")
        step("the CDP refuses the new user, who has no CDP role")

        admin.grant(user_id, "cdp", "marketer")
        status, url, body = user.get(f"{CDP}/")
        page = inertia_page(body)
        expect(url == f"{CDP}/members" and page["props"]["auth"]["tenantName"] == "Hungry House", f"new user's CDP after the grant: {status} {url}")
        step("once granted CDP Marketer in Keycloak, the new user opens the CDP")

        admin.sign_out(user_id)
        status, url, _ = user.get(f"{DASHBOARD}/")
        expect(url.startswith(KEYCLOAK), f"a signed-out user's Dashboard session should end, got {url}")
        status, url, _ = user.get(f"{CDP}/members")
        expect(url.startswith(KEYCLOAK), f"a signed-out user's CDP session should end, got {url}")
        step("signing the user out in Keycloak ends their Dashboard and CDP sessions")
    finally:
        admin.delete(user_id)


def main() -> int:
    single_sign_on()
    roles_in_keycloak()
    print("SSO smoke: all checks passed")
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except AssertionError as failure:
        print(f"  FAIL {failure}")
        sys.exit(1)
