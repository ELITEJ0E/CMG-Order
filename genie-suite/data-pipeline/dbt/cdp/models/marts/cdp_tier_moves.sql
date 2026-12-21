{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date']},
]) }}

-- Members moving between tiers per Tenant and business date, up to the as-of date, by the tier they left and why
-- (CDP slice 12): reached on an order, the 12-month review, or the programme dropping their tier. from_tier is null
-- on a Member's first tier.
select
    tenant_id::bigint as tenant_id,
    business_date::date as business_date,
    from_tier::text as from_tier,
    to_tier::text as to_tier,
    reason::text as reason,
    count(*)::integer as members
from {{ ref('stg_cdp__member_tier_changes') }} as changes
where business_date <= {{ shared.cdp_as_of_date() }}
    -- A Member the CDP has: an anonymised one too, whose figures still count (ADR-043).
    and exists (
        select from {{ ref('stg_cdp__members') }} as members
        where members.tenant_id = changes.tenant_id and members.member_id = changes.member_id
    )
group by tenant_id, business_date, from_tier, to_tier, reason
