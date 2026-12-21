# W3 notes (shell and slide-in)

Read this and `slice-W3.md` after a compaction, before any code.

## Where things are

- Shell: `apps/cdp/resources/js/layouts/CdpLayout.vue` (groups, embed branch, toasts), `components/shell/CdpShell.vue` (SidebarProvider, topbar, scroll region), `CdpRail.vue` (side menu, `isOpen`/`choose`), `CdpRailGroup.vue`, `CdpTopbar.vue`, `RecordSlideIn.vue`, `resources/js/records.ts` (messages, `startEmbedded`, `reportPage`).
- `RecordHead.vue` (kinds seg|camp|auto|vch|tier); `id-tile` CSS in `resources/css/components.css`; embed CSS ~6420-6560 of `components.css`; `.rec-*` slide-in CSS ~6242.
- Home: `Pages/Home.vue`, `app/Home/Http/HomeController.php` (`shortcuts()`), `app/Home/RecordType.php`, `app/Home/RecentRecords.php`, `app/Home/Http/RecordOpening.php` (route middleware `RecordOpening::class.':campaign'`), `components/home/JumpBackIn.vue`, `RecordTile.vue`, `types/cdp.ts` (`HomeShortcut`, `RecentRecord`).
- Campaign cards: `Pages/Campaigns/Performance.vue` `CARDS`/`cards`; `app/Campaigns/CampaignPerformance.php` `overview()`.
- Shared props: `app/Http/Middleware/HandleInertiaRequests.php` (`nav`).
- genie-auth: `packages/genie-auth/src/Identity.php` (`fromClaims` reads only own client's roles), `Access/Product.php`, `config/genie-auth.php`; portal launcher rule `apps/tenant-portal/app/Http/Controllers/LauncherController.php`.
- Prototype: `shell.js` 1144-1152 (rail markup), 5409-5422 (`.prail` CSS), 3027-3066 (`trailOf`, `frameHead`), 1385-1391 + 5445-5447 (trail CSS, `.tb-ent`), 5557 (`oneGroup`), 71-162 (embed CSS: sticky tabs, one column, tight tables, lift), `slidein.js` 275-310 (title icon, toast, lift, changed → redraw).

## Plan

1. SH-15 italics, SH-2 one group, SH-19 setup href.
2. Home: ROI card, banner shortcut, Automations in Jump Back In.
3. Trail (SH-3, SG-11): layout prop `trail`, topbar renders it, `.tb-ent` on scroll.
4. Product rail (SH-1): `@genie/ui` `ProductRail`, Identity product roles, CDP config URLs.
5. Slide-in (SH-8..11, redraw).
6. Tests, docs (provisional "Record slide-ins", hitl-details call for the rail).

## Calls

- **Product rail (SH-1):** a shared `@genie/ui` `ProductRail` (Lucide BriefcaseBusiness, ChartColumn, UsersRound, CircleHelp; the open product's tile `--product-tile`, the kit's indigo `#a5a1ff`), so the Dashboard and the portal can take it later. Which products show follows the Tenant Portal's launcher rule: the Dashboard when `GENIE_DASHBOARD_URL` is set, the Tenant has it and the person holds a Dashboard role (`Identity::mayOpen`, reading `resource_access` for every client, `genie-auth.product_clients`); Back Office and Help only once `GENIE_BACKOFFICE_URL` / `GENIE_HELP_URL` are set (no such apps yet). Left out under 768px, where the side menu is a sheet; the side menu's own Tenant tile hides from 768px, since the rail carries it (v1.1).
- **One group open (SH-2):** the current page's group opens on each visit; opening another closes it (v1.1 `oneGroup`); not kept across pages.
- **Trail (SH-3, SG-11):** shown on record pages and builders only, list → kind pill (+ the record's name on a record page once its header has scrolled away). On phones the name is hidden and the list's name ellipsises (the prototype overlaps at 390).
- **Italics (SH-15):** a global `font-style: normal` on em/i/cite/var/dfn/address; WhatsApp `_italic_` keeps its italics (`.msg-italic`), since that is the message as sent.
- **Overall ROI on Home:** Campaign Performance's headline for Home's period, the same card and link as there (`campaignCards.ts`); its outlets note follows Home's outlets.
- **Slide-in title tile (SH-8):** by record kind from the record's URL (no markup sent across frames); a Member's initials come from `data-record-initials`, a person icon when the Member has no name.
- **Slide-in body (SH-9):** tabs pinned 8px from the top on a ground-coloured band; they wrap rather than keep one line, so every tab stays in view. The embed's `overflow-x` is `clip`, not `hidden` (hidden made the body a scroller and the tabs never stuck). Cards one column also while lifted (`.rec-cols`, breakpoint grid classes).
- **Dialog lift (SH-10):** v1.1's handshake (`lift` → `lift-rect` → pin → `lift-ready` → grow → `lifted`); a dialog is any `[role=dialog|alertdialog]` outside a popper wrapper. The page's own breakpoints see the window's width while lifted; the record pages' grids are held to one column, other phone rules may relax behind the dialog.
- **Toast (SH-11):** the frame forwards its flash toast; the window shows it and posts Undo; any non-GET visit on the window while a record is open reloads the record. Undo now posts with `preserveState` everywhere, so the page (and an open slide-in) stays as it was. Toasts take pointer events over the modal slide-in, and pressing one does not close it.
- **Live redraw:** `changed` → `router.reload()` at once (keeps the frame); nothing reloads on close.

## Progress

- All rows built: SH-1, SH-2, SH-3/SG-11, SH-8, SH-9, SH-10, SH-11, SH-15, SH-17, SH-18, SH-19, Home Overall ROI, live redraw.
- Tests: `tests/ui/specs/shell.spec.ts` (rail, trail), `parity.spec.ts` (one group), `slide-in.spec.ts` (tile, pinned tabs, tight tables), `journeys/slide-in.spec.ts` (redraw at once; Automation Turn Off: lifted dialog, toast outside, Undo); Pest `tests/Feature/SuiteProductsTest.php`, Home and Jump Back In tests, genie-auth `CatalogueTest`.
- Pre-existing Pest failures, not W3's: Arch (`App\DemoTenants\CheckDemoTenant`), Consumer sign-in and Idempotency tests (this worktree's `.env` sets `OTP_TEST_PHONES` to the tests' phone).

