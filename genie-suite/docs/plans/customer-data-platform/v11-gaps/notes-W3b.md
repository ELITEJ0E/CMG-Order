# W3b notes (top bar: search, data status, notifications)

Read this and `slice-W3b.md` after a compaction, before any code.

## Prototype (shell.js)

- Markup 1185-1218 (`.tb-r`: gsearch-btn, tb-ds syncpill, setup, bellwrap, exbtn; `#gspal`, `#notifwrap`).
- `searchResults` 3270-3330; `wireSearch` 3401-3500; `syncAgo`/`syncStamp` 3518-3540; `MODS`/`notes()` 3546-3590;
  `wireBell` 3692-3725; `wireSync` 3765-3810.
- CSS: shell.js 1326-1340 (syncpop, notif drawer 400px, `calc(100vw - 16px)`), 1396-1410 (tb-ds, bell, dot), 1439-1440
  (`html.notif-open .main{margin-right:416px}`, overlay under 1100), 1583-1585 (phones: `.tb-ds` hidden under 560).
  theme-v12.js: `.gsearch-btn` 26px pill, kbd 18px; `.gsb-w`/`.tb-ds-words` hidden under 1280 and while notif open;
  `.gspal` top 12vh, box `min(560px, 100vw-32px)`, 48px field row, results `max-height:min(60vh,420px)`.
  styles.js: `.gs-grp` 12px caps, `.gs-item` 7/10 padding, `.gs-t` 14.5px, `.gs-s` grey right, max 55%.
- 390 shot: search pill icon + `/` kbd, no data pill, setup, bell, export.

## Where things are

- Dashboard (before lift): `components/layout/DataStatusPill.vue`, `TopbarTip.vue`, `composables/useDataSync.ts`,
  `lib/date-text.ts` (`agoText`, `momentText`), `types/sync.ts`, `app/Http/Controllers/SyncController.php`,
  `app/Services/Sync/TenantSync.php`.
- CDP: `components/shell/CdpTopbar.vue`, `CdpShell.vue`, `SetupButton.vue`, `rail.ts`; tool panel pattern
  `components/page/HowToRead.vue` + `how-to-read.ts` (`usePanelBeside`, 1128px); shared props
  `app/Http/Middleware/HandleInertiaRequests.php`.
- Sources: `App\Warehouse\FactsAsOf`, `WarehouseDatabase` (read-only session), `App\Home\Events` (Calendar),
  `App\Customer\Loyalty\ProgrammeVersion::waiting()`, `Voucher::cap_total` (copies), `WhatsappTemplate` (+ versions,
  `TemplateStatus`), `LifecycleHistory::daily()`, `Member::scopeSearch` (trigram indexes exist),
  `MemberColumn::Stage/Tier` SQL, `OrderColumn::Order` = `pos_orders.pos_order_id` (trigram index exists).
- Runner queue: `data-pipeline/runner/migrations/0001_runs.sql`, `runs.py:48 request_run`;
  grants `infra/postgres/grants/warehouse.sql` (requester).

## Plan

1. Lift to `@genie/ui`: `lib/date-text` (dateText, timeText, momentText, agoText(translate)), `lib/data-sync`
   (`createDataSync`), `components/topbar` (`TopbarTip`, `DataStatusPill`). Dashboard points at them.
2. CDP Sync: `App\Warehouse\WarehouseSync`, `SyncController`, shared `sync` prop; cdp_reader grants.
3. Search: `GET /search?q=`.
4. Notifications: `GET /notifications`, `POST /notifications/read`, table `notification_reads`.
5. Client: palette, pill, bell + docked panel; CSS; 390.
6. Seed, Pest, UI tests.

## Calls

- Lifted the Dashboard's Sync composable too (`@genie/ui/lib/data-sync` `createDataSync`), with `date-text` and the
  pill (`@genie/ui/components/topbar`: `DataStatusPill`, `DataStatusSection`, `TopbarTip`). Dashboard points at them.
- Sync Now: anyone with `cdp.view`. The CDP's build is all Tenants at once: a queued/running build is followed.
- cdp_reader may queue: runner migration `0002_cdp_reader_queues_builds.sql` + `infra/postgres/grants/warehouse.sql`
  (requester per warehouse), README, roles file, ADR-044 updated.
- Missing Data section left out in the CDP: no source for outlets reporting.
- Hint/popover: "Updated N ago" + "Figures as of <last Closed Day>" in place of "refreshes every 5 minutes" (the CDP
  doesn't refresh on a timer).
- Search: server returns typed items per group (members/orders/segments/vouchers/campaigns/automations), not a
  preformatted `{title, sub}`: the client composes the sub-line with the app's own label helpers and formatters (dates,
  money, stage, status are client-side in the CDP). Min 2 characters server-side (Pages from 1, client-side). Orders
  only for words with a digit (`pos_order_id ilike`, trigram index exists). Drafts and archived records are found.
  Members gated on members.view_personal, Segments on segments.build, Vouchers on mobile_app. No new index needed.
