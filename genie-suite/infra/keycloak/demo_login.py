"""Adds a Demo Tenant's login to a Keycloak that is already running, from the stack's realm file.

Keycloak imports a realm file only when the realm does not exist, so a Demo added to the file later never reaches a
Keycloak whose data survived, and re-importing would give every user a new ID, which the apps link their users by. This
adds what is missing of the Demo's user (with its password), client roles, Organization and membership, as the file
describes them. What exists is never changed; what can't work without a change is refused before anything is written.
bin/demo-tenant runs it (`login`, and the check `up` makes). Uses only the standard library.

    python3 -I infra/keycloak/demo_login.py {check|plan|apply} --realm-file FILE --email EMAIL --tenant-id ID -- PREFIX...

PREFIX runs a command in Keycloak's container with standard input: `docker exec -i genie-keycloak`, or `docker compose
exec -T keycloak`. Keycloak's admin CLI runs there, signed in from the container's own environment, so this machine never
holds the admin's password. A password written `${NAME}` in the realm file is also filled in there, from the same
environment, as Keycloak's import does. No password is in an argument, where `ps` would show it, or in the output.

Exit code: 0, nothing is missing (or it was added); 1, refused or failed; 3, something is missing (check, plan);
4, Keycloak can't be read.
"""

from __future__ import annotations

import argparse
import json
import pathlib
import re
import subprocess
import sys
from dataclasses import dataclass, field
from typing import Any

MISSING = 3
UNREADABLE = 4

# The admin CLI with the arguments that follow, as the master realm's admin. The password is in the environment, not in
# --password: a Linux host's `ps` shows its containers' processes.
KCADM = """
export KC_CLI_PASSWORD="$KC_BOOTSTRAP_ADMIN_PASSWORD"
kcadm() {
    /opt/keycloak/bin/kcadm.sh "$@" --no-config --server http://localhost:8080 --realm master --user "$KC_BOOTSTRAP_ADMIN_USERNAME"
}
"""

# The same, with ${NAME} in the JSON on standard input replaced by the variable NAME, escaped for a JSON string. Only
# builtins touch the value, so no process has it as an argument.
KCADM_WITH_SECRET = KCADM + r"""
name=$1
shift
value=${!name-}
[[ -n $value ]] || { echo "Keycloak's container has no $name in its environment." >&2; exit 1; }
[[ $value != *[[:cntrl:]]* ]] || { echo "$name has a line break, a tab or another control character: set one without." >&2; exit 1; }
value=${value//\\/\\\\}
value=${value//\"/\\\"}
body=$(cat)
placeholder="\${$name}"
printf '%s%s%s' "${body%%"$placeholder"*}" "$value" "${body#*"$placeholder"}" | kcadm "$@"
"""


class KeycloakError(Exception):
    """The admin CLI failed; its own message."""


class Refused(Exception):
    """The login can't be added without changing something that exists, or the realm file lacks it."""


class Keycloak:
    """The realm, through the admin CLI in its container."""

    def __init__(self, realm: str, prefix: list[str]) -> None:
        self.realm = realm
        self.prefix = prefix

    def get(self, path: str, **query: str) -> Any:
        options = [part for key, value in query.items() for part in ("-q", f"{key}={value}")]
        return json.loads(self._run(KCADM + 'kcadm "$@"', ["get", path, "-r", self.realm, *options]))

    def create(self, path: str, body: object, secret: str | None = None) -> str:
        """Posts `body` and returns the new ID. `secret` names the variable whose ${NAME} the container fills in."""
        arguments = ["create", path, "-r", self.realm, "-f", "-", "-i"]
        if secret is None:
            return self._run(KCADM + 'kcadm "$@"', arguments, json.dumps(body)).strip()
        return self._run(KCADM_WITH_SECRET, [secret, *arguments], json.dumps(body)).strip()

    def add_roles(self, user_id: str, client: str, roles: list[str]) -> None:
        names = [part for role in roles for part in ("--rolename", role)]
        self._run(KCADM + 'kcadm "$@"', ["add-roles", "-r", self.realm, "--uid", user_id, "--cclientid", client, *names])

    def _run(self, script: str, arguments: list[str], standard_input: str = "") -> str:
        result = subprocess.run(
            [*self.prefix, "bash", "-c", script, "kcadm", *arguments], input=standard_input, capture_output=True, text=True,
        )
        if result.returncode != 0:
            lines = [line for line in result.stderr.splitlines() if line.strip() and not line.startswith("Logging into ")]
            raise KeycloakError("\n".join(lines) or f"kcadm {arguments[0]} exited with code {result.returncode}")
        return result.stdout


