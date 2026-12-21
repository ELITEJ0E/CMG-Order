# Notes: W16a (lift the Period and Compare filter into `@genie/ui`)

Map: [slice-W16.md](./slice-W16.md) "Calls", "What moves from the Dashboard", "W16a". D = `apps/dashboard/resources/js`, U = `packages/ui`.

## Calls

- **Cascade:** `theme.css` loads before `hifi.css`, so a moved rule that tied with a base rule that stays now loses. Three ties found and fixed in `U/theme/period-filter.css`. Each fix names the base with the variant, so the rule wins in either app, whatever order its own CSS loads in:
  - `.filter-period` / `.filter-compare` set `flex-direction`, `width` and `padding`, which `.filter-pop` (hifi.css) also sets. Now written `.filter-pop.filter-period` and `.filter-pop.filter-compare`, in the 600px block too.
  - `.filter-pill:has(.filter-pill-steps) .filter-pill-trigger` (padding-right 4px) tied with `.filter-pill.is-on .filter-pill-trigger` (10px). Fix: a second selector, `.filter-pill.is-on:has(.filter-pill-steps) .filter-pill-trigger`.
  - `.filter-pill .filter-pill-step svg` (ink3) tied with `.filter-pill:is(.is-on, .is-open) svg`. Fix: a second selector, `.filter-pill.is-open .filter-pill-step svg`. `.filter-pill.is-on .filter-pill-step svg` stays after it, so on + open is still Beely blue.
  - Checked as well: each moved rule against the rules that stay in hifi.css, theme.css's own rules (they come after the import) and app.css. Nothing else ties on the same property.
- **CDP check:** no moved selector matches the CDP's pages today. A grep over `apps/cdp/resources` finds only a comment naming `.filter-available` (components.css:2796).
- **`text` is a ref** (`Readonly<Ref<PeriodFilterText>>`, a `computed` in the adapter). The Dashboard's locale switch is an Inertia post that keeps the page mounted, and the old components called `__` during render. A static object would keep the old language until reload.
- **`availableText` is the whole translated line** (`Ref<string | null>`, "Data available: 1 Jan 2025 – 6 Nov 2026"), not `{from, to}` as the map sketched. This keeps sentence building in the app and avoids a translator in `@genie/ui`.
- **`modes` leaves out `custom`.** The menu's Custom Range uses `text.customRange`, so the word is given once.
- **`DateRangeFields` takes `text` as a prop** (`Pick<PeriodFilterText, 'from'|'to'|'today'|'calendar'>`), not from the scope, so it can be used on its own.
- **The adapter is renamed** to `D/composables/useDashboardPeriodScope.ts` (`useDashboardPeriodScope(): PeriodScope`), so its name doesn't clash with the shared `usePeriodScope`. `usePeriodScope.ts` is deleted.
- **Untranslated words stay as they are (no behaviour change):** `periodHover`'s and `compareHover`'s " to ", the mode names in `comparePillText`, `matchText`'s "Day of Week"/"Exact Date", `periodPhrase` and `comparisonPhrase` are English in the libs. Left for W16c.
- **`agoText`** in `U/src/lib/date-text.ts` keeps its `translate` argument. D's shim keeps a one-argument `agoText` over `__`, with a one-case test.
- **`monthGrid`** is dropped from period-filter (a duplicate of `U/src/components/calendar/days.ts:72`), with its test.
- **`formatPeriodToken`** moved to `U/src/lib/period/period-token.ts`. `D/lib/dashboard-filters.ts` imports it from `@genie/ui/lib/period`; its test moved to U.
- **No compare-off prop:** a page that doesn't want Compare doesn't render `CompareFilter`.

## Signatures

- `@genie/ui/lib/period` (U/src/lib/period/index.ts): `export *` from `date-range` (DateRange, MONTH_LABELS, DAY_LABELS, CALENDAR_MIN_YEAR, startOfDay, addDays, isSameDay, isBeforeDay, isAfterDay, normalizeRange, rangeDayCount, startOfMonth, endOfMonth, isWholeMonth, toIsoDate, parseIsoDate), `period-filter` (PeriodPresetId, PeriodKind, StepUnit, PERIOD_PRESET_LABELS, PERIOD_PRESET_GROUPS, periodPresetRange, periodKind, periodText, periodPhrase, periodHover, stepUnit, stepPeriod, pickDay), `compare-filter` (CompareMode, CompareAlign, Comparison, COMPARE_MODE_LABELS, COMPARE_ALIGN_LABELS, isToDate, defaultAlign, previousIsYear, yearBeforeRange, previousPeriodRange, compareRangeFor, compareModes, shownMode, matchMoves, comparePillText, compareHover, matchText, comparisonPhrase, compareLine, comparedSentence, noComparisonText, comparisonName, comparisonColumn, partialComparisonText) and `period-token` (formatPeriodToken).
- `@genie/ui/lib/date-text`: adds dayText, weekdayText, weekdayName, monthText, dayMonthText, shortMonthText, hourText, rangeText, monthRangeText, spanText. It already had dateText, timeText, momentText, `agoText(at, now, translate)` and Translate.
- `@genie/ui/components/period-filter`: PeriodFilter, CompareFilter (each `hover?: boolean`, default true), DateRangeFields (`v-model`, `v-model:editing`, `min`, `max`, `text`; emits `picked`), FilterPill (unchanged props), `providePeriodScope(scope)`, `usePeriodScope()`, types PeriodScope and PeriodFilterText.
- CSS: `U/theme/period-filter.css`, imported in `theme.css` after `charts.css`.

## Where it stopped

- W16a is built and checked, nothing committed. All checks are green:
  - ui: vitest passes (11 files, 107 tests); eslint is clean.
  - Dashboard: vitest passes (37 files, 247 tests); vue-tsc, eslint and `pnpm build` are clean, and the tokens are unchanged.
  - Built CSS (`app-BPREjd4_.css`): each moved rule appears once, and the shared rules come before `.filter-pop{`.
- The Dashboard has no browser tests. Its PHP tests were skipped: they touch no JS or CSS.
- Next: W16b, then W16c.
