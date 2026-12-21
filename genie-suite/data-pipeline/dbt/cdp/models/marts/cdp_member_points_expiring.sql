{{ config(indexes=[
    {'columns': ['tenant_id', 'expires_on']},
]) }}

-- The points each Member has left to expire, per expiry day after the as-of date (slice 8, D14). Unlike every other
-- fact, the points are as of the load, not the as-of date: a lot's remaining points are not kept as history.
select
    tenant_id,
    member_id,
    expires_on,
    sum(remaining)::bigint as points
from {{ ref('stg_cdp__open_point_lots') }} as lots
where expires_on > {{ shared.cdp_as_of_date() }}
    -- A Member the CDP has: an anonymised one too, whose figures still count (ADR-043).
    and exists (
        select from {{ ref('stg_cdp__members') }} as members
        where members.tenant_id = lots.tenant_id and members.member_id = lots.member_id
    )
group by tenant_id, member_id, expires_on
