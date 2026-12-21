# Notes: W16c1 (the shared Period and Compare filter on every CDP page)

Map: [slice-W16.md](./slice-W16.md) "Calls", "W16c" (the W16c1 bullet, "Param clash", "From W16b2"). Server props: [notes-W16b2.md](./notes-W16b2.md). Shared filter: [notes-W16a.md](./notes-W16a.md). C = `apps/cdp`, R = `C/resources/js`, U = `packages/ui/src`. Phase 1 (read and plan) 2026-12-09; build only after the coordinator's "build". After a compaction: reread this and the slice map before any code.

## What the server gives (W16b2, `C/app/Analytics/Period.php`)

- `period`: `days` (from..end, a cut period's included: a cut 28 is still 28), `start` (clamped to the first order), `end`, `cut`, `firstDay`, `dayBefore`, `previous` ({start,end} | null: null when the compare range starts before the first order), `compare: {mode, align, start, end}` (raw), `query` (canonical, defaults left out), `interval`, `points`, `options` (until W16c2).
- `Period::from`: bare digits = last N days (Weekday default align); a token's default align is `Compare::defaultAlign(from, end, asOf)`; the default range (last 28 to as-of) is `{}` and opens on Weekday. `compare`: `year`, a token (custom), else Previous. `query()` treats a token equal to the default range as the default.
- Every page's `asOf` prop = the Period's as-of (`FactsAsOf` for AnalyticsPage pages; `BusinessDay::today()` for OrderLedger pages: Transactions, All Referrals, Referral Performance, Rewards, Vouchers, Voucher Performance).

## Shared API used (`@genie/ui`)

- `@genie/ui/components/period-filter`: `PeriodFilter`, `CompareFilter` (`hover?: boolean`), `providePeriodScope(scope)`, types `PeriodScope`, `PeriodFilterText` (U/components/period-filter/types.ts). `text` is a `Ref` (computed, so a locale switch reaches an open page). `availableText` is the whole translated line. `modes` has no `custom` (Custom Range uses `text.customRange`).
- `@genie/ui/lib/period`: `DateRange`, `parseIsoDate`, `toIsoDate`, `addDays`, `isSameDay`, `periodKind`, `periodText`, `defaultAlign`, `shownMode`, `comparisonPhrase`, `compareLine`, `Comparison`, `formatPeriodToken(start, end)` (U/lib/period/period-token.ts), `PeriodPresetId`.
- Model: `apps/dashboard/resources/js/composables/useDashboardPeriodScope.ts` (text object copied from it; `todayTime` via Intl parts).

## Calls (mine, for the coordinator to overrule)

1. **`period.today` on the server:** `Period::toArray()` adds `today` (the as-of date: the day every preset ends by). The captions (`comparisonPhrase` needs `today` to tell a preset) then take the period alone, here and in W16c2's ~16 page captions. One line in `Period.php` + a PeriodTest assertion; `types/cdp.ts` gains `today: string`.
2. **The client writes the server's canonical query** (`periodQuery`, a mirror of `Period::query()` after W16b2's verifier fixes): a rolling period as digits (`period=7`, `period=91`; nothing for 28), dates picked as a token (even when equal to the default range); `compare` left out for Previous; `align` left out when it is the default (Weekday when rolling, else `defaultAlign(range, today)`). So a page's URL after a pick equals the `period.query` its links carry, and a reload reads a preset back as rolling. A period change opens on its default align (`openingAlign`), keeping the mode (a custom compare keeps its dates). See "Rolling periods" below.
3. **The period is read as asked (`from = end − days + 1`)**, not the clamped `start`, so a cut Last 28 Days still names itself and steps by the preset; the cut note stays.
4. **Captions:** `comparisonLine(period)` = `__(compareLine(comparisonOf(period)))`, the Dashboard's convention (`__(compareLine(...))` in `SameStoreTrendPanel.vue:262`, `OutletsView.vue:58`). The phrase is the shared lib's English; a dynamic key is invisible to AppTest's scanner (skipped: translations paused). "vs prev 28 days" reads as today.
5. **`noDataNote`** from `period.compare`: "No data for <compare dates>" when the compare range ends before the first order, else "Data from <first day> only" (v1.1 `period-copy.js:199-200`).
6. **Param clash: the picks move to `with=`.** Server: `$request->query('with', $request->query('compare'))` in CampaignPerformanceController:48, VoucherPerformanceController:71, VouchersController:174 (the pick parsers already drop anything not an id/key, and `Period::from` reads a non-`year`, non-token `compare` as Previous, so `?compare=5` opens with the pick 5 and Previous Period). Client: one helper `picksUrl(keys)` in `R/components/measure/compareWith.ts` sets/deletes `with` and drops a legacy picks `compare`; periodScope's apply moves a legacy picks `compare` to `with` before writing the period's own.
7. **Export rows:** Period = preset name (translated) or the period's own name (`periodText`), with the dates; Compared with = Previous Period / Previous Year / Custom Range (`shownMode`), with the compare dates; only where `compare` and `period.previous`.
8. **`todayTime`** = `sync.refreshedAt` in MYT (`Asia/Kuala_Lumpur`) when it falls on the as-of day (brief), else null; `compareTime` null. Invisible in the CDP (`hover=false`), kept per the brief.
9. **Deviation row** (`../deviations.md`): only the Period pill's ‹ › (a day, a month or a year). v1.1 has none (`pillShell`, `shell.js:2667`), so it is cited as the user's decision (feedback item 2 lists "no ‹ › stepping" as a lack), not a call. No row for "the period lives in the URL" (the coordinator, 2026-12-09): the session memory below gives what v1.1's does, and the URL adds links, Back and sharing on top, so it covers everything v1.1 does and needs no row.
10. **Previous series typed nullable** ("From W16b2"): `types/cdp.ts` 1192, 1238 (Loyalty `number[]`), 1509 (Contribution `OrderSplit[]`), 1524, 1526 (Habits), 1722 (Referral measure). Fix what `pnpm types:check` flags in the readers (null passes through to a chart gap).

