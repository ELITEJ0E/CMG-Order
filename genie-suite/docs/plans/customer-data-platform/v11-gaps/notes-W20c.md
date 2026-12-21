# W20c notes: the band drawer and the rows that open it

Map: slice-W20.md sections 1, 3 ("Rows that open it", "The drawer to follow", "Tests to extend"), 4 "W20c", 5. Server: notes-W20b.md (JSON). Outputs: /Users/bx.chiew/.claude/jobs/b1e5275c/tmp/outputs/w20c-*.txt.
No migrate/seed/dbt/servers, no commit, no stash. `pnpm build` / `pnpm test:ui` only through `/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh`, and only the specs changed (member-trends, members journey, period), desktop and phone.

## What the server gives (8b3528ba, d9d711bf)
- `GET /lifecycle/recency/bands/{stage}` + the page's `periodSearch(period.query)`.
- `period: {start, end, dayBefore}|null` only (no points): chart points come from the page's own `period` (`periodPoints`), snapshotted with each request.
- `share`: was of all five stages; both rows show the share of the four visited (v1.1 `TOT`). Coordinator: fixed on the server. `RecencyBand::read` now returns the band's Members over the four visited bands on the last day (null when 0); the drawer shows it. RecencyBandTest's exact JSON: 4 / 6. deviations.md row 43 (Never visited left out of the bands) says nothing about the share: unchanged.
- `tiers`: `[{key, members}]` most first (server sorts), null = hide. Names: page prop `tierNames` (code => name), as `Lifecycle/Measure` has it; added to `LifecycleController::index` and `::recency`.
- `channels` `key: null` (no Visit in the year to the as-of date): v1.1 has no such row (four rows: Mini Program, POS, Mobile App, Kiosk; `recency-band.js:135`). **Dropped.** Shares are of the rows shown.

## Decisions
- RecencyBands owns its drawer (props `period`, `tierNames`); Recency.vue holds one too.
- Member Trends card is a Panel with href: its cover takes clicks. Rows `tr.data-tbl-opens` raised above it (position relative, z-index 2) so the whole row opens the drawer; the name is a `<button class="data-tbl-act">`, aria-label "Open <Band> Members" (v1.1's aria-label).
- Recency: Segment column gone, `rank-tbl-go` chevron column; `segments` prop and `LifecycleController::segments()` gone; checks moved to RecencyBandTest (already there: actions by role).
- Figures CSS: `.cu-figs`/`.cu-f` renamed `.rch-figs`/`.rch-fig` (shared by both drawers). Drawer width `.rec-sheet.rch.rb` 400 (`--w-panel`).
- Active's sub capitalised "Up to 2× their usual gap" (v1.1 "up to ..." begins the line).
- Lines: band `var(--series-1)`, All Members `var(--axis)` (v1.1 s1/s3). Came From / Went bars pale stage colours (Campaigns/Performance's `pale`), No order yet on Never visited's.

## Files
- new apps/cdp/resources/js/components/analytics/RecencyBandDrawer.vue (+ .test.ts, 9 tests); new RecencyBands.test.ts (2 tests)
- RecencyBands.vue (props `period`, `tierNames`; rows open; owns the drawer), pages/Lifecycle/Index.vue, pages/Lifecycle/Recency.vue (chevron column, `segments` gone, drawer)
- types/cdp.ts (`RecencyBandStage`, `RecencyBandData`)
- CashUsesDrawer.vue (`.rch-figs`/`.rch-fig`); components.css (figures renamed, `.rb*`, rows above a card's link, chevron on `.data-tbl--bands`)
- app/Analytics/Http/LifecycleController.php (`tierNames` on index and recency; `segments()` removed)
- tests/Feature/Analytics/RecencyDistributionTest.php, LifecycleTest.php (no `segments`; tierNames on both pages)
- UI: member-trends.spec.ts (drawer vs v1.1's figures and sections, Share, Esc, a row's cell, the period), journeys/members.spec.ts (Recency drawer test), journeys/period.spec.ts (Recency's Segment from the drawer)
- docs: deviations.md (5 rows), slice-W14.md (PV-14 and its index entries done)
- Data-tests: `band-drawer`, `open-band-<stage>`, `band-close`, `band-retry`, `band-actions`, `band-message`, `band-segment`, `band-view`, `band-figures`, `band-members|share|median|spans`, `band-trend`, `band-mode`, `band-came-from`, `band-went`, `band-tiers`, `band-channels`.

## Runs (outputs w20c-*.txt)
- pnpm test 95 passed; types:check clean; lint:check clean (tests/ui tsc: one pre-existing error in shell.spec.ts:417, not mine).
- Pest: RecencyDistribution + Lifecycle + RecencyBand 34 passed; Analytics folder + AppTest 141 passed, 1 skipped (AppTest translations), 1 SSL connection flake in LoyaltyMeasuresTest, its file then 20/20. Pint clean.
- pnpm build ok. UI: member-trends, tables, data at desktop+phone 35 passed 1 skipped (Cohort hover on phone); journeys members + period (--no-deps) 13 passed; parity -g recency 5 passed 1 skipped.

## Share fix runs (outputs w20c-*-2.txt, w20c-ui-3.txt)
- Pest --filter "RecencyBand|RecencyDistribution|Lifecycle": 73 passed. Pint clean. Vitest 96 passed (new: dashes with no share or days). types:check, lint:check clean. pnpm build ok.
- UI member-trends desktop+phone: 27 passed, 1 skipped (adds: drawer's Share of Base = the row's Share). Journey members (--no-deps): 8 passed.

## Verifier fixes (coordinator, after W20c passed)
- Zero baseline: `TrendChart.vue` prop `zero` (default false) adds 0 to every scale's `valueAxis` values; the drawer passes it in Count and Share (v1.1 `zero:true`). New `components/charts/TrendChart.test.ts` (2 tests); the drawer test checks "0" / "0%" on the axis.
- Type sizes scoped to `.rb` (title 15px/600, line-height 19.5px; figure label 12.5px, value 18.5px/650). Not shared: v1.1's Cash Uses uses its own `.cu-f` (12px label, 17px value), not `.dstats`. Its title is 15/600 too, but `.rch-title` is also the Reachable drawer's, so left alone.
- "No usual channel" row: dropped, matches v1.1, no deviations row.
- Runs (w20c-*-3.txt, w20c-ui-4.txt): Vitest 98 passed; types, lint clean; build ok; member-trends desktop+phone 27 passed 1 skipped; members journey --no-deps 8 passed.
