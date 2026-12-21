# From the gateway to the AI data API

What the AI Engine reads from `ai-gateway` today, and what answers it at `/api/ai/v1` (ADR-042). Stage 6's cutover follows it. Card ids are the ones in [`data-openapi.json`](../ai-engine/data-openapi.json).

Read from `../ai-engine` at 779d0bd (2026-11-18) and the 17 Nov API list draft. Corrected 2026-11-19 against the built document.

## Who calls what

| AI Engine code | Today | At `/api/ai/v1` |
|---|---|---|
| `genie/data/sources/dashboard_api.py` (`fetch_data`) | `GET /{section}`, one section a call | the cards below, alone or up to 12 at once with `POST /cards/batch` |
| `genie/guardrails/mask_store.py` | `POST /masking/prepare`, then `GET /masking/map` | the same paths and shapes |
| `genie/data/client.py` (Investigator V2) | nothing: `_api_get` is a helper with no callers, its endpoints already removed | the cards, when it is rewired |
| every call | `X-API-Key: GENIE_INSIGHT_API_KEY` and `tenant_id` | `Authorization: Bearer <data grant>`, no Tenant in the request |

## Parameters

| Gateway | Cards |
|---|---|
| `tenant_id` | none: the grant names the Tenant |
| `start_date`, `end_date` | `start_date`, `end_date` |
| `compare_period=previous_period` / `previous_year` | `compare_start_date`, `compare_end_date`: the dates to compare with. Neither: the period just before. For `previous_year`, send the year before's dates. |
| `period` (`daily`, `weekly`, `monthly`): only how the comparison window is worked out | none: the comparison window follows the dates, as on the Dashboard |
| `outlet_tokens`, repeated, or `all-outlets` | `outlet_tokens`, comma-separated in one parameter (`outlet_tokens=outlet_a,outlet_b`); leave it out for every outlet |
| none | `channels`, `order_types`: comma-separated too, the Tenant's values, as enums in the document a grant reads |

## Sections to cards

**card**: a card answers it. **partly**: a card answers most of it. **dropped**: no card, and none is coming: the user dropped these on 2026-11-19 as old designs. **CDP**: customer analytics, CDP slice 12. **retired**: an IA v0.2 page block.

### `GET /overview`

| Gateway field | Cards | |
|---|---|---|
| `kpis.total_sales`, `orders`, `aov`, `gross_profit` | `sales.net-sales`, `sales.orders`, `sales.aov`, `sales.gross-profit` | card |
| `kpis.gross_margin` | none (`SalesKpis` works it out; no card shows it) | dropped |
| `kpis.recipe_food_cost` | `menu.food-cost` | card |
| `kpis.same_store_growth` | `outlets.same-store-growth` | card |
| `kpis.active_members`, `total_members`, `active_percent` | `members.active-members` (total members: none) | partly |
| `sales_trend` | `sales.net-sales.trend` | card |
| `monthly_sales_yoy` | `sales.net-sales.trend` compared with the year before's dates | partly |
| `outlet_performance` | `outlets.ranking`, `outlets.all` | card |
| `sales_by_channel` | `sales.channels` | card |
| `top_menu_items`, `low_margin_items` | `menu.items`, `menu.engineering` | card |
| `customer_metrics` | `members.active-members`, `members.new-members`, `members.member-retention-rate` | card |
| `pnl_summary` | none | dropped |

### `GET /sales`

| Gateway field | Cards | |
|---|---|---|
| `kpis.total_sales`, `orders`, `aov` | `sales.net-sales`, `sales.orders`, `sales.aov` | card |
| `kpis.gross_sales`, `discounts`, `collected` | none | dropped |
| `daily_trend` | `sales.net-sales.trend`, `sales.orders.trend` | card |
| `hourly_trend` | `sales.dayparts` (by daypart, not by hour) | partly |
| `monthly_sales_yoy` | `sales.net-sales.trend` compared with the year before's dates | partly |
| `sales_by_channel`, `sales_by_order_type`, `sales_by_payment_method` | `sales.channels`, `sales.order-types`, `sales.payment-methods` | card |
| `outlet_ranking` | `outlets.ranking` | card |
| `sales_by_customer_segment` | `rewards.member-sales-share` and its breakdown by tiers | card |
| `sales_mix` | `sales.channel-mix`, `sales.order-type-mix`, `sales.daypart-mix`, `sales.payment-method-mix` | card |
| `customer_metrics` | the members KPI cards | card |
| `order_cancellations` | `operations.cancellation-rate` and its breakdown | card |

