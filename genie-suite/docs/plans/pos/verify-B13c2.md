# Verify B13c2 (data-pipeline/, uncommitted)

PASS. No blocking finding.

## Run
- dbt parse ok. `dbt test --select "test_type:unit"`: PASS=45 ERROR=8; the 8 are the int_hh_synthetic_* ones (pre-existing, verify-B13c1.md). The 4 new tests pass (genie_refunds_staging, genie_orders_refunded_status, genie_orders_refund_lands_on_orders_day, mart_daily_sales_by_outlet_refunds).
- pytest test_genie_pos_source, test_genie_source, test_speed_layer_tables: 62 passed.

## Widening is_complete_order to ('completed','refunded')
- Users: macros sales_rows, payment_method_sales_rows, menu_rows, order_lifecycle_rows, sales_measures; marts (member overview, loyalty tiers, RFM, top members, segments, campaigns, channel breakdown, acquisition, visits, region, new-item performance, hourly member activity); int_member_visits, int_member_orders, int_hh_synthetic_*; test assert_daily_sales_closes_every_fct_orders_day (same macro both sides, consistent).
- EIOS/Demo figures do not change: seeds map EIOS and HH order_status only to completed/voided (seed_eios_value_maps.csv, seed_eios_hh_value_maps.csv); no source but genie writes `refunded`. Genie orders carry no member, so member/customer marts gain nothing.
- Cancellation mart (order_cancellation_rows.sql:25) already listed 'refunded' and filters on status, not on is_complete_order. A fully refunded order now sits in both the sales marts (Orders, Gross) and the cancellation mart (its total_amount): intended by ADR-039, and its header says a rate's two sides share filters, now true. Not double counting within a mart.
- menu_rows / new-item marts now include item lines of fully refunded orders; the refund is not taken off items (matches "refund not taken off gross"). Note only.

## order_net_sales (macros/sales_measures.sql)
gross - disc - least(refund, greatest(gross - disc, 0)): floors one order at 0, equals old formula with no refund (refund_amount is 0 on EIOS/HH branches). Unit test: 40.00 with 12.51 refund -> 27.49; 40.00 less 5.00 refunded 45.00 -> 0.00; gross 80.00, 2 orders. The test runs the real mart SQL, not a restatement. avg_order_value not asserted.
- Suspected, minor: a partial refund's refund_total may include tax/service share, so net falls by the whole refund_total (floored at 0).

## Other points
- Payment refunds never reach the pipeline (RefundController.php:18 says a payment paid back shows in order payments, not here), so no null-net rows. Refund without lines (lines []) handled via refund_total (test o2 in genie_refunds_staging).
- Voided order with a refund: stays voided (voided check first), refund_amount kept, excluded from sales; tested.
- ingested_at = greatest(order, newest refund): fct_orders watermark is max(ingested_at) per data_source_id (fct_orders.sql:21-42), so a refund ingested later re-reads the closed day; tested. dbt_project.yml:57,64 on_schema_change append_new_columns covers the new fct_orders column.
- Speed layer: SPEED_LAYER_TABLES gains refunds, raw index on refunds.business_date, fct_speed_orders meta raw_indexes updated; pytest covers it. Not exercised against a warehouse.
- Refund arriving before its order is ingested: left join, no effect until the order lands. Fine.
- Cosmetic: sales_measures.sql header still says "completed orders only" and now has two stacked comment blocks.
- Not checked: dbt build/run, real warehouse figures, Dashboard UI, int_orders_canonical column order across the 3 branches beyond parse.
