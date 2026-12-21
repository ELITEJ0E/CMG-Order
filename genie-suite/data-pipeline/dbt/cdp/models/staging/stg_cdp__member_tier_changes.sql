select
    id::bigint as change_id,
    tenant_id::bigint as tenant_id,
    member_id::text as member_id,
    from_tier::text as from_tier,
    to_tier::text as to_tier,
    reason::text as reason,
    recorded_at::timestamptz as recorded_at,
    (recorded_at at time zone '{{ shared.business_timezone() }}')::date as business_date
from {{ source('cdp', 'member_tier_changes') }}
