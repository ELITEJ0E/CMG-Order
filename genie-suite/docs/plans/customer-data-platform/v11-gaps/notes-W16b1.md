# Notes: W16b1 (`packages/genie-period`, the Dashboard repointed)

Map: [slice-W16.md](./slice-W16.md) "Calls" and "W16b" (first bullet). D = `apps/dashboard`.

## Calls

- **Tests: genie-auth's runner, not genie-export's.** genie-export has no tests of its own (its behaviour is tested in each app's Feature tests) and no runner. genie-auth is the package with its own Pest: `require-dev` pest, `phpunit.xml`, `tests/Pest.php`, `composer test`, its own `vendor/` and `composer.lock` gitignored (both already excluded from the image by `apps/dashboard/Dockerfile.dockerignore`'s `packages/*/vendor` and `packages/*/composer.lock`). genie-period follows that. Run: `cd packages/genie-period && composer install && composer test`.
- **Strings in, `array{0: string, 1: string}` out** (the Dashboard's and PeriodToken's vocabulary; timezone-free, as the URL tokens). No DateRange object: it would reorder reversed input, a behaviour change on the Dashboard's garbage input, and W16b2's `Period` keeps its own CarbonImmutable state.
- **Mode and align are backed enums** `CompareMode` (previous, year, custom) and `CompareAlign` (weekday, date), as the TS types of the same names. DashboardFilters keeps its string properties and `COMPARE_*`/`ALIGN_*` constants (now `= CompareMode::X->value`), used across the Dashboard.
- **`today` is required** (`DateTimeInterface`, only its calendar date read via `format('Y-m-d')`). The Dashboard passes `BusinessDay::today()`.
- **Dates parsed at UTC midnight** (`CarbonImmutable::createFromFormat('!Y-m-d', ..., 'UTC')`), so day counts are exact. The Dashboard's app timezone is UTC already: no change.
- **The Dashboard's statics are removed, not wrapped:** `DashboardFilters::previousPeriod/yearBefore/previousIsYear/isToDate/isWholeMonths` go; callers call `Genie\Period\Compare`. `App\Services\Dashboard\PeriodToken` is deleted; its two importers use `Genie\Period\PeriodToken`. Its test moves to the package. DashboardFiltersTest's direct static calls (444-449, 466-471) move to the package's CompareTest; its `fromRequest` tests stay untouched as the no-change check.
- **Stays in the Dashboard:** `parseDateString` (lenient: overflows 2026-02-31; the token's check is strict, private in the package), `lastTwentyEightDaysRanges`, `defaultAlign()` (instance, now calls `Compare::defaultAlign`), `detectCompareMode` (older links), `comparedBy` (its mode normalisation; the math is `Compare::range`).
- **Dockerfile:** `apps/dashboard/Dockerfile` copies each path package before `composer install`: `packages/genie-period` added (the CDP's in W16b2).
- **AGENTS.md (CLAUDE.md's target) not edited:** a genie-period line beside genie-export's is proposed to the coordinator, not written by the builder.
- **Mode and align normalised through the enums** (`CompareMode::tryFrom(...)?->value ?? ...`) in the constructor and `comparedBy`. One edge differs: `comparedBy(..., align: 'junk')` now keeps the current align instead of storing 'junk'; no caller passes `align`.
- **Stale references updated:** `packages/ui/src/lib/period/compare-filter.ts:18` comment, `docs/plans/dashboard/handoff-hifi-v12.md:295`.

## Package API (`Genie\Period`, packages/genie-period/src)

- `enum CompareMode: string` Previous|Year|Custom; `enum CompareAlign: string` Weekday|Date.
- `PeriodToken::parse(?string): ?array{0,1}`, `format(string $start, string $end): string`, `periodFor(start, end): 'daily'|'weekly'|'monthly'|'custom'`, `previousYear(start, end): array{0,1}`.
- `Compare::range(CompareMode, string $start, string $end, CompareAlign, DateTimeInterface $today, ?array $custom = null): array{0,1}` (Custom without `$custom` throws InvalidArgumentException).
- `Compare::previousPeriod(start, end, CompareAlign, DateTimeInterface $today)`, `yearBefore(start, end, CompareAlign)`, `previousIsYear(start, end, $today): bool`, `isToDate(start, end, $today): bool`, `defaultAlign(start, end, $today): CompareAlign`, `isWholeMonths(start, end): bool`.

## Dashboard call sites (before)

- `app/Services/Dashboard/DashboardFilters.php`: PeriodToken at 77, 155, 163, 170, 381, 493, 531, 673; constants 24-41; `previousPeriod` at 141 (long form), 459-463 (detect), 653; `comparedBy` 297-319; statics 336-440; `defaultAlign` 425-431.
- `app/Services/AiData/Cards/CardFilters.php:10,86` PeriodToken.
- `app/Services/Sales/SalesOutletPerformanceQuery.php:324` `DashboardFilters::isWholeMonths`.
- Tests: `tests/Unit/PeriodTokenTest.php` (moves), `tests/Unit/DashboardFiltersTest.php:444-449,466-471`.

## Tests and their output files (in this folder, `w16b1-*.txt`)

- Package: `composer test` in packages/genie-period → `w16b1-package.txt`.
- Dashboard filters: `php artisan test tests/Unit/DashboardFiltersTest.php tests/Feature/FilterUrlTest.php` (+ CardFilters / AiCardContract) → `w16b1-dashboard-filters.txt`.
- Dashboard whole suite once → `w16b1-dashboard-all.txt`: `php -d memory_limit=2G vendor/bin/pest --compact` (artisan test's subprocess keeps 128M and dies in WorkbookPayload, known: `docs/plans/multi-agent-development/plan.md:15`; `w16b1-dashboard-export-128M.txt` shows Export alone passes).
- All through `/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh <command>`.

## Where it stopped

- Built, not committed. Package 33 passed (86 assertions). Filters run 162 passed. Whole suite (`w16b1-dashboard-all.txt`, serial pest, 2G): 602 tests, 585 passed, 17 not: 16 in tests/Sso (pass alone: `w16b1-dashboard-rerun.txt`, 23 of 24; order-dependent "Undefined array key state" in the serial run) and `OrderCancellationsMetricsQueryTest` "summary returns zero rates when there are no orders" (fails alone too: `new DashboardFilters` has no Tenant, so `TenantNotPlaced` (08635780, main) refuses the warehouse read; no period code involved).
- Output files `w16b1-*.txt` are untracked: the coordinator's call whether to keep them.

## Verifier (coordinator, 2026-12-09)

- PASS. HEAD's code and the package agree on 401,228 cases (dates, compare modes, aligns, `today` values, junk input).
- One accepted tidy-up: `comparedBy(..., align: 'junk')` keeps the current align instead of storing `'junk'`. Nothing in `app/` passes that argument, and the constructor already guarded it.
- The whole Dashboard suite's 17 failures are all pre-existing:
  - `tests/Sso` (16): order-dependent. `SsoTestCase` sets sso mode only in `createApplication()`.
  - `OrderCancellationsMetricsQueryTest` (1): the Tenant guard from fcef4fcf.
