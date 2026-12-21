{{ config(indexes=[
    {'columns': ['tenant_id', 'member_id', 'started_on'], 'unique': True},
    {'columns': ['tenant_id', 'started_on']},
]) }}

-- Each Member's tier spans, up to the as-of date (CDP v1.1 gaps W20a2, Recency's band drawer): one row per span on a
-- tier, from the tier changes the CDP records on every move (reached on an order, the 12-month review, the programme
-- dropping a tier, or staff's Change Tier). A day's last change gives the tier at its end, in the order
-- int_cdp_member_loyalty takes the latest for cdp_member_profile's tier; a day that ends on the tier the day before
-- ended on starts no span. A change always names a tier, so once a Member has one the spans follow on without gaps. A
-- span's ended_on is its last day, null while it lasts. On a day, the span covering it gives the Member's tier; with
-- none they had no tier yet.
with changes as (
    select *
    from {{ ref('stg_cdp__member_tier_changes') }} as changes
    where business_date <= {{ shared.cdp_as_of_date() }}
        -- A Member the CDP has: an anonymised one too, whose figures still count (ADR-043).
        and exists (
            select from {{ ref('stg_cdp__members') }} as members
            where members.tenant_id = changes.tenant_id and members.member_id = changes.member_id
        )
),

day_ends as (
    select distinct on (tenant_id, member_id, business_date)
        tenant_id,
        member_id,
        business_date,
        to_tier as tier
    from changes
    order by tenant_id, member_id, business_date, recorded_at desc, change_id desc
),

days as (
    select
        *,
        lag(tier) over (partition by tenant_id, member_id order by business_date) as tier_before
    from day_ends
)

-- The window runs over the days left: each span ends the day before the next one starts.
select
    tenant_id::bigint as tenant_id,
    member_id::text as member_id,
    tier::text as tier,
    business_date::date as started_on,
    (lead(business_date) over (partition by tenant_id, member_id order by business_date) - 1)::date as ended_on
from days
where tier_before is distinct from tier
