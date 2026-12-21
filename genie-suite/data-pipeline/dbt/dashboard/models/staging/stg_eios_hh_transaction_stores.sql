select
    tenant_id,
    data_source_id,
    ingested_at,
    store_id,
    store_code,
    store_name,
    store_type,
    city,
    state,
    currency_code,
    timezone,
    is_active
from {{ source('eios_hh_source', 'mst_transaction_store') }}
