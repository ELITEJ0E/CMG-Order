-- Each SMS message a Broadcast sent (CDP slice 11). Test sends are never loaded.
select
    id as sms_message_id,
    tenant_id,
    broadcast_id
from {{ cdp_optional_source('sms_messages', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['broadcast_id', 'bigint'],
]) }} as messages
