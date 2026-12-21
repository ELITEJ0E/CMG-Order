# W20: Recency's band drawer

Source: HITL 112, answered by the user 2026-12-09: build v1.1's Recency band drawer now, data work included. v1.1 opens one drawer from a band row on Member Trends (Recency Distribution card) and on Recency (Members by Recency Band). Today both pages show the rows and open nothing (slice-W14.md row PV-14; the row index there, :276-277, lists "Band row button PV-14").

P = `docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`. Screenshots: `screens/W20/` (`*.proto.png`, taken from P over http at 1440x900 and 390x844 with the default period, Last 28 Days, 6 Oct to 2 Nov). Scratch notes: `notes-W20-map.md`.

## 1. Prototype inventory

One script draws the drawer for both pages: `P/recency-band.js` (191 lines), loaded by `lifecycle.html` and `recency-detail.html:7`. `openRecencyBand(name, anchorEl)` (:185-190) opens it, resets the chart to Count, and draws it again whenever the period changes while it is open (:188).

### Where it opens

| Page | Element | Opens on | file:line |
|---|---|---|---|
| Member Trends (`lifecycle.html`) | Recency Distribution card (`lifecycle.recency`): a 100% strip, then rows `.rc-rr` with Band, Cadence, Members, Share, Change | click; `role="button"`, `tabindex="0"`, `aria-label="Open <Band> members"`, Enter or Space | `lifecycle.html:185-235` |
| Recency (`recency-detail.html`) | "Members by Recency Band" / "On the last day of the dates": `table.bandtable.rd-one`, rows `tr.clickable` with Band (bar + dot), Cadence, Members (bold), Share, Change (with a compare only), Trend spark, a `›` chevron | click only (no keyboard) | `recency-detail.html:39-74` (chevron :72), card :237-239 |

On Recency the row's chevron takes the place of our "Save as Segment" / "Open Segment" button column (`Recency.vue:286-290`): v1.1 has the Segment action in the drawer.

### The drawer, top to bottom (`renderDrawer`, `recency-band.js:106-158`)

Sample figures are Lapsing, Last 28 Days (screens `trends-1440-full.proto.png`, `trends-1440-share.proto.png`).

