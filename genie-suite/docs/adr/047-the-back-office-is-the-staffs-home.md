# ADR-047: The Back Office is the staff's home; there is no Tenant Portal

**Status:** Accepted

**Date:** 2026-12-03

## Context

ADR-021 made the Tenant Portal (`apps/tenant-portal`) the SaaS entry point and the owner of Tenants, staff, Roles and Entitlements, kept in step with Keycloak. It was built as a stand-in and never reached staging. The suite's goal is one seamless product for staff, and the Back Office (genie-backoffice's portal) is drawn in its hi-fi as that product's shell: the Tenant's logo, then Back Office, Dashboard and CDP. Two homes for staff, one for settings and one for users, would be a seam.

## Decision

1. **There is no Tenant Portal.** `apps/tenant-portal` is removed, with its database, logins, Keycloak clients (`tenant-portal`, `portal-admin`) and its Roles in `genie-auth`.
2. **The Back Office is the staff's home.** It will own Tenants, staff, Roles and Entitlements once it signs in through Keycloak, writing them to Keycloak through the Admin API as the portal did. Building that waits on the mini-program team.
3. **Until then, Keycloak is the record.** A Genie admin creates a Tenant as an Organization (attributes `tenant_id`, `tenant_name`, `entitlements`) and its staff as users with client Roles, in the admin console of realm `genie`. A Tenant ID is chosen by hand, unique, and never reused. Staging already works this way.

Everything else in ADR-021 stands: Keycloak with one Organization per Tenant, OIDC through `genie-auth`, tokens carrying the Tenant, Roles and Entitlements, apps copying the Tenant and user at sign-in and checking Entitlements on the server, one Tenant per user, back-channel logout, the self-hosted Dashboard's local login, and Members signing in through the CDP, not Keycloak.

## Considered options

- **Keep the Tenant Portal for users and Tenants beside the Back Office.** Rejected: staff would manage their business in one app and their colleagues in another, and both would need the shared shell.
- **Keep it until the Back Office can replace it.** Rejected: it was never deployed, so removing it takes nothing from anyone, and keeping it means keeping its code, tests, realm clients and Roles in step with every change to `genie-auth`.

## Consequences

- No screen creates a Tenant or invites staff until the Back Office does; the Keycloak console does both (an invitation is the console's *Send email* with the *Update Password* action).
- POS user provisioning (ADR-021, decision 5) moves to the Back Office, and is not built.
- The Operator Tenant stays as a term, without a product: Genie admins act in Keycloak's console for now.
- The portal's Keycloak code (`KeycloakAdmin`, `KeycloakSync`) is in git history before this ADR's commit, for the Back Office to start from.

## Related

- Supersedes the Tenant Portal parts of [ADR-021](021-tenant-portal-and-staff-identity.md) (decisions 1, 2 and 5, and the Admin API's user).
- [Full suite plan](../plans/full-suite/README.md)
