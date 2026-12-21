-- The lots with points left when loaded: raw_cdp holds no others (data-pipeline/cdp/source.py).
select
    id::bigint as lot_id,
    tenant_id::bigint as tenant_id,
    member_id::text as member_id,
    remaining::bigint as remaining,
    expires_on::date as expires_on
from {{ source('cdp', 'point_lots') }}
where remaining > 0
