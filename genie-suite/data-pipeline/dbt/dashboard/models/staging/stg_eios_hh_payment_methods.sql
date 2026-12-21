select
    tenant_id,
    data_source_id,
    ingested_at,
    method_id,
    method_code,
    method_name,
    method_type,
    is_active
from {{ source('eios_hh_source', 'mst_payment_method') }}
