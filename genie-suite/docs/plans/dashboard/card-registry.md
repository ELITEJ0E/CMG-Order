# Card registry

**Status:** Step 10's design, decided on the HITL page (HITL 46–52, answered 16 Nov 2026). Built: f4c39be1, merged to main in 0358dcbc.

**For:** step 10, Customise on My Dashboard. Later, the AI route ([ADR-042](../../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md), [plan](../ai-gateway-refactor/plan.md)) uses it too. Both need the same thing first: every card in the Add Cards library, each under an id that doesn't change.

## Decided

| HITL | Decision |
|---|---|
| Card ids (12 Nov) | Ids are by content, not by page. Inventory is left out. |
| 47 a | Build Customise as the prototype draws it. It is on My Dashboard only and edits in place. The edit bar has Add Cards, Reset to Default, Cancel and Done. Cards are moved by drag, by the ⋯ menu (Move to Top / Up / Down / to Bottom, Remove) or by keyboard (Space moves, Enter opens the menu), and removed with ×. There is no resizing and no renaming. A card's size comes from its kind. A phone gets a two-column board and can customise too. |
| 48 a | Add Cards holds the whole library, in the prototype's groups (My Dashboard, Sales, Operations, Outlets, Menu, Loyalty) and tabs (All, Today, KPI Cards, Charts, Tables). We draw 100 of its 102 cards today. Items with No Sales (its KPI card and its Item List table) is its own piece of work, later. Pressing Added takes the card off, so a card is never on the board twice. |
| 48 d | Members and Loyalty cards are left out of the library for a Tenant without that plan. |
| 49 a | A layout is saved when the user presses Done, not while they drag. It is saved on the server, per user. Cancel throws the changes away. What is saved is the card ids in order. Reset to Default puts the standard board back, and Done then deletes the user's row. A user who never customises follows the standard board as it changes. |
| 50 a | Reversed by the user (17 Nov, design calls review, F2): no "Figures to …" and no "Not filtered by …" line on any card. A card's `filters` still decide what it reads. |
| 51 a | The limit is counted in grid cells: 48 cells, twelve rows of four. A KPI card is 1 cell, a Today card 2, a chart or table 4, and a wide one 8. The standard board takes 16. Add Cards shows the cells left and turns Add off on a card that wouldn't fit. Cards load by area. The user noted that the queries may later become one query per card, which is more optimal (see Loading it). |
| 52 a | Every user who sees My Dashboard can customise it. A layout only changes that user's own page. |
| 52 b | Today's Brief and Live Updates are cards like any other, as the prototype has them: they can be moved and removed, and come back from Add Cards. |
| 52 c | Gross Margin stays out of the library, as the prototype has it. |
| 46 a | The item chip filters the menu cards only. Every other card shows its figure unfiltered, with no note (F2). The user may later choose 46 b, the orders that contained the item; Sales and Orders would then follow the chip too. |

## What a card is

A card is one entry in the library, with one id. The draft's "displays" are gone, because the library already has them as separate cards: Net Sales the KPI card (`sales.net-sales`) and Net Sales Trend (`sales.net-sales.trend`) are two cards. Each can be on the board once. They can share one fetch.

