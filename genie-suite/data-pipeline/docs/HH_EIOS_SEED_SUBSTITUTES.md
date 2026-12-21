# HH EIOS: seed substitutes checklist

HH (`eios_hh`) lacks several EIOS MK masters (StoreRegion, Recipe BOM, SupplierInventory recipe-UOM cost, a dashboard mix band). Until those exist in source, **git CSV seeds** stand in. This list is the record of those stand-ins: what they replace, how they are keyed, whether they are wired, and what retires them.

Mart blockers that must **not** be invented as seeds (inventory ending, per-order points) stay in [HH_EIOS_MART_DATA_GAPS.md](./HH_EIOS_MART_DATA_GAPS.md). Campaign identity on HH orders is a documented **demo overlay** (see below), not POS truth.

When you add a new HH seed, append a row here in the same run.

## How to read a row

| Column | Meaning |
|---|---|
| **Replaces** | EIOS MK capability the seed is faking |
| **Seed** | CSV under `dbt/dashboard/seeds/` |
| **Grain** | Join key(s) |
| **Wired** | Joined into staging / facts today |
| **Retire when** | Source (or a real canonical) exists; then delete the seed path |

Maintenance boxes under each item are the operator loop, not a one-off setup.

---

## In use

### Outlet display name + region

- **Replaces:** EIOS `StoreRegion` / `stg_eios_regions` (`source_region_id` → `region_name` / `region_code`) for dashboard grouping. Display-name curation matches MK `seed_outlets`; Region is `region_name`, not MK `override_region`.
- **HH gap:** `mst_store` has city/state; `stg_eios_hh_outlets.source_region_id` is null (no region master). `int_regions_canonical` is MK-only.
- **Seed:** `seed_eios_hh_outlets.csv` — `outlet_name`, `display_name`, `region_name`, `postcode`, `opening_time`, `closing_time`
- **Grain:** `outlet_name` (POS `store_name`)
- **Wired:** Yes. `int_outlet_display_aliases` unions MK `seed_outlets` → `stg_eios_outlets` with HH `seed_eios_hh_outlets` → `stg_eios_hh_outlets`. HH `override_region` is null. `int_outlets_canonical` coalesces `region_name` from the HH seed when POS StoreRegion is missing, `outlet_zip` from seed `postcode` when `mst_store` has no zip, and `start_operation_date` from a legacy open date (`2020-01-01`) when POS has no store open date. A Demo Tenant's `genie` outlet with the same name (the Hungry House Demo) takes `region_name` only.
- **Retire when:** HH lands a region master (or MK-equivalent StoreRegion); then drop the HH `region_name` seed column (or keep display_name only), once the Hungry House Demo has its regions from elsewhere.

- [x] Join `seed_eios_hh_outlets` the same way MK uses `seed_outlets` (or union both into `int_outlet_display_aliases`)
- [ ] One row per live HH store: `outlet_name` matches `mst_store.store_name`
- [x] `region_name` filled (Central, South, North, East Coast, East Malaysia) — dashboard Region, not `override_region`
- [x] `postcode` filled (five-digit, must exist in `seed_my_postcodes`) — `dim_outlets.outlet_zip` / geo when POS zip is null
- [x] `opening_time` / `closing_time` filled (`HH:MM`; overnight when close < open, `00:00` close = end of calendar day) — lookup for clock reshape via `mst_store.store_name`; not on `dim_outlets` yet
- [x] Seeded HH outlets assume `start_operation_date = 2020-01-01` when POS has no open date (same-store maturity)
- [ ] New HH store → add a seed row before expecting region filters / labels / map pins

### Ideal Unit Cost (item unit-cost book)

- **Replaces:** ADR-005 Recipe explosion × `SupplierInventory.CostPerRecipeUOM` (Recipe → Inventory Item → supplier recipe-UOM cost). Not ADR-006 Food Cost (inventory ending).
- **HH gap:** No Recipe BOM, no SupplierInventory, no inventory ending.
- **Seed:** `seed_eios_hh_item_unit_costs.csv` — SCD2 `item_code`, `effective_from` (inclusive), `effective_to` (exclusive, blank = open), RM `ideal_unit_cost`
- **Grain:** sold `item_code` as-of `fct_order_items.business_date` (no outlet grain)
- **Wired:** Yes — `fct_order_items` (ADR-015). Coverage test errors if a sold HH line has no book row.
- **Retire when:** HH has Recipe + priced inventory leaves (ADR-005 path) for the same sold codes.

