# Slice 2b map: DemoTenantSeeder in the Tenant Portal

Read-only exploration, 2026-12-02. Paths are relative to `apps/tenant-portal/` unless they start with `infra/`, `packages/` or `apps/`.

## 1. How the portal creates a Tenant today

- **The portal is the source of truth; Keycloak is converged from it.** Rows are written first, then `KeycloakSync` makes Keycloak match (`app/Keycloak/KeycloakSync.php:13-20`). A Keycloak failure never rolls back the row; it is recorded in `synced_at`/`sync_error` (`app/Keycloak/SyncsToKeycloak.php:15-23`, `KeycloakSync.php:65-79`).
- **UI path (a Genie admin):**
  - `TenantController::store` creates a `Tenant` with the next sequence ID, calls `setEntitlements()` and then `KeycloakSync::tenant()` (`app/Http/Controllers/TenantController.php:42-55`).
  - `TenantUserController::store` creates a `User` with `setRoles()`, calls `KeycloakSync::user()`, then `invite()`, which sends the email (`app/Http/Controllers/TenantUserController.php:57-80`).
- **`KeycloakSync::tenant()` → `convergeTenant`** (`KeycloakSync.php:81-110`):
  - It looks the Organization up by `keycloak_organization_id`, then by `organizationByTenantId` (:115-120).
  - It creates the Organization with alias `tenant-{id}` (`app/Models/Tenant.php:124-127`) and name `"{name} (#{id})"` (:132-135), or replaces it with PUT.
  - It stores `keycloak_organization_id`.
- **`KeycloakSync::user()` → `convergeUser`** (`KeycloakSync.php:122-144`):
  - It syncs the Tenant first if the Tenant has no Organization yet.
  - It finds the account by `idp_subject`, then by email. An account found by email is adopted only if it is not linked to another portal user and is in no other Organization (:184-195). Otherwise it creates the account (:152-179).
  - It makes the user a member of only that Organization (:200-215).
  - It sets the client roles on all three clients to exactly the portal's catalogue roles (:220-244).
- **DB tables:**
  - `tenants`: id bigserial, `name`, `status` (active|suspended), `is_operator`, `keycloak_organization_id` uuid unique, `synced_at`, `sync_error`, timestamps (`database/migrations/2026_10_20_000001_create_tenants_table.php:16-28`).
  - `tenant_entitlements`: (`tenant_id` FK cascade, `entitlement`) PK, `created_at` (:30-35).
  - `users`: `idp_subject` nullable unique, `tenant_id` FK to tenants **without cascade**, `name`, `first_name`, `last_name`, `email` unique, `status`, `invited_at`, `last_signed_in_at`, `synced_at`, `sync_error` (`0001_01_01_000000_create_users_table.php:14-22`, `2026_10_20_000002_manage_users_in_the_portal.php:15-31`).
  - `user_roles`: (`user_id` FK cascade, `role` = `Role` value such as `cdp:admin`) PK (:27-31).
  - There is no invitations table; an invitation is only `users.invited_at`.
- **`AdoptTenant`** (`portal:adopt-tenant {id} --name --entitlement=* --operator`, `app/Console/Commands/AdoptTenant.php:23-28`):
  - It refuses an ID already in the portal (:39-41).
  - It reads the existing Organization and imports its members with their roles (:47-55, 101-145).
  - It inserts the row with `Tenant::createWithId` (:66), then syncs the Tenant and its users (:79-82).
  - It sends no email. `DatabaseSeeder` runs it for 1000, 3 and 2 (`database/seeders/DatabaseSeeder.php:14-19`), and `bin/setup:340` runs `db:seed`.
- **Can the seeder reuse something?**
  - **Not `AdoptTenant`.** It is not idempotent (it refuses an existing row). It imports Keycloak members rather than creating a login. It sets no password.
  - **Not `Tenant::createWithId` either.** It runs `setval(... MAX(id))` (`Tenant.php:58-67`), which would move the portal's sequence to 9002. The next real Tenant would then take an ID in the reserved Demo range (plan decision 7). Insert the row with `forceFill(['id' => 9001])->save()` and **no setval**.
  - **Do reuse `KeycloakSync::tenant()` and `KeycloakSync::user()`.** They are container-bound (`app/Providers/AppServiceProvider.php:38-43`), idempotent and send no email. Also reuse `Tenant::setEntitlements()` and `User::setRoles()` (`app/Models/User.php:99-104`).

## 2. KeycloakAdmin (`app/Keycloak/KeycloakAdmin.php`)

