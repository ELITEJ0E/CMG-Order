# W2 notes (the measure kit)

Read this and `slice-W2.md` after a compaction, before any code.

## Where things are

- Kit: `apps/cdp/resources/js/components/measure/` (`CompareToggles.vue`, `MeasureTrendCard.vue`, `MeasureHead.vue`), `components/charts/TrendChart.vue`, `trend.ts` (`COMPARE_COLORS`, `keepSlots`, `figureSides`, `togglePick`), `components/page/KpiCard.vue`, `components/analytics/PeriodPicker.vue`, `components/page/ChoicePill.vue` / `FilterPill.vue`.
- Measure pages using Compare with: `Pages/Lifecycle/Measure.vue`, `Orders/ContributionMeasure.vue`, `Orders/HabitsMeasure.vue`, `Referrals/Measure.vue`, `Vouchers/Measure.vue` (+ Compare vouchers), `Campaigns/Measure.vue` (+ Compare campaigns).
- `FigureTrendCard.vue` (tile trends: Voucher, Tier, Campaign, Automation pages) also feeds TrendChart: not W2's, keep it working.
- Series tokens: `apps/cdp/resources/css/hifi.css` (~208 `--series-1`, `--d1..--d5` copied from the Dashboard; ~427 `--series-5` CDP's own).
- Design system's pinned filter bar: `apps/dashboard/resources/js/components/page/PageFilters.vue` (sets `--pin-top` on `[scroll-region]`), `apps/dashboard/resources/css/hifi.css` ~2280 (sticky from 768px, on the ground).
- Held headers: `components/shell/heldHeaders.ts` `PINNED_BARS` (sticky bars count once stuck).
- Prototype: `shell.js` 4725 `COMPARE_COLORS`, 5006 `capTicks(){}`, 5040-5044 legend "(own scale)" / "(right scale)", 2758/2763 no pill hover text, 5449 sticky pbar, 5573 `pbar()`; `cards-campaigns.js:219` `can`; `voucher-performance.html:56-62`.
- Tests touching this: `tests/ui/specs/journeys/campaign-performance.spec.ts` (first test asserted the old cap and 4th-scale drop), `specs/member-trends.spec.ts`, `specs/screens.spec.ts` baselines.

## Prototype facts

- v1.1 every figure tickable (capTicks emptied); Compare campaigns/vouchers list keeps its own limit of four (`room: 4`).
- 8 colours: orange, green, amber, pink, cyan, magenta, brown, olive ("5th to 8th: all figures ticked plus four campaigns").
- Legend: a right line whose unit is the first right line's says "(right scale)"; a right line of another unit "(own scale)" (a scale of its own on the same gridlines, labels are the first right unit's).
- Cards: `can = W && v != null && w != null && w !== 0`; no pill and no caption when not `can` (vouchers: caption only with W).
- Pills: no title, no data-tip (Ivy, 26 Nov, as v1.2). The period popover shows the dates (From/To fields, custom range); Compare's shows Match By with dates in brackets.
- Pinned pbar: sticky top 0, white, edge to edge, line, shadow once stuck; on every size.

## What was built

- `TrendChart.vue`: a line's `side` is gone; each line names its unit's `scale` (and `axis`, the right axis's labels). The chart places lines by their order: the first unit left, the second right ("(right scale)"), every further unit a scale of its own with no axis ("(own scale)"). `rightAxisLabel` prop gone (from `MeasureTrendCard` too). `FigureTrendCard` passes `scale`/`axis`; it keeps `togglePick` (tiles: three scales).
- `trend.ts`: `COMPARE_COLORS` 8 (`--d1..--d5`, `--series-5`, `--d6`, `--d7`), `compareColor(slot)`, `keepSlots` wraps past 8; `figureSides` removed.
- `components/measure/compareWith.ts` `useCompareWith<K, P>(picked)`: ticked, picks, tick, pick, figureColor, recordColor. All six measure pages use it; `CompareToggles` is generic and has no `full`.
- `KpiCard.vue`, `MeasureHead.vue` (via `MeasureTrendCard`): `against` shows only beside a change, `note` in its place when there is none. `FigureCard` (`analytics.ts`) has `note`; every card builder passes `against` always and its `note`.
- `PeriodPicker.vue`: `filter-bar--pinned`, sets `--pin-top` on `[scroll-region]` (as the Dashboard's PageFilters); no `title` on the pills; `ChoicePill` `note` under the choices (`period-note`, `compare-note`). CSS in `components.css` beside `.filter-presets`; `CdpLayout`'s page column has class `cdp-page`.
- `heldHeaders.ts` `PINNED_BARS` includes `.filter-bar--pinned`.
- Tests: `tests/ui/specs/measure.spec.ts` (new); `journeys/campaign-performance.spec.ts` first test rewritten (no cap, no fourth-scale drop).

## Calls

- **Pinned bar follows the design system**, not the prototype's look: the Dashboard's filter bar (hi-fi v1.1, `PageFilters`) pins from 768px, on the page's ground, with no line or shadow; the prototype's `.pbar` pins at every size, white, with a line and a shadow once stuck. Phones keep the bar in the page, as the Dashboard's.
- **Only the page's own bar pins** (`.cdp-page > .filter-bar--pinned`, the prototype's `#page>.pbar`): a period bar set inside a record's tab (Segment, Voucher, Tier pages wrap it in a row) stays put, and nothing pins in a slide-in's frame (no scroll region).
- **The dates in the menus** are a caption under the choices (the period's dates; the comparison's dates, or "Nothing to compare with before…"): the CDP has no custom range, so not the prototype's From and To fields.
- **A scale of its own per unit, not per line**: lines in the same unit share one (the prototype gives each "own" line its own); so two counts beside a rate read on one scale. Left, right and own follow the lines' order (Compare with's order, as the prototype's `more`), no longer the order ticked.
- **Right axis labels in ink** when more than one line shares the right axis, in the line's colour when one (the prototype's `rc`).
- **Colours**: the design system's series first (`--d1` to `--d5`), the CDP's teal (`--series-5`), then the prototype's seventh and eighth, brown and olive, as app tokens `--d6`, `--d7` (`hifi.css`): not the prototype's orange and green first, which sit on the status colours. Past eight (six figures and four Campaigns on Members Messaged) the slots go round again.
- **Compare campaigns / vouchers keep four** however many figures are ticked (the prototype's `room: 4`); ticks no longer squeeze the picker.
- **No change against nothing**: one rule in `KpiCard` and `MeasureHead`: what the figure is set against shows only beside a change; a `note` ("in the chosen dates", "on 5 Dec 2026", "nobody joined 30 days before these dates") stands in its place. Where the period before had nothing, the note shows rather than an empty line, as v1.1 Campaign Performance's `M.line` with no comparison; Campaign Performance's cards keep v1.1's blank.
- **A rate against 0% keeps its change in points** (`changeOf` unchanged): a count against 0 has nothing to divide by, a rate's points need no division and 0% is a figure; Campaign Performance keeps its own `was === 0` (K-slices, `cards-campaigns.js` `can`).
- Translations are paused (AppTest skip): no lang entry for ":measure (own scale)".

## Progress

All rows built: SH-4, SH-6, SH-7, OR-15, VC-2. types:check, lint:check, and the whole UI suite (desktop, phone, journeys: 481 passed, 23 skipped) pass. No PHP or `packages/ui` touched.
