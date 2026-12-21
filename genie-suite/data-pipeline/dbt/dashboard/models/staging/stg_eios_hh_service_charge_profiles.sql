select
    tenant_id,
    data_source_id,
    ingested_at,
    sc_profile_id,
    profile_name,
    cast(charge_rate as numeric) as charge_rate,
    is_active
from {{ source('eios_hh_source', 'mst_service_charge_profile') }}