- **Constructor** (:24-31): `Factory $http`, `Repository $cache`, `issuer`, `adminUrl`, `clientId`, `clientSecret`.
  - It is bound in `AppServiceProvider.php:25-36`. `adminUrl` defaults to the issuer with `/realms/` replaced by `/admin/realms/`.
  - It uses the client-credentials grant. The token is cached under `portal:keycloak-admin-token` (:19, 324-351). On a 401 it fetches a new token once (:298-303).
- **Config** (`config/portal.php:26-40`):
  - `KEYCLOAK_ADMIN_URL` (optional), `KEYCLOAK_ADMIN_CLIENT_ID` (default `portal-admin`), `KEYCLOAK_ADMIN_CLIENT_SECRET`.
  - The client IDs come from `GENIE_AUTH_CLIENT_ID` (`tenant-portal`), `KEYCLOAK_DASHBOARD_CLIENT_ID` (`dashboard`) and `KEYCLOAK_CDP_CLIENT_ID` (`cdp`).
  - `.env.example` sets `GENIE_AUTH_ISSUER=http://localhost:8180/realms/genie` and `KEYCLOAK_ADMIN_CLIENT_SECRET=dev-portal-admin-secret`.
- **Methods the seeder needs:**
  - `organizationByTenantId(int)` (:44-55): `GET organizations?q=tenant_id:N&briefRepresentation=false`, then an exact match on `attributes.tenant_id[0]`.
  - `createOrganization(array): string` (:60-63) returns the ID from `Location`. `updateOrganization(id, full rep)` (:68-71).
  - `userByEmail(string)` (:110-121): `GET users?email=&exact=true`, case-insensitive.
  - `createUser(array): string` (:126-129) passes **any UserRepresentation** through. The Keycloak `credentials: [{type: password, value, temporary: false}]` field would therefore work at create time. `KeycloakSync` itself never sends credentials (:163-170) and creates the account with `emailVerified: false`.
  - There is **no** `resetPassword`/`setPassword` method. The only password path is `executeActionsEmail` (:152-159). `updateUser(id, changes)` (:134-137) can set `emailVerified`.
  - `addOrganizationMember(orgId, userId)` (:81-84) sends the bare user ID as the JSON body. `userOrganizations(userId)` (:94-97).
  - `clientUuid(clientId)` (:165-169) is memoised per instance. `userClientRoles` (:174-177). `addUserClientRoles(userId, clientUuid, names)` (:182-186) resolves each name and sends `{id, name}` only (:203-206).
- **Organization attribute shape:**
  - Every attribute is a list of strings: `tenant_id: ["9001"]`, `tenant_name: ["Kopi Lane"]`, `entitlements: ["dashboard","cdp","mobile_app"]` (`KeycloakSync.php:84-93`).
  - This matches the realm: Hungry House is `{"tenant_id":["3"],"entitlements":["dashboard","cdp","mobile_app"],"tenant_name":["Hungry House"]}`, alias `hungry-house` (`infra/keycloak/realm-genie.json:423-452`).
  - `Identity::fromClaims` takes `tenant_id[0]` as an int ≥ 1 and `tenant_name[0]`, and reads `entitlements` as a list (`packages/genie-auth/src/Identity.php:58-74, 149-154`). It needs **exactly one** Organization in `genie_organization` (:46-50).
  - The mapper is `oidc-organization-membership-mapper` with `addOrganizationAttributes: true` (`realm-genie.json:55-69`).
- **Entitlement names** (`packages/genie-auth/src/Access/Entitlement.php:12-14`): `dashboard`, `cdp`, `mobile_app`. `Tenant::entitlements()` returns them in this catalogue order.

## 3. Clients, roles, and what a demo login needs

- **Catalogue** (`packages/genie-auth/src/Access/Role.php:12-20`): the value is `product:clientRole`.
  - `tenant-portal`: `genie_admin`, `tenant_admin`.
  - `dashboard`: `admin`, `viewer`.
  - `cdp`: `admin`, `marketer`, `support`, `analyst`.
  - The client IDs are `tenant-portal`, `dashboard` and `cdp` (`config/portal.php:32-36`, `infra/keycloak/README.md` Realm table).
- **Sign-in gate in the Dashboard and the CDP:** the Tenant has the product's entitlement and the user holds at least one catalogue role on that client (`packages/genie-auth/src/Http/SsoController.php:107-127`).
- **CDP Ordering Habits:** `/orders/habits` sits in the `can:cdp.view` group (`apps/cdp/routes/web.php:48, 164`), so any CDP role is enough.
  - Discount Reliance also needs the `mobile_app` entitlement (slice-2-cdp-map §1).
  - Recommendation: `cdp:admin`, like `owner@genie.test`, to see every page. Write rights are harmless on a Demo Tenant.
