# Slice B3a: the Tenant directory in `genie-auth`, the `pos` Entitlement, and the admin API's sign-in

*The map for B3a's worker. The plan is [plan.md](./plan.md) ("The backend", "Who owns what"). Work in `/Users/bx.chiew/dev/work/genie-suite-pos`. Read `notes-B1.md` first. Keep notes in `notes-B3a.md`.*

## Why

The POS must know a Tenant is active and has the `pos` Entitlement before it serves anything for it. The CDP already answers the same question for its POS API: `apps/cdp/app/Tenancy/TenantDirectory.php` (156 lines) reads the Tenant's Keycloak Organization as the `cdp-admin` service account, with a cache and a stale window, and `apps/cdp/app/Customer/Api/SetApiTenant.php` uses it. The repo's rule is to share code between apps through a package, never to copy it. So the directory moves into `packages/genie-auth`, and both apps use it.

The admin API (`/api/admin/v1`) is how the Back Office will provision the POS (ADR-047: "will provision POS users and configuration"). So it takes **service tokens**, the way the CDP's POS API takes `genie-pos`: a Keycloak client `backoffice` by client credentials, with audience `pos-api`, naming the Tenant in `Genie-Tenant-Id`. Staff sign in to the POS with PINs on the device (B3b), never through Keycloak.

## What to build

1. **`genie-auth`: the `pos` Entitlement.**
   - Add `Entitlement::Pos = 'pos'` with the label `'Point of Sale'`. Its `product()` is null, like `MobileApp`: no staff sign in to the POS through Keycloak, so there is no `Product::Pos` and no POS Role.
   - Check `values()`, the docblocks and the package's tests.
   - Grep both apps for anything that lists every Entitlement (Keycloak attribute checks, settings pages, seeders, `tools/tenant-generator`) and decide, for each, whether `pos` belongs there. Record each decision in the notes.
2. **`genie-auth`: the Tenant directory.**
   - Move `TenantDirectory`, `DirectoryTenant` and `TenantDirectoryUnavailable` from `apps/cdp/app/Tenancy/` into `packages/genie-auth/src/Tenants/`.
   - Generalise them:
     - `DirectoryTenant::isEntitledTo(Entitlement)` replaces `hasCdp()`;
     - the cache prefix and the token cache key come from the constructor or config, so two apps never share keys;
     - the admin client ID and secret come from config (`genie-auth.directory`).
   - The CDP's own side effect, refreshing its `tenants` row on every read, stays in the CDP. The directory takes an optional callback, or fires an event (pick one and record why), and the CDP hooks its row refresh there.
   - Register the directory in `GenieAuthServiceProvider` when `genie-auth.directory` is configured.
   - Move the directory's tests into the package's tests (find how genie-auth's tests run: through an app's suite, as `packages/testing`'s run in the CDP's Unit suite, or on their own) and keep them passing.
   - Repoint every CDP use (14 files reference these classes, `grep -rl TenantDirectory apps/cdp`). `apps/cdp` `composer test` must pass in full afterwards; it runs on this worktree's own test databases.
3. **Keycloak** (`infra/keycloak/realm-genie.json`, `ensure_clients.py`, `README.md`):
   - `pos-admin`: the POS's service account for reading Organizations, `view-organizations` only, like `cdp-admin` (dev secret `dev-pos-admin-secret`).
   - `backoffice`: a service client by client credentials, with an audience mapper adding `pos-api` and web origins for `http://localhost:8004` so Scalar's Authorize works (dev secret `dev-backoffice-secret`).
   - Set the dev Tenants' `entitlements`: Hungry House (3) gets `pos`; the others stay as they are.
   - Write in the README that staging's realm needs the same clients by hand, and do the same in `docs/plans/pos/notes-B3a.md`.
   - Don't restart or re-import Keycloak, and don't run `ensure_clients.py` against the shared Keycloak: edit the files only.
4. **The POS's admin API sign-in** (`apps/pos`):
   - Require `genie/auth` through a path repository (as the CDP's `composer.json`).
   - Add `config/genie-auth.php` with only what the POS uses: service tokens with audience `pos-api` and client `backoffice`, the directory as `pos-admin`, and the issuer.
   - The `admin` middleware group becomes `AuthenticateServiceClient:backoffice`, then `SetAdminTenant` (the POS's version of the CDP's `SetApiTenant`):
     - `Genie-Tenant-Id` missing or malformed → 400 `invalid_request`;
     - not active or no `pos` → 403 `pos_not_entitled`.
     - It sets `App\Tenancy\CurrentTenant`, a small request-scoped holder that B3b's models read through a `BelongsToTenant` global scope. Mirror the CDP's `app/Tenancy/{CurrentTenant,BelongsToTenant}.php`; they are app-side, 50 lines each.
     - Then comes the throttle, now keyed per Tenant.
   - Render `InvalidServiceToken` as 401 `invalid_token` and `IssuerUnavailable` as 503 `service_unavailable` (the CDP's `bootstrap/app.php` shows how).
   - One endpoint to prove the chain: `GET /api/admin/v1/tenant` → `{ tenant_id, name, entitlements }`.
   - Scramble documents the OAuth2 client-credentials flow and the header for the admin document (the CDP's `config/scramble.php` does this for its POS API).
   - Re-export `resources/contracts/admin/openapi.json`.
   - Tests use genie-auth's `FakeKeycloak` (see how the CDP's POS API tests use it): no token, wrong client, wrong audience, no header, an unknown Tenant, a Tenant without `pos`, Keycloak down within and past the stale window, and the happy path.

## Checks before handing back

- `composer test` in `apps/pos` and in `apps/cdp` (the CDP's whole suite, with `--parallel`) both pass.
- Whichever suite runs genie-auth's tests passes.
- `vendor/bin/pint --test` is clean in every app and package touched.
- `python3 -m json.tool infra/keycloak/realm-genie.json` parses.
- `git status` lists only `packages/genie-auth/**`, `apps/cdp/**` (the repointing), `apps/pos/**`, `infra/keycloak/**`, other Entitlement lists you changed and recorded, and `docs/plans/pos/notes-B3a.md`.

## Out of scope

Outlets, devices, staff and PINs (B3b). Staging compose. Any UI.
