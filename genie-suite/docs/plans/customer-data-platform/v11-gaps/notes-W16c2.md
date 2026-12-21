# Notes: W16c2 (each CDP page's own period reads)

Map: [slice-W16.md](./slice-W16.md) "Calls" and "W16c" (the W16c2 bullet; the file:line lists there predate W16c1, rechecked below). Helpers: [notes-W16c1.md](./notes-W16c1.md). Server props: [notes-W16b2.md](./notes-W16b2.md). C = `apps/cdp`, R = `C/resources/js`. Phase 1 (read and plan) 2026-12-09, W16c1 built and uncommitted in the same tree; build only after the coordinator's "build". After a compaction: reread this and the slice map before any code.

## Helpers used (W16c1's, no new ones)

- `R/periodScope.ts`: `periodSearch(query, extra?)` ("?a=b" or ""), `comparisonLine(period)` (`__(compareLine(comparisonOf(period)))`: "vs prev 28 days", "vs same 28 days last year", a custom range's dates).
- `R/analytics.ts`: `analyticsQuery(period, picked)` (already used by Lifecycle/Measure, Orders/ContributionMeasure, Orders/Habits).
- `period.query`: the server's canonical query (`Period::query()`): rolling as digits (`period=91`, nothing for 28), a token for dates, `compare` only for year/custom, `align` only off its default. Every link writes it whole.

## Call sites (rechecked 2026-12-09, after W16c1's edits)

**Links still writing `?period=N`** -> `periodSearch(period.query)` (or spread `period.query` into a visit's params):
- `R/pages/Lifecycle/Index.vue:82` Funnel panel, `:87` Recency panel.
- `R/pages/Lifecycle/Funnel.vue:36` `query` (back to `/lifecycle`).
- `R/pages/Lifecycle/Recency.vue:58` `query` (back to `/lifecycle`); its own visit (83-85) already keeps `location.search`.
- `R/pages/Referrals/Index.vue:95` visit params `period: days` -> `...period.query`.
- `R/pages/Referrals/Performance.vue:101` `figureHref` (cards and funnel steps).
- `R/pages/Referrals/Measure.vue:104` `backHref`.
- `R/pages/Loyalty/Analytics.vue:122` cards, `:153` Points In and Out rows (`days` locals at 51, 148 go).
- `R/pages/Loyalty/Measure.vue:174` `backHref`.
- `R/pages/Vouchers/Performance.vue:105` cards (`?period=${props.period?.days}`: writes `period=undefined` when null today).
- `R/pages/Vouchers/Measure.vue:117` `backHref`.
- `R/pages/Vouchers/Show.vue:262` `voucherPerformanceHref` (back and trail for staff who don't manage Vouchers).
- `R/pages/Campaigns/Performance.vue:53` `query` (cards, Cost Breakdown).
- `R/pages/Campaigns/Measure.vue:132` `backHref` (the period only, not the `with` picks).
- `R/pages/Transactions/Index.vue:155` visit params, `:224` export href (`params.set` each of `period.query`).
- Already done by W16c1: Lifecycle/Measure:117, Orders/ContributionMeasure:44, Orders/Habits:39, Vouchers/Measure:217, Vouchers/Performance:114,155, Loyalty/Measure:370. Orders/HabitsMeasure back copies the URL's whole search (fine).

**Captions `__('vs prev :days days', ...)`** -> `comparisonLine(props.period)`:
- Referrals/Performance:78, Referrals/Measure:110, Lifecycle/Measure:130, Loyalty/Measure:202, Loyalty/Analytics:52, Members/Reachable:37, Vouchers/Performance:97, Vouchers/Measure:129, Campaigns/Measure:146, Orders/ContributionMeasure:52, Orders/Habits:62, Orders/HabitsMeasure:104.
- Already done by W16c1: analytics.ts (stocks 155, flows 215), campaignCards.ts:80, contribution.ts:162.
- After: the key "vs prev :days days" is used nowhere; drop it from `C/lang/ms.json` and `zh_CN.json`.

**`options`:** `C/app/Analytics/Period.php:21-22` (`DAYS` const + docblock), `:241` phpdoc type, `:249` toArray; `R/types/cdp.ts:1121`; fixtures `R/periodScope.test.ts:35`, `R/components/analytics/PeriodPicker.test.ts:15`; Pest `C/tests/Feature/Analytics/LifecycleTest.php:50`. No other reader (`Period::DAYS` nowhere else; `HandleInertiaRequests:73` reads `DEFAULT_DAYS`, which stays).

**Invariant after the build:** `grep -rn "period\.days\|period?\.days\|period=\${" R --include=*.vue --include=*.ts` finds only `periodScope.ts` (`periodRange`).

## Coordinator (2026-12-09)

Plan accepted, all four calls included (the tier links and the Tier page's Back and trail carry `period.query`). Wait for "build": W16c1's verifier is running and its builder may still change W16c1's files. **Before the first edit, reread every W16c1 file this slice depends on** (`periodScope.ts`, `analytics.ts`, `vouchers.ts`, `types/cdp.ts`, the six pages W16c1 touched, `lang/*.json`, `journeys/period.spec.ts`, `campaign-performance.spec.ts`, the two Vitest fixtures) and recheck the line numbers below.

## Calls (mine, accepted by the coordinator)

1. **The tier links carry the period too.** Not on the slice's list (they never wrote `?period=N`; they write none): Loyalty/Analytics:199 `/loyalty/tiers/<key>` and Loyalty/Tier.vue:153 `back-href` and trail `href` `/loyalty/analytics`. The Tier page has the period bar with compare, so opening a tier from a custom range now drops to the last 28 days. Fix with `periodSearch(period.query)` on both. "Every link must carry the page's whole period."
2. **Specs that still pass are left:** with the canonical query a rolling 91 stays `period=91`, so loyalty.spec 222/226, referrals.spec 51/57 and member-trends.spec 59/73 still hold. shell.spec 380/404 only open `?period=28` (a legacy link, still read): left, as coverage of old links. Only campaign-performance.spec:108 changes (opened on the default, its link now has no query: `/total-cost$/`).
3. **No new helper:** `periodSearch(props.period?.query ?? {})` where the period may be null.
4. **DV-10:** the row at `slice-W14.md:109` and the mention at 277 removed (the slice says "dropped from"); the numbering keeps its gap. `hifi-ui-plan.md:10` ("The Dashboard is not changed to share UI with the CDP") gets a dated line: replaced for the Period and Compare filter and the date field by W16 (feedback item 2, 2026-12-08), which share `@genie/ui`'s.
5. **Screenshot baselines:** the only ones are `screens.spec.ts`'s tier-mix (Loyalty Performance's tier panel, links unchanged in look). None expected to change; refreshed only if that spec fails.

## Tests

- **Vitest (component level), pages that build a link or caption from the period,** each mounted shallow (`shallowMount`, `renderStubDefaultSlot`) with a small fixture and a period `{query: {period: '2026-10-13..2026-10-23', compare: 'year', align: 'date'}}`, beside the page:
  - `R/pages/Transactions/Index.test.ts`: a search or tab visit's params carry `period`, `compare`, `align` (router spy), and the Export href carries them.
  - `R/pages/Referrals/Index.test.ts`: a tab or search visit carries them.
  - `R/pages/Referrals/Performance.test.ts`: each card's `href` and the funnel steps' carry them; each card's `against` is `comparisonLine` ("vs 13–23 Oct 2025"-style), not "vs prev N days".
  - `R/pages/Loyalty/Analytics.test.ts`: cards, Points In and Out rows and tier links carry them; captions.
  - If a page will not mount shallow without a large fixture, its check stays at the browser level below, and I say so.
  - Fixtures: drop `options` (periodScope.test, PeriodPicker.test).
- **Pest:** `LifecycleTest:50` without `options`; `PeriodTest`: `toArray()` has no `options`.
- **Browser:** `specs/journeys/campaign-performance.spec.ts:108` -> `/total-cost$/`. Extend `specs/journeys/period.spec.ts` with one test: a custom range (20..10 days before as-of) compared with a custom range (the 11 days before) opens Loyalty Performance, a Points In and Out row opens its figure page with both in the URL, the pill and the caption ("vs <compare dates>"), Back returns with both; then each fixed page opened with the same params has its links carrying them (params compared, any order): Lifecycle's Funnel and Recency panels and their Backs, Referral Performance's card and funnel step and a figure page's Back, Loyalty's card, tier link and figure Back, Voucher Performance's card and figure Back, Campaign Performance's card and figure Back, All Orders' Export, All Referrals' tab visit. Then the full `pnpm test:ui` once.

## Build order

1. Server: `Period.php` drop `DAYS`/`options`; LifecycleTest, PeriodTest; pint.
2. `types/cdp.ts`; Vitest fixtures.
3. Links in pages (list above), then the tier links (call 1).
4. Captions in pages; drop the dead lang key.
5. Grep invariant.
6. Vitest page tests.
7. UI specs: campaign-performance:108; period.spec's new test.
8. Docs: slice-W14.md DV-10, hifi-ui-plan.md:10.
9. Runs through the lock (`/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh`, from `apps/cdp`), each to `w16c2-*.txt`: `pnpm test` (vitest), Pest `tests/Feature/Analytics` + `tests/Feature/Export`, pint, `pnpm types:check`, `pnpm lint:check`, `pnpm build`, targeted `pnpm test:ui` (journeys period, campaign-performance, loyalty, referrals with `--project=journeys --no-deps`; member-trends, measure, screens), then the full `pnpm test:ui`.

## From W16c1's verifier (coordinator, 2026-12-09)

- In scope for W16c2: on `/vouchers/performance/vouchers-used?compare=year&with=1`, Vouchers/Measure's legend still reads "Previous Period" under a "Previous Year" pill. Take the legend's compare name from the period (`comparisonOf`/`comparisonLine`), not a fixed "Previous Period". Check the other Measure pages' legends for the same problem.
- Also, from W16c1's follow-ups: `noDataNote` writes its dates with `formatDateSpan`, which gives Intl's "Sept" where the pill says "Sep". Switch it, and the other `formatDateSpan` uses in period captions, to the shared `rangeText` the pill uses, if that fits cleanly. Otherwise give the reason in your notes.

## Built (Phase 2, 2026-12-09, after W16c1's commit cf2cddde)

As planned, plus the two items above. What differs from the plan:
- **Legends and columns (the verifier's item):** two helpers in `periodScope.ts`, `comparisonLegend(period)` (`__(comparisonName(comparisonOf(period)))`: Previous Period, Previous Year, or a custom range's dates, Guidelines §8.1) and `comparisonColumnName(period)` (`comparisonColumn`: the same, but "Comparison" for a custom range, §8.2); each undefined without a period. New optional props, defaulting to "Previous Period": `previousLabel` on `MeasureTrendCard` and `FigureTrendCard` (the trend key), `previousColumn` on `MeasureBreakdownCard` and `RateRankCard` (the table column). Passed on every period page that draws one: the 8 measure pages (Campaigns, Lifecycle, Loyalty, Vouchers measures, Members/Reachable, Orders Contribution and Habits measures, Referrals/Measure), Lifecycle Funnel and Recency (RateRankCard), Loyalty/Tier, Vouchers/Show and Segments/Show (FigureTrendCard). Automations/Show and Campaigns/Show have no period, so they keep "Previous Period".
- **"Sept":** `noDataNote` now writes the compare dates with the shared `rangeText` and the first day with `dateText` (`@genie/ui/lib/date-text`, the pill's words), not `formatDateSpan`/`formatDate`. The other `formatDateSpan` uses are not period captions (trend point names in `trend.ts`, Compare Campaigns' pick dates, Messaging Credits' month), so they stay.
- **The lang key** "vs prev :days days" was never in `ms.json`/`zh_CN.json`: nothing to drop. "Comparison" was already there.
- **Test fixture:** `C/tests/vitest/period.ts` (`periodOf`, `pickedLastYear`, `PICKED_LAST_YEAR`, `paramsOf`), used by the two W16c1 tests in place of their copies and by the four new page tests.
- **Browser:** the column check runs on the Acquisition Funnel (Loyalty's breakdowns show no comparison column). Each page in the link loop opens with the tab's trail cleared (`cdp-trail` in sessionStorage), so Back is the page's own link, not the step before.
- The legend of the verifier's own case (`/vouchers/performance/vouchers-used?compare=year&with=1`) is covered by the helper's Vitest and the journey's custom-range legend: the UI seed may have no data a year back, and the key shows only with a previous line.

## Verifier round 1 (2026-12-09): links to period pages that dropped the period, and "Sept"

**One helper.** `withPeriod(href, query)` (W16c1's, for the menu) now serves a page's own links too. `takesPeriod` knows every period page, not only the menu's: the menu list plus `/members/reachable`, and by path `/lifecycle/<page>`, `/orders/(contribution|habits)/<page>`, `/(loyalty|referrals|vouchers|campaigns)/performance/<page>`, `/loyalty/tiers/<CODE>`, `/segments/<id>`, `/vouchers/<id>`. The list comes from the controllers that read a `Period` (`AnalyticsPage::read`, `OrderLedger::period`, Referrals and Rewards). `/segments` (Segment Performance) reads none, so the crawl's flag on the menu's link to it is not a miss. No menu link changes: none points to the newly listed paths.

**Fixed (the verifier's list):**
- Vouchers/Show: Back and the trail's list (`listHref`), the Type and Distribution links, the "Redeem with Points" row and Redeemed In (`/rewards`), and the `?tab=campaigns` link. The server reads the period only on Performance, so on another tab the page takes the period its URL names (new `urlPeriodQuery(url)` in `periodScope.ts`; an older link's picks in `compare` are not the period's).
- Vouchers/Performance: All Vouchers, both places (`allVouchersHref`).
- Lifecycle/Recency: each band's Open Segment and the Rhythm's (`withPeriod` on the server's `BucketLink`; a Save as Segment link to the builder is left as it is).
- Loyalty/Measure: the Points to voucher row (`/rewards`).
- Home: Coming Up's rows and Jump Back In's rows (`comingUp`, `jumpBackIn` computeds).

**Found by the sweep** (every period page's hrefs, visits and `openRecord` calls, checked against `takesPeriod`):
- Vouchers/Index: each row's link and row click to `/vouchers/<id>` (W16c1's `voucherPageHref`). The crawl also flagged these.
- Segments/Show: the Members link (`/segments/<id>?tab=members`). The crawl also flagged this.
- Loyalty/Tier: Open Segment (`withPeriod` on its `BucketLink`).
- Every other link on a period page either carries the period already or goes to a page without one: campaigns, automations, members, orders, the builders, settings, Rules.

**Left, for the coordinator:** pages without a period of their own also link to period pages. These are Campaigns/Show, Automations/Show, Members/Show (tier), Members/Index, Segments/Index, Compare and SideBySide (Segment), Rewards/Edit (Voucher), Vouchers/Edit and Settings (Back and trail `/vouchers`), Handoff/Done, Transactions/Show (the trail's `/transactions`; its Back carries the list's query), and search results. They have no period to carry. They could carry the remembered one, as the menu does, but that is a wider change than the slice's.

**"Sept":** v1.1 writes "Sep" (`period-copy.js:17`, `shell.js:2512`, `home.html:24`), the shared `date-text` too. Intl's en-GB writes "Sept". I fixed this at the source:
- `@/i18n` gained `dateFormat(options, locale?)`. It is Intl in the active locale with English "Sept" written "Sep" (formatToParts and formatRangeToParts on the month part). Every date formatter in `i18n/index.ts` and `campaignPage.ts`'s two short dates use it.
- This fixes the chart ticks, point names, the Segment's send dates, the Campaign pages' dates and every other English date.
- Malay and Chinese keep Intl's own words. Moving the ticks to `date-text` itself would have dropped them, since `date-text` is English only.
- `journeys/loyalty.spec.ts`'s expected date words, which it builds with Intl, take the same mapping, so the spec still passes when a date falls in September.

## Coordinator round 2 (2026-12-09): pages without a period open period pages on the remembered one

**Helper:** `rememberedLink(href)` in `periodScope.ts` is `withPeriod(href, rememberedPeriod.value)`. It is reactive: call it in render or in a computed. A link that names its own period keeps it. A link to a page without a period, or with nothing remembered (a new tab, or the default kept as `{}`), is unchanged.

**Where (my call: shared places where links funnel through, one-off edits elsewhere):**
- Shared:
  - `CdpLayout`: `backHref` and `trail.href`, for every page's Back and trail list.
  - `RecordLink`: its href and the slide-in it opens, so every record link (a Segment, a Voucher, a tier) on any page is covered.
  - `NotificationsBell` items.
  - `EventRows`: Coming Up and the Calendar's agenda.
  - `search.ts`: Segment and Voucher results. Pages already come through `periodLinks`.
  - On a period page the remembered period is the page's own (PeriodPicker remembers it), and its links already name it. So the shared places change nothing there.
- One-off, where a page builds a plain `Link` or a `row-href`:
  - Campaigns/Show: segment and voucher links.
  - Automations/Show: voucher link.
  - Members/Index: the segment buttons.
  - Segments/Index: `row-href`.
  - Segments/Compare: `segmentHref` and the legend link.
  - Segments/SideBySide.
  - Segments/Edit: `cancelHref`, for Cancel and Back.
  - Rewards/Edit: `back` (Cancel) and the voucher link.
  - Vouchers/Edit: `back`, for Cancel and Back.
  - Handoff/Done: View Segment or View Voucher.
  - Transactions/Show: `ordersWhere`, the All Orders filter links.
  - Loyalty/Edit: the Points-to-voucher link.
  - `loyalty.ts`: `relatedRewardRows`' Points-to-voucher row on Loyalty Rules.
  - ReachableDrawer: Reachable members over time.
  - Calendar: the month grid's bars.
- Not a Link component swap: 66 files import Inertia's `Link` directly, and most links go nowhere with a period. Wrapping it would hide the behaviour from the sites that matter.
