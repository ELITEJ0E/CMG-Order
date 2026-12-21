-- Each Delivery of a Broadcast's WhatsApp to a Member (CDP K2b, K3): what became of it, why it failed
-- (marketing_limit, not_on_whatsapp, wrong_number, other) or was skipped, and its rate in sen, which Meta bills once
-- it is delivered.
select
    id as delivery_id,
    tenant_id,
    whatsapp_message_id,
    member_id,
    status,
    skip_reason,
    failure_reason,
    rate,
    queued_at,
    sent_at
from {{ cdp_optional_source('whatsapp_deliveries', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['whatsapp_message_id', 'bigint'],
    ['member_id', 'text'],
    ['status', 'text'],
    ['skip_reason', 'text'],
    ['failure_reason', 'text'],
    ['rate', 'numeric'],
    ['queued_at', 'timestamptz'],
    ['sent_at', 'timestamptz'],
]) }} as deliveries
