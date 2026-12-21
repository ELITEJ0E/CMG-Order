# Handoff: Dashboard IA v0.3, the remaining screens

Read this before building more of the IA v0.3 wireframe. The rail and the seven overview pages are done. This file lists what is left, how the built pages are put together, and the decisions still open.

- Wireframe: `docs/wireframe/20261019 - Analytical Dashboard Wireframe v0.3.html`. Its screens and blocks are in the `<script id="wireframe-data">` JSON (`modules[].screens[].blocks[]`); read that rather than the rendered page.
- Glossary: `apps/dashboard/CONTEXT.md`. Intentional differences from the wireframe: `deviations.md`. Do not revert anything listed there.
- Branch `feature/dashboard`. Commits: `9449e22` adds the wireframe on the old (IA v0.2) layout, `1e38ccd` is the new layout, `4d12711` the docs. The local branch `dashboard-ia-v0.2` points at `9449e22`: `git switch dashboard-ia-v0.2` gives the old layout with the wireframe.
- Test with Tenant 3, Hungry House (ceo@hungryhouse.com / genie123 on :8000). July 2026 has full data: `period=monthly&startDate=2026-07-01&endDate=2026-07-31`.

## What is built

| Module | Built |
|---|---|
| Shell | Rail of seven pages. Operations and Menu are groups: the heading opens its pages, it does not load one. AI chatbox unchanged (deferred). |
| My Dashboard `/` | Live Updates band, Period and Comparison, 4 KPI cards, Outlet Ranking, Commercial Breakdown |
| Sales `/sales` | 4 KPI cards; Channel, Order Type, Daypart and Payment Method mixes |
| Operations `/operations`, `/operations/fulfillment` | 3 time KPIs + Outlets by Time; 3 rate KPIs + Outlets by Rate |
| Outlets `/outlets`, `/outlet?id=&tab=` | Same-Store Growth line, All Outlets with Columns; Outlet Details with Sales and Operations tabs, trend, mixes, Days Not Reported |
| Menu `/menu`, `/menu/items`, `/menu/categories/…`, `/menu/item?code=` | KPI cards, Category and Item Ranking, All Items, All Categories, category and sub-category pages, Menu Item Details |
| Members `/members` (by plan entitlement) | KPI cards, trend, Lifecycle Funnel, Members Breakdown, Member Coverage. Lapsed Members shows "Data not available" (no mart) |
| Loyalty `/loyalty` (by plan entitlement) | KPI cards, trend, Members by Tier |

*Members and Loyalty are removed from the Dashboard later* (CDP slice 12, D1 and D4, 2026-10-29): the CDP now has its own customer analytics on its own marts, so build nothing more on them, and leave their churn bands as they are. *Changed 2026-11-12 (the user): the Dashboard keeps its Members and Loyalty pages. They are neither removed nor moved to the CDP: a Tenant sees them when its subscribed plan includes them, through an entitlement (today the Dashboard checks the CDP entitlement, `CdpAccess`).*

## What is left

In the order to build it. The first two make the existing KPI cards clickable.

1. **Live Updates page** `/live`: Filter, Today's Figures (Today's Sales, Today's Orders), Today Trend, Outlets Today. My Dashboard's band links to it.
2. **Measure pages**, one per KPI card, each a trend chart plus a breakdown table:
   - Sales `?view=trend&metric=`: Net Sales, Gross Profit, Orders, AOV. Breakdown by Outlets, Channels, Order Types, Categories, Items (the wireframe lists which apply to each).
   - Operations `?view=metric&metric=`: the six time and rate measures, broken down by outlet.
   - Menu `?view=metric&metric=`: Food Cost, Avg Selling Price, Recipe Cost per Unit, Units Sold, broken down by category and item.
3. **Sales drill-downs**:
   - Channel Details `/sales/channel?id=`: KPIs (Net Profit is `to_be`, leave out), trend, Order Type and Daypart mix, Outlets on This Channel.
   - Mix pages `/sales/mix?lens=channel|order-type|daypart|payment-method`: figures table, Share Over Time, By Outlet. `SalesMixLens` already names the four lenses.
4. **Drawers**: Channel Profile, Mix Value Details, Same-Store Growth Details, Outlet Profile, Item Specification, Funnel Stage Details, Tier Details. No drawer exists yet; `@genie/ui` has `sheet` to build on.
5. **Today's Brief** strip on My Dashboard. It opens Ask, which is deferred with the chatbox; build it when the chatbox work starts.

