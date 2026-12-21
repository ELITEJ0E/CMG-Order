select
    tenant_id,
    data_source_id,
    ingested_at,
    slot_item_id,
    slot_id,
    item_id,
    cast(upcharge_amount as numeric) as upcharge_amount,
    is_default,
    is_active,
    sort_order
from {{ source('eios_hh_source', 'mst_combo_slot_item') }}
