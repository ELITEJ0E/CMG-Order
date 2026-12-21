# Slice W16: one Period and Compare filter, and one date field, for the Dashboard and the CDP

Source: [feedback.md](./feedback.md) item 2 (the user's decision, 2026-12-08). Mapped read-only on 2026-12-08. Paths: D = `apps/dashboard/resources/js`, C = `apps/cdp`, U = `packages/ui`. Four slices, each green on its own: **W16a**, **W16b**, **W16c**, **W16d**.

## Calls (coordinator, 2026-12-08)

- **Hover:** the pills carry no `title` in the CDP, as v1.1 (`shell.js:2758,2763`; `measure.spec.ts:123` asserts it). The shared pills take `hover?: boolean` (default true, so the Dashboard is unchanged). The feedback's "Today's hover reads the sync time" is the Today preset's own line (v1.1 "to 2:00am", `shell.js:2538-2539`): `todayTime`, from `sync.refreshedAt`.
- **Server math is shared, not copied:** `PeriodToken` (`apps/dashboard/app/Services/Dashboard/PeriodToken.php`) and the compare math (`DashboardFilters::comparedBy/previousPeriod/yearBefore/previousIsYear/isToDate/isWholeMonths`, `DashboardFilters.php:297-440`) move into a new PHP package `packages/genie-period` (`genie/period`). It is wired as `genie/export` is (Composer path repository), with `today` passed in. The Dashboard is repointed in W16b with no behaviour change.
- **Words:** every word reaches `@genie/ui` already translated, through a `PeriodFilterText` object (the package's convention: `DateFieldText`, `ExportText`). Never a translate function: the CDP's catalogue test (`C/tests/Feature/AppTest.php:11-27`) scans only `app/` and `resources/`.
- **The period lives in the URL,** not in sessionStorage as v1.1 does (`shell.js:2583-2591`): links and Back keep it. Check it against `deviations.md` when W16c is built; add a row if v1.1's session memory is a visible difference.
- **Last 364 Days:** not a v1.1 preset. An old `?period=364` link opens as that custom range.
- DV-10 is dropped from `slice-W14.md:109,277` in W16c, and `hifi-ui-plan.md:10` notes the replaced decision.

## What moves from the Dashboard

**Files:**
- Components: `D/components/filters/PeriodFilter.vue` (246 lines), `CompareFilter.vue` (276), `DateRangeFields.vue` (108), `FilterPill.vue` (75).
- Libs: `D/lib/period-filter.ts` (296), `compare-filter.ts` (488), `date-range.ts` (198), `date-text.ts` (148).
- Tests: `period-filter.test.ts`, `compare-filter.test.ts`, `date-range.test.ts`, `date-text.test.ts`.

**App-specific parts:**
- **PeriodFilter.vue:10-25:**
  - imports DateRangeFields, FilterPill, `@/composables/usePeriodScope`, `__`, `@/lib/date-range` and `@/lib/period-filter`;
  - `__` at 64, 152, 160, 169, 183, 200, 212, 225, 233 and 240; `STEP_LABELS` at 99-103;
  - from the scope (34-42): `today`, `todayTime`, `earliest`, `availableText`, `period`, `defaultPeriod`, `applyPeriod`.
- **CompareFilter.vue:5-22:**
  - from the scope (35-44): `today`, `earliest`, `compareTime`, `period`, `compare`, `mode`, `align`, `applyCompare`;
  - `__` at 202, 210, 222, 241, 248, 255 and 258.
- **DateRangeFields.vue:6-10:** `__`, `DAY_LABELS`, `MONTH_LABELS`, `dateText` and `pickDay`. It builds `CalendarText` at 37-44, and already uses `@genie/ui/components/calendar`.
- **FilterPill.vue:** no app imports. Also used by `D/components/filters/DimensionFilter.vue` and `OutletsFilter.vue`.
- **date-range.ts:**
  - 1-131 are generic;
  - 133-198 are Dashboard-only: `isIsoWeek`, `filtersFromRange`, `rangeFromFilters`, `filtersFromCompareRange`, `compareRangeFromFilters`.
- **compare-filter.ts:** `comparisonOf` (332-343) is the only filters-bound function. The types `CompareMode` and `CompareAlign` come from `D/types/dashboard.ts:24,27`.
- **period-filter.ts:** pure. Its `monthGrid` (291) duplicates `U/src/components/calendar/days.ts:72`, so drop it.
- **date-text.ts:** `__` only for `agoText` (91). It already re-exports `U/src/lib/date-text.ts`.

**The shared scope** (`U/src/components/period-filter/scope.ts`): an `InjectionKey`, with `providePeriodScope()` and `usePeriodScope()`.

```ts
interface PeriodScope {
  today: Ref<Date>; earliest: Ref<Date>;
  todayTime: Ref<string|null>; compareTime: Ref<string|null>;
  availableText: Ref<{from:string; to:string}|null>;
  period: Ref<DateRange|null>; compare: Ref<DateRange|null>;
  mode: Ref<CompareMode>; align: Ref<CompareAlign>;
  defaultPeriod: Ref<DateRange|null>;
  applyPeriod(range: DateRange): void;
  applyCompare(mode: CompareMode, custom?: DateRange, align?: CompareAlign): void;
  text: PeriodFilterText;
}
```

**CSS:** move it from `apps/dashboard/resources/css/hifi.css` into `U/theme/period-filter.css`, imported in `U/theme/theme.css` after `charts.css` (line 19).
- Rules to move:
  - 2793-2841: `.filter-pill-steps` and `.filter-pill-step`;
  - 2934-3144:
    - `.filter-pop:is(.filter-period,.filter-compare)`, `.filter-period*`;
    - `.filter-dates`, `.filter-date*`, `.filter-cal*`;
    - `.filter-compare*`, `.filter-available`, `.filter-head`, `.filter-match-opt*`;
    - and the 600px media block.
- The tokens they use (`--fp-*`, `--fpop-*`, `--fx-fs`, `--line`, `--beely-blue`) are identical in both apps' `hifi.css:298-325`.
- Base `.filter-pill` and `.filter-pop` rules stay per app:
  - the Dashboard: hifi.css 2312-2410, 2445-2460, 2843-2932;
  - the CDP: `C/resources/css/components.css` 573-586, 764-855, 1710-1820.
- theme.css loads before hifi.css, so the Dashboard must delete its copies.

## W16a: lift into `@genie/ui`, the Dashboard repointed, no behaviour change

- **`U/src/lib/period/`:**
  - `date-range.ts` (D 1-131);
  - `date-text.ts` (merged into `U/src/lib/date-text.ts`; `agoText(at, now, translate)` keeps its argument);
  - `period-filter.ts` (without `monthGrid`);
  - `compare-filter.ts` (all but `comparisonOf`, with `CompareMode` and `CompareAlign` defined here);
  - `period-token.ts` (`formatPeriodToken`, from `D/lib/dashboard-filters.ts:66-88`);
  - `index.ts`.
  - Add `./lib/period` to `U/package.json` exports.
- **`U/src/components/period-filter/`:** `PeriodFilter.vue`, `CompareFilter.vue`, `DateRangeFields.vue`, `FilterPill.vue`, `scope.ts`, `types.ts` (`PeriodScope`, `PeriodFilterText`), `index.ts`. Both pills take `hover?: boolean`.
- **The Dashboard:**
  - Keep `D/lib/{date-range,compare-filter,date-text,period-filter}.ts` as re-export shims, each with its app-only part:
    - date-range: 133-198;
    - compare-filter: `comparisonOf`;
    - date-text: a one-argument `agoText`.

    Their ~30 importers stay unchanged.
  - `usePeriodScope.ts` (160-173) becomes the adapter and gains `text` (`__()` literals).
  - `components/page/PageFilters.vue:11,19,300-301` provides the scope.
  - DimensionFilter and OutletsFilter import the shared FilterPill.
  - `D/types/dashboard.ts:24,27` re-exports the two types.
  - Delete the moved files, tests and CSS.
- **Tests:**
  - The four lib tests move, and run under `pnpm --filter @genie/ui test` (vitest).
  - `date-range.test.ts`'s filters cases and `metrics.test.ts` stay in `pnpm --filter dashboard test`.
  - Also run the Dashboard's UI tests over its filter bar, if it has any.
- **Risks:** the CSS cascade (leftover copies), and `DateRange` at local midnight.

## W16b: the period model on the server (shared package, then the CDP)

**Split (coordinator, 2026-12-09)**, as about two hours of work. Each part has its own builder, verifier and commit:
- **W16b1**: `packages/genie-period` and the Dashboard repointed (the first bullet below). It touches no CDP file, so it doesn't wait on W14b.
- **W16b2**: the CDP (every bullet after the first). It goes after W14b, because both change `SegmentsController.php`, and after W16b1, whose package it calls.

**Tests chosen.** W16b1 and W16b2 are server-only: `toArray()` adds fields, and the pages don't read them until W16c.
- W16b1:
  - the package's own tests, run as `genie-export`'s are;
  - the Dashboard's Feature tests for filters and period (`php artisan test` in apps/dashboard, filtered to them), then the Dashboard's whole suite once.
- W16b2: Pest for the CDP's `tests/Feature/Analytics` while building, then the CDP's whole Pest suite once (the `asOf`→`end` rename reaches 19 files).
- No UI run in either. The checkpoint after W16b2 runs the full `pnpm test:ui`, because the pages read `period` props.

- **`packages/genie-period`:**
  - `PeriodToken` (parse `YYYY-MM-DD`, `YYYY-MM`, `a..b`) and the compare math, with `today` passed in.
  - The Dashboard's `DashboardFilters` and `PeriodToken` call it, with unchanged behaviour. Its Feature tests are the check.
  - The package's tests run in the portal's Unit suite, as `packages/testing` does; or give it its own, as `genie-export` has. Follow `genie-export`.
- **`C/app/Analytics/Period.php`:**
  - Today:
    - `DAYS` (15), `DEFAULT_DAYS` (18), `of()` (30-35);
    - `start()` (45-48, capped at the first order), `isCut` (53-56), `dayBefore()` (62-67), `previous()` (75-81);
    - `toArray()` (97-113), the D7 docblock (7-12).
  - New: `Period::from(?string $period, ?string $compare, ?string $align, CarbonImmutable $asOf, CarbonImmutable $firstOrderOn)`.
    - Bare digits mean the last N days (old links keep working).
    - Clamp the end to ≤ as-of and the start to ≥ the first order.
    - Anything invalid falls back to the last 28 days.
    - Previous Period by weekday shifts by `ceil(days/7)*7`, so 28, 91 and 364 give today's output.
    - `previous()` is the compare range, or null when it starts before the first order (v1.1 `shell.js:3921,3935`). `dayBefore()` is the compare end under the same rule. `days()` is derived.
  - Rename `$period->asOf` to `$period->end` (65 uses, 19 files). `asOf` is the data's date only.
  - `SegmentTrend.php:26-27` reads `$period->days`: fix it.
  - `toArray()`:
    - keeps `days`, `start`, `end`, `cut`, `firstDay`, `dayBefore`, `previous`, `interval`, `points`;
    - adds `compare: {mode, align, start, end}` and `query` (canonical, with defaults left out);
    - `options` stays until W16c.
- **`TrendPoints::of`** (34-44): the length runs `start..end`; `intervalFor` (49-57) already handles any length. Slice the previous points from the compare range under the same interval, index-aligned (drop the extras, pad with null).
- **Entry points:**
  - `AnalyticsPage::read(?Request, Closure)` (`Http/AnalyticsPage.php:28-52`). Called from:
    - HomeController:40
    - CampaignPerformanceController:33, 45
    - SegmentsController:147
    - CashUsesController:39
    - ReachController:33 (and `channels()` at 63, which passes null)
    - ContributionController:47
    - HabitsController:30, 53
    - LoyaltyController:51, 90, 127
    - LifecycleController:37, 56, 78, 108
  - `OrderLedger::period(Request)` (`C/app/Customer/Orders/OrderLedger.php:27-32`: live business day, D6; keep it live). Called from:
    - TransactionsController:31, 78
    - AllReferralsController:26
    - ReferralPerformanceController:31, 59
    - RewardsController:45
    - VouchersController:138
    - VoucherPerformanceController:39, 54
  - `TransactionsController.php:76-79`: the CSV file name.
- **Tests:**
  - Rework TrendPointsTest:32-95 and LifecycleTest:47-57, 76, 164.
  - Add cases for: the legacy 28/91/364; a token month or range; `compare=year`; a custom compare; `align=date`; the clamps and the cut; an unequal custom compare in trends; the year interval.
  - The other Feature tests keep `?period=91`, which proves the legacy path.
  - Check TierCountingTest and Api/PointsApiTest: their "period" may mean tier periods.
- **Risks:** confusing `asOf` with `end`; OrderLedger's live today; the 07:00 trading day only in OrderingHabits (periods stay whole days).

## W16c: the CDP's pages on the shared filter

**Split (coordinator, 2026-12-09)**, as several hours of work. Each part is green on its own and has its own builder, verifier and commit. Legacy `?period=N` keeps working throughout (W16b2), so a link not yet moved still opens the right period.
- **W16c1: the shared filter on every page.**
  - `periodScope.ts` and `PeriodPicker.vue` (all 24 pages get the filter through it).
  - The link builders: `analytics.ts`, `vouchers.ts`, `campaignCards.ts`, `contribution.ts` and `CashUsesDrawer.vue`, with the captions inside them.
  - `noDataNote`.
  - The param clash below.
  - `measure.spec.ts` rewritten for the popovers.
  - The Custom Range and Previous Year journeys.
  - The words in `lang/`.
- **W16c2: each page's own reads**, after W16c1, since it uses W16c1's `period.query` and `comparisonPhrase` wiring:
  - The inline links, the captions in pages and the `period.days` reads listed below.
  - Dropping `options`.
  - The href regexes in the other UI specs, and the screenshot baselines.
  - DV-10 and `hifi-ui-plan.md:10`.

**Param clash (W16b2's builder, 2026-12-09):** the period's `compare` URL param is already used by the "Compare with" picks on Campaigns/Measure, Vouchers/Measure and Vouchers/Show. W16c1 renames those picks' param (proposed `with=`) and keeps old `compare=<id>` links working where it can tell them apart: an id is all digits, while the period's `compare` is `year` or a date token.

**From W16b2:**
- A missing `period` means weekday align on the client too.
- A previous point is null only where the compare range is longer or shorter than the period. Type it in `types/cdp.ts`.

- **`C/resources/js/periodScope.ts`:**
  - `today` = `asOf`; `earliest` = `firstOrderOn`; `availableText` runs from the first order to `asOf`.
  - `todayTime` = `sync.refreshedAt` (`WarehouseSync.php:65-86`, shared at `HandleInertiaRequests.php:69`), in MYT, when it falls on the as-of day. `compareTime` = null.
  - `defaultPeriod` = the last 28 days.
  - `apply*` does `router.get` with `period` (`formatPeriodToken`), `compare` and `align`, preserving scroll and state.
  - `text` uses `__()` literals, added to `C/lang/ms.json` and `zh_CN.json` (AppTest).
- **`PeriodPicker.vue`:**
  - The props stay (25-30).
  - Swap the two `ChoicePill`s (97-120) for `<PeriodFilter :hover="false">` and `<CompareFilter v-if="compare" :hover="false">`.
  - Keep the pin (51-92), the notes (122-125) and the actions slot (126-128).
  - Export rows (32-39): use the preset, range and compare-mode labels.
- **The 24 users:**
  - 21 with compare:
    - Home:179
    - Lifecycle: Index:55, Funnel:99, Measure:250, Recency:240
    - Loyalty: Analytics:257, Measure:335, Tier:182
    - Members/Reachable:77
    - Orders: Contribution:50, ContributionMeasure:125, Habits:230, HabitsMeasure:164
    - Referrals: Performance:174, Measure:175
    - Vouchers: Performance:259, Measure:254, Show:584
    - Campaigns: Performance:190, Measure:299
    - Segments/Show:433
  - 3 without: Transactions/Index:258, Referrals/Index:126, Rewards/Index:191.
- **Links to fix** (use `period.query`):
  - Builders:
    - `analytics.ts:80-95` (`analyticsQuery`)
    - `vouchers.ts:41-43`
    - `campaignCards.ts:82`
    - `contribution.ts:165`
    - `CashUsesDrawer.vue:33`
  - Inline:
    - Lifecycle/Index:82, 87
    - Referrals/Index:95
    - Referrals/Performance:101
    - Referrals/Measure:104
    - Loyalty/Analytics:119, 150
    - Vouchers/Performance:105
    - Vouchers/Show:261
    - Lifecycle/Funnel:36
    - Lifecycle/Recency:58
    - Transactions/Index:155, 224
- **"vs prev :days days" captions** (use the shared `comparisonPhrase`):
  - analytics.ts:162, 222
  - campaignCards.ts:79
  - contribution.ts:161
  - Referrals/Performance:78, Referrals/Measure:110
  - Lifecycle/Measure:130
  - Loyalty/Measure:202, Loyalty/Analytics:49
  - Members/Reachable:37
  - Vouchers/Performance:97, Vouchers/Measure:129
  - Campaigns/Measure:146
  - Orders/ContributionMeasure:52, Orders/Habits:62, Orders/HabitsMeasure:104
- **Other reads:**
  - `period.days` at:
    - Loyalty/Measure:174, 370
    - Vouchers/Measure:117, 225
    - Campaigns/Performance:53
    - Orders/ContributionMeasure:44
    - Orders/Habits:39
    - Lifecycle/Measure:117
  - `analytics.ts:126-137` (`noDataNote`) reads `period.compare`.
  - Drop `options` (`types/cdp.ts:1075-1095`, and on the server).
  - `ExportButton.vue:30` ("Last :days days, no filters") stays.
- **UI tests:**
  - `measure.spec.ts:123-137`: rewrite for the popovers (presets, From and To, Compare modes, Match By).
  - Update the href regexes:
    - member-trends.spec.ts:59, 73
    - journeys loyalty.spec.ts:217-223, referrals.spec.ts:49-57, campaign-performance.spec.ts:15, 107
    - shell.spec.ts:380, 404
  - Add one journey for Custom Range and one for Previous Year. Refresh the screenshot baselines that show the bar.
- **Docs:** drop DV-10; update `hifi-ui-plan.md:10`.

## W16d: table date fields

- `C/resources/js/components/list/ColumnMenu.vue:150-170`: for `dates`, use `@/components/form/DateField.vue` (From and To). The model stays `YYYY-MM-DD`.
- `U/src/components/ledger-table/LedgerFilterPopover.vue:81-102`: use `../date-field`, and add `dateField?: DateFieldText` to `LedgerLabels` (`ledger-table/types.ts:75-95`). No app imports `LedgerTable` yet.
- Columns with `filter: {kind: 'dates'}`: `pages/Changes/Index.vue:38`, `pages/Transactions/Index.vue:82, 123`, `pages/Members/Index.vue:163`.
- Test: a UI case on Transactions' Date column: type a date, pick a date, Apply. No current spec covers date filters.
- Risk: the calendar's popover inside the ColumnMenu popover. A click in the calendar must not close the outer popover (`interact-outside`).
