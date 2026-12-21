-- Each Broadcast's WhatsApp message (CDP K2b, K3): a test is no Broadcast's and is not loaded.
select
    id as whatsapp_message_id,
    tenant_id,
    broadcast_id
from {{ cdp_optional_source('whatsapp_messages', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['broadcast_id', 'bigint'],
]) }} as messages
