select
    id::bigint as consent_id,
    tenant_id::bigint as tenant_id,
    member_id::text as member_id,
    channel::text as channel,
    granted::boolean as granted,
    recorded_at::timestamptz as recorded_at
from {{ source('cdp', 'member_consents') }}
