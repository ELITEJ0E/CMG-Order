# Slice B13c: the Dashboard's dbt reads the POS's lines, items, categories and refunds

*Map for B13c's workers. Work in `/Users/bx.chiew/dev/work/genie-suite-pos/data-pipeline` (nothing in `apps/pos`). Plan: [plan.md](./plan.md), "Next slices". Read first: [slice-B13.md](./slice-B13.md) ("What the warehouse gets", "Calls already made"), [notes-B13b.md](./notes-B13b.md) ("For later slices"), `data-pipeline/AGENTS.md` (the dbt environment), `data-pipeline/dbt/README.md` ("Running dbt"), ADR-007, ADR-039. Keep notes in `notes-B13c1.md` / `notes-B13c2.md`.*

## Size and split

More than an hour, so two slices, in order. Neither changes the POS or the loader.

| | What | Needs |
|---|---|---|
| **B13c1** | Lines, items, categories into `int_order_items_canonical` and `int_products_canonical`; a void's value in the cancellation mart; `outlet_status` from `active` | Nothing new |
| **B13c2** | Refunds: `stg_genie_refunds`, their effect on net sales and on an order's status, `refunds` in `SPEED_LAYER_TABLES` | B13c1 not required |

## Goal

A POS Tenant's Dashboard shows its sold items and menu (menu, item and category marts), a void's value as cancelled sales, and a refund in the day's net sales. Out of scope: any change to `apps/pos` or `genie/`'s loader (the read API already serves everything: `lines` with `item_id`, `category_id`, `qty`, `unit_price`, `promotion_discount`, `net`; `refunds`; `items`, `categories` with `active`); modifiers, options, combos' contents (the POS serves none; `item.combo` only), a Tenant file for a real POS Tenant (the B13 decision stands), Demo Tenant files gaining items and categories (`tools/tenant-generator`), the CDP's dbt, staging deploy.

## What exists (read these, by symbol)

All under `data-pipeline/dbt/dashboard/` unless said.
- `models/staging/stg_genie_raw_orders.sql`, `stg_genie_raw_outlets.sql`: ephemeral, `genie_raw_union('<table>', [(col, type)...])` (`macros/genie_raw.sql`, `genie_raw_union` ~l.42). Columns are selected as dlt lands them. New raw models follow the same shape: `stg_genie_raw_refunds` (`tenant_id, data_source_id, ingested_at, pos_order_id, refund_id, business_date, payload`), `stg_genie_raw_items` (`... item_id, payload`), `stg_genie_raw_categories` (`... category_id, payload`). Check the landed column order in `genie/source.py` `_row` (l.192) and `GENIE_TABLE_CONFIGS` (l.64).
- `stg_genie_orders.sql` (81 lines): `orders` CTE (l.20-35), select (l.37-81). Reads `totals ->> 'voucher_discount'` coalesced (l.50). `order_status` is `voided` iff `payload ->> 'voided_at'` is not null, else `completed` (l.55); no refund state. `total_amount` = `collected` (a void has 0). `genie.yml` has four unit tests on it (`genie_orders_*`, l.21-212) and `genie_outlets_staging_contract` (l.213).
- `stg_genie_outlets.sql`: `outlet_status` from `closed_on` (last select block); the payload has `active` (outlet schema), `closed_on` always null.
- `models/intermediate/int_orders_canonical.sql`: `genie_orders` CTE (l.115-160), unioned at l.162-165. `macros/order_items_canonical.sql` (118 lines): `order_items` CTE unions `stg_eios_order_items` + `stg_eios_hh_order_items` (l.43-47) and joins `stg_eios_orders` + `stg_eios_hh_orders` for `order_time` (l.48-65); `line_rank` window by (data_source, date, outlet, order, line_seq, line_sub_seq); `order_item_key`, `order_key`, `source_order_item_id` built from those; ends with `discount_amount` null, `item_status` 'active'. `after=` filters both sides of the join (the speed layer, `models/core/fct_speed_order_items.sql` l.47).
- `models/intermediate/int_products_canonical.sql` (29 lines): `product_key` from (`data_source_id`, `source_product_id`); union of `stg_eios_products` (+ null `item_class`) and `stg_eios_hh_products` (columns at l.8-30 of that file: `source_product_id, source_product_code, source_product_type, source_product_subcategory, source_product_name, source_product_category, product_name, category_name, description, image_url, product_status, source_data_stamp, source_updated_at, item_class`).
- Consumers: `models/core/fct_order_items.sql` (incremental; reads closed days; `ingested_at > watermark` re-reads a re-served order, so a refund or void of a closed day's order reaches it), `dim_products.sql` (joins on `source_product_code`: menu marts' `product_id`), `cost_order_items.sql` (needs `category_name`, `unit_price`, `quantity`, `line_total_amount`).
- `macros/mart_rows/order_cancellation_rows.sql`: `where order_status in ('voided','cancelled','refunded')`, `cancel_refund_amount = sum(total_amount)`. So a POS void is **already counted** (`cancel_refund_orders`) but at **0** RM (its `collected`). `macros/sales_measures.sql`, `is_revenue_order.sql`: sales marts count `order_status = 'completed'` only; `net_sales = gross - discount`.
- Speed layer: `models/core/fct_speed_orders.sql` reads `int_orders_canonical` (meta `raw_indexes` `genie.orders.business_date`); lines come from the same raw `orders` payload, so **no new raw table is read by the speed layer for lines**. Refunds are a new raw table: needs `SPEED_LAYER_TABLES` (`genie/source.py` l.85) and a raw index (`GENIE_TABLE_CONFIGS` refunds l.74, `raw_indexes=`), held by `tests/test_speed_layer_tables.py` (l.103-114) and `tests/test_raw_indexes.py` (l.19-30, 136).

