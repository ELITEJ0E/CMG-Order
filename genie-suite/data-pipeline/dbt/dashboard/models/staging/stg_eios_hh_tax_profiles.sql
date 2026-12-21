select
    tenant_id,
    data_source_id,
    ingested_at,
    tax_profile_id,
    profile_name,
    cast(tax_rate as numeric) as tax_rate,
    tax_type,
    is_inclusive,
    is_active
from {{ source('eios_hh_source', 'mst_tax_profile') }}
