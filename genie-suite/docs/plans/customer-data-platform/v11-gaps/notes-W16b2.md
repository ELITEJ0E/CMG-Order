# Notes: W16b2 (the CDP's `Period` on `genie/period`)

Map: [slice-W16.md](./slice-W16.md) "Calls" and "W16b" (every bullet after the first). Package API: [notes-W16b1.md](./notes-W16b1.md). C = `apps/cdp`. Phase 1 (read and plan) done 2026-12-09; build only after the coordinator's "build".

## Package API used (`Genie\Period`, no change planned to the package)

- `PeriodToken::parse(?string): ?array{0,1}` (strict `Y-m-d`, `Y-m`, `a..b`, reversed reordered), `PeriodToken::format(start, end)`.
- `Compare::range(CompareMode, start, end, CompareAlign, DateTimeInterface $today, ?array $custom)`, `Compare::defaultAlign(start, end, $today)`.
- Enums `CompareMode` (previous|year|custom), `CompareAlign` (weekday|date). Dates are `Y-m-d` strings in and out; the CDP's `Period` converts with `toDateString()` and back with `createFromFormat('!Y-m-d', ..., 'UTC')` (its `day()`).

## New `Period` (C/app/Analytics/Period.php)

```php
public static function from(?string $period, ?string $compare, ?string $align, CarbonImmutable $asOf, CarbonImmutable $firstOrderOn): self
public CarbonImmutable $end;            // was $asOf; the period's last day
public CarbonImmutable $firstOrderOn;
public CompareMode $mode; public CompareAlign $align;
private CarbonImmutable $from;          // the first day asked for (may be before the first order: cut)
private CarbonImmutable $asOf;          // the data's date: private, so a missed `$period->asOf` fails loudly
private array $compare;                 // array{0: CarbonImmutable, 1: CarbonImmutable}, the raw compare range
days(): int                             // from..end (a cut 28 stays 28, so the pill still matches until W16c)
start(), isCut(), compare(), previous(), dayBefore(), trend(), query(): array<string,string>, toArray()
DAYS, DEFAULT_DAYS kept (`options` until W16c; HandleInertiaRequests:73 `defaultPeriodDays`).
```

