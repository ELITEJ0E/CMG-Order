{#
  HH mst_category is a two-level tree (HH/eios_hh only; MK uses PRODUCT_SUB).
  parent_id is null → Category tab (source_product_category / category_name).
  parent_id is set → Sub-Category tab (source_product_subcategory) under that parent.
  mst_item.category_id points at the assigned node (leaf or root).
#}
select
    item.tenant_id,
    item.data_source_id,
    item.ingested_at,
    cast(item.item_id as text) as source_product_id,
    item.item_code as source_product_code,
    item.item_type as source_product_type,
    case
        when assigned.parent_id is not null
            then nullif(trim(assigned_content.category_name), '')
    end as source_product_subcategory,
    content.display_name as source_product_name,
    coalesce(
        case
            when assigned.parent_id is null
                then nullif(trim(assigned_content.category_name), '')
            else nullif(trim(parent_content.category_name), '')
        end,
        assigned.category_code
    ) as source_product_category,
    content.display_name as product_name,
    coalesce(
        case
            when assigned.parent_id is null
                then nullif(trim(assigned_content.category_name), '')
            else nullif(trim(parent_content.category_name), '')
        end,
        assigned.category_code
    ) as category_name,
    content.short_description as description,
    cast(null as character varying) as image_url,
    case when item.is_active then 'ACTIVE' else 'INACTIVE' end as product_status,
    cast(null as character varying) as source_data_stamp,
    cast(item.updated_at as text) as source_updated_at,
    item_classes.item_class
from {{ source('eios_hh_source', 'mst_item') }} as item
left join {{ source('eios_hh_source', 'mst_item_content') }} as content
    on content.item_id = item.item_id
    and content.data_source_id = item.data_source_id
    and content.language_id = 'en'
left join {{ source('eios_hh_source', 'mst_category') }} as assigned
    on assigned.category_id = item.category_id
    and assigned.data_source_id = item.data_source_id
left join {{ source('eios_hh_source', 'mst_category_content') }} as assigned_content
    on assigned_content.category_id = assigned.category_id
    and assigned_content.data_source_id = assigned.data_source_id
    and assigned_content.language_id = 'en'
left join {{ source('eios_hh_source', 'mst_category') }} as parent
    on parent.category_id = assigned.parent_id
    and parent.data_source_id = assigned.data_source_id
left join {{ source('eios_hh_source', 'mst_category_content') }} as parent_content
    on parent_content.category_id = parent.category_id
    and parent_content.data_source_id = parent.data_source_id
    and parent_content.language_id = 'en'
left join {{ ref('seed_eios_hh_item_classes') }} as item_classes
    on item_classes.item_code = item.item_code