## What the marts already expect (the Demo)

The Demo's lines (`genie/source.py` `order_document`, l.113-160) carry `combo_id: None` and `voucher_discount: 0` per line and in totals; the POS's lines have neither (`order.schema.json`, `additionalProperties: false`). `stg_genie_orders` already coalesces `voucher_discount`. No dbt model reads `combo_id` of genie (only HH's `dim_menu_combos`). The new line staging reads neither; a test pins that a POS line (no keys) and a Demo line (both keys) give the same columns. Demo line IDs are readable refs, POS ones UUIDs: both opaque text. Demo documents have **no** `items`/`categories` rows (the Demo loader lands outlets and orders), so a Demo line's `item_id` has no item: the staging must left-join and fall back, never drop the line.

## B13c1: files and symbols

1. `models/staging/stg_genie_raw_items.sql`, `stg_genie_raw_categories.sql`, `stg_genie_raw_refunds.sql` (new, as above; refunds' used by c2 but cheap here, put in c2).
2. `models/staging/stg_genie_categories.sql`, `stg_genie_items.sql` (new): items to `stg_eios_hh_products`' columns. `source_product_id` = `item_id`; `source_product_code` = `code`; `source_product_name`/`product_name` = `name`; `source_product_type` = `station`; `source_product_subcategory` = `subcategory`; `source_product_category`/`category_name` = category's `name` (left join `stg_genie_categories` on `data_source_id` + `category_id`); `product_status` = ACTIVE/INACTIVE from `active`; `description`, `image_url`, `source_data_stamp` null; `source_updated_at` null (not served: use `ingested_at` text only if a mart needs one; check `dim_products.sql`); `item_class` null. Price: `dim_product_list_prices.sql` reads EIOS prices; the POS `price` stays unused until a mart asks (note it).
3. `models/staging/stg_genie_order_items.sql` (new): from `stg_genie_raw_orders` `jsonb_array_elements(payload -> 'lines') with ordinality`, `where order_status` not needed (a void's lines are served: keep them out, see decision 2). Columns exactly as `stg_eios_hh_order_items` (tenant, data_source, ingested_at, `source_order_id` = `pos_order_id`, `source_outlet_id` = `payload->>'outlet_id'`, `business_date`, `source_line_seq` = ordinality, `source_line_sub_seq` null, `source_product_code` = item's `code` else `item_id`, `source_item_status` 'ACTIVE', `category_name` (item's category name, else the line's `category_id` name, else null), `quantity` = `qty`, `unit_price`/100, `gross_amount` = `qty * unit_price`/100, `line_total_amount` = `net`/100, `data_stamp` null). Use `genie_ringgit` (macro behind `stg_genie_orders`; find with `grep -rn "macro genie_ringgit" macros`).
4. `macros/order_items_canonical.sql`: add `stg_genie_order_items` to the lines union (l.43-47) and `stg_genie_orders` (`data_source_id, business_date, source_outlet_id, source_order_id, order_time`) to the orders union (l.48-65). `int_products_canonical.sql`: add `select * from {{ ref('stg_genie_items') }}` in the union (l.25-28; mind the `item_class` column order).
5. `stg_genie_orders.sql`: a void's `total_amount` (decision 3). `stg_genie_outlets.sql`: `outlet_status` ACTIVE only if `active` is not false and `closed_on` is null (Demo outlet documents have no `active`: treat missing as active).
6. `models/staging/genie.yml`: model entries and unit tests (below).

## B13c2: files and symbols

1. `stg_genie_raw_refunds.sql`, `stg_genie_refunds.sql` (one row per refund: `source_order_id`, `refund_id`, `source_outlet_id`, `business_date` (the refund's), `refunded_at`, `refund_amount` = `refund_total`/100, `payment_method` of the largest part, line array kept for item-level netting if decision 1 says so).
2. Effect on sales (decision 1): `models/intermediate/int_orders_canonical.sql` genie branch and `macros/sales_measures.sql` / `mart_rows/sales_rows.sql` / `order_lifecycle_rows.sql` / `payment_method_sales_rows.sql`, plus the batch/speed pair (`fct_orders`, `fct_speed_orders`) and `tests/assert_serving_grains_agree.sql`, `assert_daily_sales_closes_every_fct_orders_day.sql`. Every other source gets a null/0 refund column, so the union stays aligned (`int_orders_canonical` selects explicit columns: add to each branch).
3. An order's status once refunded: `refunded` only when the sum of its sale refunds reaches its bill (`collected`), else stays `completed` (partial). `refunded` then lands in the cancellation mart (it is already in the filter), at the refunded amount.
4. `genie/source.py`: `SPEED_LAYER_TABLES = ("outlets", "orders", "refunds")` (l.85), and `raw_indexes=(RawIndex("business_date", "business_date"),)` on refunds (l.73-74; remove the comment saying none yet). `meta.raw_indexes` of whichever speed model reads refunds: add `'genie.refunds.business_date'`. `tests/test_speed_layer_tables.py` and `test_raw_indexes.py` must pass unchanged in shape.
5. `ingestion/` raw index code is generic (`raw_indexes_of`); no change expected.

## Contracts changed

`int_orders_canonical` (+ `refund_amount`, c2), `int_order_items_canonical` and `int_products_canonical` (rows, not columns), the cancellation mart's `cancel_refund_amount` for POS voids (0 to the bill), `SPEED_LAYER_TABLES`, `RAW_INDEXES`. Write to the dbt README ("What `shared/` holds" is not it; add one line under the Dashboard staging notes if one exists) and `data-pipeline/README.md` `genie` paragraph (what the warehouse now reads). `docs/plans/pos/slice-B13.md`'s "Left for a later slice" is deleted with the plan, not edited.

## Tests

- dbt unit tests in `genie.yml` (given `stg_genie_raw_orders` / `_items` / `_categories` / `_refunds` as `format: sql`, as `genie_orders_*` do): `genie_order_items_from_lines` (ordinality seq, ringgit, code and category from items, fallback when the item is missing, a Demo line with `combo_id`/`voucher_discount` and a POS line without give the same columns, a voided order's lines excluded), `genie_items_staging_contract` (inactive item, category join), `genie_orders_void_value`, `genie_outlets_inactive`, and for c2 `genie_refunds_staging`, `genie_orders_refunded_status` (partial vs full), net sales on the refund's day.
- Python: `uv run --extra dev pytest -q tests/test_genie_source.py tests/test_genie_pos_source.py tests/test_speed_layer_tables.py tests/test_raw_indexes.py` (baseline: 5 failures elsewhere, `test_eios_*`, `test_reshape_hh_order_members`; the whole suite rewrites `generated_at` in three `docs/dlt_raw_*_schema_handoff.json`: `git checkout` them). Add a pytest only if the loader changes (c2's constants).
- **Safe, no warehouse:** `dbt parse`, `dbt ls`, `dbt test --select "test_type:unit"` (unit tests with `format: sql` inputs; the genie raw macros return typed empty sets at parse time). Run from `data-pipeline/dbt/dashboard` after the environment steps in AGENTS.md; `dbt deps` writes only `dbt_packages`.
- **Need the user's go-ahead:** `dbt build`, `dbt run`, `dbt test` on data tests (they read and write the shared dev warehouse), `bin/demo-tenant up/reset`, the B13b end-to-end load (command in notes-B13b.md; it writes only a throwaway duckdb, but needs the POS on :8004 and the shared Keycloak client). Demo data tests (`tests/demo/*`, tag `demo`) read the warehouse; ask.
- No Pest changes expected (no `apps/pos` edit).

## Decisions the build makes (default in bold)

1. **How a refund shows in sales** (c2). **On the refund's own business day, as a deduction from that day's net sales (and a `refund_amount` measure), never changing the sale's day**: batch holds closed days only, so a refund made on an open day against a closed sale day could not reach a closed row otherwise. The order still counts once, on its sale day, at full gross. Alternative: against the sale's day (restates history; needs the batch to rebuild closed days).
2. **A void's lines**: excluded from `int_order_items_canonical` (a void sold nothing; EIOS HH skips `is_voided` lines). The void's value is on the order grain.
3. **A void's `total_amount`**: when voided and `collected` is 0, the bill (`gross - promotion_discount + service_charge + tax`); otherwise `collected` (the Demo's voids, unchanged). `gross_amount` stays the gross.
4. **Line identity**: `source_line_seq` = the line's position in the order's `lines`, `source_line_sub_seq` null; the POS `line_id` is not kept in the canonical (no column). Lines keep their order within a document, so the key is stable on re-serve.
5. **Missing item or category**: left join; the line's `source_product_code` falls back to `item_id`, `category_name` null.
6. **Net sales never negative for one order** (ADR-039's rule, for the CDP): apply as `greatest(...)` per refund day only if a mart shows a negative day; else leave sums plain.
7. **Outlet `active` missing** (Demo): active.

## Which day a refund lowers

Each refund row has its own `business_date`, the day it was made, which may be later than its order's. ADR-039 settles
it: Net Sales is Gross Sales less discounts and refunds, never below nothing for one order. So a refund is taken off its
own order, on the order's business day, and a closed day's net sales fall when a later refund of one of its orders
lands (the order is re-served and re-read through `ingested_at`). The refund's own `business_date` is kept in its staging
model, unused by the sales marts.

## Checks before handing back

`dbt parse`; `dbt test --select "test_type:unit"` in `data-pipeline/dbt/dashboard`; the four pytest files above; `git status` clean of `generated_at` rewrites; stage by path.