- [ ] Every sold `item_code` has a covering SCD2 interval (dbt fails until it does)
- [ ] Price change → close the open row (`effective_to`) and insert a new `effective_from` (no overlapping intervals)
- [ ] `ideal_unit_cost` below menu `unit_price` when price is positive (warn test)
- [ ] Do not use this book for outlet Food Cost % / `mart_*_food_cost_by_outlet`

Decision: [ADR-015](../../docs/adr/015-hh-ideal-unit-cost-from-seed.md). Glossary: Item unit-cost book.

### Item class (mix band)

- **Replaces:** A stable Food / Beverage / Dessert / Merchandise band for menu mix. MK leaves `item_class` null (uses source category). Not `mst_category.category_name` or `item_type`.
- **HH gap:** Source category is too fine / inconsistent for mix reporting. Menu Category / Sub-Category are **not** this seed — they come from `mst_category.parent_id` in `stg_eios_hh_products` (null parent = category, child = sub-category).
- **Seed:** `seed_eios_hh_item_classes.csv` — `item_code`, `item_name`, `item_class`
- **Grain:** `item_code`
- **Wired:** Yes — `stg_eios_hh_products` → `dim_products.item_class` → menu performance marts
- **Retire when:** HH source (or a shared product taxonomy) carries a reliable mix band.

- [ ] New sold `item_code` → class row (else `item_class` is null on the product)
- [ ] `item_class` only one of: Food, Beverage, Dessert, Merchandise
- [ ] Keep `item_code` in lockstep with the unit-cost book when both apply

### Channel / order type / order status aliases

- **Replaces:** MK `seed_eios_value_maps` for a different POS vocabulary (HH display names and statuses, not MK `GRAB` / `DELIVERY NOW` codes).
- **HH gap:** Same conceptual remap, different `source_value`s.
- **Seed:** `seed_eios_hh_value_maps.csv` — `map_type`, `source_value`, `mapped_value`
- **Grain:** `(map_type, source_value)`
- **Wired:** Yes — `map_eios_hh_value` macro
- **Retire when:** HH emits the same canonical aliases as MK, or both tenants share one map with disambiguated `source_value`s.

- [ ] New HH channel / service type / status string → add a map row (unmapped values stay raw)
- [ ] Cancellation mart needs `voided` / `cancelled` / `refunded` on **order** status; map via `seed_eios_hh_value_maps` when source emits those values. Line voids in `stg_eios_hh_order_items` are not order status.
- [ ] UI labels for aliases still come from shared `seed_eios_value_displays` (add a display row if HH introduces a new `mapped_value`)

### Delivery duration (demo)

- **Replaces:** Rider dispatch-to-delivered stamp for Operations › Average delivery time KPI.
- **HH gap:** `txn_order` has `submitted_at` / `kitchen_at` / `ready_at` / `completed_at` only — no dispatch or delivered timestamp. Serve Time is `submitted_at → ready_at` (queue + prep). `ready_at → completed_at` includes customer eating on dine-in and is not delivery.
- **Seed:** None — deterministic hash in dbt macro `synthetic_delivery_seconds` on `fct_orders.source_order_id` for `order_type = delivery` (typically 15–60 min, outliers allowed).
- **Grain:** Per completed delivery order, rolled into `mart_hourly_order_lifecycle_by_outlet.delivery_seconds_sum` / `delivery_order_count`.
- **Wired:** Yes — `OrderLifecycleQuery::summary()` → `orderLifecycle.avgDeliverySeconds` KPI. Panel copy labels this as demo until a real stamp exists.
- **Retire when:** HH (or MK) source carries dispatch/delivered timestamps; replace macro with real duration and update KPI tooltip.

### Order campaign identity (demo overlay)

