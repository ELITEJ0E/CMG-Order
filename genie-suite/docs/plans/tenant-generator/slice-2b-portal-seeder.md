# Slice 2b: the Tenant Portal's DemoTenantSeeder: a Keycloak login per Demo Tenant (slice map)

**Why:** the CDP signs in through Keycloak only. A Demo Tenant therefore needs a Keycloak Organization and a login of its own. The user chose a Tenant Portal seeder that reuses the portal's Keycloak code (2026-12-02). The Dashboard will use the same login later.

**Start from** [slice-2b-portal-map.md](slice-2b-portal-map.md), the exploration with file:line evidence, cited as §n. Paths are relative to `apps/tenant-portal/` unless stated.

**Depends on** slice 2's Registry reader in the core: `Genie\TenantGenerator\Core\Registry\Registry`. Its signatures are in [notes-slice-2.md](notes-slice-2.md).

**Scope:**
- `apps/tenant-portal`: new files, plus `composer.json`/`composer.lock` and the test fake `tests/Support/FakeKeycloakAdmin.php`.
- Don't change existing production code: no new `KeycloakAdmin` methods, no edits to `KeycloakSync`, controllers or migrations.
- This folder's docs.

## What the seeder does, per Registry entry

1. **Portal rows**, inside a transaction:
   - The `tenants` row: `id` = the entry's `tenant_id`, inserted with `forceFill(['id' => …])->save()`. Never `Tenant::createWithId`, whose `setval` would move the portal's sequence into the reserved range (§1). `name` is the Archetype's brand name, through `Archetype::named($entry->archetype)->brandName()`, so no generated directory is needed. The Tenant stays active.
   - Its entitlements, through `setEntitlements()`: `dashboard`, `cdp`, `mobile_app`.
   - One `users` row: email `demo-<name>@genie.test` (for example `demo-kopitiam@genie.test`) and name "<Brand> Demo".
   - That user's roles, through `setRoles()`: `tenant_admin`, `dashboard:admin` and `cdp:admin`, as `owner@genie.test` has (§3).
2. **The Keycloak account**, made before the sync so it can be signed into without an email (§2, §9 option a). If `userByEmail()` finds no account, call `createUser()` with:
   - `username` and `email`, both the demo email;
   - `firstName`/`lastName`, `enabled: true`, `emailVerified: true`;
   - `credentials: [{type: password, value: password, temporary: false}]`.
   
   The password is the realm's dev password, `password`, as the Keycloak README gives every dev user. An existing account is left as it is.
3. **The sync:** `KeycloakSync::tenant($tenant)`, then `KeycloakSync::user($user)`. They are idempotent and create the Organization (`tenant-<id>`, attributes `tenant_id`, `tenant_name` and `entitlements`), the membership and the client roles (§1, §4).
   - **Never call `invite()`**, the only path that sends an email (§5).

**Running twice changes nothing:**
- Existing rows are found by id and email and brought up to date: entitlements and roles are set again.
- An existing Keycloak account isn't recreated.
- The sync converges.

**Guards:**
- It refuses in production.
- It refuses a Tenant id the portal already holds for a non-demo Tenant: one whose name isn't the brand name. Report it instead of overwriting.
- It is not added to `DatabaseSeeder`, because `bin/setup` runs `db:seed` (§8). Run it with `php artisan db:seed --class=DemoTenantSeeder`.
- If `genie/tenant-generator-core` is missing (`--no-dev`, the Docker image), it fails with a clear message.

**No reset in this slice.** A Demo's Organization and login can stay across data resets, since seeding again is idempotent. Deleting them would need new `KeycloakAdmin` methods (§6). Note that as a later option in notes-slice-2b.md.

**At the end, print:**
- the sign-in: URL `http://localhost:8002` for the CDP and `http://localhost:8000` for the Dashboard, the email and the password;
- that the Dashboard needs `GENIE_AUTH_MODE=sso` in its `.env` to use it (§10), and gets its data in slice 4.

## Composer

Require `genie/tenant-generator-core` as **require-dev**, through a path repository `../../tools/tenant-generator/core`, the way the CDP does in slice 2.

## Tests

Copy `tests/Feature/KeycloakCommandsTest.php`, with `FakeKeycloakAdmin` (§7). Extend the fake's `createUser` to keep `credentials` and `emailVerified` if it drops them.

- **A first run:**
  - creates the Tenant row with id 9001 without moving the sequence: the next `Tenant::create()` gets an id below 9001;
  - creates its entitlements, the user and the roles;
  - creates a Keycloak account with the password credential and `emailVerified` true;
  - creates an Organization whose `tenant_id` attribute is `["9001"]`, with the user a member of it alone and holding the three client roles;
  - leaves the fake's `$emails` empty.
- **A second run** changes nothing: the same Organization, user and roles, with no duplicates.
- **A Tenant 9001 under another name** is refused.
- **Production:** it refuses.

Point the Registry at a test fixture file, since the seeder has no arguments: for example a public `seedEntry(RegistryEntry $entry)`, or a container-bound Registry path.

Run only the new test file. The portal's test database is `genie_portal_testing`; don't run the portal's whole suite.

## Done when

- The new tests pass, and Pint passes on the new files.
- plan.md is updated:
  - slice 2 names the portal seeder as 2b, with the calls above;
  - the Terms say a Demo Tenant's login is `demo-<name>@genie.test` / `password`;
  - one Log line is added.
- `notes-slice-2b.md` records the signatures and the commands a person runs.
- **Don't** run the seeder against the dev database or Keycloak. The coordinator does that with the user.
