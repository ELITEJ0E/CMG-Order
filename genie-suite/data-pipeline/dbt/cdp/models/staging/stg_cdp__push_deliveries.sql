-- Each Delivery of a Broadcast's push to a Member (CDP slice 9c, D10; K3): sent when a provider accepted it on any of
-- their phones. No provider reports delivery, and a push costs nothing.
select
    id as delivery_id,
    tenant_id,
    push_message_id,
    member_id,
    status,
    skip_reason,
    -- An SMS went in its place (D11).
    fallback_sms,
    queued_at,
    sent_at
from {{ cdp_optional_source('push_deliveries', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['push_message_id', 'bigint'],
    ['member_id', 'text'],
    ['status', 'text'],
    ['skip_reason', 'text'],
    ['fallback_sms', 'boolean'],
    ['queued_at', 'timestamptz'],
    ['sent_at', 'timestamptz'],
]) }} as deliveries
