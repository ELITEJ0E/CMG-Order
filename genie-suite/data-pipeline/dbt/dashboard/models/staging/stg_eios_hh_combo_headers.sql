select
    tenant_id,
    data_source_id,
    ingested_at,
    combo_id,
    item_id,
    combo_code,
    combo_type,
    cast(bundle_price as numeric) as bundle_price,
    value_code,
    max_slots,
    is_active,
    created_at,
    updated_at
from {{ source('eios_hh_source', 'mst_combo_header') }}
