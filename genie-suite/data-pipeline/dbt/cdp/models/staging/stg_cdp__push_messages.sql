-- Each push a Broadcast sent (CDP slice 9c). Test sends are never loaded.
select
    id as push_message_id,
    tenant_id,
    broadcast_id
from {{ cdp_optional_source('push_messages', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['broadcast_id', 'bigint'],
]) }} as messages