| # | Element | Words and numbers | Behaviour | file:line |
|---|---|---|---|---|
| 1 | Close | `.xbtn.dclose`, `aria-label="Close"`, top right | closes; so do the scrim and Esc | `shell.js:4170-4179`, scrim `:1221` |
| 2 | Title `h3` | band dot (`.bandcell .bd{i}`) + "Lapsing" | 15px / 600 | `recency-band.js:108`, `shell.js:1348` |
| 3 | Sub `p.sub` | the band's range: Active "up to 2× their usual gap", Lapsing "2× to 3× their usual gap", At risk "3× to 4× their usual gap", Dormant "over 4× their usual gap" | | `:109`, words `shell.js:4318` (`window.recencyBand`) |
| 4 | Actions `.rd-act` | "Message These Members" (`btn sm`), "Save as Segment" (`btn sec sm`), "View These Members" (`btn sec sm`) | Message: Lapsing `campaign-builder.html?seg=SEG-019`, Dormant `?seg=SEG-020`, Active and At risk `?stage=<Name>` (the builder ignores `stage` and sends them to Add Campaign, `campaign-builder.html:36`). Save: `builder.html?seg=SEG-0xx&dup=1` (a copy of the Prebuilt) or `?stage=<Name>`. View: `members.html?stage=<Name>` | `:75`, `:112-117` |
| 5 | Figures `.dstats` (2x2 tiles) | Members **10,519** · Share of Base **4.7%** · Median Days Quiet **65** · Middle 80% Spans **30–123d** | Members and share on the period's last day; share of the four bands' total (`TOT`); days quiet = last day minus last visit, of the band's Members: median p50, span p10 to p90 | `:34-45`, `:118-123` |
| 6 | Chart card | "Lapsing Members Over Time" ("At Risk" for At risk), tabs **Count** / **Share** | | `:124-131` |
| 6a | Count mode | two lines: the band, and "All Members" (the four bands' total); legend both; tooltip "j Mon YYYY", value, sub "of N total members (x.x%)" | points every `max(1, round(span/30))` days | `:13-28`, `:137-150` |
| 6b | Share mode | one line: band / total %; legend "Lapsing (share of all members)"; tooltip sub "N lapsing of T total members" | | `:151-157` |
| 7 | "Came From" | `rankBars` head [Band on 5 Oct, Members, Share]: Active 9,056 86.1%, Lapsing 1,463 13.9% | each band Member's band on the day before the dates; rows Active, Lapsing, At risk, Dormant, "No order yet" (not in a band then), stage colours, most first, n > 0 only; scaled to the band's count by largest remainder; section left out when the day before is before the data | `:79-93` |
| 8 | "Went" (where they went) | head [Band on 2 Nov, Members, Share]: Active 4,556 43.8%, Dormant 2,700 25.9%, At risk 1,688 16.2%, Lapsing 1,463 14.1%; Active's drawer adds "Left 281" (grey `#9a9aa3`) | the band's Members on the day before, by where they are on the last day; "Left" = closed accounts | `:96-105`, matrix `:169-181` |
| 9 | "Members by Tier" | head [Tier, Members, Share]: Bronze, Silver, Gold, Platinum | on the last day | `:66-73` |
| 10 | "Members by Order Channel" | head [Order Channel, Members, Share]: Mini Program, POS, Mobile App, Kiosk | each Member's usual order channel; Mobile App only with the app product (`PRODUCTS.channelShown`) | `:66-73`, `recency-detail.html:81-82` |

Every list is a `rankBars` table: name with a bar, Members, Share `x.x%`, rows with n > 0, most first; a list with no rows is left out (`:66-73`). Sections are `.dsec` (rule above, 13px padding, 14px margin).

### Size and widths

| Width | Drawer | Notes | Screens |
|---|---|---|---|
| 1440 | x 1032, width 400 (`shell.js:1347` `.drawer:not(.wide)`), top/right/bottom 8, radius 16, height 884 of a 900 viewport, scrolls (content 1547 tall); scrim over the page | chart 240 tall; actions on one row | `trends-1440.proto.png`, `trends-1440-full.proto.png`, `trends-1440-share.proto.png`, `recency-1440.proto.png` |
| 390 | x 8, width 374 (`max-width: calc(100vw - 16px)`), height 828 | figures stay 2x2 (160.5 each); actions wrap (Message and Save, then View); no sideways scroll in the drawer. Recency's table scrolls sideways (673 wide) under it | `trends-390.proto.png`, `recency-390.proto.png` |

The prototype logged one console error on `lifecycle.html` (not the drawer's; not followed up).

## 2. The data

The drawer reads the period's last day (`Period::end`) and the day before the period (`Period::dayBefore()`, null when the first order cuts it). The CDP already reads each Member's stage on any day from `cdp_member_stages` (`MemberMeasures::stagesOn`, `app/Analytics/MemberMeasures.php:436-445`), and each stage's count each day from `cdp_lifecycle_daily`.

| Figure | Source | Exists? |
|---|---|---|
| Members, Share of Base | `cdp_lifecycle_daily` on the last day (`Lifecycle::stages`, `app/Analytics/Lifecycle.php:36-62`) | Yes. Share as the row's own (`Lifecycle::stages`: of every stage, Never visited included, deviations.md row 43) so the drawer and the row it opened from agree |
| Over Time, both modes | `cdp_lifecycle_daily` at each `Period::trend()` point; All Members = the four visited stages' sum | Yes |
| Came From | `stagesOn(dayBefore)` left-joined to the band's Members on `stagesOn(end)`; null = not joined yet | Yes, at read time (as `MemberMeasures::moved`, :328-339) |
| Went | the band's Members on `stagesOn(dayBefore)` joined to `stagesOn(end)` | Yes, at read time. No "Left": anonymised Members stay in every mart and keep a stage (ADR-043), so no Member leaves a band |
| By Tier | `cdp_member_profile.tier`, no tier as the lowest (`MemberMeasures::dimension`, `SegmentFacts::breakdown`) | Yes, as of the warehouse's as-of date, not the period's last day (Q2) |
| By Order Channel | `cdp_member_profile.main_channel` (most Visits in the 364 days to the as-of date, `cdp_member_profile.sql:31,126`); null = no Visit in that year | Yes, as of the as-of date (Q2) |
| **Median Days Quiet, Middle 80%** | needs each band Member's last Visit on or before the last day | **No.** `cdp_member_stages` merges a stay in Active across Visits ("A Visit while Active continues the same stay"), so it has no last Visit; `cdp_member_profile.last_visit_on` is only the as-of date's |

A movement matrix mart is not the answer: the dates are any pair of days. The two lookups at read time are the existing pattern and cover Came From and Went.

### The gap: `cdp_member_stage_spans` (W20a)

The stage periods before they are merged, each with the Visit it follows. `cdp_member_stages.sql` already builds them as `after_visits` and `before_first_visits` (:25-63) and then merges them (`numbered`, :71-82). Move those CTEs into a new mart and have `cdp_member_stages` read it.

- **Grain:** one row per Member per period in a stage between two Visits: (`tenant_id`, `member_id`, `started_on`) unique.
- **Columns:** `tenant_id` bigint, `member_id` text, `stage` text, `started_on` date, `ended_on` date (last day, null while it lasts, as `cdp_member_stages`: null when it runs to or past the as-of date), `visited_on` date (the day visited it follows; null for `never_visited`).
- **Derivation:** `visit_days` + `first_visits` + `after_visits` (add `visit_days.business_date as visited_on`) + `before_first_visits` (`null::date as visited_on`), union all; `ended_on` null when `>= cdp_as_of_date()` or open. Config `indexes`: (`tenant_id`, `member_id`, `started_on`) unique, (`tenant_id`, `started_on`); marts' defaults give table, schema `cdp`, contract, `cdp_reader` grant (`dbt_project.yml`).
- **`cdp_member_stages` after:** `select ... from {{ ref('cdp_member_stage_spans') }}` then the same `numbered` merge. Its output must not change; its unit test (`_cdp__unit_tests.yml:203-252`, `cdp_member_stages_replay_the_days_between_visits`) and two data tests guard it. The merge has to use the spans' raw `ended_on`, so keep the null-at-as-of rule identical (null or `max(ended_on) >= as-of` gives null).
- **On a day d:** the span with `started_on <= d` and (`ended_on` null or `ended_on >= d`) gives the stage, and days quiet = d - `visited_on`.
- **Tests** (`_cdp__models.yml` beside `cdp_member_stages`): contract columns; `dbt_utils.unique_combination_of_columns` (tenant_id, member_id, started_on); `expression_is_true` `ended_on >= started_on`; `expression_is_true` `(visited_on is null) = (stage = 'never_visited')`; `accepted_values` on stage; and `started_on >= visited_on`. Unit test in `_cdp__unit_tests.yml`: a Member visiting twice while Active gives two Active spans each with its own `visited_on`, then Lapsing from the second; a never-visited Member one span with null `visited_on`. Data test `tests/assert_cdp_member_stage_spans_count_the_lifecycle_daily.sql`: spans covering the as-of date, by stage, equal `cdp_lifecycle_daily` on it (as `assert_cdp_lifecycle_daily_counts_the_profiles_on_the_as_of_date.sql`).
- **Size:** up to four rows per day visited (most cut short by the next Visit) plus one per never-visited Member; a few times `int_cdp_visit_days`. Rebuilt in full with the other marts.
- **Docs:** `data-pipeline/README.md` Models bullet (:211) and the "Added" note in `docs/adr/003-dbt-refresh-orchestration.md` (:141).
- **Reaching the CDP:** `LifecycleHistory::SPANS = 'cdp_member_stage_spans'` and `spans(): Builder` beside `stages()` (`app/Warehouse/LifecycleHistory.php:26,87`); `WarehouseMarts::contract()` makes the test table from the contract, so Pest needs no dbt run.

Alternative rejected: no mart, the last Visit from `cdp_member_daily` (`max(business_date) <= d` per band Member) at read time. It scans every Visit of the band's Members, against `cdp_reader`'s 5 s statement timeout.

Known neighbour, not in W20: Recency's histogram (`RecencyDistribution`, `SegmentFacts::matching` on the profile) shows the as-of date's days quiet whatever the period; the new mart could put it on the period's last day later.

## 3. The CDP code

### Rows that open it

- `resources/js/components/analytics/RecencyBands.vue` (109 lines; rows :84-104, `data-test="band-${key}"`, nothing opens). Used by `pages/Lifecycle/Index.vue:88-91` inside `Panel` with `href` (the whole card opens Recency: `.panel-link::after` covers it, `components.css:1405-1462`; only `button, input, select, textarea, a[href]` rise above the cover). So the row needs a real `<button>` to be clickable inside that card. Follow `MeasureBreakdownCard.vue` (:262-267, :319-333): `tr.data-tbl-opens` with a click handler, the band name a `<button type="button" class="data-tbl-act">` (keyboard and a name for tests), clicks on the row forwarded to it.
- `resources/js/pages/Lifecycle/Recency.vue` (361 lines): table :246-292, rows :269-291; the Segment column (header :266, cell :286-290, `segments` prop) goes; a chevron column takes its place (`RankTable`'s `rank-tbl-go` with `IconChevronRight`, `components/page/RankTable.vue:80,102`). The row becomes `data-tbl-opens` with the same button on the name.
- Both pages hold one `RecencyBandDrawer` with `v-model:open` and the chosen stage, as `Loyalty/Measure.vue:269,310,373` holds `CashUsesDrawer`.

### The drawer to follow

`resources/js/components/loyalty/CashUsesDrawer.vue` (197 lines) is the closest: reka-ui `DialogRoot` / `DialogPortal` / `DialogOverlay.rec-scrim` / `DialogContent.rec-sheet.rch`, `watch(open)` fetches JSON from `/...${periodSearch(query)}`, "Reading the figures…" while it loads, "The figures could not be read." with Try again, `.cu-figs` 2x2 figures (`components.css:7129-7160`), `RankTable` sections. Width: the plain `.rec-sheet` is already 400 (`var(--w-panel)`, `hifi.css:91`; `components.css:7213-7230`), with an 8px inset; CashUses widens it to 470 with `.cu`, which W20 must not. Re-fetch when `query` changes while open (v1.1 :188).

Parts to reuse: `TrendChart` (`components/charts/TrendChart.vue`; `TrendLine` key, label, color, values, format; `points` from `periodPoints(period)` in `@/trend`; legend on); `RankTable` rows with `swatch`/`barColor` = `stageColor(stage)`; the Count / Share switch the pages already use (`SegmentedSwitch`); `stageLabel`, `stageColor`, `VISITED_STAGES` (`@/analytics.ts:12-17`, `@/segments.ts:116`); `salesChannelLabel` (`@/segments.ts:120`) for main_channel, as Segments/Show's breakdown; tier names from the page's tiers, as Segments/Show (:259-286).

### Server

- **Reader** `app/Analytics/RecencyBand.php` (new, final readonly): `read(Period $period, Stage $stage, bool $app): array`, with `LifecycleHistory`, `MemberFacts`, `Tiers` injected (as `MemberMeasures`). Day lookups as `MemberMeasures::stagesOn` over `spans()` (stage and `visited_on`), counts and trend as `Lifecycle::stages` (or call it), Came From and Went as `MemberMeasures::moved`, tier and channel as `MemberMeasures::dimension` / `SegmentFacts::breakdown`. Percentiles in SQL: `percentile_disc(0.5 | 0.1 | 0.9) within group (order by end - visited_on)`.
- **Controller** `app/Analytics/Http/RecencyBandController.php` (new, invokable) as `app/Customer/Loyalty/Http/CashUsesController.php`: `AnalyticsPage::read($request, fn (Period $period, FactsAsOf $asOf) => ...)`, `abort_if(unavailable, 503)`, JSON.
- **Route** `routes/web.php` beside the lifecycle routes (:193-196), in their group: `Route::get('/lifecycle/recency/bands/{stage}', RecencyBandController::class)->whereIn('stage', ['active', 'lapsing', 'at_risk', 'dormant'])->name('lifecycle.recency.band')`. Register it before `/lifecycle/{measure}` if that pattern could catch it (it is one segment, so it cannot).
- **Actions** in the JSON, by permission:
  - Message These Members, with `campaigns.manage` (`Permission::ManageCampaigns`): a Segment with the stage's rules (`BucketRules::link($stage, null)` existing, i.e. Lapsing and Dormant's Prebuilt) gives `/campaigns/create?segment=<id>` (`CampaignBuilderController::goals`, :51-66, toasts "Segment added"). Otherwise per Q1.
  - Save as Segment, with `segments.build`: `BucketRules::link($stage, null)` as the Recency page has it today (`LifecycleController::recency` :100-129, `segments()` :146-153): "Open Segment" when one exists, else "Save as Segment" to `/segments/create?stage=<key>`. Through `withPeriod` on the client (W16c2).
  - View These Members, for all: `/members?filter[stage]=<key>` (All Members' stage tab, `Members/Index.vue:311-316`; today's stage, closed accounts left out).
- **Channels:** Mobile App's row only with the app (`Entitlement::MobileApp`, as `CashUsesController` and `LoyaltyChannel::needsMobileApp` decide it).

JSON (proposal):

```
{ period: { start, end, dayBefore },
  stage, members, share, days: { median, low, high } | null,
  trend: { band: int[], all: int[] },
  cameFrom: [{ stage: 'active'|'lapsing'|'at_risk'|'dormant'|null, members }] | null,
  wentTo:   [{ stage, members }] | null,
  tiers:    [{ key: string|null, members }],
  channels: [{ key: string|null, members }],
  actions:  { message: string|null, segment: { href, existing }|null, members: string } }
```

`cameFrom`/`wentTo` null when `dayBefore` is null; `null` stage in Came From = "No order yet" (never visited or not joined on the day before).

### Tests to extend

- Pest: new `tests/Feature/Analytics/RecencyBandTest.php`, set up as `RecencyDistributionTest.php` (`WarehouseMarts::fresh`, tenants 3 and 4, `travelTo` 2026-10-29, `refresh` 2026-10-28, `firstOrder`, `profile()`); add `WarehouseMarts::stageSpan(array $facts)` beside `stagePeriod` (`tests/Support/WarehouseMarts.php:378`). The JSON tests in `LoyaltyMeasuresTest.php:229-298` (`getJson`, `assertExactJson`) are the model.
- dbt: the unit and data tests above.
- UI seed: `tests/ui/database.php:1376-1441` replays every Member's stage day by day with `$last` (their last Visit to that day); add spans there: a new span when the stage changes or `$last` changes, `visited_on = $last`; insert `cdp_member_stage_spans` beside `cdp_member_stages` (:1441).
- Vitest: `RecencyBandDrawer.test.ts` beside the component (`tests/vitest/setup.ts` `setPage`; fetch mocked as other drawer tests do).
- UI: `tests/ui/specs/member-trends.spec.ts` (147 lines) and `tests/ui/specs/journeys/members.spec.ts:73-90` (the Recency journey); `tests/ui/specs/journeys/period.spec.ts:203-207` clicks `[data-test="segment-lapsing"]` on Recency and must follow the link into the drawer.
- Today's tests on the Segment column: `RecencyDistributionTest.php:98-110` and `LifecycleTest.php:261-268` read the Recency page's `segments`/`rhythmSegment` props. `rhythmSegment` stays (the Rhythm picker's own link); `segments` goes when the column goes, its checks move to `RecencyBandTest`.

## 4. The split

Each slice ends green on its own and is about an hour.

### W20a: the spans mart (dbt)

- New `data-pipeline/dbt/cdp/models/marts/cdp_member_stage_spans.sql`; `cdp_member_stages.sql` reads it (CTEs :11-63 move; merge :65-95 stays).
- `marts/_cdp__models.yml`: the new model's contract and tests beside `cdp_member_stages`.
- `models/_cdp__unit_tests.yml`: one unit test (beside :203-252).
- `tests/assert_cdp_member_stage_spans_count_the_lifecycle_daily.sql`.
- `data-pipeline/README.md:211`, `docs/adr/003-dbt-refresh-orchestration.md:141`.
- Runs: `dbt parse` and the unit tests need no warehouse data, but `dbt build` writes to the dev warehouse: **ask the user first.** From `data-pipeline/dbt` (per `dbt/AGENTS.md`): `source ../.venv/bin/activate && set -a && source .env && set +a && export DBT_PROFILES_DIR="$PWD" && cd cdp && dbt deps && dbt build --select cdp_member_stage_spans+` (builds the spans, rebuilds `cdp_member_stages` and what reads it, runs their tests; target `cdp_warehouse`, the default). The whole CDP build instead: `cd data-pipeline && uv run python -m runner request cdp build --wait`. When: at the end of W20a, before W20b's UI run needs real figures. Pest and Vitest need no build.

### W20b: reader, route and Pest

- `app/Warehouse/LifecycleHistory.php`: `SPANS`, `spans()`.
- New `app/Analytics/RecencyBand.php`, `app/Analytics/Http/RecencyBandController.php`; route in `routes/web.php` near :193-196.
- `tests/Support/WarehouseMarts.php`: `stageSpan()`.
- New `tests/Feature/Analytics/RecencyBandTest.php`: figures on the last day (members, share, median and the 10th/90th days quiet from `visited_on`); Came From with "No order yet" and Went across a day-before / last-day pair; null both when the first order cuts the day before; tier (no tier at the lowest) and channel, Mobile App only with the app; actions by role (admin, marketer, support, analyst as `LifecycleTest.php:261-268`), Lapsing's Prebuilt giving `/campaigns/create?segment=`; tenant 4's rows never counted; 503 when the warehouse cannot be read; a stage outside the four is a 404.
- `tests/ui/database.php`: spans in the replay (:1376-1441).
- Runs: `vendor/bin/pest --filter RecencyBand` then the Analytics folder, `composer lint` or the app's Pint/PHPStan, in a worktree of its own (own test databases).

### W20c: the drawer and the rows

- New `resources/js/components/analytics/RecencyBandDrawer.vue` (+ `.test.ts`), type `RecencyBandData` in `resources/js/types/cdp.ts` (beside `CashUsesData`, :1252).
- `RecencyBands.vue` :84-104: rows open the drawer (button on the name, `data-tbl-opens`), emit or own the drawer; `Lifecycle/Index.vue:88-91` passes the period query.
- `Lifecycle/Recency.vue` :246-292: rows open the drawer; chevron column for the Segment column; drop the `segments` prop here and in `LifecycleController::recency` (:100-129) with its tests (see 3).
- CSS in `resources/css/components.css` beside `.cu` (:7129-7160): the drawer's figures (reuse `.cu-figs` / `.cu-f` or rename them to a shared class), the actions row (wraps at 390), sections.
- `deviations.md` rows (calls): no Left row; Save as Segment opens the existing Segment ("Open Segment") instead of a copy; Share mode's tooltip shows the share only (TrendChart has no sub-line; Count mode's two lines give the counts); tier and channel as of the as-of date (if Q2 is a); View These Members lists today's stage.
- `slice-W14.md` row PV-14 and the row index (:41, :276-277): mark the band row button done.
- UI: `member-trends.spec.ts` (a band row opens the drawer with its figures, closes on Esc), the Recency journey, `period.spec.ts:203-207`.
- Runs: `pnpm test`, `pnpm types:check`, `pnpm lint` in `apps/cdp`; `pnpm test:ui` needs the UI seed (W20b) and the dev stack; then the verifier against `screens/W20/` at 1440 and 390.

## 5. Open questions

**Q1, now a call (coordinator, 2026-12-09):** Message These Members for a band with no Segment of its own (Active, At risk) opens Add Campaign's goals page with `?stage=`, as v1.1 does (`campaign-builder.html:36`). It follows the prototype, so it is not a decision.

**Q2, answered 2026-12-09 (the user: "b. add new mart - our design needs it"):** By Tier counts Members by their tier on the period's last day, from a new tier-history mart (slice W20a2, after W20a). By Order Channel stays as of the latest build (option b's wording), with a deviations row.

**The dev warehouse build, answered 2026-12-09 (the user: "a"):** once W20a's tests pass, run `dbt build --select cdp_member_stage_spans+` on the dev warehouse. W20a2's own mart needs its own go-ahead.

**Push:** the user, 2026-12-09: keep the branch local until the CDP work is done.

## W20a2: the tier spans mart (Q2 b)

Members by Tier counts a band's Members by their tier on the period's last day. Notes: `notes-W20a2.md`.

### Where a Member's tier over time comes from

| Where | What it holds | Tier history? |
|---|---|---|
| CDP customer DB `member_tier_changes` (`app/Customer/Loyalty/TierChange.php`, migration `2026_10_27_000000_create_loyalty_tables.php:142-154`, `user_id`/`note` from `2026_11_26_000001`) | one row per move: `from_tier` (null on a first tier), `to_tier` (not null), `reason` (reached, review, programme, staff), `recorded_at`. "Rows are only ever added." | **Yes, whole.** Every tier write goes through `MemberTiers::change()` (`MemberTiers.php:240-256`): it records the change, then sets `member_points.tier`. Reached on an order, the 12-month review, the programme dropping a tier, and staff's Change Tier all pass there |
| `raw_cdp.member_tier_changes` | dlt, merge on `id`, cursor `recorded_at` (`data-pipeline/cdp/source.py:200-206`) | same rows |
| `stg_cdp__member_tier_changes` | `change_id`, `tenant_id`, `member_id`, `from_tier`, `to_tier`, `reason`, `recorded_at`, `business_date` (in `business_timezone()`) | same rows |
| `cdp_tier_moves` | Members per day, from-tier, to-tier, reason (Members the CDP has, up to the as-of date) | counts only, no Member |
| `int_cdp_member_loyalty` -> `cdp_member_profile.tier`, `tier_reached_on` | the latest change (`recorded_at desc, change_id desc`) with `business_date <= as-of` | today's only |
| `member_points.tier` (CDP DB, not loaded) | the live tier | today's only |
| `point_entries` / `cdp_member_points_daily` | the points ledger | not needed: tiers are recorded, not recomputed from points and thresholds |

So tier history is rebuilt from the tier changes alone, by the same rule the profile uses on the as-of date. No thresholds or ledger replay.

How the CDP counts tiers today: W10's Loyalty Performance (`Loyalty::tiers`, `LoyaltyMeasures::tiers`, `app/Analytics/Loyalty.php:197-224`, `LoyaltyMeasures.php:199-230`) and `MemberMeasures::dimension('tier')` (`MemberMeasures.php:455`) read `cdp_member_profile.tier` through `MemberFacts::profilesOn($period->end)`, which filters on `joined_on` only. Their "tier on the as-of date" is the warehouse's as-of date, whatever the period (`notes-W10.md:40`). A Member with no tier counts at the programme's lowest (8a2).

Dev warehouse (read-only, `outputs/w20a2-source.txt`): 58 changes, all Tenant 3, all `reached` null -> BRONZE, 29 Oct to 4 Dec; no Member with two changes on one day, no `recorded_at` ties, `from_tier` always the previous `to_tier`, every change's Member in `stg_cdp__members`. The demo Tenants (9001, 9002) have no tier changes: their By Tier is all at the lowest, as today.

### The mart: `cdp_member_tier_spans`

- **Grain:** one row per Member per span on a tier: (`tenant_id`, `member_id`, `started_on`) unique.
- **Columns:** `tenant_id` bigint, `member_id` text, `tier` text (a tier code, not null), `started_on` date, `ended_on` date (the span's last day, null while it lasts).
- **Derivation:** the tier changes up to the as-of date of Members the CDP has (as `cdp_tier_moves`); each day's last change (`recorded_at desc, change_id desc`, the profile's order) gives the tier at the day's end; a day ending on the tier the day before ended on starts no span (a same-day move and move back); `ended_on` = the next span's `started_on` - 1. A change after the as-of date is out, so `ended_on` is always before it and the last span is open. To_tier is never null, so once a Member has a tier the spans follow on without gaps.
- **On a day d:** the span with `started_on <= d` and (`ended_on` null or `ended_on >= d`) gives the tier; no span = no tier on d (the lowest, as the CDP shows it).
- **Config:** indexes (`tenant_id`, `member_id`, `started_on`) unique and (`tenant_id`, `started_on`); the marts' defaults give table, schema `cdp`, contract, `cdp_reader` grant.
- **Tests** (`_cdp__models.yml` beside `cdp_tier_moves`): contract; `unique_combination_of_columns` (tenant_id, member_id, started_on); `dbt_utils.mutually_exclusive_ranges` (`started_on` to `coalesce(ended_on + 1, 'infinity')`, by Member, gaps not allowed: no overlap, no gap, only the last open).
- **Unit test** (`_cdp__unit_tests.yml` beside `cdp_tier_moves_count_members_by_move_and_reason`): first tier then up; a change after the as-of date left out; two changes on one day (the later counts); a same-day move and back (no new span); a change on the as-of date; a Member the CDP does not have.
- **Data test** `tests/assert_cdp_member_tier_spans_cover_the_profiles_tier.sql`: on `cdp_refresh`'s as-of date, the span covering it is each Member's `cdp_member_profile.tier` (no span for no tier, never two).
- **Size:** one row per Member per day their tier changed; at most `member_tier_changes`.
- **Docs:** `data-pipeline/README.md` Models bullet (:211, beside `cdp_tier_moves`), the "Added" note in `docs/adr/003-dbt-refresh-orchestration.md` (:141).
- **Build** (needs the user's go-ahead): from `data-pipeline/dbt` with `dbt/AGENTS.md`'s env, `cd cdp && dbt build --select cdp_member_tier_spans --vars '{cdp_as_of_date: "2026-12-07"}'` (the as-of date `cdp_refresh` holds, so the data test compares it with a profile of the same day): creates the table `cdp.cdp_member_tier_spans` and runs its unit test, two generic tests and the data test; nothing reads it yet. Or the whole CDP build, `uv run python -m runner request cdp build --wait`.

### The CDP side (later step, after W20b; not in W20a2)

- `app/Warehouse/LoyaltyHistory.php` (the tier marts' class, `TIER_MOVES` :19, `tierMoves()` :50): add `TIER_SPANS = 'cdp_member_tier_spans'` and `tierSpans(): Builder` (`WarehouseDatabase::forTenant`).
- `tests/Support/WarehouseMarts.php`: `tierSpan(array $facts)` beside `tierMove` (:431), `['ended_on' => null, ...$facts]`. `contract()` (:108) makes the test table from `_cdp__models.yml`, so Pest needs no dbt run.
- `app/Analytics/RecencyBand.php` (W20b's, By Tier left out): inject `LoyaltyHistory`; `tiersOn(end)` = `tierSpans()->where('started_on', '<=', d)->where(ended_on null or >= d)->select('member_id', 'tier')`; left-join it to the band's Members on `stagesOn(end)` and group by `coalesce(tiers.tier, <lowest code>)`; the programme's tiers lowest first, then a code it no longer has (as `Loyalty::tiers`), from `ProgrammeTerms::current()`. Rows with members > 0.
- `tests/ui/database.php`: insert `cdp_member_tier_spans` from `member_tier_changes` beside `cdp_tier_moves` (:1348-1354): per Member by Malaysian day, the day's last `to_tier`, a span when it differs, `ended_on` = next start - 1.
- Pest `RecencyBandTest`: a Member who moved tier after the last day counts at their tier on it; no span = the lowest.
- Neighbour, not in W20: Loyalty Performance's tiers and `MemberMeasures`' tier part still read the profile's tier (the warehouse's as-of date); the mart could put them on the period's last day too.
