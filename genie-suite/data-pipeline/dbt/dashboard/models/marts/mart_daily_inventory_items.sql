{{
    config(
        unique_key=['tenant_id', 'business_date', 'outlet_id', 'inventory_item_key'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Item-level daily inventory snapshot for the Inventory dashboard — one row
-- per item per outlet per day, mirroring mart_daily_menu_performance_by_outlet's
-- item-level grain. Sourced from fct_inventory_ending (MK/eios only — no
-- eios_hh inventory source exists anywhere in this pipeline, same limitation
-- mart_daily_food_cost_by_outlet already has). ending_value/ending_quantity
-- are a point-in-time BALANCE (as of that business_date), not summable
-- across a date range — a period read must take the latest business_date's
-- row per item, never SUM across days (same "snapshot, don't sum"
-- precedent as mart_daily_customer_churn). wastage_value/wastage_quantity
-- ARE a flow (what was wasted that day) and can be summed across a range.
--
-- category_id is dim_inventory_items.source_category_id — a raw source
-- identifier with no name-lookup table anywhere in this pipeline (unlike
-- eios_channel_display / eios_order_type_display for orders), so
-- category_name is that same raw id, not a curated label.

with affected_periods as (
    select distinct
        tenant_id,
        business_date
    from {{ ref('fct_inventory_ending') }}
    {% if is_incremental() %}
    where ingested_at > (select coalesce(max(refreshed_at), '1970-01-01'::timestamptz) from {{ this }})
    {% endif %}
)

select
    ending.business_date,
    ending.tenant_id,
    ending.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, ending.source_outlet_id) as outlet_name,
    ending.inventory_item_key,
    coalesce(items.inventory_name, ending.source_inventory_id::text) as item_name,
    coalesce(items.source_category_id::text, 'uncategorized') as category_name,
    coalesce(ending.ending_quantity, 0) as ending_quantity,
    ending.unit_price_1 as unit_price,
    coalesce(ending.ending_quantity, 0) * coalesce(ending.unit_price_1, 0) as ending_value,
    coalesce(ending.wastage_quantity, 0) as wastage_quantity,
    coalesce(ending.wastage_quantity, 0) * coalesce(ending.unit_price_1, 0) as wastage_value,
    ending.food_cost,
    current_timestamp as refreshed_at
from {{ ref('fct_inventory_ending') }} as ending
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = ending.outlet_key
left join {{ ref('dim_inventory_items') }} as items
    on items.inventory_item_key = ending.inventory_item_key
{% if is_incremental() %}
inner join affected_periods
    on affected_periods.tenant_id = ending.tenant_id
    and affected_periods.business_date = ending.business_date
{% endif %}
