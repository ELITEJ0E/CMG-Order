-- Visits up to the as-of date: a Member's orders that were not voided. A Visit is one order, a refunded one too.
-- `collected` is what the Member spent on it: what it collected less what was refunded (CDP slice 15, the user
-- 2026-11-04), as the loyalty tiers and All Transactions count it. A refund counts on its order's day, and whenever it
-- came, as a void does. The CDP's `Rhythms` keeps the same total live, and `rhythms:check` compares the two.
-- `gross` is its Gross Sales (ADR-039): the items before discounts, refunds not taken off, as Member Contribution counts it.
-- `used_voucher` is whether a Voucher paid for any of it, as a discount or as cash (Ordering Habits' Discount Reliance,
-- HITL 3 group A, A4).
select
    tenant_id,
    member_id,
    pos_order_id,
    outlet_id,
    business_date,
    completed_at,
    channel,
    order_type,
    greatest(collected - refunded, 0)::bigint as collected,
    gross::bigint as gross,
    (coalesce(voucher_discount, 0) > 0 or cash_voucher_paid > 0) as used_voucher
from {{ ref('stg_cdp__pos_orders') }} as orders
where member_id is not null
    and voided_at is null
    and business_date <= {{ shared.cdp_as_of_date() }}
    -- A Member the CDP has: an anonymised one too, whose orders still count (ADR-043).
    and exists (
        select from {{ ref('stg_cdp__members') }} as members
        where members.tenant_id = orders.tenant_id and members.member_id = orders.member_id
    )