## Rolling periods (W16b2's verifier fixes, the coordinator 2026-12-09)

The server (notes-W16b2 "Verifier fixes"): a rolling period (no `period`, or bare digits, `^\+?[1-9]\d*$`) is never to-date, whole-month or a year: with Previous it compares by `Compare::previousDays(start, end, align)` (back `ceil(days/7)*7` by Weekday, `days` by Date); `query()` writes it as digits; a token stays a token. Without the same on the client, "Last 91 Days" from 1 January would preview (and the pill name) the year before while the server compares the 91 days before.

- **Which are rolling, on the client (the coordinator, 2026-12-09: the URL decides, as on the server):**
  - The current period is rolling only when `period.query` has no `period` or bare digits. That flag, and nothing else, goes to the compare helpers.
  - Choosing the Last 7, 28 or 91 Days preset is rolling and writes digits. Dates picked by hand are a token and not rolling, even when they equal a preset's dates (the server reads a token with the to-date rule, so the preview does too). The pill may still name such dates as the preset (`periodKind`, a label only).
  - So the scope must know a preset was chosen, not infer it from the dates: the shared `PeriodScope.applyPeriod(range, preset?: PeriodPresetId)` gains an optional second argument. `PeriodFilter.vue`'s `apply()` passes `chosen` when it is a preset (not `custom`); `clear()` passes the default's preset kind (`periodKind(defaultPeriod, today)`, Last 28 Days); ‹ › pass none (they step a day, a month or a year: tokens). The Dashboard's adapter ignores the argument (unchanged). Edge, accepted: reopening the popover on a token that equals a preset highlights that preset (`chosen = periodKind(...)`), so Apply without a change makes it rolling; it was the preset shown as chosen.
  - Today, Yesterday, This Month, Last Month, Year to Date and Last 12 Months stay tokens even when chosen as presets.
- **Shared lib** (`U/lib/period/compare-filter.ts`): new `previousDays(period, align): DateRange`, the twin of `Compare::previousDays` (shift `ceil(n/7)*7` or `n`), with Vitest cases (28/91/364 by Weekday = n back; 30 by Weekday = 35 back, by Date = 30; 91 from 1 January by both: the 91 days before, not the year before). An optional last argument `rolling = false` on `isToDate`, `defaultAlign`, `previousIsYear`, `previousPeriodRange` (rolling -> `previousDays`), `compareRangeFor`, `compareModes`, `shownMode`, `matchMoves`, `comparePillText`; `Comparison` gains `rolling?: boolean` (read by `comparisonPhrase`, `comparedSentence`, `noComparisonText`, `comparisonName`, `comparisonColumn` through `shownMode`). When rolling: not to-date (default align Weekday), Previous Period never the year (all three modes offered), Previous Period = `previousDays`. Year and Custom unchanged. Default false everywhere, so the Dashboard (which provides no `rolling`) is unchanged: its lib tests (`pnpm --filter @genie/ui test`) and `pnpm --filter dashboard test` stay green as the check.
- **Scope:** `PeriodScope` gains optional `rolling?: Readonly<Ref<boolean>>` and `applyPeriod(range, preset?)` (types.ts); `CompareFilter.vue` passes `rolling?.value ?? false` to every call above (lines 56, 59, 63, 78, 81, 93, 110, 126, 142). W16a's scope has no such flag today (checked: `U/components/period-filter/types.ts`), so this is the way an app says "rolling". The CDP's `createPeriodScope` provides it from `period.query`.
- **CDP:** `isRolling(period)` from `period.query`; `comparisonOf(period)` sets `rolling` from it; `periodQuery` and `openingAlign` take a `rolling` flag; `applyPeriod(range, preset)` writes digits only for a Last N Days preset, else a token; `applyCompare` keeps the current form (digits stay digits).
- Vitest in the CDP: Last 91 Days applied writes `period=91`; Last 28 Days writes nothing; Last 7 Days with Previous Year writes `period=7&compare=year`; hand-picked dates equal to Last 91 Days: the pill reads "Last 91 Days", the URL keeps the token, and `rolling` is false (so Previous Period follows the to-date rule where it applies); `?period=91` ending 1 April (from 1 January) offers Previous Period and its caption is "vs prev 91 days".