- Customer API boundary (ADR-025): new read class `App\Customer\CustomerSearch` (arch rule: Home only);
  `HomeVouchers::nearCap()`; `ProgrammeTerms::waiting()` (arch rule widened to App\Home).
  `MemberListQuery::search` made public (the palette finds Members as All Members does).
- Notifications: upcoming window today..+13 (14 days); campaign endings today..+7, Repeating/SelfPromote, live
  statuses, not one-day; vouchers near cap count copies issued (test copies out), line "N copies left to give";
  the loyalty waiting version is one "Rule change takes effect" (rules and tier benefits start together), for
  loyalty.configure; templates for campaigns.manage; Lapsing count from `cdp_lifecycle_daily` at FactsAsOf date.
  IDs carry their day/status so a changed alert is new: `L-lapsing-<asOf>`, `U-send-<broadcast>-<day>`,
  `U-voucher-<id>-<day>`, `U-rules-<version>-<day>`, `E-<campaign>-<endsOn>`, `C-<voucher>`, `T-<version>-<status>`.
  Undated alerts (cap, templates) sort as today. Server composes title/when/line with __() and `j M Y`.
- Read state: table `notification_reads` (tenant_id, user_id unique, seen jsonb, read_at); migration
  `2026_12_07_000000_create_notification_reads.php`. Opening the panel posts the ids shown.
- Tests: Pest's global beforeEach calls `WarehouseMarts::ready()` (warehouse = test DB, marts and run queue created once
  per process, not emptied) so every page's `sync` prop reads real tables instead of logging errors.

- Client calls: the notifications panel docks from 1128px (the How to read panel's breakpoint, `usePanelBeside`),
  overlays without a scrim below (prototype: 1100px). Search's Pages come from the side menu's own groups (`searchPages`
  over CdpLayout's groups + footer groups), each under its group's name, a one-page group as "Page". Group order is the
  prototype code's (`searchResults`): Orders, Pages, Members, Segments, Vouchers, Campaigns, Automations. Row sub-lines:
  Member "phone, tier, stage"; Order "date, outlet, total, member code or Guest"; Segment family (+ Archived); Voucher
  "kind, status"; Campaign status; Automation trigger. Records open as full pages (`router.visit`).
- The data pill: words "Updated N ago" / "Syncing…" while busy; hint "Updated N ago. Figures as of <day>"; popover
  298px (`popoverClass` added to the shared pill); words hidden under 1280px and beside the notifications; pill hidden
  under 560px. The bell has v1.1's 4px left margin (`.top .bellwrap`); its dot is v1.1's (top 4px, right 5px).
- Notifications state is module-level (`resources/js/notifications.ts`), refetched after 60s; opening clears the dot at
  once, refetches and marks the shown ids read. Leaving the page closes the panel (v1.1 page load). Opening a How to
  read guide closes it and vice versa. A `resize` fires 220ms after either docks or undocks.
- UI seed (`alerts()` in tests/ui/database.php): Weekday Lunch Club, Scheduled, weekly, ends today+5; Birthday RM10 Off's
  cap set to ceil(copies / 0.95).

## Progress

- Done: lift (step 1); Sync backend + Pest `tests/Feature/Warehouse/SyncTest.php` (9 pass); Search backend + Pest
  `tests/Feature/Home/SearchTest.php` (7 pass); Notifications backend + Pest `tests/Feature/Home/NotificationsTest.php`
  (10 pass). UI seed migrates the run queue (`WarehouseMarts::pipeline()` in `warehouse()`).
- Done: client (`sync.ts`, `search.ts`, `notifications.ts`, `CdpDataStatus.vue`, `SearchPalette.vue`,
  `NotificationsBell.vue`; CdpTopbar/CdpShell wired; CSS in components.css before the Segment page section), UI seed,
  UI tests in `tests/ui/specs/shell.spec.ts` (top bar, data status + Sync via routed requests, palette, notifications).
- Env note: this worktree's `.env` has `OTP_TEST_PHONES=+60123456789=111111` (set 10:34), which fails the consumer
  sign-in Pest tests; run Pest with `OTP_TEST_PHONES=`.

## Rail removal (coordinator's addition, done first)

- Reverse-applied W3's (dd8e26e0) diff for genie-auth (Identity, Product, config, CatalogueTest), `config/cdp.php`,
  `.env.example`, `tests/ui/server.ts`; deleted `SuiteProducts.php`, `SuiteProductsTest.php`,
  `packages/ui/src/components/product-rail/`; hand-removed the rail from CdpShell, CdpLayout, `types/cdp.ts` (`suite`),
  HandleInertiaRequests (`suite` prop), CdpRail (`md:left-14`, the tile's `md:hidden`, comments); shell.spec's rail test.
  parity.spec's "rail" tests are the side menu's one-group tests (kept). Kept: one group open, trail.
- Checks: genie-auth 79 pass; portal Pest 70 pass; CDP types/lint/Pint pass; tier-mix-desktop.png re-approved, 559px wide
  as before W3 (bar lengths differ from the pre-W3 PNG: the seed dates from today).