@dataclass(frozen=True)
class Login:
    """A Demo's login as the realm file describes it."""

    user: dict[str, Any]
    roles: dict[str, list[str]]
    organization: dict[str, Any]
    tenant_id: str

    @property
    def email(self) -> str:
        return self.user["email"]

    @property
    def secret(self) -> str | None:
        """The variable that holds the user's password, when the file has ${NAME} for it."""
        for credential in self.user.get("credentials", []):
            match = re.fullmatch(r"\$\{([A-Za-z_][A-Za-z0-9_]*)\}", credential.get("value", ""))
            if match:
                return match.group(1)
        return None


@dataclass
class State:
    """What the realm has of it."""

    user: dict[str, Any] | None = None
    roles: dict[str, list[str]] = field(default_factory=dict)
    memberships: list[dict[str, Any]] = field(default_factory=list)
    organizations: list[dict[str, Any]] = field(default_factory=list)
    # The roles each client of the login has; None for a client the realm lacks.
    available: dict[str, list[str] | None] = field(default_factory=dict)


@dataclass
class Plan:
    """What to add, and what exists but differs from the file."""

    create_user: bool
    roles: dict[str, list[str]]
    create_organization: bool
    add_member: bool
    organization_id: str | None
    differences: list[str]

    @property
    def empty(self) -> bool:
        return not (self.create_user or self.roles or self.create_organization or self.add_member)


def wanted(realm: dict[str, Any], email: str, tenant_id: str, source: str) -> Login:
    user = next((user for user in realm.get("users", []) if user.get("email") == email), None)
    organization = next((o for o in realm.get("organizations", []) if tenant_ids(o) == [tenant_id]), None)
    if user is None or organization is None or email not in [member["username"] for member in organization.get("members", [])]:
        raise Refused(f"{source} has no user {email} in an Organization of Tenant {tenant_id}: add the Demo's login there first.")
    return Login(
        user={key: value for key, value in user.items() if key != "clientRoles"},
        roles=user.get("clientRoles", {}),
        organization={key: value for key, value in organization.items() if key != "members"},
        tenant_id=tenant_id,
    )


def tenant_ids(organization: dict[str, Any]) -> list[str]:
    return (organization.get("attributes") or {}).get("tenant_id", [])


def find_user(keycloak: Keycloak, email: str) -> dict[str, Any] | None:
    return next(iter(keycloak.get("users", email=email, exact="true")), None)


def memberships(keycloak: Keycloak, user: dict[str, Any]) -> list[dict[str, Any]]:
    return keycloak.get(f"organizations/members/{user['id']}/organizations", briefRepresentation="false")


def read_state(keycloak: Keycloak, login: Login) -> State:
    state = State(user=find_user(keycloak, login.email))
    if state.user is not None:
        mappings = keycloak.get(f"users/{state.user['id']}/role-mappings").get("clientMappings", {})
        state.roles = {client: [role["name"] for role in mapping["mappings"]] for client, mapping in mappings.items()}
        state.memberships = memberships(keycloak, state.user)
    state.organizations = keycloak.get("organizations", briefRepresentation="false", max="10000")
    for client in missing_roles(login, state):
        found = keycloak.get("clients", clientId=client)
        state.available[client] = [role["name"] for role in keycloak.get(f"clients/{found[0]['id']}/roles")] if found else None
    return state


def missing_roles(login: Login, state: State) -> dict[str, list[str]]:
    missing = {client: [role for role in roles if role not in state.roles.get(client, [])] for client, roles in login.roles.items()}
    return {client: roles for client, roles in missing.items() if roles}


