"""A stand-in for `docker` in DemoLoginTest and DemoUpTest (Support/DemoStack.php), first on PATH while the real bin/demo-tenant runs.

A command for Keycloak's container runs here, with the in-container script as it is written, the environment the
container would have, and this file again as kcadm.sh. That keeps the realm in a JSON file ($FAKE_DOCKER/realm.json) and
answers as Keycloak 26.7.5 did when the same calls were made to one. A command for the Demo image runs in the checkout,
but for the apps' own and `generate`, which takes minutes. The Dashboard's demo-tenant:user keeps what it was given in
$FAKE_DOCKER/dashboard.jsonl. Every service runs, but those named in $FAKE_DOCKER/stopped.txt, and every table is empty.
Everything else succeeds and prints nothing. Every command's arguments are logged, one JSON list a line, to
$FAKE_DOCKER/arguments.jsonl: what `ps` would show.
"""

import json
import os
import pathlib
import subprocess
import sys
import uuid

HOME = pathlib.Path(os.environ["FAKE_DOCKER"])
REALM = HOME / "realm.json"
KCADM = "/opt/keycloak/bin/kcadm.sh"


def log(arguments: list) -> None:
    with open(HOME / "arguments.jsonl", "a", encoding="utf-8") as file:
        file.write(json.dumps(arguments) + "\n")


def docker(arguments: list) -> int:
    log(["docker", *arguments])
    if "bash" in arguments and any(name in arguments for name in ("genie-keycloak", "keycloak")):
        script = arguments[arguments.index("bash") :]
        script[2] = script[2].replace(KCADM, str(HOME / "kcadm.sh"))
        # The container's own environment, and none of this machine's.
        container = json.loads((HOME / "container.json").read_text(encoding="utf-8"))
        return subprocess.run(script, env={"PATH": os.environ["PATH"], "FAKE_DOCKER": str(HOME), **container}).returncode
    if arguments[:3] == ["compose", "--profile", "demo"] and arguments[3] == "run":
        command = arguments[arguments.index("demo", 4) + 1 :]
        # The apps' own commands need their databases: only the generator's run.
        return 0 if "artisan" in command or "generate" in command else subprocess.run(command, cwd=os.environ["FAKE_CHECKOUT"]).returncode
    if arguments[:3] == ["compose", "--profile", "demo"] and arguments[3] == "config":
        print("demo-image")
    if arguments[:2] == ["compose", "ps"]:
        stopped = HOME / "stopped.txt"
        if not stopped.exists() or arguments[-1] not in stopped.read_text(encoding="utf-8").split():
            print(arguments[-1])
    if "demo-tenant:user" in arguments:
        with open(HOME / "dashboard.jsonl", "a", encoding="utf-8") as file:
            command = arguments[arguments.index("demo-tenant:user") + 1 :]
            file.write(json.dumps({"arguments": [a for a in command if a != "-n"], "password": sys.stdin.read()}) + "\n")
    if arguments[-1].startswith("select count(*)"):
        print(0)
    return 0


def fail(message: str) -> int:
    print(message, file=sys.stderr)
    return 1


def kcadm(arguments: list) -> int:
    log(["kcadm", *arguments])
    print("Logging into http://localhost:8080 as user admin of realm master", file=sys.stderr)
    if os.environ.get("KC_CLI_PASSWORD") != os.environ["KC_BOOTSTRAP_ADMIN_PASSWORD"] or "--no-config" not in arguments:
        return fail("Invalid user credentials [invalid_grant]")
    realm = json.loads(REALM.read_text(encoding="utf-8"))
    verb, path = arguments[0], arguments[1]
    options = [(arguments[i], arguments[i + 1]) for i in range(1, len(arguments) - 1) if arguments[i].startswith("-")]
    query = dict(value.split("=", 1) for option, value in options if option == "-q")

    if verb == "get":
        print(json.dumps(get(realm, path, query)))
        return 0
    with open(HOME / "writes.txt", "a", encoding="utf-8") as file:
        file.write(f"{verb} {path if verb == 'create' else ''}\n")
    if verb == "add-roles":
        named = dict(options)
        roles = realm["roles"].setdefault(named["--uid"], {}).setdefault(named["--cclientid"], [])
        roles += [value for option, value in options if option == "--rolename"]
    else:
        if realm.get("fail") == path:
            return fail("HTTP error - 500 Internal Server Error")
        body = json.load(sys.stdin)
        if path.startswith("organizations/"):
            realm["members"].setdefault(path.split("/")[1], []).append(body)
            new = body
        else:
            # As Keycloak: a user's clientRoles and an Organization's members in the body are ignored.
            new = str(uuid.uuid4())
            realm[path].append({"id": new, **{key: value for key, value in body.items() if key not in ("clientRoles", "members")}})
        print(new)
    REALM.write_text(json.dumps(realm), encoding="utf-8")
    return 0


def get(realm: dict, path: str, query: dict) -> object:
    parts = path.split("/")
    if path == "users":
        return [user for user in realm["users"] if user["email"] == query["email"]]
    if path == "organizations":
        return realm["organizations"]
    if path == "clients":
        return [{"id": client, "clientId": client} for client in realm["clients"] if client == query["clientId"]]
    if parts[0] == "clients":
        return [{"name": role} for role in realm["clients"][parts[1]]]
    if parts[0] == "users":
        mappings = {client: {"mappings": [{"name": role} for role in roles]} for client, roles in realm["roles"].get(parts[1], {}).items()}
        return {"clientMappings": mappings} if mappings else {}
    return [o for o in realm["organizations"] if parts[2] in realm["members"].get(o["id"], [])]


sys.exit(kcadm(sys.argv[2:]) if sys.argv[1] == "kcadm" else docker(sys.argv[2:]))
