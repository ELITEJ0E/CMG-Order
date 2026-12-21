# Handoff: who manages staff roles and permissions

**Status:** Backlog. Passport is dropped and Keycloak stays for now, since it does what is needed (the user, 2026-12-17).

**Since 2026-12-03:** the Tenant Portal this page discusses was removed ([ADR-047](../../adr/047-the-back-office-is-the-staffs-home.md)); Keycloak is the record until the Back Office takes it over.

Written 2026-11-03. Branch `feature/cdp` (main checkout, `/Users/bx.chiew/dev/work/genie-suite`), last commit `dad1b3f`. This was a design discussion only. **Nothing was built, committed or written up as an ADR. The user has not approved any change. Confirm with them before acting.**

## The questions the user asked

1. "With Keycloak, should I design roles and permissions in Keycloak or per product?"
2. "Say I'm building with Laravel and will probably use spatie/laravel-permission, so Keycloak is only the identity provider. Who manages the roles then, Keycloak or Laravel?"

## What the code does today (checked during the session)

- `packages/genie-auth/src/Access/Permission.php`: a fixed `Permission` enum (portal, Dashboard, CDP). Apps check permissions and never role names.
- `packages/genie-auth/src/Access/Role.php`: a fixed `Role` enum, valued `"<product>:<client role>"` (e.g. `cdp:marketer`). `permissions()` maps each role to its permissions in code, and `fromClientRoles()` ignores role names it doesn't know.
- `packages/genie-auth/src/Identity.php`: builds the signed-in user from token claims. The Tenant comes from `genie_organization`, roles from `resource_access.<client>.roles`. `can(Permission)` resolves roles to permissions through the catalogue.
- `apps/cdp/app/Providers/AppServiceProvider.php:136-143`: the CDP defines one Laravel Gate per `Permission` (and per `Entitlement`), backed by `Identity::current()`. So `@can`, the `can:` middleware and `Gate::allows()` already work, without spatie.
- spatie/laravel-permission is **not** installed in any app.
- ADR-021 (`docs/adr/021-tenant-portal-and-staff-identity.md`): the portal owns Tenants, users, roles and entitlements. Only the portal calls the Keycloak Admin API. Keycloak carries role names as client roles. Custom roles per Tenant are "later work". The self-hosted Dashboard has no Keycloak and uses the same catalogue.

## What was recommended

**Q1: use the split ADR-021 already has.** Keycloak holds *who has which role* (client roles in the token). Code holds *what a role allows* (the `genie-auth` catalogue). Don't move permissions into Keycloak (Authorization Services or fine-grained scopes), because:
- the self-hosted Dashboard has no Keycloak, so the catalogue would have to be kept in two places;
- a permission ships with the code that checks it, while a permission in Keycloak needs a realm migration on every deploy;
- most real authorization depends on data (personal-data masking for Marketer, outlet scope), which Keycloak can't see;
- tokens stay small, and the catalogue can be tested without Keycloak running.

**Q2: Laravel manages roles, and specifically the Tenant Portal.** No product app should own role assignments.
- If each product had its own spatie tables, user management would be spread across apps. That goes against ADR-021 §1 (one place to manage users) and makes "deactivate" and "what can this user do?" span every app.
- "Keycloak only as the identity provider" and "Keycloak carries roles in the token" don't conflict. What matters is *who writes* the roles: only the portal does, through the Admin API. Keycloak only *transports* them.
- The alternative transport (apps fetch roles from a portal API at sign-in) keeps Keycloak a pure identity provider, but adds a runtime dependency. Keeping the token transport was recommended.
- **No spatie in product apps.** Its tables would be a second copy of the token's roles, refreshed at every sign-in, and the database copy is the one that goes stale. The Gate bindings already give the Laravel-native API.
- **Spatie in the portal only when custom roles per Tenant arrive:**
  - `teams` mode with `team_id = tenant_id`;
  - the `permissions` table seeded from the `Permission` enum and never edited by hand (a Tenant must not invent a permission the code doesn't check);
  - products keep calling `Identity::can(Permission::X)`, and only the role→permission source changes, from the hard-coded `match` to definitions the portal publishes. Options: products fetch the definitions from the portal and cache them, or the portal writes the effective permissions into a token claim.
  - Custom role names in one pooled realm would need per-Tenant naming (e.g. `t3_floor_lead`), which is another reason to keep the definitions in the portal's database rather than in Keycloak.

Other pressures mentioned:
- **Limits to specific resources** (outlets, brands): keep them as data the portal owns, passed as a claim or looked up, and never as roles.
- **How quickly role changes take effect:** they apply at the next sign-in. Back-channel logout covers deactivation. Instant removal would need short tokens plus a refresh, or a check against the portal.

## Open / possible next steps (none requested yet)

- Offered and not yet answered: write an ADR-021 refinement, "custom roles per Tenant live in the portal's database; Keycloak carries only role names; apps check permissions only".
- Related: Passport is dropped and Keycloak stays for now; Keycloak against Zitadel is not decided. The roles answer above holds under either choice: the portal owns roles regardless of who issues tokens.

## Suggested skills

- `domain-modeling`: if the user wants the ADR refinement written.
- `grilling`: before designing custom roles per Tenant (limits to resources, how quickly changes take effect, how roles travel).
