select
    tenant_id,
    data_source_id,
    ingested_at,
    slot_id,
    combo_id,
    slot_name,
    slot_description,
    is_required,
    min_qty,
    max_qty,
    sort_order,
    default_size_id,
    is_active
from {{ source('eios_hh_source', 'mst_combo_slot') }}
