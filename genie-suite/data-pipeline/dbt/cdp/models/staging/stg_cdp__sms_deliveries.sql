-- Each Delivery of a Broadcast's SMS to a Member (CDP slice 11, D7; K3): what became of it, when it was queued and
-- sent, and what it cost: its parts and its rate in sen per part, set when a gateway takes it. A skipped Delivery has
-- neither, and says why.
select
    id as delivery_id,
    tenant_id,
    sms_message_id,
    member_id,
    status,
    skip_reason,
    parts,
    rate,
    queued_at,
    sent_at
from {{ cdp_optional_source('sms_deliveries', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['sms_message_id', 'bigint'],
    ['member_id', 'text'],
    ['status', 'text'],
    ['skip_reason', 'text'],
    ['parts', 'integer'],
    ['rate', 'numeric'],
    ['queued_at', 'timestamptz'],
    ['sent_at', 'timestamptz'],
]) }} as deliveries
