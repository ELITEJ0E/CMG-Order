{{ config(indexes=[
    {'columns': ['tenant_id', 'campaign_id']},
    {'columns': ['tenant_id', 'automation_id']},
]) }}

-- Each Member a Campaign or an Automation messaged by the as-of date, once (CDP K3; ADR-045): Members Messaged, the
-- Response Rate's denominator. Named by the first message it sent them (its send, channel and day), so a Campaign's
-- Members split by send, by channel or by day add up to the Campaign's.
--
-- `ordered_after`: an order of theirs is credited to it (int_cdp_order_credits), on `first_ordered_on`.
-- `used_voucher`: they used a copy of a Voucher it gave. `opted_out`: they withdrew consent for the channel of its
-- first message to them after that message and within 14 days of its last.
with messaged as (
    select
        deliveries.tenant_id,
        outreach.campaign_id,
        outreach.automation_id,
        deliveries.member_id,
        deliveries.broadcast_id,
        deliveries.channel,
        deliveries.went_out_at,
        row_number() over (
            partition by deliveries.tenant_id, outreach.campaign_id, outreach.automation_id, deliveries.member_id
            order by deliveries.went_out_at, deliveries.broadcast_id
        ) as nth,
        max(deliveries.went_out_at) over (
            partition by deliveries.tenant_id, outreach.campaign_id, outreach.automation_id, deliveries.member_id
        ) as last_went_out_at
    from {{ ref('int_cdp_deliveries') }} as deliveries
    inner join {{ ref('int_cdp_outreach') }} as outreach
        on outreach.tenant_id = deliveries.tenant_id and outreach.broadcast_id = deliveries.broadcast_id
    where deliveries.went_out_at is not null
        and (deliveries.went_out_at at time zone '{{ shared.business_timezone() }}')::date <= {{ shared.cdp_as_of_date() }}
),

ordered as (
    select tenant_id, campaign_id, automation_id, member_id, min(business_date) as first_ordered_on
    from {{ ref('int_cdp_order_credits') }}
    where member_id is not null
    group by tenant_id, campaign_id, automation_id, member_id
),

used as (
    select distinct outreach.tenant_id, outreach.campaign_id, outreach.automation_id, orders.member_id
    from {{ ref('stg_cdp__voucher_uses') }} as uses
    inner join {{ ref('stg_cdp__member_vouchers') }} as copies
        on copies.tenant_id = uses.tenant_id and copies.member_voucher_id = uses.member_voucher_id
    inner join {{ ref('int_cdp_outreach') }} as outreach
        on outreach.tenant_id = copies.tenant_id and outreach.offer_issue_id = copies.offer_issue_id
    inner join {{ ref('stg_cdp__pos_orders') }} as orders
        on orders.tenant_id = uses.tenant_id and orders.pos_order_id = uses.pos_order_id
    where orders.voided_at is null
        and orders.business_date <= {{ shared.cdp_as_of_date() }}
),

first_message as (
    select * from messaged where nth = 1
)

select
    first_message.tenant_id,
    first_message.campaign_id,
    first_message.automation_id,
    first_message.member_id,
    first_message.broadcast_id,
    first_message.channel,
    (first_message.went_out_at at time zone '{{ shared.business_timezone() }}')::date as messaged_on,
    ordered.first_ordered_on is not null as ordered_after,
    ordered.first_ordered_on,
    used.member_id is not null as used_voucher,
    exists (
        select 1
        from {{ ref('stg_cdp__member_consents') }} as consents
        where consents.tenant_id = first_message.tenant_id
            and consents.member_id = first_message.member_id
            and consents.channel = first_message.channel
            and not consents.granted
            and consents.recorded_at > first_message.went_out_at
            and consents.recorded_at <= first_message.last_went_out_at + interval '14 days'
            and (consents.recorded_at at time zone '{{ shared.business_timezone() }}')::date <= {{ shared.cdp_as_of_date() }}
    ) as opted_out
from first_message
left join ordered
    on ordered.tenant_id = first_message.tenant_id
    and ordered.campaign_id is not distinct from first_message.campaign_id
    and ordered.automation_id is not distinct from first_message.automation_id
    and ordered.member_id = first_message.member_id
left join used
    on used.tenant_id = first_message.tenant_id
    and used.campaign_id is not distinct from first_message.campaign_id
    and used.automation_id is not distinct from first_message.automation_id
    and used.member_id = first_message.member_id
