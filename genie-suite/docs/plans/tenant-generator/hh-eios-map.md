# Map: what `raw_hh_eios` holds, for a Hungry House Demo Tenant

Read on 2026-12-15 from dev's `genie_analytics` (the `pool_1` warehouse), schema `raw_hh_eios`, read-only. It is the
same data staging's `hh-eios` stand-in was seeded from (`data-pipeline/docs/HH_EIOS_STANDIN.md`). Plan: the "Hungry House
Demo" section of [plan.md](plan.md).

## Tables (33, plus dlt's own)

| Group | Tables (rows) |
|---|---|
| Orders | `txn_order` (106,360), `txn_order_item` (273,257), `txn_payment` (106,360), `txn_payment_line` (106,360) |
| Menu | `mst_item` (65), `mst_item_content` (65, `en` only), `mst_category` (104, two levels), `mst_category_content` (104), `mst_product_variant` (65), `item_variant_price` (2,164: by item, variant, channel, tier, store, service type) |
| Modifiers, combos | `mst_modifier_group` (20), `mst_modifier_item` (70), `mst_item_modifier_group` (142), `mst_combo_header` (8), `mst_combo_slot` (25), `mst_combo_slot_item` (25) |
| Stores | `mst_store` (78), `mst_transaction_store` (78) |
| Reference | `mst_channel` (11), `mst_service_type` (6), `mst_payment_method` (4), `mst_price_tier` (3), `mst_tax_profile` (3), `mst_service_charge_profile` (2), `mst_language` (3), `mst_menu_setting` (4) |
| Customers, promotions | `mst_customer` (500, tiers BRONZE / SILVER / GOLD / PLATINUM, joined 2025-01-08 to 2026-07-13), `promo_campaign` (20), `promo_campaign_type` (4), `promo_discount_rule` (1) |

## The orders: HH's identity is real, its shape is not

