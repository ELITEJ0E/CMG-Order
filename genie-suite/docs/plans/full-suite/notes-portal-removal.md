# Notes: removing the Tenant Portal

Map: [slice-portal-removal-map.md](slice-portal-removal-map.md). Why: ADR-047.
Rules: don't touch the other session's untracked CDP files or `.gitignore`; no servers, no migrations, no change to the shared Postgres or Keycloak; don't stage or commit. Work stays in the main checkout even though the session's working directory is the genie-suite-mp-cdp worktree.

## Done

- 1: `apps/tenant-portal/` deleted (rm -rf, unstaged).
- 2: genie-auth: Product::Portal, GenieAdmin/TenantAdmin, ManageTenants/ManageTenantUsers, portal_url, refused-page link gone; `Product::entitlement()` now returns `string` (no null), SsoController's null branch dropped. Tests updated; "lets the portal in" test deleted.
- 3: apps: portal_url/GENIE_PORTAL_URL gone from configs and env examples (docker-compose has none); Products row reads "Managed by Genie" (`data-test="managed-by-genie"`), `.mac-row-d a` CSS rule removed (dead); comments rewritten; cdp CONTEXT.md intro.
- 4: realm-genie.json (portal clients, users, roles, :8001 logout URIs; Genie org kept with no members), sso_smoke.py rewritten (Dashboard start, Admin API via master admin/admin, KeycloakAdmin class; py_compile only), README, RegistryRealmTest comment. ensure_clients.py reads clients from the file, names none: unchanged.
- 5: roles/genie-postgres.sql, grants/app.sql, bin/setup (APPS loop replaced by one "Setting up the CDP" block; no portal seed; builds loop `apps/cdp apps/dashboard`; message points at the CDP :8002), bin/dev, packages/testing tests in apps/cdp/phpunit.xml's Unit suite, pnpm-lock (importer only), both composer.lock (genie/auth only). .gitlab-ci.yml: no portal job.
- 6: README, AGENTS.md, context-reviewer, staging README, deployment-user-provisioning, staff-identity status lines, POS contract (v0.9 changed 2026-12-03 line + 2 sentences), loyalty draft sentence, mini program v0.11 entry + a v0.21 changed 2026-12-03 line, campaigns-v1.1. Most of these were written by a second worker (another session, now stopped); reviewed against the map, kept.
- 7: genie-auth 77 passed; packages/testing (CDP Unit suite) 11 passed; CDP Settings + MobileAppEntitlement + SignIn 16 passed (a first run collided with another run on genie_cdp_testing); CDP Arch 24/26, 2 failures on app/DemoTenants/CheckDemoTenant.php (untouched since 35162a27: predate this slice); Dashboard tests/Sso 16 passed; tenant-generator 20 passed (composer install first: no vendor); CDP vue-tsc clean.

## Decisions and divergences from the map

- CDP prototype v1.1 `settings-products.html` has a Mobile App on/off switch, no "managed by" line, so the map's "Managed by Genie" is used.
- "Back to the Tenant Portal" was in both apps' ms/zh_CN lang files (dropped). "Managed in the Tenant Portal" was never in the CDP's lang files (the Products page's strings aren't translated at all); added "Managed by Genie" to ms ("Diurus oleh Genie") and zh_CN ("由 Genie 管理").
- Beyond the map: `apps/cdp/app/Tenancy/DirectoryTenant.php` docblock, `apps/cdp/tests/Feature/SignInTest.php` and `apps/dashboard/tests/Sso/SsoSignInTest.php` test names. Left `ApiAccessTest`'s `portal-api` (an arbitrary foreign audience) and `CdpPagesTest`'s `portal.example.test` plan URL: example values.
- grants/app.sql: the portal-only grant was `update` on sequences (for setval). Now `usage, select` only, plus `revoke update` (and the default-privileges equivalent) so a re-run converges. Nothing else calls setval (grepped). Staging's dashboard-db-init / cdp-db-init run this file: flag to coordinator.
- bin/setup does not auto-drop genie_portal (unlike OLD_DATABASES): other checkouts on older branches still use it. Manual cleanup commands go in the report.
- genie-auth SsoFlowTest's refusal test now asserts 'Sign out' instead of the portal link.
- Review after the second worker: fixed an unescaped quote in SignInTest's test name (ParseError) and an over-long reflowed line in ProvisionCdpUser; notes had a duplicated "5:" line. No doubled edits found elsewhere.
- docs/plans/multi-agent-development/plan.md names the portal: a built plan (history), left.

## Left

- Final grep, report.
