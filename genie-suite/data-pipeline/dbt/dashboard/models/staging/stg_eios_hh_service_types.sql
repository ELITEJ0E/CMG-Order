select
    tenant_id,
    data_source_id,
    ingested_at,
    service_type_id,
    service_name,
    is_active
from {{ source('eios_hh_source', 'mst_service_type') }}
