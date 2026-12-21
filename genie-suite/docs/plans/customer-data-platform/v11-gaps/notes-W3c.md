# W3c notes (top bar: Export; search palette's × clear)

Read this and `slice-W3c.md` after a compaction, before any code.

## Prototype

- Markup `shell.js:1197` (`.tb-exwrap` > `.exbtn`, 28px, `dl` icon 18px, after the bell); `wireExport` 3730-3762.
- CSS (shell.js): `.exbtn` 28px, radius 6px, colour #414146, hover `--v12-soft`; open: `color-mix(#111118 6%, #fff)`.
  `.expop` fixed, 302px, `max-width: calc(100vw - 16px)`, padding 16, gap 14, radius 12, top = button bottom + 8,
  right-aligned to the button (min 8px from the edge). `.exp-t` 16/24 bold, `.exp-s` 12/18 500 ink-3 (2px over).
  fieldset: 12px top padding, hairline top. legend 12/18 600 ink-3, 10px left. `.exp-rc` 36px min, 8/10 padding,
  radius 8, gap 10, rows touching (`+ .exp-rc` margin 0), hover #eef0ff; radio 16px, 1.5px #6d7484, checked 5px blue.
  `.exp-rt` 14/20 500, checked 600; small 12/18 500 ink-3. `.exp-go` 40px, radius 8, blue, 13px bold.
  theme-v12: `.top .bellwrap, .top .tb-exwrap { margin: 0 }`.
- 390 (shots-390): search pill (icon + `/`), setup, bell, export: Export stays on a phone.

## Plan

1. PHP package `packages/genie-export` (`genie/export`): WorkbookPayload, WorkbookWriter, WorkbookExportStatus.
   Dashboard points at it; Dockerfiles copy it.
2. `@genie/ui/lib/page-export`: workbook cells, pdf-pages, image-pdf, page-capture, export-frame, sources registry,
   workbook client (configured by the app), `usePageExport`. `@genie/ui/components/topbar` `ExportPopover`.
3. Dashboard points at them (types, lint, vitest).
4. CDP server: `workbook_exports` migration, model, controller, job, routes, `exports` queue, prune.
5. CDP client: configure, export frame, top bar button, export root, cards' sections, About lines.
6. SearchPalette × clear.
7. Pest + UI tests.

## Calls

