select
    {{ dbt_utils.generate_surrogate_key([
        'details.data_source_id',
        'details.source_recipe_detail_id'
    ]) }} as recipe_component_key,
    {{ dbt_utils.generate_surrogate_key([
        'details.data_source_id',
        'details.source_recipe_id'
    ]) }} as recipe_key,
    case
        when details.source_recipe_item_id is not null
            and upper(trim(coalesce(details.recipe_ref_type, ''))) = 'INVENTORY'
        then {{ dbt_utils.generate_surrogate_key([
            'details.data_source_id',
            'details.source_recipe_item_id'
        ]) }}
    end as inventory_item_key,
    case
        when details.source_recipe_item_id is not null
            and upper(trim(coalesce(details.recipe_ref_type, ''))) = 'BOM'
        then {{ dbt_utils.generate_surrogate_key([
            'details.data_source_id',
            'details.source_recipe_item_id'
        ]) }}
    end as child_recipe_key,
    details.tenant_id,
    details.data_source_id,
    details.ingested_at,
    details.source_recipe_detail_id,
    details.source_recipe_id,
    details.recipe_ref_type,
    details.source_recipe_item_id,
    details.recipe_value,
    details.source_replacement_item_id,
    details.channels_validity,
    details.component_status,
    details.recipe_extra_value,
    details.source_store_not_valid_for_id,
    details.source_store_valid_for_id,
    details.applicable_setting,
    details.store_tier_id
from {{ ref('stg_eios_recipe_details') }} as details
