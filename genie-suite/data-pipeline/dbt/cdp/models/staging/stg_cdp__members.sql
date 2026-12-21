select
    tenant_id::bigint as tenant_id,
    id::text as member_id,
    join_source::text as join_source,
    joined_outlet_id::text as joined_outlet_id,
    -- An anonymised Member's row holds no personal data; their birthday is cleared here too, should a load predate it.
    case when deleted_at is null then birthday::date end as birthday,
    (created_at at time zone '{{ shared.business_timezone() }}')::date as joined_on,
    -- First and last name, email, birthday and gender all filled in (CDP slice 13g, D5), as the Customer API's
    -- database computes it: the warehouse never holds those fields (ADR-022).
    profile_complete::boolean as profile_complete,
    -- Anonymised at their request (HITL 10b, ADR-043): an unnamed Member ID whose orders and points still count in
    -- every mart, so no figure changes. The CDP leaves them out of Segments.
    deleted_at is not null as anonymised
from {{ source('cdp', 'members') }}