### `GET /menu`

| Gateway field | Cards | |
|---|---|---|
| `kpis.menu_sales` | `menu.units-sold`, `menu.average-selling-price` | partly |
| `kpis.gross_profit`, `gross_margin_pct` | `sales.gross-profit` (gross margin: none) | partly |
| `category_breakdown`, `subcategory_breakdown` | `menu.items` by category or subcategory, `menu.food-cost.breakdown` by categories | card |
| `top_items`, `low_margin_items`, `item_details` | `menu.items`, `menu.engineering`, `menu.top-10-items-share.breakdown` | card |
| `new_menu_items` | none (Items with No Sales isn't built) | dropped |
| `top_seller_by_hour` | none | dropped |

### `GET /operations`

| Gateway field | Cards | |
|---|---|---|
| `kpis.prep_time`, `serve_time`, `delivery_time` | `operations.prep-time`, `operations.serve-time`, `operations.delivery-time` | card |
| `kpis.fulfilment_rate`, `cancellation_rate`, `refund_rate` | `operations.fulfillment-rate`, `operations.cancellation-rate`, `operations.refund-rate` | card |
| `kpis.orders_completed` | `sales.orders` | partly |
| `cancellations_by_outlet` | `operations.cancellation-rate.breakdown` by outlets | card |
| `store_efficiency` | `operations.outlets-by-time`, `operations.outlets-by-rate` | card |
| `operations_score`, `exceptions` | none | retired |

### `GET /performance` (the Dashboard redirects it to Outlets)

| Gateway field | Cards | |
|---|---|---|
| `kpis.net_sales`, `orders`, `aov`, `gross_profit` | the sales KPI cards with `outlet_tokens` | card |
| `kpis.gross_margin_pct`, `customers` | none | dropped |
| `outlet_performance`, `performance_scorecard` | `outlets.all`, `outlets.ranking` | card |
| `outlet_map` | none (no map; `sales.channels.by-outlet` and its siblings split sales by outlet) | retired |
| `hourly_trend`, `top_outlet_by_hour` | none | dropped |

### `GET /customers` (the Dashboard redirects it to Members)

| Gateway field | Cards | |
|---|---|---|
| `kpis.total_members`, `active_members`, `new_members`, `returning_members` | `members.active-members`, `members.new-members`, `members.member-retention-rate` | partly |
| `growth_trend`, `new_vs_returning` | `members.active-members.trend`, `members.new-members.trend` | card |
| `members_by_channel` | `members.new-members.breakdown` by joined-through | card |
| `member_acquisition` | `members.acquisition-funnel` | card |
| `member_churn` | `members.members-at-risk` | card |
| `visit_frequency`, `visit_frequency_summary` | `members.recency-distribution` (recency, not frequency) | partly |
| `members_worth`, `spend_by_segment` | `rewards.members-by-tier`, `rewards.member-sales-share.breakdown` by tiers | partly |
| `kpis.avg_clv`, `avg_spend_per_visit`, `repeat_visit_rate`, return cycle | none | CDP |
| `rfm_grid`, `rfm_segments`, `actionable_segments`, `customer_cohorts` | none | CDP |
| `top_members` | none (named members) | CDP |
| `members_by_region`, `customers_by_hour` | none | dropped |

### Masking

| Gateway | At `/api/ai/v1` | |
|---|---|---|
| `POST /masking/prepare` | `POST /masking/prepare`: nothing to prepare, answers with counts | card |
| `GET /masking/map` | `GET /masking/map`: the same shape; tokens change once at cutover | card |

## After the cutover

- **Dropped rows.** Gross margin, gross sales, discounts, collected, P&L, total members, new menu items, members by region and every by-hour figure: the user dropped them (2026-11-19) as old designs. No card will serve them.
- **Retired rows.** IA v0.2 page blocks; nothing replaces them.
- **CDP rows.** Customer analytics belongs to the CDP (slice 12). Not decided: whether and how the AI Engine reads it there.