- **Shared code.** The app-neutral PHP (`WorkbookPayload`, `WorkbookWriter`, `WorkbookExportStatus`) moved to a new path-repo package `packages/genie-export` (`genie/export`, `Genie\Export`); the client (capture, PDF pages, workbook cells, sources, polling, `usePageExport`) to `@genie/ui/lib/page-export`, and the popover to `@genie/ui/components/topbar` `ExportPopover`. Each app keeps its own model, migration, controller and job; each wires its endpoints with `configureWorkbookExport`. The Dashboard's payload tests stay in the Dashboard: the package has no suite of its own.
- **Who may export (HITL 110's default, replacing the first call).** A page that lists Members' personal details is exported only with Export Members (`members.export`); every other page by anyone with `cdp.view`. The pages are named by route in `App\Export\PageExportAccess::PERSONAL_PAGES`: All Members (`members.index`), a Member's profile (`members.show`), a Segment (`segments.show`, its Members list), All Referrals (`referrals.index`) and Referral Performance (`referrals.performance`, whose Top Referrers names Members). Not All Orders or the Change Log: they show Member IDs, not names or mobiles.
- **Who "sees" those details.** The gate applies to staff with `members.view_personal` only: without it those pages show counts and Member IDs (All Members' rows are hidden, a Segment's Members tab says so, Top Referrers shows codes), so a Marketer or Analyst still exports a Segment's or Referral Performance's figures. Support (sees details, may not export) is the role it stops. A one-line change in `allows()` if the user wants it stricter.
- **How the server knows the page.** The workbook request names the page's path (`page`, from the document the export was captured in, the hidden frame's for the Default View); the server resolves it with the router (`pageAt`, `RouteCollection::match`) and decides from the route's name, never from a flag. No page at that path, a host-relative `//` path or not text: 422. The top bar reads the same decision for the page being shown (shared prop `mayExport`, from `$request->route()`). Limit: a workbook's cells are what the browser sends, so someone who forges the request by hand can still name another page; they can only write what they already see, and the PDF is made in the browser. The gate stops the product offering it.
- **Shared client.** `WorkbookRequest` carries `page: { path, search }` (`PageAddress`) and `start(page, body)`; the Dashboard keeps posting its filters (`page.search`), the CDP posts `{...body, page: page.path}` to `/export/workbook`.
- **Where Export shows.** Only where the page registers something (`offersExport`): a period bar (`PeriodPicker`) or a list (`ListTable`). The prototype shows it on every page; a settings page has nothing to export.
- **Default View** is the page's bare path (no query): the CDP's defaults are its pages with no parameters. Its note names the CDP's real default, which is 91 days, not v1.1's 28 (`defaultPeriodDays`, shared from `Period::DEFAULT_DAYS`): "Last 91 days, no filters" (HITL 111 asks whether to move to 28); the Dashboard keeps "Last 28 Days".
- **Popover look.** The shared popover takes the prototype's v1.2 look: choice rows touching, the legend without letter-spacing, the button 13px bold. The Dashboard's rows were 8px apart; they now touch.
- **The CDP's button** is the top bar's 28px icon button with an 18px icon (as the bell); pressed, the bell's tint. It stays at 390, as the prototype shows.
- **The PDF** is the pane (`data-page-export-root` on the inset): the title stays; the top bar's controls and the period bar's action buttons (`.page-bar-acts`) are left out, the period bar itself kept.
- **About sheet.** Several components can offer Export; `aboutLines` joins their lines in mount order, each once (the period bar and a list both say Exported).
- **Cells.** `printedCell` (new) reads a figure back from its printed text for components holding only text (KPI figures, a list's end-aligned columns, a breakdown's share and weight); text columns stay text.
- **Multi-root components** (ListTable) give `useExportSection` the element their section belongs to (new optional `node` argument): a fragment's first node is the empty anchor before its roots.
- **The list's sheet** is named after the page title (`pageTitleKey`, provided by `CdpLayout`), or the card around it (Member's Order Transactions).
- **Queue.** A queue connection `exports` (`QUEUE_EXPORTS_DRIVER`, sync in Pest and in the UI harness); the dev script listens to it. Files kept `CDP_EXPORT_KEEP_HOURS` (24) and pruned hourly.
- **Search ×.** v1.1's `cdpSearchClear` on the palette only (`.gspal-in`, static, after the field): 20px, #67676b, 14px x at stroke 2.5, out of the Tab order, the field keeping focus. The list search already had its own ×.
- **Every figure card gives a sheet.** Each drawing registers its own section (`useExportSection`), data-based, read from what it prints (`resources/js/exportCells.ts`: `figureCell` = `printedCell`, `changeCellOf`): AcquisitionFunnel (a section a group), CohortRetention, RecencyBands, RankTable (a Type column where rows are tagged), DistTable (keyed too: count, share, what it came to), RateRankCard and ContributionPartsCard (every row, past Show All), WeekdayHourHeat (a row a weekday, an hour a column, then Share), ValueMap (a row a bubble: its tip's figures), MessagingChannels, CostBreakdown, FigureTrendCard's tiles (before the chart's points). Page-inline tables register from the page with the table as `node`: Recency (bands as sorted, the histogram a row a bar), Loyalty Performance (Points In and Out, Members and Points by Tier), a Segment (Used In, Breakdown), a Voucher (Breakdown, Profile), a Tier (Profile), Referral Performance (Referral Funnel), Segment Performance (Compare Segments).
- **The tab a card is on.** `SegmentedSwitch` registers a one-row section, its name then the view chosen, so every card with a switch says which view its sheet holds, in the order the card shows (the switch is in the title row, before the body).
- **Segment Performance offers Export** (`useExportPage` in `Segments/Compare.vue`, About: As of, Exported): a figure page with no period bar, so it had none. Pages left without Export: record pages (a Campaign, an Automation, an Order, a Member's profile but for its Orders tab), the Segment's Members tab, and settings and builders.
- **Cards left without a sheet on purpose:** Home's Coming Up and Jump Back In, a Segment's Rule, the Change Log's Change Details and All Automations' Not Set Up show no figures.
- **Not done.** Translations for the new strings.

## Progress

- Done 1: `packages/genie-export` (Genie\Export\WorkbookPayload/Writer/Status, moved from the Dashboard's
  app/Services/Export); both apps' composer.json (path repo + `genie/export ^0.1`), locks updated; Dockerfiles copy it;
  AGENTS.md line. Dashboard Pest: Feature/Export 18 pass; Sso suite alone 16 pass (Sso mixed with Feature in one run
  fails on "state": run suites apart).
- Done 2-3: `packages/ui/src/lib/page-export/` (index.ts; workbook.ts + `printedCell`; pdf-pages; image-pdf;
  page-capture; export-frame; sources.ts registry with `aboutLines()` from every `useExportPage`; workbook-client.ts
  `configureWorkbookExport({start, check, download})`; use-page-export.ts `usePageExport({defaultUrl, failed})`).
  `components/topbar/ExportPopover.vue` (props text: ExportText, busy, buttonClass, iconClass; emits export).
  snapdom moved to @genie/ui deps. Dashboard: `lib/page-export.ts` configureDashboardExport (app.ts),
  ExportPopover.vue wrapper; `.topbar-pop`/`.export-choice` CSS removed from hifi.css. types/lint/vitest (296) pass.
- Done 4: CDP `app/Export/{WorkbookExport,BuildWorkbook}.php`, `app/Export/Http/WorkbookExportController.php`,
  migration `2026_12_07_000001_create_workbook_exports.php`, routes `/export/workbook*` (cdp.view), queue connection
  `exports` (QUEUE_EXPORTS_DRIVER; sync in phpunit.xml and tests/ui/server.ts), config `cdp.export`, hourly prune,
  composer dev `queue:listen exports`. Pest `tests/Feature/Export/WorkbookExportTest.php` 7 pass.

- Done 5-7: CDP client `resources/js/pageExport.ts` (configureCdpExport, useCdpPageExport, pageTitleKey),
  `components/shell/ExportButton.vue`, CdpTopbar (`v-if="offersExport"`, excludes), CdpShell root, CdpLayout provide.
  Sections: Panel (card), KpiCard, MeasureHead, TrendChart (points), MeasureBreakdownCard (every row), ListTable
  (card + rows + Exported); PeriodPicker `useExportPage` About lines, `.page-bar-acts` excluded.
  SearchPalette `.gspal-clear` ×. UI tests in `specs/shell.spec.ts` (Export x4, × x1). Pest full: 1558 pass, 2 known.

## Finishing (second builder): HITL 110's default, and the remaining figure cards' sheets

- **HITL 110 done (server + client):** `app/Export/PageExportAccess.php` (PERSONAL_PAGES route names; `allows(?Route)`;
  `pageAt(path)` resolves a path with the router). Controller `store` reads `page` (body), 422 when no page there, 403
  when not allowed. Shared prop `mayExport` (HandleInertiaRequests), `SharedProps.mayExport`, CdpTopbar
  `v-if="offersExport && page.props.mayExport"`. Shared client: `WorkbookRequest.page: PageAddress {path, search}`,
  `start(page, body)` (Dashboard `lib/page-export.ts` uses `page.search`). CDP posts `/export/workbook` with
  `{...body, page: page.path}`. Pest in WorkbookExportTest (27 pass).
- **Sheets done:** `useExportSection` added to AcquisitionFunnel, CohortRetention, RecencyBands, RankTable, DistTable,
  ValueMap (`noun` prop: Voucher / Campaign / Segment), RateRankCard, WeekdayHourHeat, ContributionPartsCard,
  MessagingChannels, CostBreakdown, FigureTrendCard's tiles, SegmentedSwitch (the tab chosen); page-level sections in
  Loyalty/Analytics, Lifecycle/Recency, Segments/Show, Vouchers/Show, Loyalty/Tier, Referrals/Performance,
  Segments/Compare (now offers Export). Cell helpers in `resources/js/exportCells.ts`.
- **Survey (throwaway spec, deleted):** every figure card on every page of `tests/ui/pages.ts` gives a sheet, except
  the ones left out on purpose (Home's Coming Up / Jump Back In, a Segment's Rule, Change Details, Not Set Up) and the
  voucher and referral-voucher cards and Segment Performance's Visits and Average Order, which are empty in the seed
  (no voucher uses, no visits in 91 days); they are built from the sectioned components, so they give sheets with data.
- **UI hide test:** a document fulfilled by `page.route` loses Chrome's loopback access to the Vite server, so the test
  rewrites `mayExport` in the Inertia JSON of the next visit (the Active tab) instead.
- **Tests:** Pest `--parallel` 1578 passed, 2 failed (the known CheckDemoTenant arch tests), 1 skipped. CDP types and
  lint clean. Dashboard types:check, lint:check clean, vitest 296 passed. CDP UI suite 515 passed, 26 skipped, 0 failed.

## After the verifier (2026-12-07)

- **Default View note** said 28 days while the page opens at 91: fixed as above, HITL 111.
- **A list cell the page draws itself** (a status chip, a struck-through amount) now gives its sheet cell through `LedgerColumn.exportCell`; a Member's Orders writes "ORD-… (Voided)" and a voided amount as text ("RM 201.30, voided"), so a sum of the column leaves it out.
- **KPI cards** write their sub-line, what they are set against and their basis, joined by " · ", in the one note cell.
- **UI test race:** the notifications test reloaded before the panel's mark-read POST was saved; it now waits for it. The phone project's panel test signs in as the same person and also marks alerts read, so the two can still meet in a full run (one failure seen in three runs of the file); a separate user per project would end it.
- **Follow-up (cosmetic):** in the PDF a card's chevron or (?) wraps under its title on `/lifecycle` at 1440 (Acquisition Funnel, Recency Distribution, Cohort Retention); the content is whole.
