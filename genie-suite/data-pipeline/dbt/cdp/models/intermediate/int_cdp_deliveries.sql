-- Every Delivery of a Broadcast's message to a Member, on each channel (CDP K3; ADR-046): what became of it, why, and
-- what it cost. A test is no Broadcast's and is not here.
--
-- `went_out_at` is when the message reached the Member: an SMS or a WhatsApp sent or delivered, a push sent; null for
-- one queued, failed or skipped. `reason` says why one failed or was skipped: a WhatsApp's failure reason, `other`
-- for an SMS's or a push's, and the skip reason (no_consent, capped, no_device, no_mobile_app, cancelled).
-- `happened_at` dates every Delivery, sent or not.
--
-- Cost in sen, with fractions of a sen: an SMS's parts times its rate once a gateway took it, whatever became of it
-- after (slice 11, D7); a WhatsApp's rate once delivered, as Meta bills; a push nothing.
with sms as (
    select
        deliveries.tenant_id,
        messages.broadcast_id,
        'sms'::text as channel,
        deliveries.delivery_id,
        deliveries.member_id,
        deliveries.status,
        case when deliveries.status = 'failed' then 'other' when deliveries.status = 'skipped' then deliveries.skip_reason end as reason,
        case when deliveries.status in ('sent', 'delivered') then deliveries.sent_at end as went_out_at,
        coalesce(deliveries.sent_at, deliveries.queued_at) as happened_at,
        coalesce(deliveries.parts * deliveries.rate, 0) as cost
    from {{ ref('stg_cdp__sms_messages') }} as messages
    inner join {{ ref('stg_cdp__sms_deliveries') }} as deliveries
        on deliveries.tenant_id = messages.tenant_id and deliveries.sms_message_id = messages.sms_message_id
),

whatsapp as (
    select
        deliveries.tenant_id,
        messages.broadcast_id,
        'whatsapp'::text as channel,
        deliveries.delivery_id,
        deliveries.member_id,
        deliveries.status,
        case
            when deliveries.status = 'failed' then coalesce(deliveries.failure_reason, 'other')
            when deliveries.status = 'skipped' then deliveries.skip_reason
        end as reason,
        case when deliveries.status in ('sent', 'delivered') then deliveries.sent_at end as went_out_at,
        coalesce(deliveries.sent_at, deliveries.queued_at) as happened_at,
        case when deliveries.status = 'delivered' then coalesce(deliveries.rate, 0) else 0 end as cost
    from {{ ref('stg_cdp__whatsapp_messages') }} as messages
    inner join {{ ref('stg_cdp__whatsapp_deliveries') }} as deliveries
        on deliveries.tenant_id = messages.tenant_id and deliveries.whatsapp_message_id = messages.whatsapp_message_id
),

push as (
    select
        deliveries.tenant_id,
        messages.broadcast_id,
        'push'::text as channel,
        deliveries.delivery_id,
        deliveries.member_id,
        deliveries.status,
        case when deliveries.status = 'failed' then 'other' when deliveries.status = 'skipped' then deliveries.skip_reason end as reason,
        case when deliveries.status = 'sent' then deliveries.sent_at end as went_out_at,
        coalesce(deliveries.sent_at, deliveries.queued_at) as happened_at,
        0::numeric as cost
    from {{ ref('stg_cdp__push_messages') }} as messages
    inner join {{ ref('stg_cdp__push_deliveries') }} as deliveries
        on deliveries.tenant_id = messages.tenant_id and deliveries.push_message_id = messages.push_message_id
)

select * from sms
union all
select * from whatsapp
union all
select * from push
