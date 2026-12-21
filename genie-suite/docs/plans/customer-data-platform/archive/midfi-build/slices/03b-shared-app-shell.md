# Slice 3b — Shared app shell

**Outcome:**
- The CDP looks like the Dashboard: the dark sidebar rail with the nav, the user menu in its footer and "Powered by Genie", and the sticky topbar with the page title and the language switch.
- Both apps draw that chrome from one shell in `@genie/ui`, so a change to it reaches both.
- The Dashboard looks the same as before.

## Decisions (with the user, 2026-10-21)

| # | Question | Decision |
|---|---|---|
| D1 | How the CDP gets the Dashboard's look | **A shared shell in `@genie/ui`.** This reverses slice 3's D3 ("a shared app shell is a later decision"). A copy in `apps/cdp` was rejected: the two would drift, and every fix would be made twice. |
| D2 | Which apps use it | **The Dashboard and the CDP.** The portal keeps its own layout for now; it can take the shell later. |
| D3 | When | **Before slice 4,** so Members is built inside the final chrome. |
| D4 | What the CDP shows at the top of the rail, where the Dashboard shows `public/brand/logo.png` (the Hungry House logo, the same for every Tenant) | **The Tenant name as text,** from `auth.tenantName`. No Tenant logo exists in the portal yet; a per-Tenant logo is a later item for both apps, and the Tenant name becomes its alt text. The Dashboard's logo alt text, "Space Burgers" today, becomes the Tenant name now. The shell takes the brand as a slot, so either app can change it alone. |

## Pieces

| Piece | What |
|---|---|
| `@genie/ui/components/app-shell` | Moved from the Dashboard's `components/layout/`, not copied:<ul><li>`AppShell`: `SidebarProvider` with the open state kept in local storage (`sidebar_state`), the sidebar, `SidebarInset`, the topbar and the content area (`max-w-[1440px]`, or `1680px` when wide).</li><li>`AppSidebar`: the rail, its collapse and expand buttons, one "Menu" group of nav items, an optional secondary group, the footer with the user menu and "Powered by Genie".</li><li>`AppTopbar`: the sticky bar with the mobile sidebar trigger, the page title, a `filters` slot and an `actions` slot.</li><li>`NavUser`: the user button and its menu (account link and sign out), with a slot for extra menu items.</li></ul> |
| Shell API | <ul><li>**No copy** (the slice 3 rule): callers pass every visible or accessible string, as a `labels` prop (Menu, Collapse sidebar, Expand sidebar, Manage account, Log out, Powered by).</li><li>**No routing logic:** a nav item is `{ id, label, icon, href, active, badge?, disabled? }`. The caller works out `href` and `active`. The Dashboard keeps its filter-preserving links and its `/menu` and `/performance` matching in its own code.</li><li>Slots: `brand` (expanded rail), `monogram` (collapsed rail), `filters`, `actions`, `user-menu-items`, and the default slot for the page.</li><li>The sign-out target is a prop, so each app passes its own route.</li></ul> |
| `@genie/ui` theme | The rules behind the shell move from the Dashboard's CSS to `theme.css`, merged where they are defined twice: `.sticky-bar` (in `app.css` and `midfi-bridge.css`), `--app-topbar-height`, `.midfi-top-title`, the rail colours on `[data-sidebar="sidebar"]`, `.midfi-nav-icon`, `.midfi-genie-by`, `.hide-scrollbar`, `.main-transition`, and the topbar control height. The rail tokens are already in `midfi.tokens.css`. Filter pills, `.askbtn` and `.iconbtn` stay in the Dashboard: only its topbar uses them. |
| Dashboard | <ul><li>`AppLayout` uses the shared `AppShell`. It passes the logo and burger monogram, its nav items, the filter bar, and its topbar actions (CSV import on Overview, Export, the Genie Insights toggle) through the slots.</li><li>The Insights rail stays Dashboard-only, inside the default slot.</li><li>Local mode keeps "Profile settings" and `UserSettingsModal` through `user-menu-items`.</li><li>Dead code removed: the old root-level `AppSidebar.vue`, `NavMain`, `NavProjects`, `TeamSwitcher` and `AppLogo`. Nothing imports them (`AppLogoIcon` is still used by the auth layouts and stays).</li></ul> |
| CDP | <ul><li>`CdpLayout` uses `AppShell`: the Tenant name in the rail (D4), a Members nav item, the language switch in the topbar's actions, and the page title in the topbar instead of an `h1` in the page.</li><li>"Manage account" and "Sign out" move from the header to the user menu.</li><li>New strings get MS and ZH entries (`AppTest` checks).</li></ul> |

## Verification