- **Replaces:** Order-level campaign FK / redemption fact (MK `ORT_COUPON_NAME`, HH `txn_order` has no campaign id).
- **HH gap:** `txn_order.promo_discount` is money only; POS `promo_campaign` masters are config, not order facts.
- **Seed:** `seed_eios_hh_promo_campaigns.csv` — 18 PRO-* campaign definitions (code, name, dates, channel/order_type eligibility, optional DOW/time window, `is_monetary`).
- **Grain:** `(data_source_id, business_date, source_outlet_id, source_order_id)` when `promo_discount > 0` and eligibility matches.
- **Wired:** Yes — `int_hh_synthetic_campaign_attribution` → `int_orders_canonical` sets `coupon_name` / `coupon_amount` (= `promo_discount`). Deterministic `hashtext` pick when multiple campaigns match.
- **Retire when:** HH source carries order-level promo FK or `promo_voucher_redemption` facts; delete seed + intermediate overlay.

- [ ] New campaign from business sheet → add a seed row with canonical `eligible_channels` / `eligible_order_types` (see `seed_eios_hh_value_maps`)
- [ ] Only stamp orders with `promo_discount > 0` — never invent promo money
- [ ] Set `is_monetary = false` for loyalty-only promos (e.g. double points)
- [ ] Do not infer campaigns from POS `promo_campaign` table

### Customer segment catalog (demo)

- **Replaces:** No EIOS MK CDP / customer-segment master or membership-assignment fact.
- **HH gap:** No segment membership fact; `mart_daily_sales_by_customer_segment` is member vs guest only; RFM is a separate six-segment taxonomy.
- **Seed:** `seed_eios_hh_customer_segments.csv` — 30 SEG-* segment definitions (code, name, type, definition, qualifying rule text, day part, typical channels/categories, indicative planning stats, recommended action, status).
- **Grain:** `segment_code` (with `tenant_id` on `dim_hh_customer_segments`)
- **Wired:** Yes — `dim_hh_customer_segments` → `MemberSegmentsQuery` → Customers › Segments tab (`actionableSegments` prop). Catalog only — do not join to `dim_customers` / `dim_members` without a real assignment model.
- **Retire when:** A real CDP sync or computed member-to-segment assignment exists.

- [ ] New segment from business sheet → add a seed row with `segment_code` SEG-NNN
- [ ] Keep `qualifying_rule` as indicative text — do not enforce as SQL member tags
- [ ] `typical_channels` uses pipe-separated canonical aliases where order channels apply (`seed_eios_hh_value_maps`)
- [ ] Planning stats (`pct_of_member_base`, `indicative_members`, averages) are demo numbers — not derived from Membership sheets
- [ ] Segments overlap by design; do not expect mutually exclusive member buckets

### Loyalty Rewards Catalogue

- **Replaces:** Programme reward master (code, name, kind, list price, redemption cost basis) for the Loyalty › Rewards catalogue panel. Not redemption facts or retention correlation.
- **HH gap:** No MP API rewards master; `loyalty_points_report.exchange_type` is free text, not a reward taxonomy.
- **Seed:** `seed_eios_hh_loyalty_rewards.csv` — `reward_code`, `reward_name`, `reward_type`, `points_price`, `terms`, `eligible_tiers`, `redemption_channels` (pipe-separated value-map aliases; Mini Program and Mobile App → `mobile`), `validity`, `kind`, `cost_basis`, `cost_item_code`, `face_value` (vouchers only in CSV)
- **Grain:** `reward_code` (with `tenant_id` on `dim_hh_loyalty_rewards`)
- **Wired:** Yes — `dim_hh_loyalty_rewards` joins seed + price-tier-1 `item_variant_price` (face value for items) + open `seed_eios_hh_item_unit_costs` (reward cost). `LoyaltyRewardsQuery::catalog()`.
- **Retire when:** HH lands a real loyalty rewards master API/table with the same fields.

- [ ] New programme reward → add a seed row; item-backed rewards need a matching open unit-cost book row
- [ ] Voucher `face_value` is both list price and reward cost; do not price vouchers off `MER-004` gift-card book cost
- [ ] `RWD-012` earn_boost stays cost-null — boost is extra collect on the earn row, not RM redemption cost

### Per-order loyalty points (HH synthetic overlay)

