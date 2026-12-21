select
    tenant_id,
    data_source_id,
    ingested_at,
    variant_id,
    item_id,
    sku_code,
    display_name,
    cast(base_price_delta as numeric) as base_price_delta,
    stock_sku,
    is_hidden_standard,
    is_recipe_enabled,
    is_active,
    is_sellable
from {{ source('eios_hh_source', 'mst_product_variant') }}