| Field | Meaning | Example |
|---|---|---|
| `id` | Stable, by content | `sales.net-sales.trend` |
| `kind` | `today`, `kpi`, `chart`, `table`: the library's tabs | `chart` |
| `title`, `tooltip` | The library's words, from the measure registry where it is a measure | "Net Sales Trend" |
| `area` | The library group, which also carries the entitlement | `sales` |
| `wide` | Takes the full row instead of half (the prototype's `bz-s2w`). Charts and tables only. | Menu Engineering, the "by Outlet" tables |
| `filters` | The filters it takes; the card reads its figure without the rest, with no note (F2). | Members cards: outlets and period (`MemberScope`) |
| `coverage` | `LastSync` or `Watermark` (to the last Closed Day). No card shows its cut-off (F2). | Members, Rewards, Food Cost: `Watermark` |
| `resolve` | How it is built from today's services | `SalesKpis::for($f)['netSales']` |

**Sizes come from the kind, so they are not stored:**
- A KPI card is one column of four, one row tall.
- A chart or table is two columns and two rows. A `wide` one takes all four columns. One whose content fits in a single row is one row tall, as the prototype does.
- A Today card is two columns and one row, and takes the full row below 940px.

My Dashboard's grid is `grid-auto-flow: row dense`, the prototype's (`DashboardView`; the user, 2026-11-17: My Dashboard only, the other pages' grids keep the plain flow). It places the cards in order and fills any gap, so the order of the cards is the whole layout. That a card filling a gap comes after the wider one in the tab order doesn't matter (the user, 2026-11-17).

## Ids

- Ids take the form `{area}.{card}`, in lower kebab case. The areas are `today`, `sales`, `operations`, `outlets`, `menu`, `members` and `rewards` (the library labels `rewards` "Loyalty").
- The families:

| Family | Id | Example |
|---|---|---|
| A measure's KPI card | `{area}.{measure}`, the Measure enum value | `operations.prep-time` |
| Its trend | `{area}.{measure}.trend` | `menu.units-sold.trend` |
| Its breakdown | `{area}.{measure}.breakdown` | `rewards.points-outstanding.breakdown` |
| A mix chart on Sales | `sales.{lens}-mix`, the SalesMixLens value | `sales.order-type-mix` |
| A mix page's segments table | `sales.{mix}`, the `/sales/{mix}` path | `sales.payment-methods` |
| A mix page's share over time | `sales.{mix}.share-over-time` | `sales.dayparts.share-over-time` |
| A mix page's by-outlet table | `sales.{mix}.by-outlet` | `sales.channels.by-outlet` |
| Any other card | `{area}.{name}` | `outlets.ranking`, `menu.movers` |

- **By content:** `sales.net-sales` on My Dashboard and on Sales is the same card.
- **Stable:** once a layout or the AI Engine can hold an id, it doesn't change. A rename goes through `aliases` in the registry (old id → new id), which are applied when a layout is read. It never needs a data migration.

## The library: 102 cards

There are 2 Today cards, 26 KPI cards, 35 charts and 39 tables, the prototype's Add Cards in its order. "Drawn today on" names the page where our version of the card is; the card picks the same figures from the same service. Where our title differs from the prototype's, the prototype's is in brackets: the card keeps ours, as the pages do.

These are ours but not in the library, so they are not cards: Gross Margin (`SalesKpis` returns it), Recipe Cost per Unit (Menu's KPI row), Operations' By Hour, and Inventory.

### Today (2)

| Id | Card | Kind | Drawn today on | Resolves through |
|---|---|---|---|---|
| `today.brief` | Today's Brief | Today | My Dashboard | `DashboardController::latestBrief` (the AI Engine’s Daily Business Brief) |
| `today.live-updates` | Live Updates | Today | My Dashboard | `LiveTradingQuery::snapshot` |

### Sales (28)

| Id | Card | Kind | Drawn today on | Resolves through |
|---|---|---|---|---|
| `sales.net-sales` | Net Sales | KPI | My Dashboard, /sales | `SalesKpis::for` |
| `sales.gross-profit` | Gross Profit | KPI | My Dashboard, /sales | `SalesKpis::for` |
| `sales.orders` | Orders | KPI | My Dashboard, /sales | `SalesKpis::for` |
| `sales.aov` | Average Order Value | KPI | My Dashboard, /sales | `SalesKpis::for` |
| `sales.channel-mix` | Channel Mix | Chart | /sales | `SalesMix::for($f, SalesMixLens::Channel)` |
| `sales.order-type-mix` | Order Type Mix | Chart | /sales | `SalesMix::for($f, SalesMixLens::OrderType)` |
| `sales.daypart-mix` | Daypart Mix | Chart | /sales | `SalesMix::for($f, SalesMixLens::Daypart)` |
| `sales.payment-method-mix` | Payment Method Mix | Chart | /sales | `SalesMix::for($f, SalesMixLens::PaymentMethod)` |
| `sales.net-sales.trend` | Net Sales Trend | Chart | /sales/net-sales | `SalesKpis::for` (its series) |
| `sales.net-sales.breakdown` | Net Sales Breakdown | Table | /sales/net-sales | `SalesMeasureBreakdown::for` |
| `sales.gross-profit.trend` | Gross Profit Trend | Chart | /sales/gross-profit | `SalesKpis::for` (its series) |
| `sales.gross-profit.breakdown` | Gross Profit Breakdown | Table | /sales/gross-profit | `SalesMeasureBreakdown::for` |
| `sales.orders.trend` | Orders Trend | Chart | /sales/orders | `SalesKpis::for` (its series) |
| `sales.orders.breakdown` | Orders Breakdown | Table | /sales/orders | `SalesMeasureBreakdown::for` |
| `sales.aov.trend` | Average Order Value Trend | Chart | /sales/aov | `SalesKpis::for` (its series) |
| `sales.aov.breakdown` | Average Order Value Breakdown | Table | /sales/aov | `SalesMeasureBreakdown::for` |
| `sales.channels` | Channels | Table | /sales/channels | `SalesMixPage::for`'s `segments` |
| `sales.channels.share-over-time` | Channel Share Over Time | Chart | /sales/channels | `SalesMixPage::for`'s `segments` (their series) |
| `sales.channels.by-outlet` | Channel by Outlet | Table | /sales/channels | `SalesMixPage::for`'s `byOutlet` and `byRegion` |
| `sales.order-types` | Order Types | Table | /sales/order-types | `SalesMixPage::for`'s `segments` |
| `sales.order-types.share-over-time` | Order Type Share Over Time | Chart | /sales/order-types | `SalesMixPage::for`'s `segments` (their series) |
| `sales.order-types.by-outlet` | Order Type by Outlet | Table | /sales/order-types | `SalesMixPage::for`'s `byOutlet` and `byRegion` |
| `sales.dayparts` | Dayparts | Table | /sales/dayparts | `SalesMixPage::for`'s `segments` |
| `sales.dayparts.share-over-time` | Daypart Share Over Time | Chart | /sales/dayparts | `SalesMixPage::for`'s `segments` (their series) |
| `sales.dayparts.by-outlet` | Daypart by Outlet | Table | /sales/dayparts | `SalesMixPage::for`'s `byOutlet` and `byRegion` |
| `sales.payment-methods` | Payment Methods | Table | /sales/payment-methods | `SalesMixPage::for`'s `segments` |
| `sales.payment-methods.share-over-time` | Payment Method Share Over Time | Chart | /sales/payment-methods | `SalesMixPage::for`'s `segments` (their series) |
| `sales.payment-methods.by-outlet` | Payment Method by Outlet | Table | /sales/payment-methods | `SalesMixPage::for`'s `byOutlet` and `byRegion` |

### Operations (20)

| Id | Card | Kind | Drawn today on | Resolves through |
|---|---|---|---|---|
| `operations.prep-time` | Prep Time (prototype: Average Order Prep Time) | KPI | /operations | `OperationsKpis::for` |
| `operations.serve-time` | Serve Time (prototype: Average Order Serve Time) | KPI | /operations | `OperationsKpis::for` |
| `operations.delivery-time` | Delivery Time (prototype: Average Delivery Time) | KPI | /operations | `OperationsKpis::for` |
| `operations.outlets-by-time` | Outlets by Time | Table | /operations | `OutletOperationsQuery::byOutlet` |
| `operations.fulfillment-rate` | Fulfilment Rate (prototype: Order Fulfilment Rate) | KPI | /operations/fulfillment | `OperationsKpis::for` |
| `operations.cancellation-rate` | Cancellation Rate | KPI | /operations/fulfillment | `OperationsKpis::for` |
| `operations.refund-rate` | Refund Rate | KPI | /operations/fulfillment | `OperationsKpis::for` |
| `operations.outlets-by-rate` | Outlets by Rate | Table | /operations/fulfillment | `OutletOperationsQuery::byOutlet` (the same rows) |
| `operations.prep-time.trend` | Prep Time Trend (prototype: Average Order Prep Time Trend) | Chart | /operations/prep-time | `OperationsKpis::for` (its series) |
| `operations.prep-time.breakdown` | Prep Time Breakdown (prototype: Average Order Prep Time Breakdown) | Table | /operations/prep-time | `OperationsMeasureBreakdown::for` |
| `operations.serve-time.trend` | Serve Time Trend (prototype: Average Order Serve Time Trend) | Chart | /operations/serve-time | `OperationsKpis::for` (its series) |
| `operations.serve-time.breakdown` | Serve Time Breakdown (prototype: Average Order Serve Time Breakdown) | Table | /operations/serve-time | `OperationsMeasureBreakdown::for` |
| `operations.delivery-time.trend` | Delivery Time Trend (prototype: Average Delivery Time Trend) | Chart | /operations/delivery-time | `OperationsKpis::for` (its series) |
| `operations.delivery-time.breakdown` | Delivery Time Breakdown (prototype: Average Delivery Time Breakdown) | Table | /operations/delivery-time | `OperationsMeasureBreakdown::for` |
| `operations.fulfillment-rate.trend` | Fulfilment Rate Trend (prototype: Order Fulfilment Rate Trend) | Chart | /operations/fulfillment-rate | `OperationsKpis::for` (its series) |
| `operations.fulfillment-rate.breakdown` | Fulfilment Rate Breakdown (prototype: Order Fulfilment Rate Breakdown) | Table | /operations/fulfillment-rate | `OperationsMeasureBreakdown::for` |
| `operations.cancellation-rate.trend` | Cancellation Rate Trend | Chart | /operations/cancellation-rate | `OperationsKpis::for` (its series) |
| `operations.cancellation-rate.breakdown` | Cancellation Rate Breakdown | Table | /operations/cancellation-rate | `OperationsMeasureBreakdown::for` |
| `operations.refund-rate.trend` | Refund Rate Trend | Chart | /operations/refund-rate | `OperationsKpis::for` (its series) |
| `operations.refund-rate.breakdown` | Refund Rate Breakdown | Table | /operations/refund-rate | `OperationsMeasureBreakdown::for` |

### Outlets (11)

| Id | Card | Kind | Drawn today on | Resolves through |
|---|---|---|---|---|
| `outlets.same-store-growth` | Same-Store Growth | KPI | /outlets/growth | `OutletGrowthController::sameStoreMetric`, moved into a service |
| `outlets.sales-per-outlet` | Sales per Outlet | KPI | /outlets/growth | `OutletGrowth::salesPerOutlet()['metric']` |
| `outlets.new-outlet-performance` | New Outlet Performance | KPI | /outlets/growth | `OutletGrowth::newOutlets`, its count and vs mature, moved out of the controller |
| `outlets.ranking` | Outlet Ranking | Chart | My Dashboard, /outlets/growth | `OutletRanking::of(outletPerformance)` |
| `outlets.all` | All Outlets | Table | /outlets | `outletPerformance` + `OutletOperationsQuery::byOutlet` |
| `outlets.same-store-growth.trend` | Same-Store Growth Trend | Chart | /outlets/same-store-growth | `OutletGrowthController::sameStoreMetric` (its series) |
| `outlets.same-store-growth.breakdown` | Same-Store Growth Breakdown | Table | /outlets/same-store-growth | `OutletGrowth::sameStoreByRegion` |
| `outlets.sales-per-outlet.trend` | Sales per Outlet Trend | Chart | /outlets/sales-per-outlet | `OutletGrowth::salesPerOutlet()['metric']` (its series) |
| `outlets.sales-per-outlet.breakdown` | Sales per Outlet Breakdown | Table | /outlets/sales-per-outlet | `OutletGrowth::salesPerOutlet()['byRegion']` |
| `outlets.sales-since-opening` | Sales Since Opening | Chart | /outlets/new-outlet-performance | `OutletGrowth::newOutlets` |
| `outlets.new-outlets` | New Outlets | Table | /outlets/new-outlet-performance | `OutletGrowth::newOutlets` |

### Menu (16)

| Id | Card | Kind | Drawn today on | Resolves through |
|---|---|---|---|---|
| `menu.food-cost` | Food Cost (prototype: Ideal Food Cost) | KPI | /menu/margin | `MenuKpis::for` |
| `menu.average-selling-price` | Avg Selling Price (prototype: Average Selling Price) | KPI | /menu/margin | `MenuKpis::for` |
| `menu.engineering` | Menu Engineering | Chart | /menu/margin | `MenuEngineering::of($ledger->items())` |
| `menu.units-sold` | Units Sold | KPI | /menu/popularity | `MenuKpis::for` |
| `menu.top-10-items-share` | Top 10 Items' Share | KPI | /menu/popularity | `TopItemsShare::metric` |
| `menu.items-with-no-sales` | Items with No Sales | KPI | **not built** | new: the menu’s items that sold nothing in the period |
| `menu.movers` | Movers | Table | My Dashboard, /menu/popularity | `MenuLedger::movers` |
| `menu.items` | Items | Table | /menu/items | `MenuLedgerQuery::for` (All Items’ groups and rows) |
| `menu.food-cost.trend` | Food Cost Trend (prototype: Ideal Food Cost Trend) | Chart | /menu/food-cost | `MenuKpis::for` (its series) |
| `menu.food-cost.breakdown` | Food Cost Breakdown (prototype: Ideal Food Cost Breakdown) | Table | /menu/food-cost | `MenuMeasureBreakdown::for` |
| `menu.average-selling-price.trend` | Avg Selling Price Trend (prototype: Average Selling Price Trend) | Chart | /menu/average-selling-price | `MenuKpis::for` (its series) |
| `menu.average-selling-price.breakdown` | Avg Selling Price Breakdown (prototype: Average Selling Price Breakdown) | Table | /menu/average-selling-price | `MenuMeasureBreakdown::for` |
| `menu.units-sold.trend` | Units Sold Trend | Chart | /menu/units-sold | `MenuKpis::for` (its series) |
| `menu.top-10-items-share.trend` | Top 10 Items' Share Trend | Chart | /menu/top-10-items-share | `TopItemsShare::metric` (its series) |
| `menu.top-10-items-share.breakdown` | Top 10 Items' Share Breakdown | Table | /menu/top-10-items-share | `TopItemsShare::outlets` |
| `menu.items-with-no-sales.list` | Item List | Table | **not built** | new: those items, listed |

### Members (plan entitlement) (12)

| Id | Card | Kind | Drawn today on | Resolves through |
|---|---|---|---|---|
| `members.active-members` | Active Members | KPI | /members | `MemberKpis::for` |
| `members.new-members` | New Members | KPI | /members | `MemberKpis::for` |
| `members.member-retention-rate` | Member Retention Rate | KPI | /members | `MemberKpis::for` |
| `members.members-at-risk` | Members at Risk | KPI | /members | `MemberKpis::for` |
| `members.acquisition-funnel` | Acquisition Funnel | Chart | /members | `MemberFunnel::for` |
| `members.active-members.trend` | Active Members Trend | Chart | /members/active-members | `MemberKpis::for` (its series) |
| `members.active-members.breakdown` | Active Members Breakdown | Table | /members/active-members | `MemberMeasureBreakdown::for` |
| `members.new-members.trend` | New Members Trend | Chart | /members/new-members | `MemberKpis::for` (its series) |
| `members.new-members.breakdown` | New Members Breakdown | Table | /members/new-members | `MemberMeasureBreakdown::for` |
| `members.member-retention-rate.trend` | Member Retention Rate Trend | Chart | /members/member-retention-rate | `MemberKpis::for` (its series) |
| `members.member-retention-rate.breakdown` | Member Retention Rate Breakdown | Table | /members/member-retention-rate | `MemberMeasureBreakdown::retention` |
| `members.recency-distribution` | Recency Distribution | Table | /members/members-at-risk | `MemberMeasureBreakdown::recency` |

### Rewards, the library’s “Loyalty” (plan entitlement) (13)

| Id | Card | Kind | Drawn today on | Resolves through |
|---|---|---|---|---|
| `rewards.member-sales-share` | Member Sales Share | KPI | /rewards | `RewardKpis::for` |
| `rewards.member-vs-non-member-order-value` | Member AOV Uplift | KPI | /rewards | `RewardKpis::for` |
| `rewards.reward-cost` | Reward Cost | KPI | /rewards | `RewardKpis::for` |
| `rewards.points-outstanding` | Points Outstanding | KPI | /rewards | `RewardKpis::for` |
| `rewards.members-by-tier` | Members by Tier | Table | /rewards | `RewardTiers::for` |
| `rewards.member-sales-share.trend` | Member Sales Share Trend | Chart | /rewards/member-sales-share | `RewardKpis::for` (its series) |
| `rewards.member-sales-share.breakdown` | Member Sales Share Breakdown | Table | /rewards/member-sales-share | `RewardMeasureBreakdown::salesShare` |
| `rewards.member-vs-non-member-order-value.trend` | Member AOV Uplift Trend | Chart | /rewards/member-vs-non-member-order-value | `RewardKpis::monthlyUplift` |
| `rewards.member-vs-non-member-order-value.breakdown` | Member AOV Uplift Breakdown | Table | /rewards/member-vs-non-member-order-value | `RewardMeasureBreakdown::uplift` |
| `rewards.reward-cost.trend` | Reward Cost Trend | Chart | /rewards/reward-cost | `RewardKpis::for` (its series) |
| `rewards.reward-cost.breakdown` | Reward Cost Breakdown | Table | /rewards/reward-cost | `RewardMeasureBreakdown::rewardCost` |
| `rewards.liability-against-member-sales` | Liability Against Member Sales | Chart | /rewards/points-outstanding | `RewardMeasureBreakdown::monthlyLiability` |
| `rewards.points-outstanding.breakdown` | Points Outstanding Breakdown | Table | /rewards/points-outstanding | `RewardMeasureBreakdown::liability` |
## A saved layout

```json
{ "version": 1, "cards": ["today.brief", "today.live-updates", "sales.net-sales", "sales.net-sales.trend", "outlets.ranking"] }
```

- **Storage:** a `dashboard_layouts` table with one row per Tenant and user. Its columns are `tenant_id`, `user_id` (the operator's `users` row), `cards` (jsonb, ids in order), `version` and timestamps, with a unique index on `tenant_id` and `user_id`. No row means the standard board. Keyed by `user_id`, not the Keycloak subject: local sign-in has no `Identity`, every operator has a `users` row (SSO provisions one by subject), and a deleted user takes their layout with them.
- **The standard board is code:** today's My Dashboard as a list of ids: `today.brief`, `today.live-updates`, the four Sales KPI cards, `outlets.ranking` and `menu.movers`. That is 16 grid cells, four rows of four.
- **Done** saves the board. If the board is the standard one, Done deletes the row instead (49 a), so a later change to the standard reaches the user.
- **On save,** every id must be known and unique, and in the user's plan. Otherwise the save is refused with a 422 naming the card.
- **On read,** an unknown id goes through `aliases` and is skipped if it is still unknown. A card outside the Tenant's plan is hidden. Neither rewrites the row, so a plan that comes back brings its cards back.

## Loading it

1. **Cards are thin adapters over today's services.** No query is rewritten. A card picks its figures from the service its page calls today. The 102 cards come in about ten families (KPI, trend, breakdown, mix, share over time, by outlet, plus a few one-offs), so they are about ten adapters.
2. **Bundle memoization.** The services several cards share wrap their body in `once()`:
   - `SalesKpis::for`, `OperationsKpis::for`, `MenuKpis::for`, `MemberKpis::for` and `RewardKpis::for`
   - `SalesMetricsQuery::outletPerformance`, `MenuLedgerQuery::for`, `OutletOperationsQuery::byOutlet`, `SalesMixPage::for` and `LiveTradingQuery::snapshot`

   Two Net Sales cards therefore read one `SalesKpis`.
   - **Bind those classes `scoped`.** Laravel's `Once` caches per calling object, so two instances never share a result. Scoped binding gives one instance per request. Under Octane, its `FlushOnce` listener (`config/octane.php`) clears `once()` between requests.
   - **`DashboardFilters` implements `HasOnceHash`** over `tenantId()` plus `toArray()`. Without the Tenant, two Tenants' identical filters would hash alike.
3. **Loading by area** (51 a). Each area's cards are one deferred group, so an area shows as soon as its service returns. Each group costs a boot, session and Tenant set-up, so a layout touching five areas makes five requests, not one per card. The standard board loads by area too, since a partial reload stopped reading the filter options (below).
   - **Measured (B3, f55f5d70).** Hungry House, July 2026, local `artisan serve` with 4 workers, medians of 7:

     | Board | One group, all cards in | By area, all cards in | Server time, one group / by area |
     |---|---|---|---|
     | Standard (4 areas) | 491 ms | 348 ms, Live Updates at ~195 ms | 491 / 688 ms |
     | Five areas plus Today (18 cards) | 683 ms | 469 ms | about 600 / 600 ms of reads, plus a boot per area |

     The areas share no `once()` read, so splitting reads no figure twice. But each request read the filter options again (five scans) and booted again (~50 ms), so at first the standard board kept one group and only a saved layout loaded by area.
   - **Filter options on the page load only** (9a825b2b). `filterOptions` is a closure, so a partial reload doesn't read it, and the standard board's deferred request lost its five scans (scan-counts.json). Split by area, the standard board then reads exactly what one group reads (the scan-count tests pass unchanged), and each extra request costs only its boot. Measured again, same setup:

     | Standard board | One group | By area |
     |---|---|---|
     | Partial reloads, all cards in | 561 ms | 377 ms (Live Updates alone 203 ms) |
     | Server time, summed | 561 ms | 715 ms |
     | In the browser, last tile filled, from navigation | 764 ms | 613 ms |

     So every layout loads by area, the standard board included.
   - **Per-card queries, later** (the user's note on 51). A card may come to read its own marts rather than its area's service. That is more optimal when a layout takes one card from a service that computes many. Because ids and layouts don't change, it is a refactor behind the adapters, decided by measuring.
4. **Scan-count tests for the standard pages.** Record how many times each page scans each mart before the change; the change must match it. This turns "the standard pages are no slower" into a test.

**Can wait, if measuring says so:**
- Split one slow service into per-mart reads.
- Add a result cache keyed by Tenant, card, filters and the last Sync. It would also serve the AI route.

## Frontend

- **The registry's definitions reach the frontend generated** (`typescript:transform`, committed with the change): ids, kinds, titles, `wide`, filters and coverage. Add Cards lists the library from them, filtered to the plan.
- **A card renders through a map from family or id to component:**

| Card | Component |
|---|---|
| KPI card | `MetricCard` |
| Trend | the measure page's trend chart |
| Breakdown | the measure page's breakdown panel |
| Mix | `MixSegmentsPanel`, `MixSharePanel` or `MixSpreadPanel` |
| `outlets.ranking` | `OutletRankingCard` |
| `menu.movers` | `MoversCard` |
| `today.brief` | `TodaysBrief` |
| `today.live-updates` | `LiveUpdatesCard` |

  Each card stays in its `DeferredTile`.
- **The measure registry splits.** What a measure *is* (label, tooltip, format, better) moves to the PHP definitions, because the library and, later, the OpenAPI document need it on the server. How it is *drawn* (axis, weekly, decimals) stays in `data/metrics.ts`, keyed by the same id.
- **A card's own state** (Outlet Ranking's Rank By, Movers' gaining and losing, Edit Columns) is the card's remembered state, as on the pages today. It is not part of the layout.

## Why cards: the code and the precedents

Moved here from the AI gateway research (`feature/ai-gateway-refactor`, research.md §7, 12 Nov), because the registry is the Dashboard's own and is built first, for step 10.

What the code says:

- **Most cards are already one service call.** `OutletRanking::of`, `MenuEngineering::of`, `SalesMix::for($filters, $lens)`, `MemberFunnel::for`, `RewardTiers::for`, `LiveTradingQuery::snapshot`. `DashboardController` already loads each card's figures as a deferred prop.
- **KPI cards come in bundles.** `SalesKpis::for` computes five measures together (one summary, one daily series per mart), and the controllers keep some with `Arr::only`. `OperationsKpis`, `MenuKpis`, `MemberKpis` and `RewardKpis` work the same way.
- **Some cards share one result.** `SalesMetricsQuery::outletPerformance` feeds Same-Store Growth, Outlet Ranking and the Outlets sales table. `MenuLedgerQuery::for` feeds Movers, Menu Engineering and Top 10 Items' Share. Resolved one card at a time without memoization, those queries would run once per card (Loading it, 2).
- **Laravel memoizes per request.** `once()` keys on the closure's captured variables, and an object implementing `Illuminate\Contracts\Support\HasOnceHash` supplies its own key, so a `DashboardFilters` hashed by value makes two equal filters hit one result. Nothing in `app/Services` uses it yet.

Dashboards whose tiles are queries:

- **Metabase** calls a tile a Card. `POST /api/dashboard/:dashboard-id/dashcard/:dashcard-id/card/:card-id/query` runs one card with the dashboard's filter parameters ([docs](https://www.metabase.com/docs/latest/api/dashboard), [card API](https://metabase.com/docs/latest/api/card)).
- **Looker**: a dashboard element carries a `query_id` ([DashboardElement](https://docs.cloud.google.com/looker/docs/reference/looker-api/latest/types/DashboardElement)), and `GET /queries/{query_id}/run/{result_format}` runs it alone ([run_query](https://docs.cloud.google.com/looker/docs/reference/looker-api/latest/methods/Query/run_query)).
- **Cube**: `POST /v1/load` takes measures, dimensions and time dimensions, and `queryType: "multi"` takes several queries in one call ([REST reference](https://docs.cube.dev/reference/core-data-apis/rest-api/reference), [query format](https://docs.cube.dev/reference/core-data-apis/rest-api/query-format.md)).

The common shape: a card is a named query with an id, a dashboard is a layout of card ids, and a card runs by id under the dashboard's filters. A user's custom dashboard (Metabase's dashcards) is a saved list of the same ids.

## Later, proposed: every page from the registry

Proposed, not decided. From the AI gateway plan's stage 2, which this registry replaces. After step 10, each rail page (Sales, Operations, Outlets, Menu, Members, Rewards) could render a list of card ids through the same `CardResolver`, instead of its controller calling the services itself. My Dashboard and the pages would then share one path, and "which cards are on Sales" would have an answer in code, which the AI route wants. The existing feature tests and the scan-count tests are the safety net: they pass unchanged. One commit per area.

## Later: the AI route

The AI route ([ADR-042](../../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md), proposed; [plan](../ai-gateway-refactor/plan.md)) reads the same registry by card id, and its OpenAPI document is generated from the definitions. None of that is needed for step 10. This branch rebases onto `feature/dashboard` and starts from this registry once step 10 is in.
