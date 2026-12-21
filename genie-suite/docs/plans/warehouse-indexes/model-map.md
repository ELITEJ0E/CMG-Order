| schema | model | mat | strategy | unique_key | indexes | size MB | tenant_id | date col |
|---|---|---|---|---|---|---|---|---|
| core | fct_order_items | incremental | merge | order_item_key | U:order_item_key | data_source_id,ingested_at | data_source_id,updated_at | tenant_id,source_product_code,business_date | 4148.3 | y | business_date |
| core | fct_orders | incremental | merge | order_key | U:order_key | data_source_id,ingested_at | 879.6 | y | business_date |
| core | fct_inventory_ending | incremental | merge | inventory_ending_key | U:inventory_ending_key | data_source_id,ingested_at | 257.8 | y | business_date |
| core | dim_members | incremental | merge | member_key |  | 3.5 | y |  |
| core | dim_loyalty_members | incremental | merge | member_key |  | 3.5 | y |  |
| core | br_recipe_inventory | incremental | merge | recipe_explosion_key |  | 2.1 | y |  |
| core | dim_recipe_components | incremental | merge | recipe_component_key |  | 1.3 | y |  |
| core | dim_products | incremental | merge | product_key |  | 0.6 | y |  |
| core | dim_recipes | incremental | merge | recipe_key |  | 0.3 | y |  |
| core | dim_inventory_items | incremental | merge | inventory_item_key |  | 0.1 | y |  |
| core | dim_customers | incremental | merge | customer_key |  | 0.1 | y |  |
| core | int_hh_synthetic_member_tier_history | table |  |  |  | 0.1 | y |  |
| core | dim_outlets | incremental | merge | outlet_key |  | 0.1 | y |  |
| core | fct_speed_orders | incremental | append |  |  | 0.0 | y | business_date |
| core | fct_speed_order_items | incremental | append |  |  | 0.0 | y | business_date |
| core | dim_eios_value_aliases | table |  |  |  | 0.0 |  |  |
| core | fct_loyalty_points | incremental | merge | points_event_id |  | 0.0 | y | business_date |
| core | dim_hh_loyalty_rewards | table |  |  |  | 0.0 | y |  |
| core | dim_regions | incremental | merge | region_key |  | 0.0 | y |  |
| core | batch_watermark | incremental | append |  |  | 0.0 | y |  |
| core | dim_hh_loyalty_tiers | view |  |  |  | 0.0 | y |  |
| core | fct_hh_order_loyalty_points | view |  |  |  | 0.0 | y | business_date |
| core | dim_menu_combos | view |  |  |  | 0.0 | y |  |
| core | dim_outlet_geo | view |  |  |  | 0.0 | y |  |
| core | dim_performance_targets | view |  |  |  | 0.0 | y |  |
| core | dim_product_list_prices | view |  |  |  | 0.0 | y |  |
| core | dim_product_modifiers | view |  |  |  | 0.0 | y |  |
| core | dim_menu_combo_components | view |  |  |  | 0.0 | y |  |
| core | dim_hh_customer_segments | view |  |  |  | 0.0 | y |  |
| marts | mart_hourly_menu_performance_by_outlet | incremental | delete+insert | tenant_id,business_date,hour,outlet_id,channel,order_type,product_id,category_name | tenant_id,business_date,product_id | 917.5 | y | business_date |
| marts | mart_daily_menu_performance_by_outlet | incremental | delete+insert | tenant_id,business_date,outlet_id,channel,order_type,product_id,category_name |  | 368.0 | y | business_date |
| marts | mart_daily_customer_visits_by_outlet | incremental | delete+insert | tenant_id,business_date,outlet_id,channel,order_type,customer_key |  | 315.3 | y | business_date |
| marts | mart_hourly_menu_subcategory | incremental | delete+insert | tenant_id,business_date,hour,outlet_id,channel,order_type,subcategory |  | 242.4 | y | business_date |
| marts | mart_daily_member_stages_by_outlet | table |  |  | U:tenant_id,business_date,outlet_id,joined_through,stage | 142.1 | y | business_date |
| marts | mart_daily_inventory_items | incremental | delete+insert | tenant_id,business_date,outlet_id,inventory_item_key |  | 128.4 | y | business_date |
| marts | mart_daily_menu_subcategory | incremental | delete+insert | tenant_id,business_date,outlet_id,channel,order_type,subcategory |  | 80.0 | y | business_date |
| marts | mart_monthly_menu_performance_by_outlet | incremental | delete+insert | tenant_id,month,outlet_id,channel,order_type,product_id,category_name | tenant_id,month | 78.5 | y | month |
| marts | mart_hourly_sales_by_payment_method | incremental | delete+insert | tenant_id,business_date,hour,outlet_id,payment_method |  | 77.9 | y | business_date |
| marts | mart_daily_new_item_performance | incremental | delete+insert | tenant_id,business_date,outlet_id,channel,order_type,product_id,category_name |  | 74.5 | y | business_date |
| marts | mart_hourly_order_lifecycle_by_outlet | incremental | delete+insert | tenant_id,business_date,hour,outlet_id,channel,order_type |  | 73.8 | y | business_date |
| marts | mart_hourly_sales_by_outlet | incremental | delete+insert | tenant_id,business_date,hour,outlet_id,channel,order_type |  | 66.4 | y | business_date |
| marts | mart_monthly_menu_subcategory | incremental | delete+insert | tenant_id,month,outlet_id,channel,order_type,subcategory | tenant_id,month | 42.8 | y | month |
| marts | mart_daily_campaign_performance_by_outlet | incremental | delete+insert | tenant_id,business_date,outlet_id,channel,order_type,coupon_name |  | 23.1 | y | business_date |
| marts | mart_daily_sales_by_payment_method | incremental | delete+insert | tenant_id,business_date,outlet_id,payment_method |  | 21.2 | y | business_date |
| marts | mart_daily_sales_by_outlet | incremental | delete+insert | tenant_id,business_date,outlet_id,channel,order_type |  | 20.9 | y | business_date |
| marts | mart_daily_member_orders_by_outlet | table |  |  | U:tenant_id,business_date,outlet_id,channel,tier,member_key | 17.3 | y | business_date |
| marts | mart_member_stages | table |  |  | U:tenant_id,member_key,started_on | tenant_id,stage,started_on | 16.1 | y |  |
| marts | mart_monthly_new_item_performance | incremental | delete+insert | tenant_id,month,outlet_id,channel,order_type,product_id,category_name |  | 12.8 | y | month |
| marts | mart_daily_sales_by_customer_segment | incremental | delete+insert | tenant_id,business_date,outlet_id,segment |  | 10.1 | y | business_date |
| marts | mart_daily_member_retention_by_outlet | table |  |  | U:tenant_id,business_date,outlet_id,joined_through | 8.3 | y | business_date |
| marts | mart_daily_member_channel_breakdown | incremental | delete+insert | tenant_id,business_date,outlet_id,channel |  | 6.6 | y | business_date |
| marts | mart_top_members | incremental | delete+insert | tenant_id,business_date,member_key |  | 6.0 | y | business_date |
| marts | mart_monthly_campaign_performance_by_outlet | incremental | delete+insert | tenant_id,month,outlet_id,channel,order_type,coupon_name |  | 5.2 | y | month |
| marts | mart_member_visit_frequency | incremental | delete+insert | tenant_id,business_date,member_key |  | 4.3 | y | business_date |
| marts | mart_members | table |  |  | U:tenant_id,member_key | tenant_id,joined_on | 3.7 | y |  |
| marts | mart_monthly_sales_by_outlet | incremental | delete+insert | tenant_id,month,outlet_id,channel,order_type | tenant_id,month | 3.6 | y | month |
| marts | mart_hourly_order_cancellations_by_outlet | incremental | delete+insert | tenant_id,business_date,hour,outlet_id,channel,order_type,order_status |  | 2.9 | y | business_date |
| marts | mart_daily_order_cancellations_by_outlet | incremental | delete+insert | tenant_id,business_date,outlet_id,channel,order_type,order_status |  | 1.7 | y | business_date |
| marts | mart_monthly_sales_by_payment_method | incremental | delete+insert | tenant_id,month,outlet_id,payment_method | tenant_id,month | 1.7 | y | month |
| marts | mart_daily_members_by_region | incremental | delete+insert | tenant_id,business_date,state_code |  | 1.1 | y | business_date |
| marts | mart_monthly_member_channel_breakdown | incremental | delete+insert | tenant_id,month,outlet_id,channel |  | 0.9 | y | month |
| marts | mart_monthly_sales_by_customer_segment | incremental | delete+insert | tenant_id,month,outlet_id,segment |  | 0.7 | y | month |
| marts | mart_daily_food_cost_by_outlet | incremental | delete+insert | tenant_id,business_date,outlet_id |  | 0.6 | y | business_date |
| marts | mart_daily_points_outstanding_by_tier | table |  |  | U:tenant_id,business_date,tier | 0.5 | y | business_date |
| marts | mart_customer_rfm | table |  |  |  | 0.5 | y |  |
| marts | mart_hourly_member_activity | incremental | delete+insert | tenant_id,business_date,hour |  | 0.3 | y | business_date |
| marts | mart_daily_new_members_by_outlet | table |  |  | U:tenant_id,business_date,outlet_id,joined_through | 0.2 | y | business_date |
| marts | mart_daily_member_overview | incremental | delete+insert | tenant_id,business_date |  | 0.2 | y | business_date |
| marts | mart_daily_loyalty_tiers | incremental | delete+insert | tenant_id,business_date,tier |  | 0.2 | y | business_date |
| marts | mart_daily_active_members | incremental | delete+insert | tenant_id,business_date |  | 0.1 | y | business_date |
| marts | mart_daily_customer_acquisition | incremental | delete+insert | tenant_id,business_date,channel |  | 0.1 | y | business_date |
| marts | mart_daily_loyalty_points | incremental | delete+insert | tenant_id,business_date |  | 0.1 | y | business_date |
| marts | mart_daily_member_activity | incremental | delete+insert | tenant_id,business_date |  | 0.1 | y | business_date |
| marts | mart_monthly_loyalty_tiers | incremental | delete+insert | tenant_id,month,tier |  | 0.1 | y | month |
| marts | mart_monthly_member_overview | incremental | delete+insert | tenant_id,month |  | 0.1 | y | month |
| marts | mart_customer_cohorts | table |  |  |  | 0.0 | y |  |
| marts | mart_monthly_food_cost_by_outlet | incremental | delete+insert | tenant_id,month,outlet_id |  | 0.0 | y | month |
| marts | mart_monthly_loyalty_points | incremental | delete+insert | tenant_id,month |  | 0.0 | y | month |
| marts | mart_monthly_active_members | incremental | delete+insert | tenant_id,month |  | 0.0 | y | month |
| marts | mart_member_monthly_mix | incremental | delete+insert | tenant_id,month |  | 0.0 | y | month |
| marts | mart_daily_customer_churn | incremental | delete+insert | tenant_id,business_date |  | 0.0 | y | business_date |
| marts | mart_serving_daily_menu_performance_by_outlet | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_daily_menu_subcategory | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_daily_sales_by_payment_method | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_daily_sales_by_outlet | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_hourly_sales_by_outlet | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_hourly_menu_performance_by_outlet | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_monthly_menu_subcategory | view |  |  |  | 0.0 | y | month |
| marts | mart_serving_hourly_sales_by_payment_method | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_monthly_sales_by_payment_method | view |  |  |  | 0.0 | y | month |
| marts | mart_serving_daily_order_cancellations_by_outlet | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_monthly_menu_performance_by_outlet | view |  |  |  | 0.0 | y | month |
| marts | mart_serving_hourly_menu_subcategory | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_hourly_order_lifecycle_by_outlet | view |  |  |  | 0.0 | y | business_date |
| marts | mart_serving_monthly_sales_by_outlet | view |  |  |  | 0.0 | y | month |
| marts | mart_serving_hourly_order_cancellations_by_outlet | view |  |  |  | 0.0 | y | business_date |
