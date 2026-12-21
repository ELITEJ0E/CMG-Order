
{{
    config(
        unique_key='inventory_ending_key',
        incremental_strategy='merge',
        indexes=[
            {'columns': ['inventory_ending_key'], 'unique': True},
            {'columns': ['data_source_id', 'ingested_at']},
            {'columns': ['tenant_id', 'business_date']},
        ]
    )
}}

with
{% if is_incremental() %}
watermark as (
    select
        data_source_id,
        max(ingested_at) as max_ingested_at
    from {{ this }}
    group by data_source_id
),
{% endif %}
ending as (
    select src.*
    from {{ ref('int_inventory_ending_canonical') }} as src
    {% if is_incremental() %}
    left join watermark
        on watermark.data_source_id = src.data_source_id
    where watermark.data_source_id is null
        or src.ingested_at > watermark.max_ingested_at
    {% endif %}
)

select
    ending.inventory_ending_key,
    ending.outlet_key,
    ending.inventory_item_key,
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
    ending.staff_meal_quantity,
    (
        coalesce(ending.opening_quantity, 0)
        + coalesce(ending.receiving_quantity, 0)
        + coalesce(ending.transfer_in_quantity, 0)
        - coalesce(ending.transfer_out_quantity, 0)
        - coalesce(ending.wastage_quantity, 0)
        - coalesce(ending.ending_quantity, 0)
        - coalesce(ending.staff_meal_quantity, 0)
    ) * ending.unit_price_1 as food_cost,
    (
        coalesce(ending.ideal_usage_quantity, 0)
    ) * ending.unit_price_1 as ideal_food_cost,
    current_timestamp as updated_at
from ending
