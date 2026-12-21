# ADR-016: Outlet Gross Profit from Ideal Food Cost (interim)

## Status

Accepted (2026-08-26). Amended (2026-10-15): channel / order-type filters now apply to both sides.

## Context

ADR-006 defines **Outlet Gross Profit** as outlet `gross_sales` minus inventory **Food Cost** from `mart_*_food_cost_by_outlet`. That mart is empty for HH (ADR-015) and labour is not modeled. Item-level **Gross Profit** on order lines already uses Ideal Food Cost (ADR-005 / HH seed, ADR-015). Overview and Menu summary KPIs need a cost basis that works before inventory ending exists.

## Decision

- **Outlet Gross Profit** (Overview and Menu summary KPIs, daily GP sparklines) = outlet `gross_sales` (sales mart) minus **Ideal Food Cost** summed from menu performance marts (`SUM(ideal_food_cost)` on sold lines — MK recipes / HH item unit-cost book). Both sides follow the outlet, channel, and order-type filters: the menu performance marts are split by `channel` and `order_type`, and since an item's Ideal Food Cost per unit is the same in every channel, each channel's cost comes from its own quantities.
- **Gross Margin %** = Outlet Gross Profit / that same `gross_sales` denominator.
- **Food Cost %** KPI stays on inventory **Food Cost** (ADR-006); empty or zero when the food-cost mart has no rows (HH today).
- **Food Cost card “Ideal”** stays inventory theoretical usage (`ideal_food_cost` on the food-cost mart), not recipe/seed Ideal Food Cost.
- Labour is not subtracted. Sales outlet-map margin (inventory Food Cost) is unchanged.

When inventory ending is reliable across tenants, revisit whether summary GP/GM should switch to actual Food Cost or a blended definition.

## Consequences

- HH Overview GP/GM populate when the item unit-cost book covers sold `item_code`s; Food Cost % remains empty.
- MK tenants may see summary GP/GM differ from inventory-based outlet margin until inventory data is trusted for headline KPIs.
- Recipe/seed Ideal Food Cost and inventory Food Cost can diverge on the same page (Food Cost % vs Gross Margin %).
- Before the 2026-10-15 amendment the menu marts had no channel grain, so GP/GM ignored channel and order-type filters and stayed constant under them. Inventory Food Cost (ADR-006) still has no channel grain and still ignores those filters.

## Related

- ADR-005: Ideal Food Cost on Order Items
- ADR-006: Actual Food Cost from Inventory Ending (Food Cost % KPI; superseded for summary GP/GM)
- ADR-015: HH Ideal Unit Cost from seed
- `data-pipeline/docs/CONTEXT.md` — Outlet Gross Profit, Food Cost
- `apps/dashboard/app/Services/Menu/MenuOverviewQuery.php`
- `ai-gateway/app/pages/queries.py`
