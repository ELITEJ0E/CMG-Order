# Verify B13c1: PASS (non-blocking findings)

Ran through the gate: `dbt parse` OK; `dbt test --select test_type:unit` PASS=41 ERROR=8 (all int_hh_synthetic_*); pytest (4 files) 69 passed.

## The 8 errors
Compile error "relation genie_analytics.staging.stg_eios_hh_customers doesn't exist": the tests (models/intermediate/int_hh_synthetic_*.yml) use a `ref` to an EIOS HH model that needs the warehouse. `git status` shows none of those files, nor stg_eios_hh_customers, touched. Pre-existing and environmental (not run without the change; established by reading refs and the diff).

## Findings (non-blocking)
1. stg_genie_order_items.sql (gross_amount): POS gross = qty*unit_price (pre-discount), line_total = net. EIOS HH/MK set gross = line_total (post-discount; stg_eios_hh_order_items.sql:34-35) and canonical discount_amount is null. mart_*_new_item_performance and cost_order_items (gross_profit = gross_amount - ideal cost, macros/cost_order_items.sql:151) read gross_amount, so POS item gross and profit are overstated by line promotion_discount compared with EIOS. Follows the map (l.38), but the map's choice differs from the EIOS convention. Confirmed by reading; not run.
2. Sum of lines: sum(line net) = order gross - promotion_discount (before voucher_discount); no test pins that lines add up to the order's figures. Void bill excludes voucher_discount (map default).
3. Voided orders' lines are excluded (decision 2); the contract says "voided lines are left out" of lines already, so this is only about voided orders. OK.
4. Unit tests compute through the SQL with inputs (real, not restatements): lines (seq, sen to RM, item and category join, missing item falls back to item_id and null category, Demo vs POS line keys, void excluded), void value (collected 0, collected > 0, completed), outlet active (false, missing, closed_on). Not covered: item present, category missing; an item inactive appears (genie_items_staging_contract exists, passes). No test that EIOS rows are unchanged; they are unchanged by construction (union all appended, new column lists match HH's, checked by eye; type match only proven at a real run).
5. SPEED_LAYER_TABLES gained items, categories: justified, since fct_speed_order_items goes through the line staging, which reads both raw tables; both pytest edits only restate the new constant (test_genie_source.py:155, test_genie_pos_source.py:360, a 137-char line). test_speed_layer_tables.py and test_raw_indexes.py pass unchanged.
6. Outlet status, items (active to ACTIVE/INACTIVE, code, station, subcategory, category name, null description/image/updated_at), money in sen/100 via genie_ringgit: match the contract (item.schema.json, order.schema.json lines).

## Not checked
dbt build/run, data tests, real-warehouse type compatibility of the unions, the marts' output, README text beyond the genie paragraph.
