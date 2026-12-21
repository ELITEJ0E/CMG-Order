# Slice 2b — Portal management: Tenants, users, roles, entitlements

**Outcome:**
- A Genie admin creates a Tenant in the portal. The portal allocates its ID and sets its entitlements.
- A Tenant admin creates, edits and deactivates their Tenant's users. New users get an email to set their password.
- Keycloak matches the portal after every change. If a change fails to reach Keycloak, the portal shows it and offers a retry.
- Deactivating a user or suspending a Tenant ends their sessions in every app (back-channel logout).
- Dev Keycloak keeps its data across restarts.

## Decisions (with the user, 2026-10-20)

| # | Question | Decision |
|---|---|---|
| D1 | Who Genie staff are in Keycloak | Members of a reserved **operator Tenant**: Keycloak Organization `genie`, flagged `is_operator` in the portal. Genie admins hold the `genie_admin` portal role. Every identity still has exactly one Tenant, so `Identity` and every app stay unchanged. |
| D2 | Role catalogue | **Fixed roles in `genie-auth`.** A `Permission` enum, and a `Role` enum whose cases map to sets of permissions. Keycloak carries only role names, as client roles of each product's client. The self-hosted Dashboard uses the same catalogue. Custom roles per Tenant are later work. |
| D3 | First password | **Keycloak's emailed action** (`execute-actions-email` with `UPDATE_PASSWORD` and `VERIFY_EMAIL`). No admin sees a password. Dev SMTP is Mailpit. |
| D4 | Tenant ID allocation | **The portal's sequence.** `tenants.id` is allocated by Postgres; staff never type an ID. Existing Tenants are adopted once with their current IDs (`portal:adopt-tenant`), and the sequence moves above the highest ID. |
| D5 | Branches | Keep stacking: 2b is branched from `feature/cdp-slice-2a-sso`. |
| D6 | Add-ons | **Back-channel logout: yes.** Rechecking entitlements on token refresh: not in 2b. |

### Role catalogue (D2)

| Product (client) | Role | Permissions |
|---|---|---|
| Tenant Portal (`tenant-portal`) | `genie_admin` | manage Tenants, manage users of any Tenant. Only for users of the operator Tenant. |
| | `tenant_admin` | manage the users of their own Tenant |
| Dashboard (`dashboard`) | `admin` | view the Dashboard, administer it (data sources; users when self-hosted) |
| | `viewer` | view the Dashboard (reports, chat, insights) |
| CDP (`cdp`) | `admin` | every CDP permission, including export |
| | `marketer` | view the CDP, build Segments, send Broadcasts, manage Vouchers and Rewards, manage Campaigns. No personal data and no export. |
| | `support` | view the CDP, view personal data, edit Members, adjust points |
| | `analyst` | view the CDP (aggregate analytics only) |

The CDP permissions are U1 in [`01-product.md`](../01-product.md), plus `cdp.view` and `campaigns.manage`.

### Consequences of the decisions

- **Opening a product needs a role for it.** A user can open the Dashboard or the CDP only when their Tenant is entitled to it *and* they hold at least one of its roles. `genie-auth` checks both at sign-in. The launcher shows the same set. The portal itself needs no role: every active user of a Tenant can reach the launcher.
- **The portal is the source of truth for users.** A Keycloak user with no portal user row is refused at portal sign-in. Signing in no longer creates portal users; `portal:adopt-tenant` brings existing Keycloak users in.
- **Who owns which fields:**
  - The portal owns access: Tenant, status, roles and entitlements.
  - The user owns their profile (name, email) through Keycloak's account console.
  - The portal sets the profile when it creates the user, then refreshes its copy at each sign-in. It never pushes the profile again.
- **Ending sessions:**
  - Deactivating a user and suspending a Tenant end sessions immediately: the portal disables the user (or the Organization), then logs out their Keycloak sessions, and Keycloak sends back-channel logout to every app.
  - Removing an entitlement or a role takes effect at the user's next sign-in, because there is no token-refresh recheck (D6).
- **A disabled Organization drops out of the token** (checked against Keycloak 26.7.5). Its members are refused with "exactly one Tenant".

## Pieces