- **`period`:** null/'' -> default (last 28 days to as-of). `^[1-9]\d{0,4}$` -> last N days to as-of (legacy; capped at 99999 so Carbon never overflows). Else `PeriodToken::parse`; null -> default.
- **Clamps (CDP's, not the package's):** `end = min(max(b, firstOrderOn), asOf)`, `from = min(a, end)`; `start() = max(from, firstOrderOn)`, `isCut() = from < firstOrderOn`. Like v1.1's `clampIdx` (shell.js:2608) for the end; the start keeps today's cut ("Data from <day> only"). **Why not in the package:** the as-of date and the first order are the CDP's data facts (the Dashboard bounds dates in its calendar only, and has no cut); a min/max is not worth a shared API.
- **`compare`:** null/''/`previous` -> Previous; `year` -> Year; a token -> Custom, clamped into [firstOrderOn, asOf] both ends (as v1.1's picker: shell.js:2811 min/max, 2889); anything else -> Previous. `compare=5,8` and `compare=c12` (the "Compare with" picks) therefore read as Previous: see Calls.
- **`align`:** `CompareAlign::tryFrom`, else the default: **Weekday for the default period and bare digits** (a rolling "last N days", as today and as the Dashboard's default ends up via `detectCompareMode`), **`Compare::defaultAlign(from, end, asOf)` for a token** (so it matches the client's `defaultAlign`). Without this, `?period=28` on as-of 2026-10-28 (from 10-01 = "to date") would compare 09-01..09-28 instead of today's 09-03..09-30.
- **Compare range:** `Compare::range(mode, from, end, align, asOf, custom)` on the asked-for range (unclamped start, as v1.1's presets). `today` = as-of (AnalyticsPage) or `BusinessDay::today()` (OrderLedger).
- **`previous()`:** the compare range, null when it starts before the first order (v1.1 shell.js:3921,3935).
- **`dayBefore()`:** the compare end, null when *it* is before the first order (today's rule, kept: the reading of "under the same rule" that keeps the legacy output). Checked: 28/91/364 weekday shift = ceil(n/7)*7 = n, so asOf-n as today.
- **`query()`:** canonical, defaults left out: `period` = `PeriodToken::format(from, end)` unless from..end is the default range; `compare` = `year` or the custom token, omitted for Previous; `align` omitted when equal to the default align above (Weekday when `period` is omitted, else `defaultAlign(from, end, asOf)`). Digits canonicalise to a token (+ `align=weekday` when the token's default would be date).
- **`toArray()`:** keeps days, options, start, end, cut, firstDay, dayBefore, previous, interval, points; adds `compare: {mode, align, start, end}` (raw range) and `query`. D7 docblock rewritten.
- `of()` removed (callers: AnalyticsPage:38, OrderLedger:31, LifecycleTest, TrendPointsTest): one entry point.
- ~~Known edges accepted~~ overruled by the verifier (see "Verifier fixes" below): a rolling period never takes the to-date or year rules.

## TrendPoints (C/app/Analytics/TrendPoints.php)

- `of()` (34-44): length from `start()..end`; previous = `slices(interval, previous[0], its length)` from the compare range's own calendar, index-aligned: extras dropped, missing points null. `$previous` becomes `list<array{0,1}|null>|null`. Equal lengths: day and week identical to today; month now the compare's own months (the 364 test at TrendPointsTest:52-67 changes: before[0] = 2024-10-31..2024-10-31, then Nov...).
- `map()`/`fold()` with `previous: true`: a null point gives null without calling the callback.
- Readers to make null-safe (post-processing the previous list): CampaignPerformance:139/311 (`series`), ReferralPerformance:112/148, VoucherPerformance:196/258/554, Loyalty:132-133, OrderingHabits:66-74/143 (`ranges` pushes points into `all`), ReachableMembers:66, LoyaltyMeasures:268 (iterates `$trend->previous`), MemberMeasures:56/67, Contribution:80/96. Check each at build; most map straight to the page (null passes through).

## SegmentTrend (C/app/Segments/SegmentTrend.php:25-43)

- Reads `$period->days` (29) and `asOf` (30, 32, 39). New: `before` tile = `dayBefore()`; previous line = `previous()` (null when it starts before the first order, as every other reader; today it drew from `dayBefore - days + 1` even then), index-aligned to `days` (pad null, drop extras). `asAt` from `previous[0] ?? dayBefore ?? start` to `end`.

## Entry points and callers (line numbers as of 2026-12-09, after W14b/W14c)

- `AnalyticsPage::read(?Request $request, Closure $read)` (C/app/Analytics/Http/AnalyticsPage.php:28-52): reads `period`, `compare`, `align` (strings only) -> `Period::from(..., $asOf->date, $firstOrderOn)`. Callers pass `$request` instead of `$request->query('period')`:
  - Home/Http/HomeController:40; Campaigns/Http/CampaignPerformanceController:33, 45; Segments/Http/SegmentsController:165; Customer/Loyalty/Http/CashUsesController:39; Analytics/Http/HabitsController:30, 53; LoyaltyController:54, 93, 130; ReachController:33, 59 (`null` stays: the default); ContributionController:47; LifecycleController:37, 56, 78, 108.
- `OrderLedger::period(Request $request): ?Period` (C/app/Customer/Orders/OrderLedger.php:27-32; today `mixed $days`), live `BusinessDay::today()` (D6) as as-of and `today`. Callers pass `$request`:
  - Orders/Http/TransactionsController:31, 78; Referrals/Http/AllReferralsController:26; ReferralPerformanceController:31, 59; Rewards/Http/RewardsController:45; Vouchers/Http/VouchersController:60, 147; VoucherPerformanceController:39, 54.
- TransactionsController:79 CSV name: `start()`..`end`.

## `asOf` -> `end` (22 files, 66 uses; `$period->asOf` and `$period?->asOf`)

AcquisitionFunnel 1, Contribution 3, Http/LifecycleController 4, Lifecycle 8, Loyalty 7, LoyaltyMeasures 7, MemberMeasures 2, MemberSlips 1, OrderingHabits 2, ReachableMembers 4, TrendPoints 1, Period 5 (internal), CampaignPerformance 6, CashUsesController 1, TransactionsController 1, OrderLedger 2, ReferralListQuery 1 (`?->`), ReferralPerformance 2, RewardsController 1, VoucherPerformance 11, VoucherRows 1, SegmentTrend 3. All mean the period's last day (identical for every URL today). Sites that could mean "the data's date" under a past period, renamed to `end` on purpose (as at the period's end): LifecycleController:44 (cohorts), 111-113 (Recency as at), CampaignPerformance:140 (364-day average to the end), LoyaltyMeasures:213 / Loyalty:206,238 (holders on the end). The closures' second argument (`FactsAsOf`) stays the data's date.

## Client type

- `resources/js/types/cdp.ts` `AnalyticsPeriod` (~1115-1134): add `compare: {mode: 'previous'|'year'|'custom'; align: 'weekday'|'date'; start: string; end: string}` and `query: Record<string, string>`; run `pnpm types:check`. Previous series may now hold null at padded points (only for an unequal compare, which no UI writes before W16c): types left to W16c.

## Calls (for the coordinator)

- **`compare` collides with "Compare with":** Campaigns/Measure.vue:178-183, Vouchers/Measure.vue:154-159, Vouchers/Show.vue:340-345 write `?compare=<ids|keys>`, read by CampaignPerformanceController:48, VoucherPerformanceController:71, VouchersController:174. W16b2 leaves both on `compare`: the values are disjoint (`year`/dates vs ids/keys), so nothing breaks now (`compare=5,8` reads as Previous). W16c must rename one; proposed: the picks become `with=` (server and client, plus the specs that assert `compare=`).
- **W16c's client** must treat a missing `period` as the last 28 days with Weekday as its default align (not `defaultAlign`), to match the server's `query`.

## Build order

1. Composer: `apps/cdp/composer.json` path repo + `"genie/period": "^0.1"`; `composer update genie/period` in apps/cdp (lock); `apps/cdp/Dockerfile` COPY line + comment (as W16b1's Dashboard diff).
2. `Period.php`, 3. `TrendPoints.php`, 4. `AnalyticsPage`, `OrderLedger` and their 23 call sites, 5. `asOf` -> `end`, 6. `SegmentTrend`, 7. readers' null handling, 8. TS type.
9. Tests: rework TrendPointsTest (32-95) and LifecycleTest (47-57; 76 and 164 read `period.days`/`?period=28`, should pass as is); new `tests/Feature/Analytics/PeriodTest.php`: legacy 28/91/364 (today's dates), default, invalid -> 28, bare 30, a month token, a range token, reversed token, end past as-of clamped, start before the first order cut, all before the first order, `compare=year` (weekday, date), custom compare (+ clamp), `align=date`, the default align for a to-date token vs digits, `query` canonical (default empty; digits -> token + align), unequal custom compare in trends (pad/drop), the year interval, dayBefore/previous null rules, OrderLedger's live today (a Feature request on /transactions with `?period=<token>`).
10. pint on touched files; Pest `tests/Feature/Analytics` while building; whole Pest suite once; `pnpm types:check`.

## Test runs and output files (all via `/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh`, from apps/cdp)

- Analytics: `php artisan test tests/Feature/Analytics` -> `w16b2-analytics.txt` (reruns overwrite).
- Whole suite once: `php -d memory_limit=2G vendor/bin/pest --compact` -> `w16b2-all.txt`.
- `pnpm types:check` -> `w16b2-types.txt`. Package tests only if the package changes -> `w16b2-package.txt`.

## Built (phase 2, 2026-12-09)

- As planned, with these additions found while building:
  - **`Period::fromRequest(?Request, asOf, firstOrderOn)`** reads the three query strings (non-strings are null), so `OrderLedger` (App\Customer) needn't depend on `App\Analytics\Http`. `AnalyticsPage::read(?Request, Closure)` and `OrderLedger::period(Request)` call it.
  - **Readers fetched "from the compare start to the end" and split at the period's start**, which was right only while the compare range sat just before the period. Year, a whole-week shift longer than the period (e.g. 30 days -> 35 back) and custom ranges leave a gap or follow the period. New on `Period`: `span()` (the days to fetch: period, compare range with data, day before), `holds($day)`, `previousHolds($day)`. Moved onto them: ReferralPerformance (overview, measure), VoucherPerformance (read, overview, measure), Lifecycle (stages: total now read on `end`, not the last row; New Members' `was`), Loyalty (points, tierPoints, figures), LoyaltyMeasures (channels, rewards; tiers' `held` now filtered to `end`), ReachableMembers, MemberMeasures. Range-based readers (Contribution, AcquisitionFunnel, MemberSlips, CampaignPerformance, OrderingHabits) already read each range on its own.
  - **Null compare points** handled where PHP post-processes them: CampaignPerformance::series, VoucherPerformance::overviewSeries (was `array_column`, which would drop nulls), LoyaltyMeasures rates and `redeeming` (spans only for real points, counts put back by index), OrderingHabits::ranges (`previous` indexes may be null).
  - **SegmentTrend:** `before` tile = `dayBefore()`; dashed line = `previous()` day under day (pad null, drop extras); `asAt` over min(start, dayBefore, compare start)..max(end, dayBefore). The line is now null when the compare range starts before the first order (it used to draw from `dayBefore - days + 1` regardless).
  - `query()` treats a token equal to the default range as the default: `?period=2026-10-01..2026-10-28` on as-of 28 Oct gives `{align: date}` (its to-date default), and with `align=weekday` gives `{}`. Round-trips; noted for W16c.
- Tests: `tests/Feature/Analytics/PeriodTest.php` (new, 11 tests), TrendPointsTest (months now the compare's own; new: unequal custom compare, the year interval), LifecycleTest (period test on `from()`; a one-day custom compare on the stages; a gapped custom compare on New Members), TransactionsTest (a month token, a range past today ending on the live day).
- Package unchanged.

## Where it stopped

- Built, not committed. Analytics + Transactions Pest 191 passed (`w16b2-analytics.txt`); `pnpm types:check` clean (`w16b2-types.txt`); whole suite (`php artisan test --parallel`, `w16b2-all.txt`) 1742 tests: 1738 passed, 1 skipped, 2 failed (the arch tests on CheckDemoTenant, already failing on main) and 1 error (SendToTestMembersTest: Postgres had too many clients during the parallel run). SendToTestMembersTest rerun alone: 29 passed (`w16b2-rerun.txt`). Package unchanged, so its tests were not run.

## Verifier fixes (2026-12-09)

1. **Rolling periods** (no `period`, or bare digits) with Previous use the new package method `Compare::previousDays(start, end, align)`: back by `ceil(days/7)*7` (Weekday) or `days` (Date), never the to-date, whole-month or year rules. `previousPeriod()`'s fallback now calls it. A token keeps `Compare::range`. Year and Custom are unchanged for both. `Period` carries a private `$rolling`.
   - `query()` changed with it: the last N days stay digits (`period=91`, omitted for 28), and a token stays a token even when it equals the default range. Otherwise a link would read back as a token and could take the to-date or year rule.
   - **For W16c:** the client twin `compare-filter.ts` needs a `previousDays` too, and the shared filter must keep a rolling preset rolling (digits, or a rolling flag). Otherwise "Last 91 days" from 1 January compares with the year before.
2. **`+91`:** the digits regex is now `^\+?[1-9]\d*$`.
3. **A token ending before the first order** is invalid and falls back to the default last 28 days (rolling).

Runs (through the lock):
- PeriodTest: 18 passed, 116 assertions (`w16b2-period.txt`).
- Analytics + Transactions: 196 passed, 3494 assertions (`w16b2-analytics.txt`, overwritten).
- Package: 34 passed, 92 assertions (`w16b2-package.txt`).
- Dashboard `DashboardFiltersTest` + `FilterUrlTest`: 38 passed, 182 assertions (`w16b2-dashboard.txt`).
- Pint passed.
