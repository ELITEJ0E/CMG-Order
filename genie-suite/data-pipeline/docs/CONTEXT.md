# Data Pipeline Glossary

## Tenant

An org-level ingestion boundary keyed by a stable slug such as `mk`. The numeric `tenant_id` stamped on every row is lineage metadata for that org.

## Source instance

A specific data source configured for one tenant, e.g. `mk/mp_api` or `mk/eios`. Each source instance has its own `data_source_id` within that tenant.

## Tenant-source task

One ingestion of one Tenant's source, identified by `(tenant_slug, source_slug)`, e.g. `--tenant mk --source mp_api`, and loaded as the dlt pipeline `<tenant_slug>_<source_slug>`. By hand it is the unit of a backfill; a Sync runs one per source of the Tenant, in file order.

## Runs

**Run**:
One load or build the Runner carries out: a product (the Dashboard or the CDP), a kind (a Sync, a full Sync, a batch build, the CDP's build), and the Tenant or the warehouse it is for. Anyone who wants one queues a run request; the same request already queued or running is joined, not repeated.
_Avoid_: job, task (Laravel's and dlt's words), Sync Run (a Sync is one kind of run)

**Runner**:
The data pipeline's own service that runs every Run, one at a time per product and warehouse, and queues the nightly. Nothing else starts a load or a build.
_Avoid_: orchestrator, worker, scheduler

**Pool** / **Silo**:
A warehouse database holding many Tenants, each row keyed by `tenant_id` (a Pool), or one Tenant that outgrew its pool (a Silo), with the same schemas and models. A dbt build covers one warehouse, every Tenant in it, never one Tenant. Which warehouse a Tenant is in is its Placement (`apps/dashboard/CONTEXT.md`).
_Avoid_: isolated tenant, shared tenant, tenant schema

**Fingerprint**:
A hash of the files a product's build is made from. A deploy whose Fingerprint differs from the last successful build's rebuilds that product.
_Avoid_: version, build hash

## Raw tenant-source dataset

The DLT destination dataset for one tenant-source pair. Defaults to `raw_{tenant_slug}_{source_slug}`, e.g. `raw_mk_mp_api` and `raw_mk_eios`. May contain tabular tables, document tables, or both depending on source type.

## Raw landing

**Source document**:
One logical record from an API or document-database source, ingested as a single unit (e.g. a loyalty member profile).
_Avoid_: JSON blob, API response

**Tabular raw landing**:
Relational source rows landed with native source columns plus lineage metadata (EIOS POS tables).
_Avoid_: Verbatim landing (overloaded), flat raw

**Latest document state**:
For document sources, raw landing holds the most recently received version per source document identifier, not every historical version.
_Avoid_: Snapshot history, event log, CDC

## Customers & loyalty

Mart grain and query patterns: [customer-marts.md](./customer-marts.md).

**Customer**:
A diner on an order. **Customer** = **Member** + **Guest**. POS table names stay on the HH path (`mst_customer`, `dim_customers`, `customer_id`).
_Avoid_: using Customer as a synonym for Member alone

**Guest**:
A Customer with no Member record on the order. HH: `txn_order.customer_id = 0`. Each Guest complete order counts as one Customer on the Performance page KPI. Member marts exclude Guests.
_Avoid_: walk-in (the code's `walk_in` stays), anonymous member

**Member**:
An identified diner with a source record, resolved in `dim_members`. HH lands from `mst_customer` (`dim_customers`); MK lands from MP API (`dim_loyalty_members`). Same Tenant + same normalized phone → one `member_key`. Member visit marts and Customers › Overview KPIs count Members only.
_Avoid_: loyalty user, user, Guest

**New Member**:
A Member whose source enrolment date falls in the selected period. HH: count of `mst_customer` / `dim_customers` rows by `joined_at`. MK: count of `loyalty_member_list` / `dim_loyalty_members` rows by `enrollDate` (`enrolled_at`). Not first visit, first order, or `dim_members`.
_Avoid_: first-order customer, monthly visitor

**Period Customer count**:
Distinct Members who placed a complete order in the selected period, plus one Customer per Guest complete order (and per unidentified complete order when no Member resolves). Performance page Customers KPI — not Active Member.
_Avoid_: Active Member, mart `active_members` (monthly visitors)

**Loyalty Member**:
MP API landing table name (`loyalty_member_list` → `dim_loyalty_members`). Same Member entity as HH `mst_customer`; not a separate person type in the glossary.
_Avoid_: Customer (POS path only), guest

**Active Member**:
A Member with at least one complete-order visit in the 90 days ending on the selected filter end date. Same rule for all tenants.
_Avoid_: `mst_customer.is_active`, same-day visitors, 30-day return cycle

**Monthly visiting Member**:
Mart `mart_monthly_active_members.active_members` — one or more complete-order visits in the month. This is not the dashboard Active Member KPI.
_Avoid_: Active Member (KPI)

**Source-active Customer**:
`dim_customers.is_active` snapshot from EIOS. This flag is not the Active Member KPI.
_Avoid_: Active Member

**Order campaign identity**:
The named coupon or campaign applied to a specific order (e.g. MK `ORT_COUPON_NAME`). HH `txn_order` has no source `campaign_id`, `voucher_id`, or coupon name — only header `promo_discount` (money). Promo masters (`promo_campaign`, `promo_discount_rule`) are config, not order facts; `promo_voucher_redemption` is not ingested. HH demo: when `promo_discount > 0`, `int_hh_synthetic_campaign_attribution` stamps `coupon_name` from `seed_eios_hh_promo_campaigns` (deterministic eligibility match; retire when POS has redemption facts). Do not infer from `promo_campaign` masters.
_Avoid_: promo_discount (amount only), discount_amount

**Per-order loyalty points**:
Points earned or redeemed on a single order. HH demo: `int_hh_synthetic_order_loyalty_points` derives earn from the as-of spend band's `dim_hh_loyalty_tiers.points_earn_per_rm` (`int_hh_synthetic_member_tiers`) and redeem from `dim_hh_loyalty_rewards.points_price` on complete member orders (`fct_orders.order_key`). Labelled synthetic (`is_synthetic`); not POS truth — retire when HH POS carries earn/redeem + order_id. HH `dim_customers.loyalty_points` is reconstructed from that ledger (flow wins over `mst_customer.loyalty_points`). MK uses MP API `fct_loyalty_points`.
_Avoid_: loyalty_points on Customer as a POS snapshot for HH liability, lifetime_spend

**Loyalty Membership Tiers**:
HH programme tier ladder (name, rank, 12-month points qualification, equivalent annual spend, points earn rate, benefits, validity, enrolment channels). Sourced from `seed_eios_hh_loyalty_tiers` → `dim_hh_loyalty_tiers`. Member assignment is reconstructed from trailing 12-month payable spend vs `equivalent_annual_spend_rm` — promote and demote on spend, not points earned. Order grain: `int_hh_synthetic_member_tiers` (earn rate). Roster overlay: `int_hh_synthetic_member_tier_history` (SCD2 change log — Loyalty › Tiers headcount as-of, including quiet days; `valid_from` inclusive / `valid_to` exclusive, null = still current). `dim_customers.membership_tier` is the latest of those bands. Point-earning rules use that as-of band's `points_earn_per_rm`.
_Avoid_: inventing an earn rate beside this ladder, qualifying tier on points earned

**Customer segment (HH catalog)**:
A named marketing/behaviour segment definition from the business sheet (`seed_eios_hh_customer_segments` → `dim_hh_customer_segments`). Overlapping by design; indicative sizing is demo planning data, not computed from membership facts. Powers Customers › Segments tab only. Not RFM, not Sales `member`/`guest`, and not a member-assignment fact.
_Avoid_: RFM segment, member vs guest, CDP sync

**Loyalty Rewards Catalogue**:
HH programme reward master (reward code, name, type, points price, T&C, eligible tiers, redemption channels, validity, kind, menu match, face value, theoretical redemption cost). Sourced from `seed_eios_hh_loyalty_rewards` plus modal menu selling price and the Item unit-cost book — not redemption volumes or retention.
_Avoid_: exchange_type (MP API free text), mart_loyalty_rewards (redemption performance)

## Sales & costing

**Recipe**:
A bill of materials for one sellable configuration (product with size, or topping), keyed in EIOS by `MasterRecipeCode`.
_Avoid_: BOM (as a standalone term), formula

**Recipe Component**:
One line on a Recipe, typed by `RecipeRefType`: `INVENTORY` (Inventory Item qty × supplier recipe-UOM cost) or `BOM` (nested Recipe qty to explode recursively).
_Avoid_: Recipe detail, recipe line item

**Exploded Recipe**:
A flat bridge from a root Recipe to its Inventory Item leaves after recursive BOM expansion, with cumulative qty per path. The star join surface for costing and ingredient analytics.
_Avoid_: Flat BOM, exploded bill of materials

**Inventory Item**:
A stock-tracked ingredient or supply. `unit_price` is `MasterInventory.InventoryUnitPrice`; Ideal Food Cost uses max active `SupplierInventory.CostPerRecipeUOM` per item (recipe UOM), exposed as `dim_inventory_items.cost_per_recipe_uom`.
_Avoid_: SKU (unless referring to the source identifier), stock item

**Recipe resolution**:
Matching a sold order line to exactly one active Recipe by `MasterRecipeCode` = the line's product identifier (`ODT_ITEMID`).
_Avoid_: Product join, recipe lookup

**Ideal Unit Cost**:
The theoretical cost of one sold unit on an order line — never a Product attribute, because the same item can cost differently by period. MK: sum of `exploded_recipe_value × cost_per_recipe_uom` across priced, complete Exploded Recipe leaves at line ingest (incomplete or unpriced paths excluded; null when recipe resolution fails; empty BOM → 0 with complete true). HH: RM per `item_code` from the git item unit-cost book, as-of the line's `business_date` (SCD2 `effective_from` / `effective_to`; no Recipe).
_Avoid_: Product unit cost, catalog cost, unit food cost, theoretical unit cost, historical unit cost

**Item unit-cost book**:
HH-only curated SCD2 price list (`seed_eios_hh_item_unit_costs`) keyed by sold `item_code`. Supplies Ideal Unit Cost when Recipe and SupplierInventory are absent. Edits reprice all HH lines on the next dbt run.
_Avoid_: Food Cost, supplier price list

**Ideal cost complete**:
Boolean on order-line costing. MK: true when Ideal Unit Cost includes every active BOM leaf at a known supplier recipe-UOM cost. HH: true when the unit-cost book has a covering row for that `item_code` and `business_date`; false when unmatched.
_Avoid_: Cost resolved (UI may still use this label)

**Ideal Food Cost**:
Line-level Ideal Unit Cost × sold quantity on one order line (may be a partial sum when `ideal_cost_complete` is false).
_Avoid_: Theoretical food cost, COGS (without qualifier)

**Food Cost**:
Outlet-period actual ingredient cost from inventory ending: `(opening + receiving + transfer_in - transfer_out - wastage - ending - staff_meal) × unit_price_1` per Inventory Item, summed at outlet grain. Used for the Food Cost % KPI on Menu and Dashboard summary metrics (not Gross Profit).
_Avoid_: Ideal food cost, theoretical food cost, COGS (without qualifier)

**Gross Profit**:
Net line sales (`gross_amount`) minus Ideal Food Cost on that line.
_Avoid_: Gross margin (use when you mean the percentage), margin

**Outlet Gross Profit**:
Outlet gross sales minus Ideal Food Cost (recipe or HH item unit-cost book) for the selected outlets and period. Used for Gross Profit and Gross Margin % on Menu and Dashboard summary metrics. Food Cost % uses inventory Food Cost when present.
_Avoid_: Gross margin, item-level gross profit

## Menu classification

**Menu Category**:
The parent classification of a sellable product. MK: `PRODUCT_GROUP`. HH: `mst_category` root (`parent_id` is null), or the parent of the assigned child node. Stored as `source_product_category`.
_Avoid_: item class, Product Type

**Menu Sub-Category**:
The child classification under Menu Category. MK: `PRODUCT_SUB`. HH: `mst_category` node with `parent_id` set. Stored as `source_product_subcategory` on the product; menu marts roll it up as `subcategory`. Null when the product sits on a root category. Menu subcategory marts bucket blank values as Uncategorized.
_Avoid_: subtype, source_product_subtype, sub_category, Inventory Sub-Category

**Product Type**:
Source item kind (e.g. COMBO, DISCOUNT). A different axis from Menu Category / Menu Sub-Category.
_Avoid_: subtype (when you mean Menu Sub-Category)

**Inventory Sub-Category**:
Inventory taxonomy from MasterInventory (`source_subcategory_id`). Not Menu Sub-Category.
_Avoid_: Menu Sub-Category, PRODUCT_SUB

## Order lifecycle (HH)

**Order Queue Time**:
Wait after the order is accepted before kitchen work starts. HH: `submitted_at` → `kitchen_at`.
_Avoid_: Serve Time, wait time (without qualifier)

**Prep Time**:
Kitchen work until food is ready. HH: `kitchen_at` → `ready_at`.
_Avoid_: Serve Time, order accepted → food ready (that span is Serve Time)

**Serve Time**:
Total wait until food is ready: Order Queue Time + Prep Time. HH: `submitted_at` → `ready_at`. Same quantity as Wait Time on Operations hour charts.
_Avoid_: `ready_at` → `completed_at` (includes eating on dine-in), handover stamp, mart_service_time