- **Replaces:** Per-order earn/redeem facts on `txn_order` / payments (MK MP `loyalty_points_report` path).
- **HH gap:** No earn/redeem columns on `txn_order` or payments; `mst_customer.loyalty_points` is a member snapshot only.
- **Seed:** None — derived in dbt from `fct_orders` + `dim_hh_loyalty_tiers` + `dim_hh_loyalty_rewards`. Not a static points-event CSV.
- **Grain:** `order_key` (one row per complete member order with earn and/or redeem).
- **Wired:** Yes — `int_hh_synthetic_member_tiers` (trailing 12-month payable vs `equivalent_annual_spend_rm`) → as-of earn rate in `int_hh_synthetic_order_loyalty_points` → `fct_hh_order_loyalty_points` → `mart_daily_loyalty_points` / `mart_monthly_loyalty_points`; HH `dim_customers.loyalty_points` overwritten from Σearn − Σredeem.
- **Retire when:** HH POS carries earn/redeem + `order_id` (or equivalent MP report with order FK).

- [ ] Earn: members only; as-of spend band; `floor(payable_after_promo × points_earn_per_rm)`; Sat–Sun ×2 + `RWD-012` on earn
- [ ] Redeem: `points_price > 0` only; tier + channel eligibility; ~5% hash; never-negative running balance
- [ ] Do not invent order lines for redemptions
- [ ] `is_synthetic = true` — not POS truth

### Loyalty Membership Tiers

- **Replaces:** Programme membership-tier master (rank, 12-month points qualification, equivalent annual spend, points earn rate, benefits, validity, enrolment channels) for point-earning rules and Loyalty › Tiers reference. Member bands are reconstructed from spend, not a POS change feed.
- **HH gap:** `mst_customer.membership_tier` is a current-snapshot label only; no ladder, thresholds, or earn-rate master in EIOS.
- **Seed:** `seed_eios_hh_loyalty_tiers.csv` — `tier_name`, `tier_rank`, `qualification_points_12m`, `equivalent_annual_spend_rm`, `points_earn_per_rm`, `benefits` (cumulative, pipe-separated), `validity_months`, `enrolment_channels` (pipe-separated value-map aliases; Mini Program and Mobile App → `mobile`; Platinum adds partner delivery)
- **Grain:** `tier_name` on `dim_hh_loyalty_tiers`; order-grain overlay `order_key` on `int_hh_synthetic_member_tiers`; roster overlay `tenant_id, member_key, valid_from` on `int_hh_synthetic_member_tier_history` (SCD2; `valid_to` exclusive, null = still current)
- **Wired:** Yes — `dim_hh_loyalty_tiers` (view). Trailing 12-month payable vs `equivalent_annual_spend_rm` (promote and demote). Do not qualify on `qualification_points_12m` / points earned. Earn rate uses the order-grain overlay; Loyalty › Tiers headcount as-ofs the SCD2 roster overlay (quiet members stay on the chart; demote on spend ageing out, not only on order days). `dim_customers.membership_tier` is the latest band.
- **Retire when:** HH lands a real membership-tier master API/table with the same fields **and** a tier-change feed.

- [ ] New programme tier → add a seed row; keep `tier_rank` unique and `tier_name` aligned with reconstructed bands
- [ ] Qualify on `equivalent_annual_spend_rm`, not points earned (`points_earn_per_rm` is the rate after the band is known)
- [ ] `enrolment_channels` uses canonical aliases from `seed_eios_hh_value_maps`

### Order hour-of-day reshape (demo)

- **Replaces:** Realistic lunch/dinner peaks on hourly dashboards when POS clocks are flat or uniform.
- **HH gap:** `txn_order` clocks do not reflect restaurant daypart; hourly marts read `fct_orders.ordered_at` from `coalesce(submitted_at, created_at)`.
- **Seed:** `seed_eios_hh_outlets.csv` opening/closing clocks + deterministic Python in `eios_hh/reshape_order_clocks.py` + `scripts/reshape_hh_order_clocks.py`.
- **Grain:** `order_id` on `txn_order` (four clocks: `submitted_at`, `kitchen_at`, `ready_at`, `completed_at`).
- **Wired:** Yes — after warehouse apply + dbt full-refresh, Overview hourly, Customers time-of-day, Operations hour charts.
- **Retire when:** POS carries realistic clocks or business accepts source truth.

