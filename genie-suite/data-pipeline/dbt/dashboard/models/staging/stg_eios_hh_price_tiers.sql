select
    tenant_id,
    data_source_id,
    ingested_at,
    tier_id,
    tier_name,
    tier_label,
    color_hex,
    is_default,
    is_active,
    sort_order
from {{ source('eios_hh_source', 'mst_price_tier') }}
