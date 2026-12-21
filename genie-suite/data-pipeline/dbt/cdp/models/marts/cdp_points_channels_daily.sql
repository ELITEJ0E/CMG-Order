{{ config(indexes=[{'columns': ['tenant_id', 'business_date']}]) }}

-- The Tenant's points per business date and Order Channel, up to the as-of date (CDP v1.1 gaps W10, Loyalty
-- Performance's figure pages): earned, as cdp_points_daily counts them, and spent, split by what they bought. Points
-- taken off an order's bill (`cash`: a redeem with no Voucher copy, less what refunds and voids gave back) and points
-- exchanged for a Reward's Voucher (`voucher`: a redeem that bought a copy, slice 13d) add up to cdp_points_daily's
-- points_spent. `cash_uses` counts the orders points were taken off. An entry's channel is its order's; points not on
-- an order (a profile offer's, a referral's, a Reward's) have none.
with entries as (
    select
        entries.tenant_id,
        entries.business_date,
        orders.channel,
        entries.kind,
        entries.points,
        entries.member_voucher_id
    from {{ ref('stg_cdp__point_entries') }} as entries
    left join {{ ref('stg_cdp__pos_orders') }} as orders
        on orders.tenant_id = entries.tenant_id
        and orders.pos_order_id = entries.pos_order_id
    where entries.business_date <= {{ shared.cdp_as_of_date() }}
        -- A Member the CDP has: an anonymised one too, whose points still count (ADR-043), as cdp_points_daily.
        and exists (
            select from {{ ref('stg_cdp__members') }} as members
            where members.tenant_id = entries.tenant_id and members.member_id = entries.member_id
        )
)

select
    tenant_id::bigint as tenant_id,
    business_date::date as business_date,
    channel::text as channel,
    coalesce(sum(points) filter (where kind in ('earn', 'order_change', 'profile', 'referral')), 0)::bigint as points_earned,
    coalesce(-sum(points) filter (where kind in ('redeem', 'given_back') and member_voucher_id is null), 0)::bigint as points_spent_cash,
    coalesce(-sum(points) filter (where kind = 'redeem' and member_voucher_id is not null), 0)::bigint as points_spent_voucher,
    (count(*) filter (where kind = 'redeem' and member_voucher_id is null))::integer as cash_uses
from entries
group by tenant_id, business_date, channel
-- Not a day whose entries there only expired or were adjusted.
having count(*) filter (where kind in ('earn', 'order_change', 'profile', 'referral', 'redeem', 'given_back')) > 0
