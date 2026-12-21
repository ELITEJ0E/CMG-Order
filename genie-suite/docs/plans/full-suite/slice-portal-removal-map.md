# Slice: remove the Tenant Portal (map)

Why: [ADR-047](../../adr/047-the-back-office-is-the-staffs-home.md). There is no Tenant Portal; the Back Office (genie-backoffice) will be the staff's home. Until then Keycloak's realm `genie` is the record for Tenants, staff, Roles and Entitlements. Staging never ran the portal, so nothing deployed changes.

Already done by the coordinator, don't touch: `docs/adr/047-*`, ADR-021's status line, root `CONTEXT.md`, `CONTEXT-MAP.md`, `docs/PRODUCT.md`, everything in `docs/plans/full-suite/` except your notes file, `docs/backlog/backoffice/`.

Leave as history, don't edit: `docs/plans/customer-data-platform/archive/**`, `docs/plans/tenant-generator/**`, `docs/plans/staging/**`, handoff files (`handoff-*.md`), ADRs other than the ones above, migrations' code (a comment may change).

## 1. Delete

- `apps/tenant-portal/` entirely. Its Keycloak code stays in git history (ADR-047 says so).

## 2. `packages/genie-auth`

| File | Change |
|---|---|
| `src/Access/Product.php` | Drop `case Portal` and every branch on it (`entitlement()` returned null for it; label 'Tenant Portal'; the exception text "portal, dashboard or cdp"). |
| `src/Access/Role.php` | Drop `GenieAdmin`, `TenantAdmin` (lines ~12-13, 42-43, 81-82, 94-95). |
| `src/Access/Permission.php` | Drop the `// Tenant Portal` group: `ManageTenants`, `ManageTenantUsers`. Nothing outside the portal uses them (checked). |
| `src/Access/Entitlement.php`, `src/Identity.php`, `composer.json` description, `config/genie-auth.php` comments | "the Tenant Portal's Keycloak" → "Genie's Keycloak"; Entitlements are "set on the Tenant's Keycloak Organization". |
| `config/genie-auth.php` | Remove `portal_url` (and `GENIE_PORTAL_URL`). The suite's product URLs come back later with the shared shell, designed then. |
| `src/Http/SsoController.php:133` and `resources/views/refused.blade.php:21-22` | Drop `portalUrl` and the "Back to the Tenant Portal" link; keep the rest of the page. Drop that string from any lang files. |
| `tests/` | `TestCase.php:29` (portal_url), `Unit/CatalogueTest.php:13,25`, `Feature/Sso/SsoFlowTest.php:74` (asserts the portal link) and `:93` (the "lets the portal in" test: delete). |

## 3. Apps

| File | Change |
|---|---|
| `apps/cdp/config/genie-auth.php:22`, `apps/dashboard/config/genie-auth.php:5,21-22` | Remove `portal_url`. Dashboard's `post_logout_redirect` becomes `env('GENIE_AUTH_POST_LOGOUT_REDIRECT_URI', '/')`. Comment line 5: "Genie's Keycloak". |
| `apps/cdp/.env.example:94`, `apps/cdp/.env.staging.example:27`, `apps/dashboard/.env.example:105` | Remove `GENIE_PORTAL_URL`. Also `infra/docker/docker-compose.yml` if it passes it (check). |
| `apps/cdp/app/Settings/Http/ProductsController.php:13-27`, `resources/js/pages/Settings/Products.vue:9-37`, `tests/Feature/Settings/ProductsTest.php`, `tests/Feature/MobileAppEntitlementTest.php` | No `portalUrl` prop. A product the Tenant hasn't got reads "Managed by Genie" (not a link); keep `data-test="managed-in-portal"` renamed to `managed-by-genie`. Check the CDP prototype v1.1 (`docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`) for this row's text first: if it has one, use it and say so in your notes. Update `lang/ms.json`, `lang/zh_CN.json` (drop the old key, add the new). |
| Comments only: `apps/cdp/app/Auth/ProvisionCdpUser.php:14`, `app/Models/Tenant.php:11`, `app/Models/User.php:11`, `app/Billing/PaymentCheck.php:7`, the CDP's first migration's docblock (lines 10-11), `apps/dashboard/app/Auth/ProvisionSsoUser.php:13-16`, `apps/dashboard/resources/js/types/auth.ts:19`, `apps/dashboard/tests/Sso/SsoSignInTest.php` (check what it says) | Tenants and their IDs come from Keycloak's Organization (`tenant_id`, `tenant_name`) per ADR-047, not the portal. PaymentCheck: "a suite balance, likely kept by the Back Office". |
| `apps/cdp/resources/css/components.css`, `apps/dashboard/resources/css/hifi.css` | grep hit "portal": check whether it's a class used by the portal link you removed; remove it if dead, leave it if not. |
| `apps/cdp/CONTEXT.md` | Replace Tenant Portal mentions with Keycloak / the Back Office per ADR-047. |

## 4. Keycloak (`infra/keycloak/`)

