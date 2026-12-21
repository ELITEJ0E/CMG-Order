# Slice 2a — SSO tracer: Keycloak, Tenant Portal, Dashboard SSO

**Outcome:** a user signs in once at the Tenant Portal, sees the products their Tenant is entitled to, and opens the Dashboard without signing in again. Local login keeps working when `GENIE_AUTH_MODE=local` (self-hosted, and the default for dev).

Slice 2b (next) covers portal management: Tenants, users and entitlements through the Keycloak Admin API, plus the portal database tables for them.

## Pieces

| Piece | What |
|---|---|
| Keycloak (dev) | `quay.io/keycloak/keycloak:26.7.5` in `docker-compose.yml`, `start-dev`, port 8180. Realm `genie` is imported from `infra/keycloak/realm-genie.json`. Organizations are enabled; there is one Organization per Tenant, with attributes `tenant_id` (the existing integer ID) and `entitlements`. Confidential clients `tenant-portal` and `dashboard` use the code flow with PKCE S256. Seeded with dev users. |
| `genie/auth` (`packages/genie-auth`) | A PHP package consumed through a Composer path repository. Contents: <ul><li>a generic OIDC Socialite provider built on the issuer's discovery document</li><li>`Identity`, parsed from Keycloak claims: subject, email, name, Tenant ID and name, roles, entitlements. Exactly one Organization is required.</li><li>SSO redirect and callback routes</li><li>an entitlement check at sign-in</li><li>RP-initiated logout</li><li>a `ProvisionsUsers` contract that each app implements</li></ul> |
| Dashboard | `GENIE_AUTH_MODE` = `local` or `sso`.<ul><li>**SSO mode:** Fortify routes stay registered, so Wayfinder output is stable, but a guard middleware turns `GET /login` into the SSO redirect, sends `POST /logout` on to Keycloak's logout, and returns 404 for the other Fortify routes.</li><li>**Provisioning:** users are created or updated by `idp_subject`, and a Tenant row with the claimed ID is created if it's missing.</li><li>**Entitlement:** `dashboard` is required at sign-in.</li><li>**UI:** settings for password, profile and 2FA are hidden; Keycloak owns them.</li></ul> |
| Tenant Portal (`apps/tenant-portal`) | A new Laravel 13 + Inertia + Vue app using `@genie/ui`, `@genie/i18n` and `genie/auth`, SSO only. Its own database, `genie_portal`, holds users (created at first sign-in) and sessions. A launcher page shows a tile for each entitled product, with links from config. |

## Decisions in this slice

- **Tenant IDs stay integers.** Keycloak carries them as an Organization attribute. The warehouse already uses them on every row.
- **Claims come from the `organization` scope with attributes,** parsed in `genie/auth`. Keycloak needs no custom mapper code.
- **Entitlements are read at sign-in and kept in the session.** How stale they can get is bounded by the session lifetime. Refresh-token rechecks and back-channel logout are later work.
- **The ID token is trusted over TLS** from the token endpoint (OIDC Core §3.1.3.7), with user info from the userinfo endpoint.

## Verification

- `genie/auth` has Pest unit and feature tests, with Keycloak responses faked over HTTP.
- The Dashboard has feature tests for local mode (unchanged) and SSO mode (provisioning, the entitlement check, the routing guard).
- **End to end against a real Keycloak:**
  1. Sign in at the portal; the launcher lists the Dashboard.
  2. Open the Dashboard; it signs in without a password prompt, and the home page shows the right Tenant.
  3. A user without the `dashboard` entitlement is refused.
  4. Signing out goes through Keycloak.
- The baseline counts from slice 1 still hold.

## Result (2026-10-20)

| Check | Result |
|---|---|
| `genie/auth` (Pest, faked Keycloak over Guzzle) | 21 passed |
| Dashboard SSO suite (`tests/Sso`) | 10 passed |
| Dashboard full Pest | 337 passed, 5 failed. All 5 also fail before this slice (MartScope, Insight pages, Ask shared insights). |
| Dashboard frontend | Same as slice 1: 15 type errors, 2 failing vitest, 42 lint errors. Build passes and CSS is identical. |
| Portal Pest | 9 passed |
| End to end, real Keycloak 26.7.5 (`infra/keycloak/sso_smoke.py`) | <ul><li>portal sign-in shows the launcher with the Dashboard tile</li><li>the Dashboard opens without a password prompt, on the right Tenant</li><li>signing out ends the Keycloak session</li><li>a Tenant without the entitlement is refused</li></ul> |
| Docker | Dashboard and portal images build from the repo root. `genie/auth` is copied into the image (`COMPOSER_MIRROR_PATH_REPOS`), with no Node at runtime. The portal image serves `/up` 200, and `/` sends you to SSO. |

Found and fixed during the slice:
- **Octane:** Socialite's driver cache holds the request it was built with, which is stale under Octane. Providers are now built per request (`OidcProviderFactory`).
- **Inertia:** an Inertia visit cannot follow a redirect to Keycloak. Sign-in redirects and sign-out answer with `409` and `X-Inertia-Location`.
- **Linking accounts:** existing local users link by email only when the email is verified. An email already linked to a different Keycloak subject is refused rather than re-linked. This is the portal and Dashboard fix for a 500 seen after Keycloak was recreated.
- **Realm:** the Dashboard client must allow the portal as a post-logout redirect.
- **Organizations:** they make Keycloak sign-in identity-first (username, then password).
- **Portal Octane:** pinned to the Dashboard's `~2.17.5`. 2.22 downloads its own FrankenPHP binary at runtime.

Not done here (2b or later):
- Back-channel logout: signing out of one app ends the Keycloak session, but other apps' local sessions last until they expire.
- Rechecking entitlements with refresh tokens.
- Production Keycloak setup (Postgres, hostname, TLS).
- The portal's Genie theme (slice 3) and its language switcher.
