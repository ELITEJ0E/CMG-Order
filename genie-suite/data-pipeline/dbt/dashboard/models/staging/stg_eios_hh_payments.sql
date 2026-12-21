select
    tenant_id,
    data_source_id,
    ingested_at,
    payment_id,
    order_id,
    payment_no,
    payment_status,
    cast(paid_amount as numeric) as paid_amount,
    paid_at
from {{ source('eios_hh_source', 'txn_payment') }}