- **Dashboard hourly sales:** `/sales` and its pages need only `auth` plus the sign-in gate (`apps/dashboard/routes/web.php:39, ~68-72`), so `dashboard:viewer` is enough. `dashboard:admin` matches owner@genie.test.
- **Portal:** `tenant_admin` lets the demo login manage only its own Tenant's users (`app/Models/User.php:116-119`). It is optional, and it is harmless.
- **Suggested roles:** `[TenantAdmin, DashboardAdmin, CdpAdmin]`, the same as `owner@genie.test` (`realm-genie.json:320-342`).
- **How the Dashboard signs in:**
  - `GENIE_AUTH_MODE` defaults to `local` (Fortify) and `.env.example` sets `local` (`apps/dashboard/config/genie-auth.php:11`, `apps/dashboard/.env.example:101`). SSO needs `GENIE_AUTH_MODE=sso`.
  - In SSO mode, `ProvisionSsoUser` creates the `tenants` row (`tenant_name`, `tenant_status`) and the user on first sign-in (`apps/dashboard/app/Auth/ProvisionSsoUser.php:20-51`).
  - An existing local user with the same email links only when the email is verified (:75), so set `emailVerified: true`.
  - The CDP hard-codes `mode => sso` (`apps/cdp/config/genie-auth.php:10`).
- **Later Dashboard slice, noted only:**
  - The data comes from the warehouse marts by tenant_id.
  - `TenantRoster` reads the dims for AI masking (`apps/dashboard/app/Services/AiData/TenantRoster.php:11-22`), not for sign-in.
  - `RequireCdp` gates only the loyalty pages.

## 4. Idempotency

- **Organization:** `organizationByTenantId(9001)`. `convergeTenant` already finds it by stored ID, then by tenant_id, and PUTs the full representation, so a rerun converges (`KeycloakSync.php:83-102`).
- **User:** `userByEmail('demo-kopitiam@genie.test')`. `findOrCreateAccount` adopts an existing account by email when it is in no other Organization (:152-195).
- **Portal rows:** `Tenant::find(9001)` and `User::where('email', …)`. Upsert them, then call `setEntitlements`/`setRoles`, which replace the rows wholesale (`Tenant.php:109-114`, `User.php:99-104`).
- **Organization exists, row missing:** `AdoptTenant` links it and imports its members. `KeycloakSync` would also find it by tenant_id and adopt it, keeping its old alias.
- **Row exists, Organization missing:** `convergeTenant` creates it again (alias `tenant-9001`). `portal:sync-keycloak --tenant=9001` does the same (`app/Console/Commands/SyncKeycloak.php:16-47`).
- **Caveats:**
  - Keycloak rejects a duplicate Organization name or alias with 409 (mirrored in `tests/Support/FakeKeycloakAdmin.php:191-195`). The name `"Kopi Lane (#9001)"` is unique per ID.
  - A rerun must not reset the password unless it is meant to; setting the same value again is harmless.
  - The `idp_subject` of the demo user changes after a realm re-import (README "Re-importing"). `convergeUser` handles that by finding the account by email.

## 5. Side effects to avoid

- **The only email path** is `KeycloakSync::invite` → `executeActionsEmail` (`KeycloakSync.php:48-63`). It is called only from `TenantUserController::store` and `sendInvitation` (`TenantUserController.php:79, 133, 148-157`). The seeder must not call `invite()`; `KeycloakSync::user()` never emails.
- **None of these exist in the portal:** Laravel mail, notifications, events, observers, queued jobs, webhooks, audit or outbox rows. A grep of `app/ routes/ database/` for those finds nothing. Mail is `log` in dev and `array` in tests (`.env.example`, `phpunit.xml:29`).
- **Keycloak side:**
  - A new account with `emailVerified: false` sends nothing, because the realm has no `verifyEmail` and SMTP goes to Mailpit (`realm-genie.json:500`).
  - `convergeTenant` logs out every member when the Tenant is not active (`KeycloakSync.php:104-109`). Keep `status` active.
  - `convergeUser` logs a deactivated user out (:141-143).

## 6. Reset

- **Missing from `KeycloakAdmin`:** `deleteOrganization` (`DELETE organizations/{id}`), `deleteUser` (`DELETE users/{id}`) and `resetPassword` (`PUT users/{id}/reset-password`, body `{type:"password",value,temporary:false}`).
  - `portal-admin` holds `manage-users` and `manage-organizations`, which allow all three (`realm-genie.json:392`, `infra/keycloak/README.md` Realm table).
  - `FakeKeycloakAdmin` handles none of these three routes either; it answers 501 (`tests/Support/FakeKeycloakAdmin.php:187`).
