{{ config(materialized='ephemeral') }}

{#
  Genie POS items in the product staging contract (stg_eios_hh_products), for
  int_products_canonical's union. The POS price is not read: dim_product_list_prices
  takes EIOS prices only. The contract serves no update time, so source_updated_at
  is null. Column order is the contract's, which the union relies on.
#}
select
    raw.tenant_id,
    raw.data_source_id,
    raw.ingested_at,
    raw.item_id as source_product_id,
    raw.payload ->> 'code' as source_product_code,
    raw.payload ->> 'station' as source_product_type,
    raw.payload ->> 'subcategory' as source_product_subcategory,
    raw.payload ->> 'name' as source_product_name,
    categories.category_name as source_product_category,
    raw.payload ->> 'name' as product_name,
    categories.category_name as category_name,
    cast(null as text) as description,
    cast(null as text) as image_url,
    case when coalesce(cast(raw.payload ->> 'active' as boolean), true) then 'ACTIVE' else 'INACTIVE' end as product_status,
    cast(null as text) as source_data_stamp,
    cast(null as text) as source_updated_at,
    cast(null as text) as item_class
from {{ ref('stg_genie_raw_items') }} as raw
left join {{ ref('stg_genie_categories') }} as categories
    on categories.data_source_id = raw.data_source_id
    and categories.source_category_id = raw.payload ->> 'category_id'
