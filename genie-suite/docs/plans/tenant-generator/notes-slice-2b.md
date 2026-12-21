# Slice 2b notes (worker)

Read with [slice-2b-portal-seeder.md](slice-2b-portal-seeder.md) and [slice-2b-portal-map.md](slice-2b-portal-map.md)
after a compaction, before any code.

## Findings against the map
- The fake's `createUser` already keeps the whole UserRepresentation (`['id' => $id, ...$user]`), so `credentials`
  and `emailVerified` survive: `tests/Support/FakeKeycloakAdmin.php` is unchanged.
- `composer install --no-dev` with the dev-only path repository missing (the Dockerfile copies only
  `packages/genie-auth` before it) works: simulated in a scratch copy with `COMPOSER_MIRROR_PATH_REPOS=1`; it installs
  `genie/auth` and neither the core nor `symfony/yaml`. The lock gains only `genie/tenant-generator-core` 0.1.0 (path)
  and `symfony/yaml` v8.1.13; `fakerphp/faker` stays v1.24.1.
- Seeders are resolved through the container (`SeedCommand` makes the class), so the seeder takes `KeycloakAdmin` and
  `KeycloakSync` in its constructor.
- `expectsOutputToContain` matches each expectation against one `doWrite` call, and a write satisfies only the first
  matching expectation: so the seeder prints one `line()` per line.

## Public API
`Database\Seeders\DemoTenantSeeder` (`apps/tenant-portal/database/seeders/DemoTenantSeeder.php`):
- `const PASSWORD = 'password'`; `const ROLES = [Role::TenantAdmin, Role::DashboardAdmin, Role::CdpAdmin]`.
- `__construct(KeycloakAdmin $keycloak, KeycloakSync $sync)`.
- `run(): void`: every entry of `Registry::find(base_path())`.
- `static email(RegistryEntry $entry): string`: `demo-<name>@genie.test`.
- `seedEntry(RegistryEntry $entry): User`: the portal rows in one transaction (Tenant by ID: inserted with
  `forceFill(['id'])`, no setval, name = `Archetype::named($entry->archetype)->brandName()`, status active, every
  entitlement; user by email: created as "<Brand> Demo" (first name the brand, last name "Demo"), status active,
  `setRoles(ROLES)`), then the Keycloak account if none (by `idp_subject`, then by email), then
  `KeycloakSync::tenant()` and `::user()`, then prints the sign-in. Throws `RuntimeException` in production, without the
  core, below 9001, for a Tenant ID held under another name, for the email held by another Tenant's user (both before
  any write: the transaction rolls back), and when Keycloak fails (the rows stay; a rerun converges).
- `static refuseUnlessAvailable(): void`: production, and `class_exists(Registry::class)`.

## Decisions where the map left a choice
- Rerun sets the Tenant and the user active again, and entitlements and roles again ("brought up to date"); the user's
  name is set only on creation, since Keycloak owns the profile afterwards (KeycloakSync's own rule).
- The account check looks at `idp_subject` first, so an account whose email was changed in Keycloak is not duplicated.
- The URLs printed come from `portal.products.cdp.url` / `.dashboard.url` (`PORTAL_CDP_URL`, `PORTAL_DASHBOARD_URL`),
  falling back to `http://localhost:8002` / `:8000`.
- An existing account is left as it is, even with no password (for example one the portal's own sync made before this
  seeder ran). To give it the password: delete it in Keycloak's admin console and seed again, or set it there.

## Later option: reset
Not built. Deleting a Demo's Organization and login needs new `KeycloakAdmin` methods: `deleteUser` (`DELETE users/{id}`),
`deleteOrganization` (`DELETE organizations/{id}`), and `resetPassword` (`PUT users/{id}/reset-password`) if a rerun
should repair the password; the fake would need the same routes. Then delete portal rows: `sessions` of the users,
`users WHERE tenant_id` (no cascade), `tenants` (entitlements cascade). Map §6 has the order.

## Tests
`apps/tenant-portal/tests/Feature/DemoTenantSeederTest.php`, 7 tests, 73 assertions, against `FakeKeycloakAdmin`:
first run (sequence untouched, rows, account with the password and `emailVerified`, Organization attributes, one
membership, three client roles, no email); a second run changes nothing; a rerun restores roles/entitlements changed by
hand and adopts an existing account as it is; refusals (another Tenant's name, another Tenant's user's email); production
and below 9001; Keycloak down then a converging rerun; `db:seed --class=DemoTenantSeeder` with the repo's Registry and
its printed sign-in.

Run on a private database (phpunit.xml's `<env>` has no force, so the shell variable wins), created and dropped:
```sh
docker exec genie-postgres psql -U postgres -d postgres -tAc "create database genie_portal_testing_demo_tenant"
cd apps/tenant-portal && DB_DATABASE=genie_portal_testing_demo_tenant php artisan test tests/Feature/DemoTenantSeederTest.php
docker exec genie-postgres psql -U postgres -d postgres -tAc "drop database genie_portal_testing_demo_tenant with (force)"
```
Pint passed on both new files.

## Commands a person runs (the coordinator, with the user)
1. `cd apps/tenant-portal && composer install` (once, for the core's path package).
2. With Keycloak up (`bin/setup` / docker compose) and the portal's `.env` holding `KEYCLOAK_ADMIN_CLIENT_SECRET`:
   `php artisan db:seed --class=DemoTenantSeeder`. Writes the dev `genie_portal` database and the dev Keycloak realm.
   For the kopitiam it prints:
   ```
   Kopi Lane (Tenant 9001) is in the portal and in Keycloak, as Organization Kopi Lane (#9001).
     Sign in as demo-kopitiam@genie.test, password password:
       CDP        http://localhost:8002
       Dashboard  http://localhost:8000, once apps/dashboard/.env has GENIE_AUTH_MODE=sso. Its Demo data comes later (plan slice 4).
   ```
3. Sign in to the CDP at http://localhost:8002 as `demo-kopitiam@genie.test` / `password` (after the CDP's own
   `DemoTenantSeeder`, slice 2).