| Piece | What |
|---|---|
| `genie-auth`: catalogue | `Access\Product` (`portal`, `dashboard`, `cdp`; the latter two are entitlements), `Access\Permission`, `Access\Role`. Config key `product` replaces `entitlement`. `Identity::can(Permission)`. |
| `genie-auth`: sign-in rule | For a product with an entitlement, sign-in needs the entitlement and at least one of the product's roles. |
| `genie-auth`: back-channel logout | <ul><li>`POST /auth/sso/backchannel-logout`, outside the `web` group (no session, no CSRF).</li><li>The logout token is verified as OIDC Back-Channel Logout 1.0 §2.6 requires: signature against the issuer's JWKS (refetched once for an unknown `kid`), `iss`, `aud`, `iat`, the logout event, `sid` or `sub`, and no `nonce`.</li><li>Sessions are tracked in table `genie_auth_sso_sessions`, a package migration: random key, Keycloak `sid`, subject. The key is written into the app session at sign-in.</li><li>Back-channel logout deletes the matching rows. A middleware in the `web` group ends any SSO session whose row is gone or older than the SSO lifetime.</li><li>This works with any session driver, and when the session ID is regenerated.</li></ul> |
| Portal: data | <ul><li>`tenants`: bigint ID from a sequence; name; status `active` or `suspended`; `is_operator`; Keycloak Organization ID; sync state.</li><li>`tenant_entitlements`</li><li>`users`, extended: FK to `tenants`, status `active` or `deactivated`, nullable `idp_subject`, `invited_at`, sync state.</li><li>`user_roles`</li></ul> |
| Portal: Keycloak Admin API | <ul><li>`KeycloakAdmin`: Laravel HTTP client, client-credentials token cached until expiry, through the confidential service-account client `portal-admin`.</li><li>Its realm-management roles are `manage-users`, `manage-organizations` and `view-clients`. Checked against 26.7.5: `query-clients` is not enough to look up clients, and role definitions stay in the realm file, so `manage-clients` is not needed.</li></ul> |
| Portal: sync | `KeycloakSync` converges Keycloak to the portal's rows, and is safe to run again: <ul><li>**Tenant:** the Organization is found by its stored ID, then by the `tenant_id` attribute, or created with alias `tenant-<id>`. Name, enabled, and the `tenant_id`, `tenant_name` and `entitlements` attributes are set.</li><li>**User:** the Keycloak user is found by subject, then by exact email, or created. Its enabled flag, single Organization membership and catalogue client roles are set; other roles are left alone.</li><li>**After every change:** sync runs right away and the result is stored (`synced_at`, `sync_error`).</li><li>**`portal:sync-keycloak`** reconciles everything and is scheduled.</li></ul> |
| Portal: UI | <ul><li>Layout with navigation: Products, Users, and Tenants for Genie admins.</li><li>Tenants: list, create, edit (name, entitlements), suspend and reactivate.</li><li>Users per Tenant: list, add (email, name, roles), edit roles, deactivate and reactivate, resend invitation, retry sync.</li><li>EN / MS / ZH.</li></ul> |
| Portal: rules | <ul><li>Genie admins manage Tenants and the users of every Tenant.</li><li>Tenant admins manage their own Tenant's users.</li><li>`genie_admin` can only be given to users of the operator Tenant.</li><li>Product roles can only be given when the Tenant has that entitlement.</li><li>Nobody can deactivate themselves or remove their own admin role.</li><li>A deactivated user, or a user of a suspended Tenant, is signed out of the portal on their next request.</li></ul> |
| Portal: adoption | `portal:adopt-tenant {id} [--name=] [--entitlement=*] [--operator]` creates a Tenant with an explicit ID and moves the sequence past it. If Keycloak already has an Organization with that `tenant_id`, the command links it and imports its members with their catalogue roles. Otherwise it creates the Organization. The dev seeder adopts the realm's Tenants. |
| Dev Keycloak | <ul><li>`KC_DB=postgres`: database `keycloak` in `genie-postgres`, created by a one-shot `keycloak-db` service.</li><li>`--import-realm` stays, and only applies on first start.</li><li>Mailpit for SMTP (UI on :8025).</li><li>`host.docker.internal` so Keycloak can reach the apps for back-channel logout.</li></ul> |
| Realm | <ul><li>Client roles for the catalogue.</li><li>`portal-admin` service-account client.</li><li>`cdp` client (:8002), moved here from slice 3 because its roles need a client.</li><li>Back-channel logout URLs.</li><li>Operator Organization `genie` (dev Tenant ID 1000) with `admin@genie.test`.</li><li>Dev users get roles.</li><li>SMTP set to Mailpit.</li></ul> |

## Verification

