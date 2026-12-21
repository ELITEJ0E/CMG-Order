select
    tenant_id,
    data_source_id,
    ingested_at,
    "accountId" as source_account_id,
    payload->>'contactNo' as contact_no,
    nullif(payload->>'enrollDate', '')::timestamptz as enrolled_at
from {{ source('mp_api_source', 'loyalty_member_list') }}