- **Dashboard, no visible change:**
  - Screenshots before and after (headless Chrome, local mode) of Overview, Performance, Sales, Operations, Menu, Customers, Loyalty and Ask, plus the collapsed rail, the open user menu and a mobile width.
  - Built CSS compared before and after; any difference beyond moved rules is explained.
  - The baseline counts in [`handoff.md`](../handoff.md) are unchanged or better.
- **CDP:**
  - Pest stays green (17).
  - Screenshots in EN, MS and ZH next to the Dashboard's, expanded and collapsed, and at a mobile width.
  - `vue-tsc`, `lint:check`, Pint and the build pass.
- **Packages:** `@genie/ui` `lint:check` clean.
- **End to end:** `sso_smoke.py` passes all 17 steps.

## Not in this slice

- The portal's layout (D2).
- A per-Tenant logo (D4).
- Links between products in the rail (P5 in the product doc).
- Members (slice 4).

## Result (2026-10-21)

| Check | Result |
|---|---|
| Dashboard, no visible change | <ul><li>**Screenshots:** all eight pages, the open user menu, the collapsed rail, and a mobile width (390px) with the sidebar sheet closed and open. Headless Chrome in local mode, before vs after: all pixel-identical. Operations differs between two runs of the old build too (an animated chart), and the new build's shot matches one of them exactly.</li><li>**Built CSS:** the shell rules moved from the Dashboard's CSS to `@genie/ui/theme.css` and were merged. Removed: the unused utilities of the deleted dead components (`w-48`, `bg-sidebar-primary`, the `TeamSwitcher` and `NavMain` state variants), the dead `.sidebar-transition` and `.sidebar-collapsed*` rules, `.sticky-bar::before { display: none }`, `height: auto` and `overflow: visible` (both already the defaults), and `--app-outlet-filter-height` (used nowhere else). The global `.filters` became `.sticky-bar .filters`; nothing else uses the class.</li><li>**In the browser:** the nav links keep the filters, "Profile settings" opens the settings dialog, and "Log out" signs out.</li></ul> |
| Dashboard baseline | Pest 344 tests with the same 5 baseline failures; 15 type errors (the same ones), 42 lint errors (the same files), 2 failing vitest (`periodPicker`) and the same 4 Pint files: unchanged. |
| CDP | <ul><li>Pest 17 passed; `vue-tsc`, `lint:check`, Pint and the build pass.</li><li>Screenshots in EN, MS and ZH, expanded (with the user menu open) and collapsed, and at mobile width, signed in through Keycloak as `owner@genie.test`. The rail shows "Hungry House", the collapsed rail shows "H", the topbar has the page title and the language switch, and the page has one `h1`.</li><li>"Manage account" links to Keycloak's account page, and "Sign out" in the user menu ends the session (the next visit asks Keycloak for a password).</li></ul> |
| Portal, `genie-auth`, packages | Portal 51 passed and clean; `genie-auth` 55 passed; `@genie/ui` and `@genie/i18n` lint clean; i18n tests 4 pass. |
| End to end (`sso_smoke.py`, Dashboard SSO :8000, portal :8001, CDP :8002) | All 17 steps pass. |

Changes from the design, found while building:
- **Shell API:**
  - A nav item takes an optional `tooltip`, so the Dashboard builds its badge tooltip copy (such as "…, later phase") itself. No item has a badge today.
  - `labels` also carries `toggleSidebar` (the mobile trigger and the rail's drag handle) and an optional `poweredByTitle`. `SidebarTrigger` and `SidebarRail` take a `label` prop for that, defaulting to the old English text.
  - A `padded` prop (default true) replaces the old `showInsightsRail` in the shell, so the shell knows nothing about Genie Insights. The Dashboard passes `padded=false` when its Insights rail lays out its own panes.
  - Attributes on `AppShell` land on the main region, which is how the Dashboard keeps `data-page-export-root`.
  - `@genie/ui` peer-depends on `@inertiajs/vue3` (for the sign-out `Link`), as `@genie/i18n` already does.
- **Dashboard:**
  - Its topbar actions moved into `components/layout/TopbarActions.vue`.
  - `useLayoutState` was removed: the old shell passed its state to the page slot, and no page used it.
  - The topbar control-height rule lost its `:not(.fpill):not(.askbtn):not(.iconbtn)` exclusions, because those controls already have exactly that height.
- **CDP:**
  - The collapsed rail shows the Tenant's initial.
  - The user menu keeps "Sign out" as the CDP's label (the Dashboard says "Log out").
  - The unused "Customer Data Platform" catalogue entry was removed.

Follow-ups, not done here:
- The mobile sidebar `Sheet` still has its sr-only title and description ("Sidebar", "Displays the mobile sidebar.") hard-coded in the `@genie/ui` primitive.
