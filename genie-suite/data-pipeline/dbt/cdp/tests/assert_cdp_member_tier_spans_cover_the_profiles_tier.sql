-- On the as-of date, the one span covering it is each Member's tier as cdp_member_profile has it, and a Member with no
-- tier has none, so the tier history and today's tier cannot drift (CDP v1.1 gaps W20a2).
with covering as (
    select tenant_id, member_id, count(*) as spans, min(tier) as tier
    from {{ ref('cdp_member_tier_spans') }}
    where started_on <= (select as_of_date from {{ ref('cdp_refresh') }})
        and (ended_on is null or ended_on >= (select as_of_date from {{ ref('cdp_refresh') }}))
    group by tenant_id, member_id
)

select
    coalesce(profile.tenant_id, covering.tenant_id) as tenant_id,
    coalesce(profile.member_id, covering.member_id) as member_id,
    profile.tier,
    covering.tier as spans_tier,
    covering.spans
from {{ ref('cdp_member_profile') }} as profile
full join covering
    on covering.tenant_id = profile.tenant_id and covering.member_id = profile.member_id
where profile.member_id is null
    or covering.spans > 1
    or profile.tier is distinct from covering.tier