## The period page to page (the coordinator, 2026-12-09)

v1.1 keeps one period for the visit (`shell.js:2583-2591`, sessionStorage `cdp.period.v2`). Ours: the URL stays the source of truth, and the session also remembers the last period page's query, so the side menu carries it:
- **Record:** `PeriodPicker` (on every period page) writes `period.query` with `writeSession('cdp.period', query)` (`R/session.ts`, W14b's helper) as it mounts and when it changes (`watch(..., {immediate: true})`). A page opened without a period records `{}` (the default): what the URL shows is what is kept.
- **Read:** `periodScope.ts` holds it in a module-level `ref` (`rememberedPeriod`), read once with `readSession`, so the rail's computed hrefs update as it changes. A new browser tab has an empty session, so it starts at the default, as v1.1 does.
- **Links:** `withPeriod(href, query)`: on a period page's link, add the query; leave the href alone when it already carries `period`, `compare` or `align` (a link with its own period wins), and keep its own query (`/vouchers?view=acquisition`). Period pages (`takesPeriod(path)`): `/`, `/lifecycle`, `/orders/contribution`, `/orders/habits`, `/transactions`, `/campaigns/performance`, `/vouchers/performance`, `/vouchers`, `/loyalty/analytics`, `/loyalty/performance/*`, `/rewards`, `/referrals`, `/referrals/all` (the rail's entries whose pages render PeriodPicker; `/members/reachable`, the figure pages and `/segments/<id>` are not in the rail). Not: `/members`, `/segments`, `/loyalty`, `/referrals/rules`, etc.
- **Where:** `periodLinks(groups, query)` in `R/components/shell/rail.ts` maps every group's `href`, page `href` and subpage `href` through `withPeriod`; `R/layouts/CdpLayout.vue:61` (`groups` computed) applies it. Search's pages come from the same groups (`search.ts:49` `searchPages(groups)`), so the search's page results carry it too.
- **All Vouchers** (no Compare pill) still records and carries `compare`: the server's query keeps it, so the next page still compares the same way.

## Call sites (line numbers as of 2026-12-09, W16b2 uncommitted)

- **PeriodPicker** `R/components/analytics/PeriodPicker.vue`: props 25-30 keep; Export rows 32-39; `choose()` 47-49 goes; ChoicePills 97-120 -> `<PeriodFilter :hover="false" />` and `<CompareFilter v-if="compare" :hover="false" />`; pin 51-92, cut note 122-124, As of 125, actions 126-128 keep. 25 users (Vouchers/Index:370 added by W14c, no compare): props unchanged, so no page edits for the swap.
- **Builders:**
  - `R/analytics.ts`: `analyticsQuery(days, picked)` 85-97 -> `analyticsQuery(period, picked)` from `period.query` (+ `outlets`); `noDataNote` 131-140; stocks caption 167, flows caption 227 -> `comparisonLine(period)`; `page()` 171.
  - `R/campaignCards.ts`: caption 79, href 82 (`?period=${days}` -> `periodSearch(period.query)`).
  - `R/contribution.ts`: caption 161, href 165.
  - `R/vouchers.ts:41-43` `voucherPageHref(id, days)` -> `(id, query?: Record<string,string>)`.
  - `R/components/loyalty/CashUsesDrawer.vue:20-23,33`: prop `days` -> `query`; fetch with it.