- [ ] Apply in warehouse only first: `genie_analytics.raw_hh_eios."txn_order"` (not `staging.*`)
- [ ] Dry-run: `uv run python scripts/reshape_hh_order_clocks.py`
- [ ] Hour mix is lunch/dinner weights **inside** that store's `opening_time`–`closing_time` (`mst_store.store_name` → seed `outlet_name`). Overnight close < open (drive-thru 07:00–01:00); `00:00` close is end of calendar day (KLIA). Unmatched store names keep the unconstrained mix.
- [ ] Replay SQL saved to `scripts/sql/reshape_hh_order_clocks.sql` on `--write-sql` or `--apply` (MySQL-shaped for POS `eios_transaction.txn_order`)
- [ ] Freeze `txn_order` ingest after apply — merge on `created_at` overwrites clock edits on reload
- [ ] `dbt test --select assert_hh_order_lifecycle_clocks_monotonic` then `dbt run --full-refresh -s stg_eios_hh_orders+`
- [ ] Later POS replay: run the SQL file on `eios_transaction`, then full-extract `txn_order` so warehouse stays aligned
- [ ] `created_at`, money, lines, and status are untouched — calendar date preserved

### Order member identity reshape (demo)

- **Replaces:** Realistic Walk-in → Member mix, visit frequency, tier ladder, and loyalty growth on Customers dashboards when POS identity is flat or unrealistic.
- **HH gap:** `txn_order.customer_id` does not show programme growth over time; `mst_customer.membership_tier` is a flat snapshot with no spend-derived ladder.
- **Seed:** deterministic Python in `eios_hh/reshape_order_members.py` + `scripts/reshape_hh_order_members.py` (default seed `20260908`, same operator memory as clock reshape).
- **Grain:** `order_id` on `txn_order` (`customer_id` only); `customer_id` on `mst_customer` (`membership_tier`; `joined_at` = programme enrolment, which can be after the first tagged receipt).
- **Wired:** Yes — after warehouse apply + dbt full-refresh of orders **and** customers, Customers › Overview, Behaviour, Lifecycle, Loyalty, and synthetic points overlay rebuild.
- **Retire when:** POS carries realistic member identity or business accepts source truth.

- [ ] Apply in warehouse only first: `genie_analytics.raw_hh_eios."txn_order"` and `"mst_customer"` (not `staging.*`)
- [ ] Dry-run: `uv run python scripts/reshape_hh_order_members.py`
- [ ] Early calendar window starts as Walk-in (`customer_id = 0`); later window identifies more receipts onto existing roster Members. Identified `customer_id` on a receipt is CDP/POS identity, not enrolment. `joined_at` is programme join: a later visit when the Member has 2+ visit days, otherwise a 1–21 day lag after the sole tagged receipt (same-day join only if that receipt is the last day of the file). Prefer return visits (~16–30 day gaps) before minting a new identified diner; leftover roster Members get one spaced Walk-in so every Member has ≥1 visit. New roster ids per day are a seeded random draw in `NEW_MEMBERS_PER_DAY_MIN`–`NEW_MEMBERS_PER_DAY_MAX`. Same-day reuse is capped at 6 receipts per Member per day so 12-month spend can land in Silver instead of jumping Bronze → Platinum. No new `mst_customer` rows; no order-phone column.
- [ ] Replay SQL saved to `scripts/sql/reshape_hh_order_members.sql` on `--write-sql` or `--apply` (MySQL-shaped for POS `eios_transaction.txn_order` + `mst_customer`)
- [ ] Freeze `txn_order` **and** `mst_customer` ingest after apply — merge on `created_at` overwrites identity edits on reload
- [ ] `dbt run --full-refresh -s stg_eios_hh_orders+ stg_eios_hh_customers+`
- [ ] Later POS replay: run the SQL file on `eios_transaction`, then full-extract `txn_order` and `mst_customer` so warehouse stays aligned
- [ ] Clocks, money, lines, and status are untouched — calendar date preserved (composes with order hour-of-day reshape)

## Not a seed (do not add a CSV)

| Missing EIOS fact | Why not a seed |
|---|---|
| Recipe BOM / Exploded Recipe | Structure, not a lookup; wait for source or a real recipe ingest |
| SupplierInventory / inventory ending | ADR-006 Food Cost; item book is Ideal Unit Cost only |

---

## Add a new substitute

Copy this block under **In use**:

```
### {name}

- **Replaces:** {EIOS MK path}
- **HH gap:** {what source lacks}
- **Seed:** `{filename}.csv` — {columns}
- **Grain:** {keys}
- **Wired:** Yes / No — {model}
- **Retire when:** {source or canonical that kills the CSV}

- [ ] {operator rule}
```
