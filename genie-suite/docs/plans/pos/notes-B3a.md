# B3a notes: the Tenant directory in `genie-auth`, the `pos` Entitlement, the admin API's sign-in

*Worker's notes for slice B3a ([slice-B3a.md](./slice-B3a.md)). What a later slice needs: signatures, paths, decisions
(each with why), and what staging needs by hand.*

## What is where

| What | Where |
|---|---|
| The `pos` Entitlement | `Genie\Auth\Access\Entitlement::Pos` (`'pos'`, label `Point of Sale`, `product()` null) |
| The Tenant directory | `packages/genie-auth/src/Tenants/`: `TenantDirectory`, `DirectoryTenant`, `TenantDirectoryUnavailable`, `TenantFetched` (event) |
| Its binding | `GenieAuthServiceProvider::register()`, from `genie-auth.issuer` and `genie-auth.directory` |
| Its config | `genie-auth.directory`: `client_id`, `client_secret`, `admin_url` (null: the issuer's, `/realms/` → `/admin/realms/`), `cache_prefix` (null: the client ID). Env `KEYCLOAK_ADMIN_CLIENT_ID`, `KEYCLOAK_ADMIN_CLIENT_SECRET`, `KEYCLOAK_ADMIN_URL`, the names the CDP already used |
| Test fake for it | `Genie\Auth\Testing\FakeOrganizations` (Laravel `Http::fake`): `install(list $organizations): self` (again in the same test: replaces), `replace(list)`, `organization(int $tenantId, string $name, list $entitlements, bool $enabled = true): array`, `reads(): int`, `unreachable(): void` |
| Package tests | `packages/genie-auth/tests/Feature/Tenants/TenantDirectoryTest.php`, `tests/Feature/Api/ApiModeTest.php` (run on their own: `composer install && vendor/bin/pest` in `packages/genie-auth`) |
| The CDP's row refresh | `apps/cdp/app/Tenancy/RecordDirectoryTenant.php`, listening to `TenantFetched` (`AppServiceProvider::boot`) |
| The CDP's directory config | `apps/cdp/config/genie-auth.php` `directory` (was `config/cdp.php` `keycloak`), `cache_prefix` `cdp` |
| POS genie-auth config | `apps/pos/config/genie-auth.php`: `mode` `api`, issuer, `service_tokens` (`pos-api`, `backoffice`), `directory` (`pos-admin`, prefix `pos`) |
| POS tenancy | `apps/pos/app/Tenancy/`: `CurrentTenant` (scoped, registered in `AppServiceProvider::register`), `BelongsToTenant`, `TenantNotSet`, `PosTenants` |
| Admin sign-in | `apps/pos/bootstrap/app.php` group `admin`: `AuthenticateServiceClient:backoffice`, `App\Http\Admin\SetAdminTenant`, `throttle:admin` (per Tenant), with the priority list keeping that order |
| Admin endpoint | `GET /api/admin/v1/tenant` → `App\Http\Admin\TenantController` (route `admin.tenant`) → `{ tenant_id, name, entitlements }` |
| Admin docs | `App\Http\Api\Docs\DocumentAdminApi` (the `Genie-Tenant-Id` header, 400/401/403/503; `PROBLEMS` const), the OAuth2 client-credentials scheme `serviceToken` in `AppServiceProvider::backOfficeToken()` |
| POS test helpers | `apps/pos/tests/Pest.php`: `fakeBackOffice(?array $organizations): FakeKeycloak`, `backOfficeToken(audience, client, overrides)`, `adminHeaders(int $tenantId = 3, array $headers = [])`, `adminGet(string $uri, array $headers)` |
| POS tests | `tests/Feature/Admin/AdminAccessTest.php`, `tests/Feature/TenancyTest.php`, two new cases in `tests/Feature/Api/ContractTest.php` |

## Signatures B3b uses

- `App\Tenancy\CurrentTenant`: `set(?int)`, `has(): bool`, `id(): int` (throws `TenantNotSet`), static `run(int $tenantId, Closure $callback): mixed`. Inject it, or `app(CurrentTenant::class)`.
- `App\Tenancy\BelongsToTenant` (trait on a model with a `tenant_id bigint` column): global scope `tenant`; `creating` fills `tenant_id` from the current Tenant, refuses another Tenant's (`LogicException`), and refuses none at all (`TenantNotSet`) unless `tenant_id` is given explicitly with no Tenant current (factories, seeders). **No `tenant()` relation**: the POS has no tenants table.
- `App\Tenancy\PosTenants::entitled(int $tenantId): DirectoryTenant`: throws `ApiProblem(403, 'pos_not_entitled')` for an unknown, disabled or non-`pos` Tenant, and `TenantDirectoryUnavailable` (→ 503) when Keycloak is down with no answer under 10 minutes old. **`AuthenticateDevice` calls this for the device's Tenant**, then `CurrentTenant::set()` and `Context::add('tenant_id', …)`, as `SetAdminTenant` does.
- `Genie\Auth\Tenants\TenantDirectory::find(int $tenantId): ?DirectoryTenant` (throws `TenantDirectoryUnavailable`); `FRESH_SECONDS = 300`, `STALE_SECONDS = 300`.
- `Genie\Auth\Tenants\DirectoryTenant`: `id`, `name`, `enabled`, `entitlements` (list of strings), `isEntitledTo(Entitlement): bool` (false when disabled), `toArray()`, `fromArray()`, `fromOrganization(int, array)`.
- Problems the POS renders for genie-auth: `InvalidServiceToken` → 401 `invalid_token` (with `WWW-Authenticate: Bearer`); `IssuerUnavailable` and `TenantDirectoryUnavailable` → 503 `service_unavailable`. Device-token failures in B3b are their own code (`invalid_device_token`), thrown as `ApiProblem`.
- The `admin` rate limiter reads `CurrentTenant::id()`: any new middleware that sets the Tenant must sort before `ThrottleRequests` (`prependToPriorityList`), as `SetAdminTenant` does. B3b's terminal limiter can do the same with the device.

## Decisions (each with why)

- **An event (`TenantFetched`), not a callback, for the CDP's row refresh.** The binding lives in the package's provider and its config can't carry a closure (`config:cache`), so a callback would need a second registration path into the package. An event is Laravel's own way for a package to let an app hook in, the package needs to know nothing of the app, and it runs inline as the old upsert did (a failing listener fails the lookup, as before). It fires only on a fresh read of a Tenant that exists, never for a cached answer.
- **The directory is bound in every app, read from config when resolved**, rather than bound only when configured. Resolving it unconfigured then throws a `LogicException` naming `genie-auth.directory.client_id`, not the container's "unresolvable `$issuer`"; and a test or command that changes config after boot still gets what it configured. The Dashboard never resolves it.
- **The cache prefix defaults to the directory's client ID** (`pos-admin:…`): each app has its own service account, so the default never collides. The CDP sets `cdp` and the POS `pos`, so the CDP keeps the keys it used (`cdp:tenant-directory:3`, which `ReferralsTest` forgets by name) and the POS's read plainly.
- **The CDP keeps its env names** (`KEYCLOAK_ADMIN_CLIENT_ID`/`_SECRET`/`_URL`), now as the package's defaults, so staging's compose (`infra/docker/docker-compose.yml` sets the CDP's `KEYCLOAK_ADMIN_CLIENT_SECRET`) needs no change. The POS uses the same names in its own `.env`.
- **`DirectoryTenant::hasMobileApp()` went too**, not only `hasCdp()`: `isEntitledTo(Entitlement::MobileApp)` says the same, and matches `Identity::isEntitledTo()`.
- **A new `genie-auth.mode`, `api`**, for an app that signs nobody in through genie-auth: no SSO routes, views or `genie_auth_sso_sessions` migration. Without it the POS's `pos` schema would get an unused sessions table. The Dashboard keeps the views and table in `local` mode, as an env var switches it to SSO.
- **`FakeOrganizations` moved into genie-auth's `Testing`**, beside `FakeKeycloak`, so the fake lives with the HTTP calls it fakes and the CDP, the POS and the package share it. The CDP's `fakeOrganizations()` and `organization()` helpers keep their signatures and delegate to it. Installing it again in the same test replaces the Organizations (a `WeakMap` per HTTP client): Laravel's HTTP fake answers with its first matching stub, so a second stub would never answer, and Pest's `isset(test()->prop)` is false for dynamic properties, which broke the first try.
- **`PosTenants` holds the `pos` check** rather than `SetAdminTenant` alone: B3b's device sign-in makes the same check, with the same 403.
- **`GET /tenant` reads the directory again** (a cache hit) rather than carrying the `DirectoryTenant` on the request: `CurrentTenant` stays an ID, as the CDP's is.
- **The admin rate limit is per Tenant** (`admin:tenant:<id>`); a request refused at sign-in is not counted (the limiter runs last). The terminal limiter stays by address until B3b.
- **Problem codes:** `invalid_request` (400, the header), `invalid_token` (401, the map's name; the CDP says `unauthenticated`), `pos_not_entitled` (403; unknown and disabled Tenants alike, so the answer says nothing of which Tenants exist), `service_unavailable` (503, as B1's).
- **The admin document's token URL is always the dev realm's**: the POS's docs pages are local only (B1), unlike the CDP's, which staging also serves.
- **Keycloak dev clients:** `pos-admin` mirrors `cdp-admin`; `backoffice` mirrors `genie-pos` (hour-long dev tokens, `basic` scope only, audience mapper `pos-api`, web origin `http://localhost:8004`). Hungry House (3) gains `pos`; no other Tenant does.
- **`ensure_clients.py` now also adds an existing Organization's missing entitlements** (found by exact `tenant_id`), so a dev Keycloak imported before this slice gives Hungry House `pos` on the next `bin/setup`, without a re-import (which gives every user a new subject). It only adds values, never removes one or creates an Organization, the same rule it keeps for clients. The new clients themselves need no change to it: it already creates missing clients and their service accounts' roles. **Not run against a live Keycloak** (the shared one is off limits here): its `PUT /organizations/{id}` sends back the full representation it read with `briefRepresentation=false`, as the admin console does.

## Lists of every Entitlement (audit)

| Place | Call |
|---|---|
| `Entitlement::values()`, `label()`, docblocks, `CatalogueTest` | `pos` added |
| Root `CONTEXT.md` glossary, Entitlement | `pos` added, with why it has no Roles |
| `infra/keycloak/README.md` (dev users table, "A Tenant" steps) | `pos` added |
| `apps/cdp/app/Settings/Http/ProductsController.php` (Settings ▸ Products) | **Unchanged.** Its `pos` row is the POS that comes with the CDP (`included: true`), from prototype v1.1; showing the new Entitlement there is a product call for the CDP's prototype, not this slice |
| `apps/dashboard/app/Support/TenantPlan.php`, `IssueAiGrant` (local-mode plans) | Unchanged: a self-hosted Dashboard's plan is `dashboard` (+ `cdp`); the POS isn't part of it |
| `tools/tenant-generator`, `demo-tenants.yaml` | No Entitlement lists. Kopi Lane (9001) stays without `pos`, as the map says |
| `infra/keycloak/sso_smoke.py` | No list |

## Staging, by hand (also in `infra/keycloak/README.md`, "Staging")

1. Keycloak realm `genie`: create `pos-admin` (confidential, service account only, role `realm-management` `view-organizations`); its secret is the POS's `KEYCLOAK_ADMIN_CLIENT_SECRET`.
2. Create `backoffice` (confidential, service account only, no roles), with an Audience mapper `pos-api` on its dedicated scope (access token on). Its secret goes to the Back Office. Keep the realm's 5-minute tokens.
3. Add `pos` to the `entitlements` of each Organization whose Tenant has the POS.
4. The POS's staging env (when its compose comes): `GENIE_AUTH_ISSUER`, `KEYCLOAK_ADMIN_CLIENT_ID=pos-admin`, `KEYCLOAK_ADMIN_CLIENT_SECRET`.
5. The CDP needs nothing: its env names and cache keys are unchanged.

## Left over

- `docs/plans/ai-gateway-refactor/plan.md` (line 112) says a scheduled Daily Brief's entitlements could come from the CDP's `TenantDirectory`, and that "moving it into `genie/auth` would give both apps one copy": it is in `genie/auth` now (`Genie\Auth\Tenants\TenantDirectory`). Not edited here (outside the slice).
- The CDP's `ApiAccessTest` still has its own `organizationReads()`; `FakeOrganizations::reads()` says the same. Left to keep the CDP's diff to the repointing.
- Two CDP Arch tests fail on this branch before and after this slice (`CustomerApiTest`, `WarehouseTest`: `App\DemoTenants\CheckDemoTenant` uses `CustomerDatabase` and `WarehouseDatabase`). Not touched.
- The dev Keycloak gets the new clients and Hungry House's `pos` only when someone runs `bin/setup` (or `ensure_clients.py`); this slice didn't.
