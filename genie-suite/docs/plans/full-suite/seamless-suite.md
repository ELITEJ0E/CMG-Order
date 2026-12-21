# Full suite: one seamless product for staff

**Status:** Draft, 2026-12-03. The goal is the user's; the order of work below is a proposal. S1 is done (`a9df6aeb`); S2 is next.

> "Our goal is to build a product suite that is seamless, integrated. Repo can split, but the user experience needs to be seamless." (the user, 2026-12-03)

[`README.md`](./README.md) plans what the systems say to each other: the Mini Program Backend and the CDP. This file plans what staff see across the Back Office, the Dashboard and the CDP. Whether genie-backoffice moves into genie-suite is **not decided**, so nothing here depends on it: every step says what changes under each answer.

## What seamless means

| A seam staff would feel | What removes it | Today |
|---|---|---|
| Signing in more than once | Every staff app signs in through Keycloak; signing out of one signs out of all | Dev: the Dashboard and the CDP. Staging: only the CDP. The Back Office has its own users. |
| Each product looks and moves differently | One shell: the same sidebar with the Tenant's logo and a product switcher, showing the products the Tenant's Entitlements open | `@genie/ui`'s `app-shell` is used by the Dashboard only; the Back Office is Blade |
| Addresses that are an IP and a port | One name per product under one domain, over HTTPS | Staging is an IP over HTTP, a port per app |
| Two homes for staff | The Back Office is the home ([ADR-047](../../adr/047-the-back-office-is-the-staffs-home.md)) | The Tenant Portal is being removed (S1) |
| Two names for one thing | A Business is a Tenant; an Outlet has one ID everywhere | Tenant: on the integration branch. Outlet: [HITL 2](./hitl.md) |
| Signing up in one place, set up in another | One sign-up creates the Tenant with its Plan | The landing site's onboarding knows no Tenant |

The shell's design comes from the Back Office hi-fi ([`reference/`](../../backlog/backoffice/reference/)): it already draws one sidebar for Back Office, Dashboard and CDP.

## Order of work

### The suite's side: needs no one else

| Step | What | Done when |
|---|---|---|
| S1 | **Remove the Tenant Portal** (ADR-047; [map](./slice-portal-removal-map.md)) | Nothing names it outside history; tests pass |
| S2 | **Staging by name.** A reverse proxy (Caddy) on :80/:443 routes by host name. Every name is built from one `SUITE_DOMAIN`: `<ip>.sslip.io` until there's a domain, then the domain, with nothing else changing. Staging is VPN-only (the user, 2026-12-03), so Let's Encrypt can't reach it: plain HTTP by name for now, as Keycloak already runs there; HTTPS comes with the domain. sslip.io answers with a private IP, which some routers' DNS-rebinding protection drops: if a tester's name doesn't resolve, the fallback is the VPN's own DNS. Keycloak's hostname, the apps' URLs and the realm's redirect URIs follow it. The ports close once each product answers by name. | `cdp.`, `dashboard.` and `auth.` answer on staging, over HTTP to anyone on the VPN |
| S3 | **The Dashboard signs in through Keycloak on staging.** Its client goes into the staging realm. Each staging Tenant gets an Organization whose `tenant_id` is the Dashboard's ID for it, and each user a Keycloak user with the same, verified email: the Dashboard links them on first sign-in and they keep their history (`ProvisionSsoUser`). | Signing in to one opens the other without a password; signing out of one ends both |
| S4 | **One shell.** The CDP moves onto `@genie/ui`'s `AppShell`, and the shell gets the product switcher. A *suite manifest* says which products exist, each one's URL per environment and the Entitlement that shows it. The manifest's home (config, a package, or served by the Back Office later) is decided here, as an ADR. | The Dashboard and the CDP show the same sidebar, and switching between them looks like one app |
| S5 | **A staging smoke test** for S2 to S4, run after each deploy: `sso_smoke.py` against the staging names | Green on staging |

### The Back Office's side: waits on the mini-program team

The team has not agreed to any of it yet (the user, 2026-12-03).

| Step | What | Merge or split changes |
|---|---|---|
| B1 | **Land the integration.** genie-backoffice's `feature/mp-cdp-integration` (17 commits, on this laptop only, not pushed) reviewed by the team and merged; the suite's CDP side merged to `main` | Nothing |
| B2 | **The Back Office on staging, by name** (`backoffice.`, `mini.`, `api.`) | Split: its own compose on the suite's Docker network, deployed by its own job. Merged: services in the suite's compose. |
| B3 | **The Back Office signs in through Keycloak,** a Business is a Tenant, and it takes over Tenants, staff, Roles and Entitlements (ADR-047) | Split: `genie/auth` from a package registry, or the same OIDC claims by hand. Merged: a path repository. |
| B4 | **The shell in the Back Office.** Its screens are Blade; the shell is Vue. Either the hi-fi Back Office is built in Inertia and Vue, or the shell is offered in a form Blade can render. | Split: `@genie/ui` from a registry, versioned. Merged: from source. |
| B5 | **The whole journey on staging:** a staff user signs in once and moves through Back Office, Dashboard and CDP; a customer signs in on the Mini Program, orders and pays, staff refund it in the Back Office, the CDP moves the Member's points, and the order reaches the Dashboard | Nothing |

With split repos, a Back Office one `@genie/ui` version behind is a visible seam: a split needs a rule for how fast each app takes a new shell.

## Decisions for you

### 1. One repo or two

- **Decision:** does genie-backoffice move into genie-suite?
- **Options:**
  1. Merge ([proposal](../../backlog/backoffice/merge-proposal.md)).
  2. Stay split; shared packages through GitLab's package registry.
- **Recommendation:** none yet; the team's view first. The suite's steps S1 to S5 hold under either.
- **If you don't answer:** S1 to S5 go ahead; B2 to B4 wait.
- **Details:** this file, the table above.

## Log

- 2026-12-03: The user set the goal (seamless; repos may split), made the Back Office the staff's home and removed the Tenant Portal (ADR-047). The repo question stays open. The team hasn't agreed to the Back Office steps. S1 started. Staging is VPN-only, so S2 is HTTP by name until there's a domain.
- 2026-12-03: S1 done in `a9df6aeb`. Tests green apart from 2 CDP arch failures on `CheckDemoTenant.php` that predate it. Not run: `sso_smoke.py` (needs the servers). Left for the user: dropping the portal's dev databases and logins, and its clients in the live dev realm.
