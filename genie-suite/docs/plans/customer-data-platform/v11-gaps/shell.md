# v1.1 gaps: shell, shared pieces, Home, Calendar, Setup, Settings (SH)

Prototype paths are under `reference/CDP Prototype v1.1/`; ours under `apps/cdp/resources/js/` (Vue, CSS) or `apps/cdp/` (PHP). Most shell changes are v1.1 shell.js's "Beely Suite Shell v1.1" layer (`shell.js:5397–5707`, Waves 1–4, 28 Nov). tablefilter.js and styles.js changed nothing visible (URL filters, pager classes, `data-nosort`). calendar.html, setup.html and changelog.html did not change since v1.0.

## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| SH-1 | **Product rail.** A narrow dark rail left of the side menu: the merchant's logo at the top, then Back Office, Dashboard and CDP (current, highlighted), and Help at the foot, each a Lucide icon with its name under it. The side menu loses its tenant tile to it. | `shell.js:1144–1152` (markup), `5409–5422` (`.prail`), `619–622` (icons) | `components/shell/CdpShell.vue`, `CdpRail.vue` (tenant tile in the menu header): none | New data: a Dashboard URL and a Help URL in config (`packages/genie-auth/config/genie-auth.php:29` has only `portal_url`); Back Office is not a suite app (link or leave out) | L |
| SH-2 | Side menu keeps one group open: opening a group closes the others, and the current page's group opens on load. Ours lets several stay open and remembers them. | `shell.js:5557` (`oneGroup`) | `components/shell/CdpRail.vue:70` (`isOpen`, `sessionStorage cdp.rail.open`) | UI only | S |
| SH-3 | **Top-bar trail.** A record or builder page's top bar reads "All Segments / [kind tile] Segment" with the list linked, and swaps in the record's name once its header scrolls away. A builder declares it on its back link (`a.crumb.back[data-list][data-kind][data-idt]`). Ours shows a back chevron and the kind only (Tier shows "Gold", not "Tier"). Same gap as SG-11 and the orders note. | `shell.js:3036–3066` (`TRAIL_IDT`, `trailOf`, `.tb-ent`), `1385–1391` (CSS), `5582` (`ehWatch`); `builder.html:24` | `components/shell/CdpTopbar.vue:87` (`<h1>` title), `trail.ts` (`previousStep`) | UI only (each page passes its list's href and label and its kind) | M |
| SH-4 | Filter bar (period and compare pills) pinned under the top bar as the page scrolls. | `shell.js:5449`, `5573` (`pbar`) | `components/analytics/PeriodPicker.vue:34`; `css/components.css:1625` (`.filter-bar`), `1764` (`.page-bar`), neither sticky | UI only | M |
| SH-5 | Held table headers: a table taller than 360px keeps its header row in view while the page scrolls. Ours puts `position: sticky` on `th` inside a horizontal scroller, so it never holds. | `shell.js:5600` (`thStick`) | `css/components.css:18–21` (`.data-tbl-wrap` overflow-x), `81` (`th` sticky); `.data-tbl-pin` (25–35) is unused | UI only | M |
| SH-6 | The period and compare pills lose their hover text (the date range moves into the pill's menu). | `shell.js:2758`, `2763` | `components/analytics/PeriodPicker.vue:41`, `52` (`:title`) | UI only | S |
| SH-7 | **Compare with.** Every figure can be ticked (no cap of four), 8 compare colours, and a series on its own axis is labelled "(own scale)". Ours disables boxes past the cap, has 4 colours and labels "(right scale)". | `shell.js:4725` (`COMPARE_COLORS`), `4892`, `~5006` (`capTicks(){}` emptied), `5044` | `components/measure/CompareToggles.vue` (`full`); `trend.ts:132`; `components/charts/TrendChart.vue:266`; cap applied in `Pages/Lifecycle/Measure.vue:290`, `Orders/ContributionMeasure.vue:161`, `Orders/HabitsMeasure.vue:198`, `Referrals/Measure.vue:197`, `Vouchers/Measure.vue:272`, `Campaigns/Measure.vue:346` | UI only | M |
| SH-8 | Slide-in title bar shows the record's kind tile (or a member's initials) before its name. | `slidein.js:94–99`, `275–289`; `shell.js:186` (`icon()`) | `components/shell/RecordSlideIn.vue:159–170` (title only); `records.ts` `reportPage` sends the title only | UI only (the framed page also reports its kind) | S |
| SH-9 | Slide-in body: tabs stay pinned at the top of the frame, cards stack in one column, and a wide table scrolls inside its card ("tight") rather than the frame. | `shell.js:71–162`, `313` (`tight`), `325` (`stick`) | `css/components.css:6325–6450` (embed rules: no sticky tabs, no one-column rule) | UI only | S |
| SH-10 | A dialog opened inside a slide-in lifts out to cover the whole window (the frame posts it to the outer page), rather than being clipped to the frame. | `shell.js:260` (`lift`); `slidein.js:303` | none (`records.ts` messages: page, visit, changed, close) | UI only | M |
| SH-11 | A toast raised inside a slide-in shows on the outer page, with its Undo. Ours renders the frame's own Toaster inside the frame. | `shell.js:253` (`__esToast`); `slidein.js:296` | `layouts/CdpLayout.vue:268` | UI only | S |
| SH-12 | **Form Standard controls.** Dates typed or picked as DD/MM/YYYY with a Beely calendar, times picked from a list shown as "9:00pm", Beely select lists, fields on a width ladder. Ours uses the browser's native date, time and select. | `kit-fields.js:68–81` (doc), `~576+` (`KIT_ENHANCE`) | native date: `components/campaigns/builder/GoalStep`, `WhenStep`, `WhereStep`, `components/member/AddMemberDialog`, `Pages/Loyalty/Edit`, `Members/Edit`, `Rewards/Edit`, `Vouchers/Edit`; native time: `WhenStep`, `Pages/Messaging/Rules`, `Vouchers/Edit`; native select: `components/member/DoNotMarketDialog` | UI only (the design system has no date picker: a new `@genie/ui` control) | M |
| SH-13 | Choice cards: the radio dot at the left, two columns (three only when there are exactly three), and the group is a radio group that arrow keys move through. Ours puts the radio at the right and auto-fits columns. | `kit-fields.js:384` (`ochipHtml`, `.bpk`), `391` (`ochipGrid`) | `css/components.css:5415–5500` (`.ochip`, `.ogrid` `minmax(185px,1fr)`); used by TriggerStep, WhenStep, FollowUpDialog, Content/Edit, Members/Imports/Create, Messaging/Rules, Messaging/Template, Rewards/Edit, Vouchers/Edit | UI only | S |
| SH-14 | Back and Continue carry words only (no arrows). | `kit-fields.js:478` | `Pages/Vouchers/Edit.vue:782–784`; `Pages/Members/Imports/Create.vue:458–461` | UI only | S |
| SH-15 | No italics anywhere. | `shell.js:5549` (`em,i,cite`) | `css/components.css:1992–1995` (`.list-none`), `11577–11585` (`.lf-v.na`); `components/member/MemberOrders.vue:79` | UI only | S |
| SH-16 | **Settings view sections.** A settings page is a stack of sections, each with its heading and a scope line, a card capped at 1080px, summary rows, go-rows that open a sub-page, an instant On/Off switch that saves at once with an Undo toast, and a note line. Ours builds each settings page ad hoc from `Panel` and `.mac-row`. | `shell.js:5651` (`BK.vsec`), `5661` (`BK.go`), `5668` (`BK.sw`), `5687` (`BK.dialog`) | none (Products, Loyalty Rules, Messaging Rules, Referral Rules, Credits, Test Phones each their own) | UI only | M |

## Home (`home.html` → `Pages/Home.vue`, /)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| SH-17 | All Shortcuts lacks **New Banner or Pop-up** ("Put a banner or pop-up in the Mobile App or Mini Program"). HITL 59 left it out because banners were not built; Content now is (`/content/create`). | `home.html:42` | `Pages/Home.vue` shortcuts; `types/cdp.ts:1253` (`HomeShortcut`); `app/Home/Http/HomeController.php:80–87` | UI only, plus a `banner` key gated as `ContentController` | S |
| SH-18 | Jump Back In includes Automations (cyan sync tile). Ours records Campaign, Voucher and Segment only; its empty text names those three. | `shell.js:1257` (`REC` `'auto.html'`), `726–743` (tile) | `app/Home/RecordType.php`; `components/home/JumpBackIn.vue:41` | Existing data (`automations` table; record the visit from `Automations/Show` as the others do) | S |

Overall ROI card: see Reopened.

## Calendar (`calendar.html` → `Pages/Calendar.vue`, /calendar)

No gaps. calendar.html did not change; `calendar-kit.js:34–35`, `99–100` adds an Automation event kind (see Notes).

## Setup (`setup.html` → `Pages/Setup.vue`, /setup)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| SH-19 | "Set up referrals" opens the Referral Rules view page, not its edit form (v1.0 had `?edit=1`). | `shell.js:13` (`CDP_SETUP`, `href:'referral-rules.html'`) | `app/Home/SetupStep.php:36` (`/referrals/rules/edit`) | UI only | S |

## Settings: Beely Products (`settings-products.html` → `Pages/Settings/Products.vue`, /settings/products)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| SH-20 | The page is one view section (SH-16): no page sub line; under "Beely Products" the scope line "A product that is off is left out of every page, menu and list."; the caption "Products bought with the CDP" is gone; the card is capped at 1080px. | `settings-products.html:21–41` | `Pages/Settings/Products.vue:28` (PageBar scope), `30` (Panel description) | UI only | S |

## Change Log (`changelog.html` → `Pages/Changes/Index.vue`, /change-log)

No gaps.

## Reopened

- **Home's Overall ROI card** (HITL 59, HITL 3: left out "while the Campaign module is paused"; `Pages/Home.vue:110–119` holds three cards). v1.1 keeps four cards (`home.html:130`, `campaigns.overall-roi`), and Campaigns are built: `app/Campaigns/CampaignPerformance.php` (figure `roi`, `$totals->roi()`), shown on `Pages/Campaigns/Performance.vue:67`. Existing data; M.
- **Slide-in reloads the page on close** (`provisional.md`, Record slide-ins: "a change saved in it reloads the page under it on close"). v1.1 redraws the page behind as soon as the change is saved (`shell.js:515` `redraw`; `slidein.js:307`). Ours: `RecordSlideIn.vue` `changed` → `router.reload()` on close. UI only; S.
- **New Banner or Pop-up shortcut** (HITL 59: banners not built). Built now: SH-17.
- **Products' Mobile App switch** (`handoff-hifi-v1.md:259`, D1: read-only, managed in the Tenant Portal; no Kiosk, `hitl-details.md:427`). v1.1 draws every product, Kiosk included, as an instant switch with Undo (`settings-products.html:15–41`). Recommend keeping D1; listed only because v1.1 restyled the row.

## Shared pieces

- **Top bar** (SH-3, SH-4, SH-6): `shell.js` `trailOf`/`pbar` → `components/shell/CdpTopbar.vue`, `components/analytics/PeriodPicker.vue`. Lacking the trail: every record page (Member, Order, Segment, Voucher, Tier, Campaign, Automation, WhatsApp Template) and every builder (Campaign, Automation, Voucher, Segment, Banner, WhatsApp Template, Voucher Terms). Lacking the pinned filter bar: Home and every page with a period (overviews, the six measure pages, record pages with a period).
- **Record header** (`shell.js:4089` `entityLinks`, `idTile`, `initialsTile` → `components/page/RecordHead.vue`, kinds `seg | camp | auto | vch | tier`). Used by Segments/Show, Vouchers/Show, Campaigns/Show, Automations/Show, Loyalty/Tier. Not used by Members/Show (reported as MB-6) or Transactions/Show (OR-1, OR-2): both need a grey kind that takes an icon or initials. Messaging/Template draws its own tile (`id-tile--more`). Our app has no Reward, Banner or Referral record page.
- **Held table headers** (SH-5): `thStick` → `.data-tbl` in `css/components.css`, used by every list and record table.
- **Compare with** (SH-7): `shell.js` compare → `components/measure/CompareToggles.vue`, `trend.ts`, `TrendChart.vue`; the six measure pages listed in SH-7.
- **Slide-in** (SH-8 to SH-11, Reopened): `slidein.js` and `shell.js` EMBED → `components/shell/RecordSlideIn.vue`, `records.ts`, `layouts/CdpLayout.vue` embed branch (213–226). Affects every record that opens in one: Member, Order, Segment, Voucher, Campaign, Automation.
- **Form kit** (SH-12 to SH-14): `kit-fields.js` → files listed in each row.
- **Settings view sections** (SH-16): `BK.*` → none yet; pages: Products (SH-20), Loyalty Rules, Messaging Rules, Referral Rules, Message Credits, Test Phones.

## Notes

- Decided, not gaps: the status chip keeps the design system's dot rather than v1.1's per-status icons and grey tags (`shell.js:4030–4068`, `ST_ICON`; K4 and F-slice calls in `campaigns-v1.1.md`); underline tabs are `SegTabs` (K6a, `campaigns-v1.1.md:105`); the white header band over a grey canvas (`shell.js:5484`), the dialog frame (`4226`), 44px tinted table headers (`5468`) and toast position follow the design system. Top-bar search, Updated pill and notifications stay out (`provisional.md`; v1.1 only added an Automations group to search, `shell.js:3316–3331`). Leave Without Saving is built (`unsaved.ts`). The side menu's items already match v1.1 (`CdpLayout.vue:55–158`).
- Automation calendar events (`calendar-kit.js:34–35`, `99–100`: cyan, sync icon) have no sample event in `voucher-data.js` `UPCOMING`, and our Automations have no dated fields. `app/Home/Events.php:43` kinds are campaign, voucher, holiday; `types/cdp.ts:1259` holds the union. Add the kind when an Automation gets a date.
- SH-5: `.data-tbl-pin` (`components.css:25–35`) is a starting point. The table must scroll the page vertically, not its wrapper, for a sticky `th` to hold; v1.1 clones the header instead.
- SH-1: `CdpShell.vue` wraps `SidebarProvider`; the rail sits outside the `Sidebar`. The Dashboard runs on :8000 locally; no config names it today.
- SH-10/SH-11: extend `records.ts`'s postMessage set (page, visit, changed, close) with `toast` and `dialog`; the outer page owns the Toaster and the overlay.
- `kit-fields.js:396` `ochipPair` is unused by any page: skip it.