Skip blocks marked `to_be` in the wireframe JSON: Net Profit, Next outlet, Similar Outlets, Channels by Group.

## How the built pages are put together

- **Controllers** use `Concerns/ProvidesDashboardPage::dashboardPageProps($request, Coverage, [...])` for `filters`, `filterOptions`, `tenantId` and `closedThrough`; pages add their own props.
- **Queries** read marts through `MartQuery::builder(Mart|MartFamily, DashboardFilters, ?DateWindow, DimensionSet)`; `MartScope` applies the Tenant and the date. A new mart needs a `Mart` case, a model, a table in `tests/Support/MartRebuild.php` (`ensureAnalyticsMartTables`, the `resetAnalyticsFixtures` list, a seeder) and a case in `tests/Unit/MartScopeTest.php`.
- **Tiles**: every card sits in `components/page/Tile.vue` inside `TileGrid.vue`. The grid has 12 columns; a tile spans `cols` of them and `rows` tile rows (halves allowed), where one tile row is a KPI card (204px). Sizes in use: KPI row `auto`; trend 12×2; mix lists 6×2.5 (long) or 6×2 (short), 4×2.5 three across; rankings 6×2; funnel 12×1.5; a figure panel 12×1; long tables and bands `auto`. A card taller than its fixed tile scrolls inside it. Page lines and filter bars sit outside the grid. Below 760px of content width every tile takes the full width and KPI cards go two across.
- **Charts and KPI cards** are shared with the CDP from `@genie/ui` (CDP slice 12a, `a851301`): `TrendLineChart`, `TrendBarsChart`, `Sparkline` and `TrendLegend` in `@genie/ui/components/charts`, `KpiCard` and `KpiNoDataCard` in `@genie/ui/components/kpi`, their helpers in `@genie/ui/lib/charts` and their CSS in `@genie/ui`'s `charts.css`. They carry no copy: pass every label. A change there shows in both products. `MetricCard`, `MetricTabs` and the registry stay in the Dashboard.
- **KPIs** come from the measure registry `resources/js/data/metrics.ts` and render with `components/page/MetricCard.vue` inside `KpiGrid.vue`. Measures with a trend use `MetricTabs` + `MetricTrendPanel`. Server side each measure is a `MetricData` (value, previous, series).
- **Tables** use `FigureTable.vue` with `ColumnsMenu.vue`; view state that should survive Back uses `useRememberedState`.
- **Batch and speed layers**: the sales, payment method, cancellation, order lifecycle and menu marts' models read their serving views (`marts.mart_serving_*`: Closed Days plus Open Days, to the last Sync); the other marts hold Closed Days only (to the Watermark). Each controller passes a `Coverage` to `dashboardPageProps()`: `LastSync` for Sales, My Dashboard, Outlets, Operations and Menu, `Watermark` for Members, Loyalty and Inventory, whose KPIs say "· to 15 Aug" through `useClosedThrough()` when the period runs past it. "Today" for figures is `BusinessDay::today()` (the app runs in UTC). See ADR-003 ("Batch and speed layers").
- **Retired IA v0.2 UI** is in `apps/dashboard/resources/js/archive/`, git-ignored and local only. Git history before `1e38ccd` has the originals.

## Open decisions

Confirm with the user before building on these.

- **Clipped comparison**: a period cut short by the Watermark (1–15 Aug) is compared with the full previous period (all of July), so Net Sales reads −62%. Proposed: compare the same number of days.
- **Category stat tiles** (Category and Sub-Category KPIs, no series): they keep their compact height for now. The KPI tabs got spark lines so every KPI card is one tile row; decide whether stat tiles follow.

## Checks

- `php artisan test --compact` serially; `--parallel` collides on the shared analytics schema. Failing before this work and not ours: InsightPageTest ×3, SharedInsightsTest ask.
- `pnpm exec vitest run`: `periodPicker` ×2 fail before this work.
- `vendor/bin/pint`, `pnpm exec prettier`, `pnpm exec eslint`, `pnpm exec vue-tsc --noEmit`.
- Look at each page in the browser at 1440 wide before calling it done; compare with the wireframe screen of the same name.