def plan(login: Login, state: State) -> Plan:
    """What to add. Raises Refused, naming every reason, when adding can't give a login that works."""
    refusals = []
    own = [o for o in state.organizations if tenant_ids(o) == [login.tenant_id]]
    organization = own[0] if own else None
    name, alias = login.organization["name"], login.organization["alias"]

    if len(own) > 1:
        refusals.append(f"{len(own)} Organizations have tenant_id {login.tenant_id}: {', '.join(o['name'] for o in own)}.")
    if organization is None:
        for other in state.organizations:
            if other["name"] == name or other.get("alias") == alias:
                refusals.append(f"the Organization {other['name']} ({other.get('alias')}) has the name or alias of the Demo's, but tenant_id {tenant_ids(other)}.")
    elif not organization.get("enabled", True):
        refusals.append(f"the Organization {organization['name']} is disabled: enable it in Keycloak's console if that is meant to end.")
    if state.user is not None and not state.user.get("enabled", True):
        refusals.append(f"the user {login.email} is disabled: enable it in Keycloak's console if that is meant to end.")
    for other in state.memberships:
        if organization is None or other["id"] != organization["id"]:
            refusals.append(f"the user {login.email} is in the Organization {other['name']}, and the apps refuse a user in two.")
    roles = missing_roles(login, state)
    for client, names in roles.items():
        available = state.available[client]
        if available is None:
            refusals.append(f"the realm has no client {client} (on dev, infra/keycloak/ensure_clients.py adds it).")
        else:
            refusals += [f"the client {client} has no role {role}." for role in names if role not in available]
    if refusals:
        raise Refused("\n".join(refusals))

    differences = []
    if organization is not None:
        want = {"name": name, "alias": alias, **login.organization.get("attributes", {})}
        have = {"name": organization["name"], "alias": organization.get("alias"), **(organization.get("attributes") or {})}
        for key, value in want.items():
            if comparable(have.get(key)) != comparable(value):
                differences.append(f"the Organization's {key} is {have.get(key)}, not {value}")
    return Plan(
        create_user=state.user is None,
        roles=roles,
        create_organization=organization is None,
        add_member=not state.memberships,
        organization_id=organization["id"] if organization else None,
        differences=differences,
    )


def comparable(value: object) -> object:
    return sorted(value) if isinstance(value, list) else value


def describe(login: Login, state: State, todo: Plan) -> None:
    def line(missing: bool, what: str) -> None:
        print(f"  {'missing' if missing else 'exists'}: {what}")

    line(todo.create_user, f"the user {login.email}" + (
        f", to be made with the password {login.secret} has in Keycloak's container" if todo.create_user and login.secret
        else ", to be made with the realm file's password" if todo.create_user
        else f" (ID {state.user['id']}; its ID, password and profile stay as they are)"
    ))
    for client, roles in login.roles.items():
        for role in roles:
            line(role in todo.roles.get(client, []), f"its role {client}/{role}")
    line(todo.create_organization, f"the Organization {login.organization['name']} ({login.organization['alias']}) of Tenant {login.tenant_id}")
    line(todo.add_member, "the user's membership of it")
    for difference in todo.differences:
        print(f"  note: {difference}, as the realm file has it. Left as it is.")


def apply(keycloak: Keycloak, login: Login, state: State, todo: Plan) -> None:
    """Adds what is missing. Each part is looked up on its own, so running again finishes a run that stopped."""
    user_id = state.user["id"] if state.user else keycloak.create("users", login.user, login.secret)
    if todo.create_user:
        print(f"  added: the user {login.email} (ID {user_id})")
    for client, roles in todo.roles.items():
        keycloak.add_roles(user_id, client, roles)
        print(f"  added: its roles {', '.join(f'{client}/{role}' for role in roles)}")
    organization_id = todo.organization_id or keycloak.create("organizations", login.organization)
    if todo.create_organization:
        print(f"  added: the Organization {login.organization['name']} (ID {organization_id})")
    if todo.add_member:
        keycloak.create(f"organizations/{organization_id}/members", user_id)
        print("  added: the user's membership of it")


def main() -> int:
    parser = argparse.ArgumentParser(description="Adds a Demo Tenant's login to a running Keycloak.")
    parser.add_argument("mode", choices=["check", "plan", "apply"])
    parser.add_argument("--realm-file", required=True, type=pathlib.Path)
    parser.add_argument("--email", required=True)
    parser.add_argument("--tenant-id", required=True)
    parser.add_argument("prefix", nargs="+", metavar="PREFIX")
    options = parser.parse_args()
    # In order with the errors when both go to one file.
    sys.stdout.reconfigure(line_buffering=True)

    realm = json.loads(options.realm_file.read_text(encoding="utf-8"))
    keycloak = Keycloak(realm["realm"], options.prefix)
    try:
        if options.mode == "check":
            user = find_user(keycloak, options.email)
            return 0 if user and any(options.tenant_id in tenant_ids(o) for o in memberships(keycloak, user)) else MISSING
        login = wanted(realm, options.email, options.tenant_id, str(options.realm_file))
        state = read_state(keycloak, login)
    except KeycloakError as error:
        print(f"  Keycloak can't be read: {error}", file=sys.stderr)
        return UNREADABLE
    except Refused as error:
        print(f"  {error}", file=sys.stderr)
        return 1

    try:
        todo = plan(login, state)
        if options.mode == "plan":
            describe(login, state, todo)
            return 0 if todo.empty else MISSING
        apply(keycloak, login, state, todo)
    except Refused as error:
        print("  Refused: " + "\n  Refused: ".join(str(error).splitlines()), file=sys.stderr)
        return 1
    except KeycloakError as error:
        print(f"  Keycloak refused: {error}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
