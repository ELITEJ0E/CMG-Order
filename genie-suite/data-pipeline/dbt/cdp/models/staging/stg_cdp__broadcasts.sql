-- Each Broadcast, and the Campaign or Automation run it belongs to (CDP slices 11 and 10b). A Campaign's Broadcast
-- links the Offer Issue it made (slice 13g); a scheduled one has neither that nor a sent_at yet, and one whose
-- Campaign offers nothing has no issue.
select
    id as broadcast_id,
    tenant_id,
    campaign_id,
    automation_run_id,
    offer_issue_id,
    sent_at
from {{ cdp_optional_source('broadcasts', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['campaign_id', 'bigint'],
    ['automation_run_id', 'bigint'],
    ['offer_issue_id', 'bigint'],
    ['sent_at', 'timestamptz'],
]) }} as broadcasts
