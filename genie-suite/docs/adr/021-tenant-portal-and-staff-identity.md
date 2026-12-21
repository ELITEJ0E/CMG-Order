# ADR-021: The Tenant Portal owns Tenants and staff identity

**Status:** Accepted; its Tenant Portal (decisions 1, 2 and 5) superseded by [ADR-047](047-the-back-office-is-the-staffs-home.md): there is no Tenant Portal, and the Back Office is the staff's home. The rest stands.

**Date:** 2026-10-20

## Context

Genie sells three products: POS, the Analytical Dashboard and the CDP. Staff need one entry point to reach the products their Tenant pays for, and one place where users are managed. The POS backend will be .NET or Laravel and must work offline. The Dashboard can also be self-hosted, where a site admin manages users ([`deployment-user-provisioning`](../plans/deployment-user-provisioning/01-product.md)).

## Decision

1. **The Tenant Portal is the SaaS entry point.** It handles sign-in, the app launcher, entitlements and POS configuration. It is also where users of every product are managed: Dashboard, CDP and POS.
2. **It owns Tenants, Users, roles and entitlements.** Its Tenant IDs are the ones used by POS, the Dashboard and the CDP. The other apps read Tenants and never write them.
3. **The Dashboard and the CDP sign users in through OIDC.**
   - Each reads the user, Tenant, roles and entitlements from the sign-in token.
   - Each creates its local user record the first time that user signs in.
   - Each checks entitlements on the server, not just by the portal hiding a tile.
4. **A user belongs to exactly one Tenant.** There is no Tenant switcher.
5. **POS is provisioned, not signed in through SSO.** The portal creates POS users in the POS backend, and POS signs them in itself, which also works offline.
6. **Identity provider: self-hosted Keycloak.** It runs wherever a deployment runs, so it works for both pool and silo deployment and for in-country data residency.
   - **Pool:** one realm, with one Keycloak *Organization* per Tenant. Not one realm per Tenant: Keycloak degrades with many realms.
   - **Silo:** each dedicated deployment runs its own Keycloak.
   - Apps depend only on standard OIDC, through `genie-auth`.
   - Only the portal uses the Keycloak Admin REST API, to create users, assign roles and manage Organizations.
   - **Sign-in tokens carry** the Tenant (from Organization membership), roles (client roles) and entitlements. Entitlements are owned by the portal and copied to the Organization's attributes.
   - **Login pages** use a custom Keycloak theme built from the design tokens, in EN / MS / ZH.
7. **Members (diners) are not staff identities.** The CDP's consumer API signs them in by phone + OTP, separately from the staff identity provider.
8. **The self-hosted Dashboard has no portal.**
   - It has its own local login and user management, run by the site admin.
   - On SaaS, the Dashboard's users are managed in the portal and sign in through SSO.
   - The two user-management paths use one shared role and permission catalogue (in `genie-auth`), so a role means the same in both.

## Refinements (2026-10-20, slice 2b)

Decided with the user while designing [portal management](../plans/customer-data-platform/archive/midfi-build/slices/02b-portal-management.md):

- **Genie staff** are members of a reserved operator Tenant (Keycloak Organization `genie`) and hold the portal role `genie_admin`. Every staff identity therefore has exactly one Tenant.
- **Roles** are a fixed catalogue in `genie-auth`: a `Permission` enum, and per-product roles that map to permissions. Keycloak carries role names as client roles of each product's client. A user opens a product only when their Tenant is entitled to it and they hold one of its roles. Custom roles per Tenant are later work.
- **New users** set their first password through Keycloak's emailed action. No admin sees a password.
- **Tenant IDs** come from the portal's sequence. Existing Tenants are adopted once with their current IDs.
- **Back-channel logout** ends a user's sessions in every app when they sign out anywhere, are deactivated, or their Tenant is suspended. Entitlement and role changes take effect at the next sign-in.
- The portal is the source of truth for users and access (Tenant, status, roles). The user owns their own profile (name, email) through Keycloak.

## Open

- **Deployment model** (pool, silo or both) and data residency. Keycloak works under each; the choice decides how many Keycloak instances there are.

## Consequences

- The control plane from ADR-002 splits in two:
  - Tenants, Users and entitlements move to the portal.
  - Data sources, credentials and ingestion runs stay with the Dashboard and the data pipeline.
- Signing out must sign the user out of every app, and an entitlement change must reach the apps quickly. Short-lived tokens bound how stale an app's view can be.
- Only staff use Keycloak, so its traffic is low (sign-ins, not every request).
- Running Keycloak is now Genie's job: a highly available cluster, its own Postgres, upgrades, backups, and monitoring of sign-in failures.
- The self-hosted Dashboard does not ship Keycloak; it keeps its local login.
- The leftover shadcn `TeamSwitcher.vue` is not a product feature and can be removed.

## Related

- [ADR-002](002-multi-tenant-warehouse-topology.md), [ADR-018](018-cdp-data-ownership-and-flow.md), [ADR-019](019-cdp-and-dashboard-separate-apps.md)
