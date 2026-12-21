# Slice 8e-1 notes: one Demo at a time, and its login

Plan: [plan.md](plan.md), row 8e-1. Map: [slice-8ef-map.md](slice-8ef-map.md), sections 1, 2, 5, 7, 8. Planned at `8046ff36`, built on
`2fc9bcea` (2026-12-16). Output: [notes-slice-8e1-output.txt](notes-slice-8e1-output.txt).

**State: built, not committed.** Parts A and B share two files: `bin/demo-tenant` (A: the seed call, `CHECK_PHP` and its two uses; B: the rest)
and `tools/tenant-generator/README.md` (A: the `demo-tenant:seed` line). Committing A alone needs `git add -p` on those.

## What the build changed from the plan below

- The fake `docker` is a file of its own, `tests/Fixtures/fake-docker.py`. `DemoLoginTest` takes about 70 s, as each of its 23 cases runs the
  real script.
- Exit codes: 1 refused or failed, 3 something missing, 4 Keycloak can't be read (as planned). A realm file that lacks the Demo is 1.
- Two refusals were added: a client or a role the file names that the realm lacks. Both are found before any write.
- The throwaway had no network at all (`--network none`), and one ran for each realm file, one after the other, under the same name.
  The `cdp` and `dashboard` clients don't allow a password sign-in, so it was turned on in the imported copy only.
- plan.md's row and log are left to the coordinator.

## Problems with the map

Its claims about the CDP's seeder, the realm import and dev's Keycloak hold. These don't, or are missing:

