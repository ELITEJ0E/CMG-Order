# ADR-005: Ideal Food Cost on Order Items

## Status

Accepted (2026-07-13)

**Update 2026-11-27:** the Dashboard's dbt project moved to `data-pipeline/dbt/dashboard/` (the CDP's is `dbt/cdp/`); the paths below are updated.

## Context

Gross Profit reporting needs Ideal Food Cost at the order-line grain. Recipes in EIOS are typed (product/topping) and keyed by `MasterRecipeCode`, which matches the sold line's product identifier. Inventory ideal prices come from `SupplierInventory.CostPerRecipeUOM` (max active row per item), rolled into `dim_inventory_items.cost_per_recipe_uom`; `dim_inventory_items.unit_price` is `MasterInventory.InventoryUnitPrice`. Inventory ending holds outlet-period actual usage for a later phase.

## Decision

Roll **Ideal Food Cost** and **Gross Profit** onto `fct_order_items` in the existing sales star — no separate component-grain cost fact in v1. **Do not store Ideal Unit Cost on `dim_products`**: a Product is timeless master data; cost varies by period (supplier/recipe changes for MK; SCD2 item unit-cost book for HH). Menu UI that needs a unit cost for a period averages line `ideal_food_cost / quantity`.

- **Ideal Food Cost** = Exploded Recipe (`br_recipe_inventory`) × `dim_inventory_items.cost_per_recipe_uom` (max active `SupplierInventory.CostPerRecipeUOM` per inventory item). Recursive BOM expansion produces the bridge; `RecipeRefType=BOM` components recurse into child Recipes; `RecipeRefType=INVENTORY` components become priced leaves (`int_recipe_explosion` → `int_recipe_ideal_unit_costs`).
- **Gross Profit** = `gross_amount - ideal_food_cost`.
- **Recipe resolution**: one active Recipe per line via `recipe_code` = line `source_product_id`; nullable `recipe_key` on the fact.
- **Null / completeness rules**: missing recipe or duplicate active recipe match → `ideal_unit_cost` / `ideal_food_cost` / `gross_profit` are **null**, and `ideal_cost_complete` is **false**. Empty active BOM → cost `0` with `ideal_cost_complete` true. Incomplete explosion (unknown component ref, unresolved nested Recipe, cycle, or any leaf without priced Inventory Item) → **partial** Ideal Unit Cost = sum of priced complete leaves only (0 if none), `ideal_cost_complete` **false**; Gross Profit still uses that partial Ideal Food Cost (may overstate profit until master data is complete).
- **Refresh**: keep `ingested_at` watermark incremental — cost is computed when the line merges; supplier cost or recipe changes do not rewrite historical lines unless those rows are re-ingested or manually full-refreshed.
- **Deferred**: `dim_date`, conformed geography, component-grain cost fact, historical cost from `fct_inventory_ending`. Actual food cost from inventory ending is now ADR-006; summary metrics use that, not ideal food cost from this ADR.

## Considered Options

- **Component-grain cost fact** (`fct_order_item_food_costs`) — rejected for v1; line rollup is enough for Gross Profit dashboards; ingredient drill-down can be added later without changing the sales grain.
- **Cost-column-only rebuild** when master prices change — rejected for v1; watermark simplicity wins; staleness is documented.
- **Actual food cost from inventory ending** — implemented in ADR-006; outlet × period grain for summary metrics; ideal line-level cost from this ADR remains for variance work.

## Consequences

- Historical Gross Profit can drift from "as-of-sale" cost when supplier costs change, until lines are re-ingested.
- Partial Ideal Food Cost on incomplete BOMs can **overstate Gross Profit** until all leaves are priced; UI surfaces `ideal_cost_complete` so operators can audit unresolved recipes.
- Marts can aggregate `gross_profit` and derive margin % as `gross_profit / gross_amount`.

## Related

- ADR-003: dbt refresh orchestration (watermark incremental)
- ADR-004: Canonical key composition
- `data-pipeline/docs/CONTEXT.md` — Ideal Food Cost, Gross Profit, Recipe resolution
- `data-pipeline/dbt/dashboard/models/core/fct_order_items.sql`
- `data-pipeline/dbt/dashboard/models/core/br_recipe_inventory.sql`
- `data-pipeline/dbt/dashboard/models/intermediate/int_recipe_explosion.sql`
- `data-pipeline/dbt/dashboard/models/intermediate/int_recipe_ideal_unit_costs.sql`
- `data-pipeline/dbt/dashboard/models/core/fct_order_items.sql`
- ADR-006: Actual food cost from inventory ending (summary metrics)
