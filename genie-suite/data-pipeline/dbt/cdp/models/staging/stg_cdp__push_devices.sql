-- Each phone the mobile app registered for a Member (CDP slice 9c, D7), without its token. Active means no provider
-- refused it, the Member did not sign out on it, and the app sent it within 60 days as of the weekly check (D20).
select
    id as device_id,
    tenant_id,
    member_id,
    platform,
    provider,
    inactive_at is null as active
from {{ cdp_optional_source('push_devices', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['member_id', 'text'],
    ['platform', 'text'],
    ['provider', 'text'],
    ['inactive_at', 'timestamptz'],
]) }} as devices
