{{
    config(
        unique_key='recipe_component_key',
        incremental_strategy='merge'
    )
}}

select
    components.recipe_component_key,
    components.recipe_key,
    components.inventory_item_key,
    components.child_recipe_key,
    components.tenant_id,
    components.data_source_id,
    components.ingested_at,
    components.source_recipe_detail_id,
    components.source_recipe_id,
    components.recipe_ref_type,
    components.source_recipe_item_id,
    components.recipe_value,
    components.source_replacement_item_id,
    components.channels_validity,
    components.component_status,
    components.recipe_extra_value,
    components.source_store_not_valid_for_id,
    components.source_store_valid_for_id,
    components.applicable_setting,
    components.store_tier_id,
    current_timestamp as updated_at
from {{ ref('int_recipe_details_canonical') }} as components
{% if is_incremental() %}
where components.ingested_at > (
    select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
    from {{ this }} as existing
    where existing.data_source_id = components.data_source_id
)
{% endif %}
