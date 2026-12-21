{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date']},
]) }}

-- The Tenant's points per business date, up to the as-of date (CDP slice 12): earned (with order changes, net, a
-- profile offer's points, slice 13g, and a referral's, given or taken back, D5), spent as a cash discount or on a Reward, less what refunds and voids gave back
-- (slice 06b, D13), expired, and
-- adjusted by staff (with the opening balances staff imported, CDP HITL 60), and outstanding at the day's end. The four kinds of column sum to the change in outstanding. One row per day with a
-- ledger entry: on a day without one, outstanding is the latest row's before it.
with days as (
    select
        tenant_id,
        business_date,
        coalesce(sum(points) filter (where kind in ('earn', 'order_change', 'profile', 'referral')), 0) as points_earned,
        coalesce(-sum(points) filter (where kind in ('redeem', 'given_back')), 0) as points_spent,
        coalesce(-sum(points) filter (where kind = 'expire'), 0) as points_expired,
        coalesce(sum(points) filter (where kind in ('adjust', 'opening')), 0) as points_adjusted,
        sum(points) as points_net
    from {{ ref('stg_cdp__point_entries') }} as entries
    where business_date <= {{ shared.cdp_as_of_date() }}
        -- A Member the CDP has: an anonymised one too, whose points still count (ADR-043).
        and exists (
            select from {{ ref('stg_cdp__members') }} as members
            where members.tenant_id = entries.tenant_id and members.member_id = entries.member_id
        )
    group by tenant_id, business_date
)

select
    tenant_id::bigint as tenant_id,
    business_date::date as business_date,
    points_earned::bigint as points_earned,
    points_spent::bigint as points_spent,
    points_expired::bigint as points_expired,
    points_adjusted::bigint as points_adjusted,
    sum(points_net) over (partition by tenant_id order by business_date)::bigint as points_outstanding
from days