1. **`demo-tenant:user` (the Dashboard's user on staging) is in two slices.** The map's section 7 puts it in 8e-1; plan.md puts it in 8f
   ("step 5's becomes a Dashboard command"). This slice follows plan.md: `login` writes to Keycloak only, and runbook step 5 stays until 8f.
   `registry --names` and the "every entry has a toml" test are also listed in section 7; plan.md has them in 8f and 8e-2.
2. **The admin's password is already in a process list.** `kcadm()` (`bin/demo-tenant:410`) and the runbook's `kc()` expand it inside the
   container but pass it as `--password …`. A Linux host shows its containers' processes, so on staging any user's `ps` can read it while
   `up` checks the login. kcadm also takes it from `KC_CLI_PASSWORD` (checked on dev, 26.7.5, staging's version too). This slice moves to that.
3. **`kcadm()` can't write as it is:** it discards stderr, and `compose()` closes stdin. The map mentions only the password.
4. **The map's memory figures leave out the query's rows.** `CheckDemoTenant::counts()` holds every row as an object beside both arrays.
   Simulated with them: 80 MB at 101,283 cells, 159 MB at 204,787, before Laravel and the comparison. 512 MB is still enough; 128 MB is not, even
   at 90 days, probably.
5. **A user in two Organizations can't sign in** (`packages/genie-auth/src/Identity.php:48`: exactly one), so `login` must refuse to add a second.
6. **`up kopitiam --dry-run`, the map's last check, exits 1 here** with no runner running and no `.demo-tenants/kopitiam`. It is still
   worth reading: its guards and commands print.

The theme plan ([keycloak-theme.md](../full-suite/keycloak-theme.md)) changes no file this slice needs except `infra/keycloak/README.md`, in its
slice K1 (one sentence on identity-first sign-in, not ours). K1 also edits both realm files, which 8e-2 edits.

## Design

### 1. The CDP seeds one Demo

- New `apps/cdp/app/DemoTenants/SeedDemoTenant.php`: `demo-tenant:seed {name} {--registry=}`, a copy of `ResetDemoTenant`'s shape, registered in
  `bootstrap/app.php`. It finds the entry and calls the seeder, with `setCommand($this)` so the seeder's messages still print.
- `DemoTenantSeeder`: `run()`'s loop becomes `seedEntry(RegistryEntry $entry): bool`, the name the Dashboard's seeder uses.
  `run()` stays only to throw "Name one Demo: php artisan demo-tenant:seed <name>", since `db:seed` can't pass a name.
- `bin/demo-tenant:651` calls it. No `--force`: that was `db:seed`'s production prompt, and the seeder refuses production itself.
- The Dashboard's seeder still loops, as the map says. With two entries, `up kopitiam` on dev also makes Hungry House's Tenant row and user.
  That reads no files and changes nothing that exists.

### 2. `bin/demo-tenant login <name> [-y] [--dry-run] [--stack dev|compose]`

**Where it lives.** A small Python file, `infra/keycloak/demo_login.py` (standard library, beside `ensure_clients.py`), does all of the Demo's
Keycloak work. `bin/demo-tenant` finds the Demo, chooses the stack, asks, and calls it. Choices:

| | For | Against |
|---|---|---|
| **(a) Python, calling `kcadm.sh` in the container. Recommended** | One version of every read and write, `up`'s guard included; JSON handled as JSON; needs nothing new on the host | One JVM start per call: 0.7 s on dev |
| (b) Bash in `bin/demo-tenant` | No new file | Comparing JSON in bash, with `python3 -c` pieces as `guard_login` has now; hard to read |
| (c) Python over HTTP to `:8180`, as `ensure_clients.py` | Fastest | On staging the admin's password must come to the host, which the script avoids today |

**Where the data comes from.** The stack's realm file in this checkout: `infra/keycloak/realm-genie.json` (dev),
`infra/staging/keycloak/realm-genie.json` (compose). The user is the one named `EMAIL`, from the Registry; the Organization is the one that lists
them as a member. So a login is described once per stack, the same text a fresh Keycloak imports, and `RegistryRealmTest` keeps it equal to the
Registry. A Demo missing from the file is refused: "add it to <file>".

**Signing in.** Both stacks run the same thing in the container, with the admin's name and password from its own environment
(`KC_BOOTSTRAP_ADMIN_*`, which dev's container has too). Only the prefix differs: `docker exec -i genie-keycloak`, or
`docker compose exec -T keycloak` from `infra/docker`.

```bash
export KC_CLI_PASSWORD="$KC_BOOTSTRAP_ADMIN_PASSWORD"
exec /opt/keycloak/bin/kcadm.sh "$@" --no-config --server http://localhost:8080 --realm master --user "$KC_BOOTSTRAP_ADMIN_USERNAME"
```

**The user's first password.** What the realm file says, not temporary: `password` on dev, `${DEMO_TENANT_PASSWORD}` on staging. The choices on staging:

| | |
|---|---|
| **(a) `DEMO_TENANT_PASSWORD`. Recommended** | What a fresh import gives, and what the Dashboard's local user has. One password for every Demo (map, default 6) |
| (b) A temporary one, changed at first sign-in | The login is shared by whoever demos it, and staging's realm has no mail server to send a reset |
| (c) Ask for it at the prompt | Can differ from the Dashboard's, and a prompt can't be repeated unattended |

The user's JSON goes over standard input with the placeholder still in it. A bash snippet in the container replaces it from that container's
environment, escaped for JSON, using only builtins (tried with `"`, `\`, `&`, `$`, `%` and `'`, in the container's bash and the Mac's 3.2). So the
password is never on the host, in an argument or in the output. If the container has no such variable, it fails and creates nothing.

**What it does.** It reads everything first, prints what exists and what is missing, asks (unless `-y`), then writes in this order: user with
password, client roles, Organization with attributes, membership. Each is looked up on its own, so a run that stopped part-way is finished by
running it again. It ends with the check `up` makes.

| Found | Then |
|---|---|
| Everything | "Nothing to add", exit 0, no question |
| The user | Kept: ID, password, name. Only missing roles and membership are added; extra roles stay |
| An Organization with the `tenant_id` | Kept. If its name, alias or attributes differ from the file, that is printed, not changed |
| The alias or name on another Tenant's Organization, or two Organizations with this `tenant_id` | Refused before any write |
| The user in another Organization | Refused before any write (problem 5) |
| The user or the Organization disabled | Refused: someone did that on purpose; enable it in the console |
| A client or role the file names is missing | Refused; on dev, `ensure_clients.py` adds clients |
| A write fails | Keycloak's error, exit 1, what was added so far, "run it again" |

`demo_login.py` signatures:

```python
# python3 -I infra/keycloak/demo_login.py {check|plan|apply} --realm-file F --email E --tenant-id N -- <docker prefix…>
# exit 0: nothing missing / added; 1: refused, or failed; 3: (check, plan) something is missing; 4: Keycloak didn't answer
class Keycloak:                                   # the only code that runs kcadm
    def get(self, path: str, **query: str) -> object
    def create(self, path: str, body: object, secret: str | None = None) -> str       # the new ID; secret: the variable to fill in
    def add_roles(self, user_id: str, client: str, roles: list[str]) -> None
def wanted(realm: dict, email: str, tenant_id: str) -> Login                           # user, roles, organization
def read_state(keycloak: Keycloak, login: Login) -> State
def plan(login: Login, state: State) -> Plan                                           # pure: missing, differs, refused
def apply(keycloak: Keycloak, login: Login, state: State) -> None
```

In `bin/demo-tenant`: `keycloak_login <mode>` (the stack's realm file and prefix), `login_command <name>`, and `guard_login` as
`keycloak_login check`. `kcadm()` goes. `check` keeps today's rule: the user is in any Organization with the Tenant's ID. The help text of a missing
login becomes `bin/demo-tenant login <name><flags>`. `login` refuses `--no-batch-build`. On compose it builds the Demo image first, as `up`
does, since the Registry is read in it. It skips `databases_ready`: it uses no warehouse.

### 3. The checks' memory

`checks()` runs both as `php -d memory_limit=512M artisan demo-tenant:check`, from one constant. Not `ini_set` in the two commands: that would
also have to avoid lowering a higher limit.

## Order of edits

Two commits; the cut is between them.

**A. The seeder and the memory**

1. Tests in `DemoTenantSeederTest.php`, failing first:
   - a Registry with two entries, the second without files: `demo-tenant:seed kopitiam` seeds 9001 and leaves the other with no Tenant row;
   - naming the one without files fails with the command that generates it, and 9001 is untouched;
   - an unknown name fails, listing nothing seeded; production refuses;
   - run twice, it adds nothing; `db:seed --class=DemoTenantSeeder` fails with the new command's name.
2. `SeedDemoTenant.php`, `bootstrap/app.php`, `DemoTenantSeeder.php`.
3. `bin/demo-tenant`: the seed call and `checks()`.

**B. The login**

4. `tools/tenant-generator/tests/Feature/DemoLoginTest.php`, failing first. It runs the real `bin/demo-tenant` in a temporary folder (a copy of
   the script, links to the generator, Registry and `infra/`, made-up `.env` files) with a fake `docker` first on `PATH`. The fake runs the real
   in-container snippet with a made-up environment against a fake `kcadm.sh`, which keeps its state in a JSON file and logs every argument. Cases, on
   both stacks where they differ:
   - an empty realm gets all four parts, equal to the realm file's; staging's user gets no `dashboard` role;
   - run again: no write, the same IDs;
   - each part missing alone: only that one is written;
   - each "Refused" row above: exit 1, no write;
   - `--dry-run`: no write, the plan printed; answering no: no write;
   - the passwords (admin's and Demo's, with `"`, `\`, `&` in them) are in no argument and no output, and the stored one is exact;
   - a failed Organization create, then a second run that finishes;
   - `up --dry-run`'s guard names the `login` command when the login is missing;
   - `check --stack compose` passes `-d memory_limit=512M`.
5. `demo_login.py`, then `bin/demo-tenant`.
6. Docs: `infra/keycloak/README.md:42`, `infra/staging/README.md` (below), `tools/tenant-generator/README.md:87,94-96,111-113,170`, `AGENTS.md:16`
   (`up|reset|check|login`), `infra/docker/.env.example`, the header of `bin/demo-tenant`, `RegistryRealmTest`'s comment, plan.md's row and log.

## How each part is proved

| Part | Proof |
|---|---|
| Seeder | The tests; then the CDP's `composer test` |
| Memory | The fake-docker test, and `php -d memory_limit=512M artisan tinker --execute='echo ini_get("memory_limit");'` in each app. The peak at full size is 8e-2's to measure |
| Login, logic | `DemoLoginTest`; the generator's suite; `bash -n bin/demo-tenant` |
| Login, against a real Keycloak | **A throwaway container**, `genie-kc-8e1`, same image, its own temporary database, no port, removed afterwards. Its realm file is the stack's without Kopi Lane, copied in (Docker's VM doesn't share the scratchpad). A `docker` wrapper on `PATH` sends the script's Keycloak calls there, for each stack. Then: everything added; a sign-in as the Demo user (`kcadm config credentials --realm genie`) with an awkward password; a second run changes nothing; each part deleted and restored with the user's ID unchanged; `docker top` sampled during a run shows no password |
| Dev's shared Keycloak | Only read: `login kopitiam --dry-run` says nothing to add |
| Staging | Not here. The user's first run there is `login kopitiam --stack compose --dry-run`, which should find everything, since 9001's login was made by hand |

The user was told of the throwaway container before it ran (2026-12-16).

## The runbook's steps become

Numbers stay, so other notes' references hold. Steps 1, 2, 5 to 9 keep their work.

- **3. The Demo image.** `docker compose --profile demo build demo`: the login and `up` read the Registry in it. (Step 8 drops its own build line.)
- **4. The login and its Organization in realm `genie`**, from the checkout, for any Demo; nothing to do where the realm file was imported with it:

  ```sh
  name=kopitiam
  bin/demo-tenant login $name --stack compose --dry-run
  bin/demo-tenant login $name --stack compose
  ```

  Its text keeps two facts: `Invalid user credentials` means the admin's password was changed in the console (set it back to
  `KEYCLOAK_ADMIN_PASSWORD`), and a changed `DEMO_TENANT_PASSWORD` doesn't reach an existing user (change it in the console, then repeat step 5).
- **5.** Unchanged until 8f, but `demo_password()` moves here from step 3, its only user left. `kc()` goes.

## Size

Under an hour for me, most of it the suites and the throwaway Keycloak. About 9 code and test files and 7 docs. If it runs over, cut after commit
A: it alone stops a second entry from breaking `up` and the nightly. Commit B must land before 8e-2's first `up`.
