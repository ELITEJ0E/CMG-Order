# ADR-015: HH Ideal Unit Cost from a dated dbt seed

## Status

Accepted (2026-08-26)

**Update 2026-11-27:** the Dashboard's dbt project moved to `data-pipeline/dbt/dashboard/` (the CDP's is `dbt/cdp/`); the paths below are updated.

## Context

HH EIOS has sales (`txn_order_item`) but no Recipe BOM, SupplierInventory recipe-UOM prices, or inventory ending. Menu item Ideal Food Cost and Gross Profit stay null while MK uses ADR-005 (Recipe) and ADR-006 (outlet Food Cost from ending). HH needs line-level theoretical cost without inventing inventory usage.

## Decision

- **HH-only** substitute for ADR-005: `seed_eios_hh_item_unit_costs` — SCD2 on `item_code` (`effective_from` inclusive, `effective_to` exclusive, null = open), RM `ideal_unit_cost` per sold unit. No outlet grain.
- **As-of join** on `fct_order_items`: `source_product_code = item_code` and `business_date` within the SCD2 range. Matched → `ideal_unit_cost`, `ideal_food_cost`, `ideal_cost_complete` true, `recipe_key` null. Unmatched → null costs, complete false.
- **Rewrite on each dbt run:** all HH `data_source_id`s (from `stg_eios_hh_order_items`, not a hardcoded id) merge every run so seed corrections reprice history. MK keeps the `ingested_at` watermark from ADR-005.
- **Not ADR-006:** outlet Food Cost % and `mart_*_food_cost_by_outlet` stay blocked for HH until inventory ending exists.
- **Tests:** sold HH lines must have seed coverage (error); `ideal_unit_cost < unit_price` when `unit_price` is positive (warn).

## Consequences

- HH Menu ideal % / GP work when the seed covers sold `item_code`s; Overview **Food Cost %** stays empty; Overview **Gross Profit / Gross Margin %** work via ADR-016.
- Operators maintain the CSV when new items sell; coverage test blocks dbt until the book is updated.
- MK costing and refresh semantics unchanged.

## Related

- ADR-005: Ideal Food Cost on Order Items (MK path)
- ADR-016: Outlet Gross Profit from Ideal Food Cost (interim summary GP/GM)
- `data-pipeline/docs/CONTEXT.md` — Ideal Unit Cost, Item unit-cost book
- `data-pipeline/docs/HH_EIOS_SEED_SUBSTITUTES.md` — HH seed stand-ins checklist
- `data-pipeline/dbt/dashboard/seeds/seed_eios_hh_item_unit_costs.csv`
