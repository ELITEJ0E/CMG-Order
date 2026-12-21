select
    tenant_id,
    data_source_id,
    ingested_at,
    type_code,
    type_name,
    description,
    is_active,
    sort_order,
    updated_at
from {{ source('eios_hh_source', 'promo_campaign_type') }}
