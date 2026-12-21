select
    {{ dbt_utils.generate_surrogate_key([
        'products.data_source_id',
        'products.source_product_id'
    ]) }} as product_key,
    products.tenant_id,
    products.data_source_id,
    products.ingested_at,
    products.source_product_id,
    products.source_product_code,
    products.source_product_type,
    products.source_product_subcategory,
    products.source_product_name,
    products.source_product_category,
    products.product_name,
    products.product_name as display_name,
    products.category_name,
    products.category_name as category_display_name,
    products.item_class,
    products.description,
    products.image_url,
    products.product_status,
    products.source_data_stamp,
    products.source_updated_at
from (
    select *, cast(null as character varying) as item_class from {{ ref('stg_eios_products') }}
    union all
    select * from {{ ref('stg_eios_hh_products') }}
    union all
    select * from {{ ref('stg_genie_items') }}
) as products
