select
    tenant_id,
    data_source_id,
    ingested_at,
    price_id,
    item_id,
    variant_id,
    channel_id,
    tier_id,
    store_id,
    service_type_id,
    cast(price as numeric) as price,
    effective_from,
    effective_until,
    is_active
from {{ source('eios_hh_source', 'item_variant_price') }}
