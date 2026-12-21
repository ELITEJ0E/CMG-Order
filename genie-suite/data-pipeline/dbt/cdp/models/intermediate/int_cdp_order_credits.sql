-- Each Member order credited to one outreach (ADR-045), up to the as-of date: to the latest marketing message its
-- Member was sent in the 14 days before it, on any channel, a Campaign's or an Automation's, Voucher or not
-- (`credited_by` message). An order with no message in its window falls back to Direct Attribution (ADR-034): to the
-- outreach whose Voucher copy it used, the one that went out last (`credited_by` voucher). A voided order is no one's.
--
-- `used_voucher`: the order used a copy of a Voucher the credited Campaign, or Automation run, gave (Used the Voucher,
-- the funnel's last step).
with orders as (
    select tenant_id, pos_order_id, member_id, completed_at, business_date
    from {{ ref('stg_cdp__pos_orders') }}
    where voided_at is null
        and business_date <= {{ shared.cdp_as_of_date() }}
),

messages as (
    select
        deliveries.tenant_id,
        deliveries.member_id,
        deliveries.channel,
        deliveries.went_out_at,
        outreach.campaign_id,
        outreach.broadcast_id,
        outreach.automation_id,
        outreach.automation_run_id
    from {{ ref('int_cdp_deliveries') }} as deliveries
    inner join {{ ref('int_cdp_outreach') }} as outreach
        on outreach.tenant_id = deliveries.tenant_id and outreach.broadcast_id = deliveries.broadcast_id
    where deliveries.went_out_at is not null
),

by_message as (
    select
        orders.tenant_id,
        orders.pos_order_id,
        messages.campaign_id,
        messages.broadcast_id,
        messages.automation_id,
        messages.automation_run_id,
        messages.channel,
        row_number() over (
            partition by orders.tenant_id, orders.pos_order_id
            order by messages.went_out_at desc, messages.broadcast_id desc
        ) as latest
    from orders
    inner join messages
        on messages.tenant_id = orders.tenant_id
        and messages.member_id = orders.member_id
        and messages.went_out_at < orders.completed_at
        and messages.went_out_at >= orders.completed_at - interval '{{ var("cdp_credit_days", 14) }} days'
),

-- Each order's use of a Voucher copy, with the outreach that gave it.
uses as (
    select
        uses.tenant_id,
        uses.pos_order_id,
        outreach.campaign_id,
        outreach.broadcast_id,
        outreach.automation_id,
        outreach.automation_run_id,
        outreach.offer_issue_id,
        outreach.went_out_at
    from {{ ref('stg_cdp__voucher_uses') }} as uses
    inner join {{ ref('stg_cdp__member_vouchers') }} as copies
        on copies.tenant_id = uses.tenant_id and copies.member_voucher_id = uses.member_voucher_id
    inner join {{ ref('int_cdp_outreach') }} as outreach
        on outreach.tenant_id = copies.tenant_id and outreach.offer_issue_id = copies.offer_issue_id
),

by_voucher as (
    select
        uses.*,
        row_number() over (
            partition by uses.tenant_id, uses.pos_order_id
            order by uses.went_out_at desc, uses.offer_issue_id desc
        ) as latest
    from uses
),

credits as (
    select tenant_id, pos_order_id, campaign_id, broadcast_id, automation_id, automation_run_id, channel,
        'message'::text as credited_by
    from by_message
    where latest = 1

    union all

    select by_voucher.tenant_id, by_voucher.pos_order_id, by_voucher.campaign_id, by_voucher.broadcast_id,
        by_voucher.automation_id, by_voucher.automation_run_id, null::text as channel, 'voucher'::text as credited_by
    from by_voucher
    left join by_message
        on by_message.tenant_id = by_voucher.tenant_id and by_message.pos_order_id = by_voucher.pos_order_id
    where by_voucher.latest = 1
        and by_message.pos_order_id is null
)

select
    credits.tenant_id,
    credits.campaign_id,
    credits.broadcast_id,
    credits.automation_id,
    credits.automation_run_id,
    credits.pos_order_id,
    orders.member_id,
    orders.business_date,
    credits.credited_by,
    -- The crediting message's channel; null for Direct Attribution.
    credits.channel,
    exists (
        select 1
        from uses
        where uses.tenant_id = credits.tenant_id
            and uses.pos_order_id = credits.pos_order_id
            and (uses.campaign_id = credits.campaign_id or uses.automation_run_id = credits.automation_run_id)
    ) as used_voucher
from credits
inner join orders
    on orders.tenant_id = credits.tenant_id and orders.pos_order_id = credits.pos_order_id
