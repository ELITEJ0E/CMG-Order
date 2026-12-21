# ADR-006: Actual Food Cost from Inventory Ending

## Status

Accepted (2026-07-14)

**Update 2026-11-27:** the Dashboard's dbt project moved to `data-pipeline/dbt/dashboard/` (the CDP's is `dbt/cdp/`); the paths below are updated.

## Context

Menu and Dashboard summary metrics need outlet-level food cost and gross profit. Inventory ending (`fct_inventory_ending`) records daily stock movements and period prices per outlet and Inventory Item. Recipe-based Ideal Food Cost (ADR-005) stays at order-line grain for theoretical costing and future variance work.

## Decision

Compute **Food Cost** on `fct_inventory_ending` and roll it up to outlet marts for summary reporting.

- **Food Cost** = `(opening + receiving + transfer_in - transfer_out - wastage - ending - staff_meal) × unit_price_1` per inventory ending row. Null when `unit_price_1` is null.
- **Outlet marts**: `mart_daily_food_cost_by_outlet` and `mart_monthly_food_cost_by_outlet` sum `food_cost` at `(tenant, outlet, period)` grain.
- **Summary metrics**: Menu and Dashboard **Food Cost %** use Food Cost from the food-cost mart, not Ideal Food Cost from the menu performance mart.
- **Outlet Gross Profit** for summary GP/GM now uses Ideal Food Cost from menu marts (ADR-016); Food Cost % remains from this ADR.
- **Price**: `unit_price_1` from the inventory ending snapshot — no join to `dim_inventory_items` master price.

## Consequences

- Summary food cost % and gross margin are outlet-level actuals, not recipe-theoretical or product-attributed.
- Ideal Food Cost columns on `fct_order_items` and menu performance marts remain for variance and drill-down later.
- Sales dimension filters (channel, order type) do not apply to food cost; outlet and period filters do.

## Related

- ADR-005: Ideal Food Cost on Order Items (theoretical line-level cost; summary GP/GM now sourced here via ADR-016)
- ADR-016: Outlet Gross Profit from Ideal Food Cost (interim summary GP/GM)
- `data-pipeline/docs/CONTEXT.md` — Food Cost, Outlet Gross Profit
- `data-pipeline/dbt/dashboard/models/core/fct_inventory_ending.sql`
- `data-pipeline/dbt/dashboard/models/marts/mart_monthly_food_cost_by_outlet.sql`
- `backend-laravel/app/Services/Menu/MenuMetricsQuery.php`
