# HH EIOS: staging vs marts — data gaps

Curated CSVs that temporarily replace missing EIOS masters (outlet region, Ideal Unit Cost, item class, value maps) are the checklist in [HH_EIOS_SEED_SUBSTITUTES.md](./HH_EIOS_SEED_SUBSTITUTES.md). This file is mart coverage and source-absent facts only.

HH tenant (`tenants/hh.toml`) only has `eios_hh` today — no MP API, no MK-style inventory/recipe source.

Marts read shared **facts** and **dims** (`fct_orders`, `fct_order_items`, and so on). Those facts are built from **`int_*_canonical`** models. HH is meant to union into **all** relevant canonical tables over time. **Today**, only the high-priority sales spine is wired:

| Canonical model | HH status |
|---|---|
| `int_orders_canonical` | Unioned (MK + HH) |
| `int_order_items_canonical` | Unioned |
| `int_products_canonical` | Unioned |
| `int_outlets_canonical` | Unioned |
| `int_customers_canonical` | HH only (MK has no Customer master) |
| `int_recipes_canonical`, `int_inventory_*_canonical`, `int_loyalty_members_canonical`, … | Not yet — MK / MP API only |

HH also has extra **`stg_eios_hh_*`** models (promo, modifiers, prices, and so on). They land raw data but do not yet feed a canonical union. That is backlog, not a permanent skip.

## Marts that populate for HH

| Mart | Status | Notes |
|---|---|---|
| `mart_*_sales_by_outlet` | Works | Completed orders; `service_charge_amount` from `txn_order.service_charge` via `stg_eios_hh_orders`. |
| `mart_*_menu_performance_by_outlet` | Works when seeded | Qty and `gross_amount` always; ideal food cost / GP from `seed_eios_hh_item_unit_costs` (ADR-015). Fails dbt until every sold `item_code` is in the book. |
| `mart_*_campaign_performance_by_outlet` | Works (demo overlay) | `coupon_name` / `coupon_amount` from `int_hh_synthetic_campaign_attribution` when `promo_discount > 0`; not POS truth. See [HH_EIOS_SEED_SUBSTITUTES.md](./HH_EIOS_SEED_SUBSTITUTES.md). |
| `mart_daily_loyalty_points` / `mart_monthly_loyalty_points` | Works (demo overlay) | HH synthetic earn/redeem from `int_hh_synthetic_order_loyalty_points`; not POS truth. MK still uses MP API `fct_loyalty_points`. |
| `mart_monthly_active_members` | Works | Return-cycle percentiles for Active Member subtext. |
| `mart_daily_active_members` | Works | Active Member KPI headline (trailing 90-day visitors as of filter end date) and sparkline. |
| `mart_monthly_member_overview` | Works | Customers › Overview KPIs (new / returning / repeat rate / spend / CLV). |
| `mart_daily_customer_visits_by_outlet` | Works | Members + one Customer per Walk-in order (`order_key`); Performance Customers KPI. |

## Marts blocked for HH

| Mart | Blocker |
|---|---|
| `mart_*_food_cost_by_outlet` | No HH inventory ending (ADR-006). Item unit-cost book is Ideal Unit Cost only, not outlet Food Cost. Overview **Food Cost %** stays empty; **Gross Profit / Gross Margin %** use menu Ideal Food Cost (ADR-016). |
| `mart_daily_order_cancellations_by_outlet` | Needs `order_status` in `voided` / `cancelled` / `refunded`; map via `seed_eios_hh_value_maps` when source emits those values. Line voids are filtered in `stg_eios_hh_order_items`, not promoted to order status. |

## Source-absent facts (do not invent in staging)

- **Campaign / coupon identity (source truth)** — no `campaign_id`, `discount_id`, `voucher_id`, or coupon name on `txn_order`. `promo_voucher_redemption` not ingested; empty at discovery. Demo overlay via `seed_eios_hh_promo_campaigns` is documented separately and is not POS truth.
- **Per-order loyalty points (source truth)** — no earn/redeem columns on `txn_order` or payments. Demo overlay via `int_hh_synthetic_order_loyalty_points` is documented separately and is not POS truth; HH `dim_customers.loyalty_points` is reconstructed from that ledger.

## Orphan HH staging (not in a canonical union yet)

Promo masters, tax/SC profiles, and combo slot-item detail. Payment methods are string-aggregated onto orders inside `stg_eios_hh_orders` (not a separate canonical).

**Now consumed by core dims (HH-only, timeless):**

| Dim | Staging consumed |
|---|---|
| `dim_product_modifiers` | `stg_eios_hh_item_modifier_groups`, modifier group/item staging |
| `dim_product_list_prices` | `stg_eios_hh_item_variant_prices`, `stg_eios_hh_price_tiers`, `stg_eios_hh_channels` |

`item_variant_price` also feeds `int_hh_item_tier1_prices` → item `face_value` on `dim_hh_loyalty_rewards`. Remaining modifier/combo staging without a core dim should get canonical unions when their marts need them.

## Cheap wins implemented

- `service_charge` passed through staging → `fct_orders.service_charge_amount`
- `order_status` remaps in `seed_eios_hh_value_maps` for cancellation mart when non-`COMPLETED` values appear
