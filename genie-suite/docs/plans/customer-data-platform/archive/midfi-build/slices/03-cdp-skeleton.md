# Slice 3 — CDP skeleton (tracer)

**Outcome:**
- A user with a CDP role, whose Tenant has the `cdp` entitlement, opens the CDP from the portal's launcher. They are signed in without a password prompt and land on an empty Members page for their Tenant.
- Everyone else is refused at sign-in.
- The CDP builds and ships as its own image.
- The CDP, the portal and the Dashboard all use the Genie theme from `@genie/ui`. The Dashboard looks the same as before.

## Decisions (with the user, 2026-10-20)

| # | Question | Decision |
|---|---|---|
| D1 | Where the designer token files live | **In `packages/ui/theme/`.** `midfi.tokens.json`, the generated `midfi.tokens.css` and the style-dictionary build are moved there with `git mv`, byte for byte. `AGENTS.md` and `CLAUDE.md` now say designers deliver there. The token files themselves stay untouched. `figma/` and `genie-v01.tokens.json` are not wired into any build, so they stay where they are. |
| D2 | What to extract now | **The theme and Panel** (`Panel`, `PanelEmpty`, `InfoTip`). Both the CDP and the portal really use them in this slice. Charts and KPI cards move in slice 12 (Customer analytics), the first CDP page that renders them, so their shared API is shaped by two real consumers. This is the same rule slice 1 followed. |
| D3 | Shared app shell | **Not in this slice.** The Dashboard keeps its shell. The portal keeps its layout and takes only the theme. The CDP gets its own small layout in `apps/cdp`. Extracting a shared shell is a separate decision for later. **Revisited 2026-10-21:** the CDP takes the Dashboard's shell from `@genie/ui` in [slice 3b](./03b-shared-app-shell.md). |
| D4 | Branch | Build on `feature/cdp` (handoff default). |

`04-slices.md` is updated for D2 and D3.

## Pieces