- **`genie-auth`:** catalogue unit tests; sign-in requiring a role; back-channel logout with logout tokens signed by a test RSA key (valid, wrong signature, wrong audience, missing event, unknown `kid` then refetch, `sub` only); revoked and expired sessions ended by the middleware.
- **Portal:** feature tests against a stateful fake of the Keycloak Admin API, behind `Http::fake`. They cover Tenant create and edit, user create, invite, roles, deactivate and reactivate, Tenant suspend, sync failure and retry, authorization rules, sign-in refusal for unknown or deactivated users, and adoption.
- **Dashboard:** SSO tests updated for the role rule and back-channel logout.
- **End to end:** `infra/keycloak/sso_smoke.py`, extended:
  1. A Genie admin creates a Tenant and its first user.
  2. The invitation arrives in Mailpit; the user sets a password and lands on the launcher.
  3. The user opens the Dashboard on the new Tenant.
  4. The user is deactivated, and their Dashboard session ends through back-channel logout.
- **Baseline:** every count in [`handoff.md`](../handoff.md) unchanged or better.

## Not in this slice

- Rechecking entitlements and roles on token refresh (D6).
- Custom roles per Tenant.
- Editing a user's email from the portal; deleting users or Tenants (deactivate and suspend instead).
- Provisioning POS users (ADR-021 §5); this comes with the POS integration.
- The production Keycloak setup: HA, TLS, hostname, the production email provider (still an open product question).

## Result (2026-10-20)

| Check | Result |
|---|---|
| `genie-auth` (Pest) | 55 passed (21 before): catalogue, role rule at sign-in, back-channel logout, session revocation and expiry. |
| Portal (Pest) | 51 passed (9 before). They run against `FakeKeycloakAdmin`, a stateful fake of the Admin API behind `Http::fake`, and cover Tenants, users, authorization rules, sync failure and retry, sign-in refusals, adoption, and reconcile. |
| Dashboard SSO suite (`tests/Sso`) | 12 passed: the role rule, and back-channel logout ending a Dashboard session. |
| Dashboard full Pest | 339 passed, 5 failed: the same 5 as the baseline. |
| Dashboard frontend | Unchanged: 15 type errors, 2 failing vitest, 42 lint errors. The build passes. |
| Pint | Dashboard: the same 4 files fail as before this slice. Portal and `genie-auth`: clean. Note: the handoff listed 2 files; the baseline run showed 4 (`tests/Unit/MartLayerCharacterizationTest.php` and `tests/Pest.php` as well). |
| Portal frontend | `vue-tsc` clean; build passes. Pages checked in headless Chrome: Tenants, Users, Add user (with validation errors), Edit Tenant, launcher. |
| End to end: real Keycloak 26.7.5, Mailpit, portal :8001, Dashboard SSO :8010 (`sso_smoke.py`) | 3 consecutive passing runs. Each run checks:<ul><li>single sign-on;</li><li>back-channel logout from the Dashboard to the portal;</li><li>a Genie admin creates a Tenant (ID from the sequence) and its first admin;</li><li>the invitation email sets a password;</li><li>the new user opens the Dashboard on the new Tenant;</li><li>as a Tenant admin, the new user adds a colleague;</li><li>deactivation ends the Dashboard and portal sessions and blocks sign-in;</li><li>the Tenant is suspended.</li></ul> |
| Reconcile | `portal:sync-keycloak` repaired a user left out of sync by a failed run: 10 Tenants synced, 0 failures. |
| Persistence | A Keycloak restart logs "Realm 'genie' already exists. Import skipped". |
| Docker | The portal image builds from the repo root with the package migration and the `portal:*` commands. |

Found and fixed during the slice:
- **Middleware order:** a provider's `pushMiddlewareToGroup` on the router is lost, because the HTTP kernel copies its own groups over the router's.
  - `EndRevokedSsoSessions` is added through the kernel, with priority right after `StartSession`.
  - It must run before Inertia shares its props, or a revoked session still renders as signed in on that request.
- **HTTP method case:** Laravel's HTTP client sends the method as given, and a lowercase `get` gets 405 from Keycloak. The admin client uppercases it.
- **Role mappings:** a role representation sent back to Keycloak breaks on its empty `attributes`, because PHP re-encodes `{}` as `[]` ("Cannot parse the JSON"). Only `id` and `name` are sent now. The fake rejects the old shape.
- **Clock skew:** php-jwt allows no leeway, and Keycloak's clock (in Docker) runs about 0.1 s ahead of the host. A logout token whose `iat` falls in the next second was refused now and then. Verification now allows 60 s.
- **Client IDs:** client internal IDs are remembered per request, not in the cache store, because re-importing the realm changes them.
- **Dev setup:**
  - The smoke test's apps share one `XSRF-TOKEN` cookie on localhost (cookies ignore ports), so it refreshes the cookie from a `web` page of the target app before each POST.
  - Keycloak calls apps back during an admin logout, so a single-worker `php -S` deadlocks; run test servers with `PHP_CLI_SERVER_WORKERS=4`.

Not done here: see "Not in this slice" above. The portal still has its placeholder theme and no language switcher (slice 3).