**Range:** 2025-01-01 to 2026-10-23, 605 trading days. No orders in September 2026; August 2026 has 15 days;
October 2026 has 14,008 orders in 13 days (the stand-in's `orders` demo script, about 1,080 a day).

**Volume:** 156 to 158 orders a day across all 78 stores, the same every month (4,914 in 31 days, 4,680 in 30): about
**2 orders a store a day**, each store 1,375 to 1,408 orders in total. Generated, evenly spread.

**Flat shape (mock):** completed orders by hour 08–21 are 5,800 to 7,200 each, with no lunch or dinner peak; by weekday
13,026 to 13,338. Not worth copying: the Demo takes its daily shape from a burger chain's (peaks, weekday weights), as the
bundled Archetypes do.

**Worth copying:**

| Measure | Value |
|---|---|
| Average ticket (completed, before Sep 2026) | RM 98.61; rises from 91.74 (2025-01) to 106.18 (2026-06) |
| Items per order | 2.57 lines on average, at most 4 |
| Service type (`service_type_id`) | `DINE_IN` 54%, `DELIVERY` 32%, `TAKEAWAY` 14% |
| Channel (`channel_id`) | `POS` 40%, `QR` 13%, `GRABFOOD` 13%, `SHOPEEFOOD` 12%, `FOODPANDA` 8%, `KIOSK` 8%, `MOBILE` 8% |
| Payment (`method_code`) | `EWALLET` 59%, `CARD` 27%, `CASH` 14% (by count) |
| Void rate | 0.9% (962 `VOID` of 106,360) |
| Service charge, tax | about 5.4% and 8.0% of `taxable_amount` on average (profiles in `mst_service_charge_profile`, `mst_tax_profile`) |
| Promotions | 24% of completed orders carry a `promo_discount` |
| Customers | 98% of orders not on a delivery platform name a customer (mock); a platform's has `customer_id` 0, the Walk-in; 500 customers |
| Modifiers, combo savings | `modifier_total` and `combo_saving` are 0 on every order: the menu defines them, the orders never use them |
| Combos | sold as items: 8 combo items, 19,704 lines (7%) |
| Price by context | an item's prices across channel, tier, store and service type spread 17% on average (max / min) |

## Stores (78, all active)

`store_code` 140001–140078, with `store_name`, `city`, `state`, `store_type`. Types: Mall Inline (the most), Drive-Thru
10, Standalone Restaurant 8, Food Court Kiosk 8, Tourist / Resort 5, Premium Flagship 5, Campus Outlet 2, Cloud Kitchen 1,
Office Tower 1. Across Malaysia: Kuala Lumpur (Suria KLCC, 140001, Premium Flagship), Shah Alam, Melaka, Johor Bahru,
Kuching, Ipoh, Kuantan, Subang Jaya, Bandar Baru Bangi and more.

## Menu (65 items, a burger chain)

Top-level categories and examples, with the lowest price in `item_variant_price`:

- **Burgers:** Classic Beef Burger 15.90, Smoky BBQ Beef Burger 18.90, Crispy Chicken Burger 14.90, Spicy Crunch Burger 16.90, Plant-Based Burger 19.90
- **Combo Meals:** Classic Burger Combo 22.90, Spicy Chicken Combo 23.90, Big Breakfast Combo 21.90, Chicken Chop Combo 32.90, Pepperoni Pizza Combo 44.90, Family Feast 89.90, Kids Burger Meal 14.90, Kids Nuggets Meal 14.90
- **Grill:** Black Pepper Beef Steak 49.90, Grilled Chicken Chop 24.90
- **Breakfast:** Big Breakfast Set 18.90, Pancake Stack 12.90, Nasi Lemak 14.90, Egg & Cheese Muffin 8.90, Chicken Sausage Muffin 9.90, Hash Brown 5.90
- **Appetizer:** Loaded Fries 12.90, Onion Rings 9.90, Mozzarella Sticks 14.90
- **Coffee:** Americano 8.90, Café Latte 11.90, Cappuccino 12.90
- **Cake:** New York Cheesecake 15.90, Chocolate Lava Cake 16.90
- **Add-ons:** Add Cheese Slice 2.50, Add Beef Patty 5.90, Upgrade to Large Fries 3.50, Upgrade to Large Drink 2.00, BBQ Sauce 1.50, Truffle Mayo Dip 2.90, Garlic Bread 5.90
- More categories past the first 30 rows read (drinks, desserts, sides, pizza, salads, soups): to list in full when the
  extractor runs.

Best sellers by lines: Classic Beef Burger (59,397), Vanilla Milkshake (32,253), **Gift Card RM50 (22,804)**, then a
long tail of 3,000–5,000 each. The gift card is a stored-value sale, not food: leave it out of the Demo's menu.

## What the generator takes today (`tools/tenant-generator/core`)

| Archetype field | Today | HH needs |
|---|---|---|
| `outlets` | a count; names and places from `resources/areas/klang-valley.yaml` | HH's stores by name, code, city and type (a list) |
| `order_type_mix` | `dine_in`, `takeaway` (`Archetype.php:126`; completion times `DayOrders.php:23`) | `delivery` too (32%) |
| `channel_mix` | `pos`, `mini_program`, `app` (`Archetype::CHANNELS`) | HH's 7: `POS`, `QR`, `KIOSK`, `MOBILE`, and three delivery platforms |
| `payment_mix` | `card`, `ewallet`, `cash` | the same three, by order type: every delivery is paid by e-wallet |
| `menu` | a catalogue of categories with price bands, drawn by Zipf popularity | a fixed menu: HH's items at HH's prices (a band with min = max), two-level categories, combos and add-ons as items |
| `charges` | one service charge on listed order types, one tax | likely the same: profiles to confirm |
| `customers` | `count`, `order_share` | 500 and a realistic share (EIOS's 98%, platform orders aside, is mock) |

Every new value of `order_type_mix` or `channel_mix` reaches past the generator: the Demo format's schema
(`Format/Schema.php`, verification), the CDP's seeder and POS API's accepted values, and the Dashboard's `genie` staging
map (the channel map of slice 7h). The plan's slices list each.