- **Callers forced by those signatures** (also on W16c2's `period.days` list; only that line changes here): Lifecycle/Measure.vue:117, Orders/ContributionMeasure.vue:44, Orders/Habits.vue:39 (`analyticsQuery(props.period, ...)`); Vouchers/Measure.vue:225, Vouchers/Performance.vue:114, 155 (`voucherPageHref(id, props.period?.query)`); Loyalty/Measure.vue:370 (`:query="period.query"`).
- **Pick writers -> `with`:** Campaigns/Measure.vue:172-184, Vouchers/Measure.vue:148-160, Vouchers/Show.vue:333-346 (comments at Vouchers/Measure:141, Show:319, Campaigns/Measure:42; server docblocks CampaignPerformanceController:25, VoucherPerformanceController:25, VouchersController:139).
- **Left for W16c2:** the other inline `?period=${days}` links and page captions (slice map lists), `options`, DV-10, `hifi-ui-plan.md:10`, the href regexes its links change (loyalty.spec 222/226, referrals.spec 51/57, campaign-performance.spec 107).

## New code

- `R/periodScope.ts`:
  - `periodRange(period): DateRange` (from = end − days + 1, local midnight via `parseIsoDate`), `compareRange(period)`, `comparisonOf(period): Comparison`, `comparisonLine(period): string`, `periodSearch(query, extra?): string` ("?a=b" or "").
  - `periodQuery({range, mode, align, compare}, today): Record<string,string>` (canonical, as `Period::query()`), `openingAlign(range, today)`.
  - `isPeriodCompare(value)`: `year` or a token (`/^\d{4}-\d{2}(-\d{2})?(\.\.\d{4}-\d{2}(-\d{2})?)?$/`).
  - `createPeriodScope(source: () => {period, firstOrderOn, asOf}): PeriodScope`: `today` = asOf, `earliest` = firstOrderOn, `availableText` = `__('Data available: :from – :to')`, `todayTime`, `compareTime` null, `defaultPeriod` = last 28 to today, `applyPeriod`/`applyCompare` -> `router.get(location.pathname, {...other params, legacy picks -> with, ...periodQuery}, {preserveScroll: true, preserveState: true})`, `text` computed with `__()` literals (the Dashboard adapter's list).
  - `periodName(period)` and `compareName(period)` for the Export rows.
- `R/components/measure/compareWith.ts`: `picksUrl(keys): string`.

## Tests

- **Vitest** (`pnpm test` in C):
  - `U/lib/period/compare-filter.test.ts`: `previousDays` and the `rolling` argument (see "Rolling periods"); the existing cases unchanged.
  - `U` PeriodFilter: `apply()` passes the chosen preset, a hand pick passes none (covered through the CDP's PeriodPicker test if the popover opens in jsdom, else the browser journey's Custom Range).
  - `R/periodScope.test.ts`: rolling presets as digits (see "Rolling periods"); ranges (a cut period still Last 28 Days); `periodQuery` (default `{}`; Last 91 Days `period=91`; a picked range a token, even one equal to the default range; a to-date month on its default Exact Date leaves `align` out; Weekday there writes it; the default range with Exact Date writes `align=date`; Previous Year `compare=year`; a custom compare its token); `openingAlign`; apply* -> `router.get` path and params (outlets kept, old period/compare/align replaced, a legacy `compare=5,8` moved to `with`, a `with` kept); `comparisonLine` (prev 28 days, same 28 days last year, a custom range's dates); `todayTime` (on the as-of day, not on another); text words; `isPeriodCompare`.
  - `R/components/analytics/PeriodPicker.test.ts`: pills' labels (Last 28 Days, Previous Period; a custom range its dates; Previous Year), no `title`, no Compare pill without `compare`, cut note, As of; through the popover (mount `attachTo: document.body`) a preset + Apply visits with `period=<token>`, Previous Year visits with `compare=year`. If reka's popover won't open in jsdom, the visits stay covered by periodScope's tests and the browser level, and say so.
  - `R/components/measure/compareWith.test.ts` (or in periodScope's): `picksUrl` writes `with`, removes a legacy picks `compare`, keeps `compare=year`.
  - The stored query (in `periodScope.test.ts`): PeriodPicker's mount writes `cdp.period`; `withPeriod` adds it to a period page, not to `/members`, not over a link's own `period`, merging `/vouchers?view=acquisition`; an empty session leaves hrefs as they are.
  - `R/components/shell/rail.test.ts`: `periodLinks` on a group's href, a page's and a subpage's (Loyalty Performance's figure pages), and a non-period page untouched.
- **Pest:** `tests/Feature/Analytics/PeriodTest.php` (`today` in toArray); CampaignPerformanceTest:252, VoucherMeasureTest:82, VoucherPageTest:131 move to `with=`, each with an old `compare=<ids>` link still picking (and `period.compare.mode` previous), and `compare=year&with=<id>` giving both.
- **Browser:** `specs/measure.spec.ts:123-137` rewritten (presets in groups, From and To, Data available, Compare's modes, Match By with dates, no `title`); new `specs/journeys/period.spec.ts`: Custom Range (pick From and To, Apply, URL token, pill dates, a card link carries it) and Previous Year (URL `compare=year`, pill, a caption "vs same 28 days last year", Match By to Exact Date writes `align=date`; then through the side menu to another period page, via a non-period page (All Members), and the period and Previous Year are kept). Regexes my builders change: member-trends.spec 59, 73; campaign-performance.spec 15 (default -> no query), 52, 61, 115 (`with=`); parity.spec 654, 668 (`with=`). Then the full `pnpm test:ui` once.

## Build order

1. Server: `today` in `Period::toArray` (+PeriodTest); `with` in the three controllers (+ the three Feature tests); pint.
2. `types/cdp.ts`: `today`; previous series nullable.
3. Shared lib: `previousDays` + the `rolling` argument + `PeriodScope.rolling` + CompareFilter (+ `@genie/ui` tests, then the Dashboard's vitest and types to show it unchanged). Then `periodScope.ts` + test.
4. `PeriodPicker.vue` + test; the session record (`rememberedPeriod`, `withPeriod`), `periodLinks` in rail.ts + test, applied in CdpLayout.vue.
5. Builders and their forced callers; CashUsesDrawer.
6. Pick writers -> `picksUrl` (+ test).
7. `pnpm types:check` fallout (nullable previous points).
8. `lang/ms.json`, `lang/zh_CN.json`: every new `__()` literal.
9. `deviations.md`: the ‹ › row only.
10. UI specs (measure rewrite, journeys/period.spec.ts, regexes).
11. Runs through the lock (also `pnpm --filter @genie/ui test`, and the Dashboard's `pnpm test` and `pnpm types:check`, since the shared lib changes) (`/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh`), each saved to `w16c1-*.txt`: vitest, Pest (Analytics/PeriodTest, Campaigns/CampaignPerformanceTest, Vouchers), pint, types, lint, `pnpm build`, targeted `pnpm test:ui` (measure, member-trends, parity, journeys period + campaign-performance), then the full `pnpm test:ui`.

## Where it stopped (Phase 2, 2026-12-09)

Built as planned. What differs from the plan above:
- **The picks' server read is one helper,** `Period::picks(Request)` (`with`, else a legacy `compare`, strings only), used by the three controllers.
- **Previous series:** already nullable from W16b2 (types/cdp.ts); `types:check` flagged nothing.
- **PeriodPicker:** the pills carry no `data-test` (their root is reka's renderless Popover); specs use `.filter-pill-label`, `.filter-period`, `.filter-compare`. The page's own pills (Outlets) follow in the bar, so a check of the period pills takes the first two labels.
- **The popover opens in jsdom** (`attachTo: document.body`): PeriodPicker.test visits through it.
- **Inertia orders params as it likes** (`align` before `compare` after a Match By pick), so the journey checks params, not the URL string.
- **Lang:** 50 words added to ms.json and zh_CN.json (the shared filter's words and the bar's export rows, several missing before).
- **Runs:** w16c1-pest.txt (Analytics, Campaigns, Vouchers), w16c1-vitest*.txt (CDP, @genie/ui, Dashboard), w16c1-types*.txt, w16c1-lint.txt, w16c1-pint.txt, w16c1-build.txt, w16c1-ui-targeted.txt, w16c1-ui-full.txt.

## Verifier follow-ups (2026-12-09)

- **Export rows:** `periodExportText` / `compareExportText` in periodScope.ts, in the pill's words (`rangeText`: "Sep", not Intl's "Sept"); a name that is its days ("10–30 Nov 2026") is given once. PeriodPicker.vue uses them. `noDataNote` still writes `formatDateSpan` (not flagged).
- **Custom compare wholly before the first order:** `Period::from` keeps it as asked (no clamp to the first order's day), so `previous()`, `dayBefore()` are null and the cards' "No data for" note shows. One ending on the first order's day still clamps to that day.
- **Deviation rows:** popover at 390 (stacks up to 600 wide), compare captions and Match By, Match By's dates and the bar's Reset.
- **Reruns:** w16c1-pest-analytics.txt (125), w16c1-vitest.txt (61), w16c1-types.txt, w16c1-build.txt; pint and lint on the touched files.