| Piece | What |
|---|---|
| `@genie/ui` theme | <ul><li>`packages/ui/theme/`: the token JSON, the generated token CSS, the style-dictionary config and its build script (`pnpm --filter @genie/ui tokens:build`).</li><li>`theme.css`, imported by each app's `app.css`. It carries what every Genie app shares: the Inter font, the token CSS, the shadcn variable mapping (`:root` and `@theme inline`), radii, spacing, shadows, motion and icon sizes, the base layer, the type-scale classes, the zh-CN font rule, and the rules behind `Panel`, `PanelEmpty` and `InfoTip`.</li><li>Dashboard-only CSS stays in `backend-laravel`: the compat aliases (`--color-genie-*`, cockpit, map, compare), the sidebar and topbar rules, `midfi-chrome.css`, the page-local rules in `midfi-bridge.css`, and `typeset.css`.</li><li>Each app's `build` runs `tokens:build` first, as the Dashboard's does today, so a token change reaches every app.</li></ul> |
| `@genie/ui` Panel | <ul><li>`@genie/ui/components/panel`: `Panel`, `PanelEmpty`, `InfoTip`.</li><li>They are moved from `DashboardPanel`, `DashboardPanelEmpty` and `DashboardInfoTip`, not copied. The Dashboard's 22 call sites import the shared ones.</li><li>**Shared components carry no copy.** Callers pass every visible or accessible string (empty-state title and message, the info button's label), so each app translates them with its own catalogue.</li><li>Dashboard call sites that relied on the English defaults now pass the same strings, so nothing on screen changes.</li><li>`missingMart` is Dashboard-only. It moves to `PanelEmpty`'s default slot at the Dashboard's call sites.</li></ul> |
| Shared ESLint config | <ul><li>`@genie/eslint-config` (`packages/eslint-config`): the Dashboard's current rules as a factory that takes the `tsconfig` path and extra ignores.</li><li>The Dashboard uses it with the same rules, so its count stays at 42.</li><li>`@genie/ui`, `@genie/i18n`, the portal and the CDP get `lint:check` scripts and pass clean. Existing findings in those are fixed, mostly import order (`eslint --fix`).</li></ul> |
| `apps/cdp` | A Laravel 13 + Inertia + Vue app, created the way `apps/tenant-portal` was:<ul><li>Pest, pnpm, Octane `~2.17.5`, `genie/auth` through the path repository, `@genie/ui` and `@genie/i18n`.</li><li>Dev server on :8002 (the realm's `cdp` client already allows it), Vite on 5175.</li><li>EN / MS / ZH catalogues and a language switcher.</li><li>`CONTEXT.md`: the *Customer Data Platform* terms move here from `backend-laravel/CONTEXT.md`, and `CONTEXT-MAP.md` points to it.</li></ul> |
| CDP: database | <ul><li>Its own database, `genie_cdp` (`genie_cdp_testing` for tests), separate from the control plane and the warehouse. It shares the dev Postgres instance; no code assumes it does.</li><li>Tables: `tenants` (ID as claimed from the portal, name), `users` (Tenant, `idp_subject` unique, name, email), sessions, cache, jobs, and the package's `genie_auth_sso_sessions`.</li><li>There is no `members` table yet; slice 4 adds it, together with the Tenant scoping that every Member table needs.</li></ul> |
| CDP: sign-in | <ul><li>`genie-auth` config: `mode` `sso` only (the CDP is SaaS only), `'product' => 'cdp'`, client `cdp`.</li><li>So sign-in requires the `cdp` entitlement and at least one CDP catalogue role. `genie-auth` checks both.</li><li>`ProvisionCdpUser`: creates the Tenant row by claimed ID if missing, then finds the user by subject or creates one. There are no pre-existing local users, so there is no linking by email.</li><li>Back-channel logout comes from the package.</li></ul> |
| CDP: pages | <ul><li>`/` redirects to `/members`.</li><li>`/members`, gated by `Identity::can(Permission::ViewCdp)`: an empty Members page, a `Panel` with a `PanelEmpty` ("No Members yet").</li><li>`CdpLayout`, the CDP's own layout: header with Tenant name, Members nav, language switcher, account link and sign out.</li></ul> |
| CDP: Docker | An `apps/cdp/Dockerfile` following the portal's: build context is the repo root, `COMPOSER_MIRROR_PATH_REPOS=1`, and no Node at runtime. There is no staging compose entry, the same as the portal; the deployment model is still an open question. |
| Portal | <ul><li>`app.css` imports the shared theme; the placeholder theme is removed.</li><li>`PORTAL_CDP_URL=http://localhost:8002` in `.env.example`, so the launcher shows the CDP tile.</li><li>The layout is unchanged (D3).</li></ul> |
| Dev tooling | <ul><li>`infra/keycloak/sso_smoke.py`: new CDP steps.</li><li>The Keycloak README and the handoff: how to run the CDP on :8002.</li></ul> |

## Verification

- **Dashboard, no visible change:**
  - Built CSS compared before and after. Rules may move within the bundle; any difference that is more than a reorder is explained.
  - Screenshots of Overview, Sales, Customers and Loyalty before and after (headless Chrome, local mode) match.
  - The baseline counts in [`handoff.md`](../handoff.md) are unchanged or better.
- **CDP (Pest)**, with `FakeKeycloak`:
  - SSO sign-in provisions the Tenant and the user;
  - a second sign-in reuses them;
  - a missing entitlement or missing role is refused;
  - `/members` needs sign-in and `cdp.view`;
  - back-channel logout ends a CDP session.
- **CDP frontend:** `vue-tsc`, `lint:check` and the build pass.
- **Portal:** 51 Pest tests still pass; `vue-tsc`, `lint:check` and the build pass; pages checked in headless Chrome with the Genie theme.
- **Packages:** `genie-auth` 55 pass; `@genie/ui` and `@genie/i18n` lint clean; i18n tests pass.
- **End to end:** `sso_smoke.py` against real Keycloak, with the portal on :8001, the Dashboard in SSO mode on :8010 and the CDP on :8002:
  1. The launcher shows the CDP tile.
  2. The CDP opens without a password prompt, on the right Tenant, at Members.
  3. A user without a CDP role is refused.
  4. Deactivating a user ends their CDP session.
- **Docker:** the CDP image builds from the repo root; `/up` returns 200 and `/` redirects to SSO. The Dashboard and portal images still build.

## Not in this slice

- A shared app shell (D3).
- Charts and KPI cards (D2, slice 12).
- Members, consent and Tenant scoping of CDP data (slice 4).
- The `api`, `api-consumer` and queue runtime roles. They come with the slices that need them (5, 9, 13).
- A Prettier config shared across apps.

## Result (2026-10-20)

| Check | Result |
|---|---|
| CDP (Pest) | 17 passed: sign-in provisions the Tenant and user and a later sign-in refreshes them; another Tenant, a missing entitlement and a missing role are refused with no rows created; `/members` needs sign-in and a CDP role (all four catalogue roles get in); back-channel logout and sign-out; `/up`; the locale switch; every `__()` string has an MS and ZH entry. |
| CDP frontend | `vue-tsc`, `lint:check`, Pint and the build pass. |
| Portal | 51 passed; Pint, `vue-tsc`, `lint:check` and the build pass. |
| `genie-auth` | 55 passed. |
| Packages | `@genie/ui` and `@genie/i18n` lint clean; the i18n tests pass (4). |
| Dashboard | <ul><li>Pest: 344 tests, 3 failures, all baseline ones (MartScope, the flaky "sorts same-day insights", SharedInsights ask page). The other two baseline failures passed this run.</li><li>15 type errors, 42 lint errors, 2 failing vitest (`periodPicker`) and the same 4 Pint files: unchanged.</li></ul> |
| Dashboard, no visible change | <ul><li>**Screenshots:** all eight pages (Overview, Performance, Sales, Operations, Menu, Customers, Loyalty, Ask), headless Chrome in local mode, before vs after. They match byte for byte, except where the same build also differs between its own runs: the animated charts on Customers and Overview (the Overview hourly line is missing in some runs of either build).</li><li>**Built CSS:** the differences are the renamed Panel rules (`dashboard-surface` → `midfi-surface`, `dashboard-info-tip` → `midfi-info-tip`), the moved rules reading the token names rather than the Dashboard's aliases for the same tokens, the base layer reordered, and the unused Inter `@import` removed.</li><li>**Font:** the self-hosted Urbanist build (`fonts-*.css`) is byte-identical.</li></ul> |
| CDP and portal in the browser | <ul><li>CDP Members page in EN, MS and ZH (headless Chrome, signed in through Keycloak).</li><li>Portal launcher and Users page.</li><li>All render in Urbanist, and ZH falls back to Noto Sans SC.</li></ul> |
| End to end: real Keycloak, portal :8001, Dashboard SSO :8010, CDP :8002 (`sso_smoke.py`) | All 17 steps pass:<ul><li>the launcher shows both tiles;</li><li>the CDP opens on the right Tenant at Members;</li><li>back-channel logout ends the CDP session;</li><li>a new user with no CDP role is refused, and opens the CDP once a Tenant admin grants `cdp:marketer`;</li><li>deactivation ends the CDP session.</li></ul> |
| Docker | <ul><li>The CDP, portal and Dashboard images build from the repo root.</li><li>The CDP image (FrankenPHP's default server on :80) answers `/up` with 200, and `/` and `/members` redirect to `/auth/sso/redirect`.</li></ul> |

Changes from the design, found while building:
- **Font.**
  - The design said the theme carries "the Inter font". Inter was imported but no `font-family` ever used it. The tokens name Urbanist, which the Dashboard self-hosts through `laravel-vite-plugin`.
  - So `@genie/ui/fonts` exports `genieFonts`, the font list each app passes to `laravel({ fonts })`, with `@fonts` in `app.blade.php`. Every app now self-hosts the same Urbanist build, and the Inter download is gone.
  - The CDP and the portal load Noto Sans SC for `zh_CN`, as the Dashboard does.
- **Tailwind sources:** `theme.css` scans `@genie/ui` itself, so an app's `app.css` needs an `@source` line only for other packages.
- **Portal:**
  - `TenantForm` binds its form through `defineModel('form')`, because the shared lint config flags prop mutation.
  - The empty example Unit suite was removed.
  - The users-page test gave the admin a random Faker name, so the name-ordered list was flaky. The admin is now "Owner".
- **CDP:**
  - Its Tenant and User models mirror the portal's claims: the Tenant ID as claimed, the user by `idp_subject`.
  - `LocaleId` and `LocaleCookie` are copied from the Dashboard. They are a candidate for a shared PHP package once a third app needs them.
- **Glossary:** the CDP terms moved to [`apps/cdp/CONTEXT.md`](../../../../../../apps/cdp/CONTEXT.md). `backend-laravel/CONTEXT.md` points there.

Follow-ups, not done here:
- The Dashboard's Blade view still links Hanken Grotesk, which is unused, and a second Google copy of Urbanist 600/700. Both could go.
- The vitest, type and lint baselines in the Dashboard.