- `realm-genie.json`: drop clients `tenant-portal` and `portal-admin`, the user `service-account-portal-admin`, client roles under `tenant-portal`, the `tenant-portal` entry in `owner@genie.test`'s `clientRoles`, and the user `admin@genie.test` (its only role was the portal's). **Keep** Organization `Genie` (1000), the Operator Tenant. Any web origin or redirect on `:8001` goes. Validate it's still JSON.
- `ensure_clients.py`: no portal hit, but check it doesn't list clients by name.
- `sso_smoke.py`: no portal anymore. Sign in starts at the Dashboard (`:8000`, SSO mode). Keep: single sign-on Dashboard ↔ CDP, back-channel logout between them, the CDP refusing a user without a CDP role and admitting them once granted. Where a step used the portal's API to grant a role or deactivate a user, do it through Keycloak's Admin API (master realm `admin`/`admin` in dev, or the realm's own admin client if one fits); a user's sessions end with `POST /admin/realms/genie/users/{id}/logout`, which sends the back-channel logouts. Drop the portal-only flows: `portal_management()` (Tenant creation, invitation, Tenant admin adding a colleague, suspension), the launcher step. Update the header docstring. You can't run it (it needs the servers up, which the user must OK): `python3 -m py_compile` it and say so in your report.
- `README.md`: the Clients bullets, the roles table row, Dev users table (`admin@genie.test` gone, owner's roles), "The portal is the source of truth…" paragraph → Keycloak is the record until the Back Office (ADR-047); how a Genie admin adds a Tenant and staff in the console (Organization with `tenant_id`, `tenant_name`, `entitlements`; user, member of it, client roles; *Send email* with *Update Password*). Smoke test section to match the new script. The re-import notes: drop "Reset the portal".
- `tools/tenant-generator/tests/Feature/RegistryRealmTest.php:11` comment and `infra/keycloak/README.md`'s Kopi Lane row ("named as the portal's KeycloakSync names Tenants", "No portal role…") → the naming is just the realm's convention `Name (#id)`.

## 5. Local tooling

- `bin/setup`: `APPS=(apps/tenant-portal apps/cdp)` (line 18) → just the CDP; the header comment (2-3); the portal logins `-v portal_owner_password… portal_app_password…` (~120); the `login=$(… || echo portal)` branch (~155); the "Seeding the portal" step (~338-342); the closing message (~356). Read the whole script before editing: other spots may loop over `APPS` assuming two.
- `bin/dev`: drop `portal` (line 23 case, line 39 default `apps=(portal cdp dashboard)` → `(cdp dashboard)`, line 47 message, header comment line 2).
- `infra/postgres/roles/genie-postgres.sql`: drop `portal_owner`, `portal_app` (lines ~3, 16-17, 44-55, and the list at ~130). `infra/postgres/grants/app.sql`: drop the `genie_portal` row (line 12) and portal-only grants (~110). **Do not** drop the database or roles on the running Postgres: other checkouts share it. Put the cleanup command in your report for the user.
- `packages/testing`: its tests ran in the portal's Unit suite (`apps/tenant-portal/phpunit.xml:8-12`). Give them a new home where they boot nothing (e.g. a `Unit` testsuite in `apps/cdp/phpunit.xml` pointing at `../../packages/testing/tests`, if the CDP's `tests/Pest.php` doesn't force its Laravel TestCase on that directory; otherwise the Dashboard's). `tests/WorktreeDatabasesTest.php`: its header comment (line 7), and the example paths `apps/portal` and name `genie_portal` → `apps/cdp` / `genie_cdp`.
- `pnpm-lock.yaml`: `pnpm install` at the root to drop the portal's importer. Only the importer may change.
- `apps/cdp/composer.lock`, `apps/dashboard/composer.lock`: after editing genie-auth's `composer.json`, run `composer update genie/auth --no-interaction` in each; the diff must be confined to `genie/auth`.
- `.gitlab-ci.yml`: no portal job (checked); confirm.

## 6. Developer docs

- Root `README.md`, `AGENTS.md`, the project's `CLAUDE.md` (lines naming `apps/tenant-portal/`, "the portal (:8001)", "the portal's seed", packages/testing's "Its tests run in the portal's Unit suite"), `.claude/agents/context-reviewer.md`.
- `infra/staging/README.md:17`: "The Dashboard keeps its local sign-in; the Tenant Portal is not deployed." → "The Dashboard keeps its local sign-in." and its Keycloak section if it names the portal.
- `docs/plans/deployment-user-provisioning/01-product.md`: "SaaS already does this in the Tenant Portal" → in Keycloak's console until the Back Office (ADR-047).
- `docs/backlog/staff-identity/*.md`: add one status line at the top that the Tenant Portal was removed (ADR-047); don't rewrite them.
- Contracts `docs/plans/customer-data-platform/contracts/genie-pos-cdp.md`, `genie-mini-program-cdp.md`, `genie-pos-cdp-loyalty-draft.md`: only the sentences naming the portal as the source of Tenant IDs → the Tenant's Keycloak Organization (`tenant_id`). Follow each contract's own changelog convention for a wording fix; don't bump a version for it. `campaigns-v1.1.md`: same, if it names the portal as a live thing.

## 7. Checks

Run in the main checkout (the user has been told): genie-auth's tests, the CDP's `tests/Feature/Settings`, `MobileAppEntitlementTest`, the CDP's arch suite, the Dashboard's `tests/Sso`, the `packages/testing` tests in their new home, tools/tenant-generator's tests, `pnpm --filter @genie/cdp exec vue-tsc --noEmit` (or the app's own type-check script). Then `grep -rIn -i 'tenant.portal\|tenant_portal\|GENIE_PORTAL_URL\|portal-admin\|:8001'` over the repo excluding the history paths above, `vendor`, `node_modules`: every hit left is in a history path or explained in your report.
