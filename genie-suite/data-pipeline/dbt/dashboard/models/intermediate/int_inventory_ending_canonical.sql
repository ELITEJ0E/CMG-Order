select
    {{ dbt_utils.generate_surrogate_key([
        'ending.data_source_id',
        'ending.source_inventory_ending_id'
    ]) }} as inventory_ending_key,
    {{ dbt_utils.generate_surrogate_key([
        'ending.data_source_id',
        'ending.source_outlet_id'
    ]) }} as outlet_key,
    {{ dbt_utils.generate_surrogate_key([
        'ending.data_source_id',
        'ending.source_inventory_id'
    ]) }} as inventory_item_key,
    ending.tenant_id,
    ending.data_source_id,
    ending.ingested_at,
    ending.source_inventory_ending_id,
    ending.source_outlet_id,
    ending.business_date,
    ending.source_inventory_id,
    ending.unit_price_1,
    ending.unit_price_2,
    ending.unit_price_3,
    ending.order_uom_code,
    ending.count_uom_code,
    ending.recipe_uom_code,
    ending.opening_quantity,
    ending.receiving_quantity,
    ending.transfer_in_quantity,
    ending.transfer_out_quantity,
    ending.wastage_quantity,
    ending.ending_quantity,
    ending.actual_usage_quantity,
    ending.ideal_usage_quantity,
    ending.staff_meal_quantity
from {{ ref('stg_eios_inventory_ending') }} as ending
