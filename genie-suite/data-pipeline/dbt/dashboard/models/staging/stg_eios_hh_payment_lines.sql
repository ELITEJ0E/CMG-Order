select
    tenant_id,
    data_source_id,
    ingested_at,
    payment_line_id,
    payment_id,
    method_id,
    method_code,
    cast(amount as numeric) as amount,
    reference_no
from {{ source('eios_hh_source', 'txn_payment_line') }}
