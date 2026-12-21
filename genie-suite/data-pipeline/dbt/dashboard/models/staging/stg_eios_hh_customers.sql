select
    tenant_id,
    data_source_id,
    ingested_at,
    customer_id,
    customer_code,
    full_name,
    phone,
    preferred_lang,
    membership_tier,
    price_tier_id,
    loyalty_points,
    cast(lifetime_spend as numeric) as lifetime_spend,
    is_active,
    joined_at,
    last_visit
from {{ source('eios_hh_source', 'mst_customer') }}