- **Portal rows:** the portal has no delete path. "Users are deactivated, never deleted" (`TenantUserController.php:20`, `app/Enums/UserStatus.php:6`).
  - Delete `users WHERE tenant_id=9001` first. `user_roles` cascade, but `users.tenant_id` has no cascade.
  - Then delete `tenants WHERE id=9001`. `tenant_entitlements` cascade.
  - Also clear `sessions` rows with those `user_id`s. They have no FK (`0001_01_01_000000_create_users_table.php:24-31`).
- **Order:**
  1. Delete the Keycloak user. This also ends its sessions; `logoutUser` exists at :142-145 if needed.
  2. Delete the Organization.
  3. Delete the portal rows.
- **The other apps:** the CDP's and the Dashboard's copies of the Tenant and its users are theirs to reset (README "Re-importing" lists them).

## 7. Tests

- **`tests/Support/FakeKeycloakAdmin.php`** is an in-memory realm behind `Http::fake` with `Http::preventStrayRequests()` (:43-61).
  - `install()` points `genie-auth.issuer` at `FakeKeycloak::ISSUER` (`https://idp.test/realms/genie`).
  - Its helpers are `addOrganization`, `addUser`, `userByEmail`, `organizationByAlias`, `organizationsOf` and `rolesOf`. The `$emails` property records execute-actions emails (:38-39), so a test can assert `toBe([])` to prove no email was sent.
  - To extend it: add `PUT users/{id}/reset-password` and the two DELETE routes in `handle()` (:150-188), the same way as the existing routes.
- **Test to copy:** `tests/Feature/KeycloakCommandsTest.php`.
  - Its `beforeEach` installs the fake (:9-11).
  - The adopt test asserts Tenant, users, roles and Organization state (:13-32). The "sync repairs" test (:65-80) shows a rerun converging.
  - Run a seeder with `$this->seed(DemoTenantSeeder::class)`.
- **Setup:** `tests/Pest.php` applies `RefreshDatabase` to `Feature` (:14-16).
- **Test DB:** `genie_portal_testing` as `postgres`/`postgres`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=array` (`phpunit.xml:23-31`).

## 8. Composer

- **genie-auth:** the portal requires `genie/auth ^0.1` through the path repository `../../packages/genie-auth` (`composer.json:9-14, 18`). `composer.lock` has it as a path dist.
- **Adding `genie/tenant-generator-core` to require-dev** through the path repository `../../tools/tenant-generator/core` looks conflict-free. Versions in the portal's lock:
  - `fakerphp/faker` v1.24.1 (dev). The portal requires `^1.23` and the core `~1.24.1`, so it is OK.
  - `symfony/yaml` is not installed in the portal. The core allows `^7.4 || ^8.0`, and the core's own lock has v8.2.0 (PHP ≥ 8.4.1). The portal already locks symfony 8.1.9 components that need PHP ≥ 8.4.1 (`symfony/console`, `symfony/http-kernel`), so Symfony 8 fits. Local PHP is 8.5.12.
  - PHP: both are `^8.3`. There is no `config.platform` override.
- **Docker risk:**
  - `Dockerfile:32-35` copies only `packages/genie-auth` before `composer install --no-dev`. `:37` then copies `packages`, but never `tools/`.
  - Check that `--no-dev` does not trip over a dev-only path repository whose directory is missing. The CDP slice has the same issue (`slice-2-cdp-seeder.md:60`).
  - Keep `DemoTenantSeeder` out of `DatabaseSeeder`, or guard it with `class_exists`. `bin/setup:340` runs `db:seed --force`.

## 9. Fixed dev password

- **Accepted:** "Every dev user's password is `password`" (`infra/keycloak/README.md:35`).
  - The realm file sets it through `credentials: [{type: "password", value: "password", temporary: false}]` with `emailVerified: true` for `owner@genie.test`, `analyst@spaceburger.test` and `admin@genie.test` (`realm-genie.json:320-342, 352, 372`).
  - Users that the portal creates get no password. They set one through the emailed link; `sso_smoke.py` reads it from Mailpit (README "Smoke test").
- **Recommendation:** use `password` with `temporary: false` and `emailVerified: true`, for `@genie.test` addresses (dev and local only).
- **Two ways to set it:**
  - (a) Pre-create the account with `createUser([... 'credentials' => [...], 'emailVerified' => true])` before `KeycloakSync::user()` adopts it by email. This needs no new `KeycloakAdmin` method, but does need the fake's `createUser` to keep `credentials`.
  - (b) Add `KeycloakAdmin::resetPassword()` and call it after the sync, plus `updateUser(['emailVerified' => true])`. This is clearer and also repairs a rerun.
