-- The days a Member used the mobile app or the mini program (CDP HITL 14, group D2): each once a day per client, on
-- the business day the CDP wrote it. Empty until the first row reaches raw_cdp (cdp_optional_source).
select
    id as app_day_id,
    tenant_id,
    member_id,
    client,
    used_on as business_date,
    recorded_at
from {{ cdp_optional_source('member_app_days', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['member_id', 'text'],
    ['client', 'text'],
    ['used_on', 'date'],
    ['recorded_at', 'timestamptz'],
]) }} as days
