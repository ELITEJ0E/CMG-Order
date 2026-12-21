{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date']},
    {'columns': ['tenant_id', 'member_id']},
]) }}

-- Points earned and redeemed per Tenant, Member and business date, up to the as-of date (slice 8, D14). The CDP
-- sums any window from it, as from cdp_member_daily. Earned counts a profile offer's points too (slice 13g), and a referral's, given or taken back (D5); redeemed
-- is net of what refunds and voids gave back (slice 06b, D13). Expired and adjusted (by staff, and the opening balances
-- staff imported, HITL 66) are their own columns, as in cdp_points_daily, so the four sum to the change in the Member's
-- points, and a group of Members' points can be followed over time (a tier's page, HITL 3 group C, C1).
select
    tenant_id,
    member_id,
    business_date,
    coalesce(sum(points) filter (where kind in ('earn', 'order_change', 'profile', 'referral')), 0)::bigint as points_earned,
    coalesce(-sum(points) filter (where kind in ('redeem', 'given_back')), 0)::bigint as points_redeemed,
    coalesce(-sum(points) filter (where kind = 'expire'), 0)::bigint as points_expired,
    coalesce(sum(points) filter (where kind in ('adjust', 'opening')), 0)::bigint as points_adjusted
from {{ ref('stg_cdp__point_entries') }} as entries
where business_date <= {{ shared.cdp_as_of_date() }}
    -- A Member the CDP has: an anonymised one too, whose figures still count (ADR-043).
    and exists (
        select from {{ ref('stg_cdp__members') }} as members
        where members.tenant_id = entries.tenant_id and members.member_id = entries.member_id
    )
group by tenant_id, member_id, business_date
