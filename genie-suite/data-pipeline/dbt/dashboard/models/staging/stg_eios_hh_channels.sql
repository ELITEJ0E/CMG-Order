select
    tenant_id,
    data_source_id,
    ingested_at,
    channel_id,
    channel_name,
    channel_type,
    supports_tiers,
    is_active,
    sort_order
from {{ source('eios_hh_source', 'mst_channel') }}
