-- Each Offer Issue (CDP slice 13g, D9: was the Voucher Issue): what a Campaign's Broadcast or an Automation run
-- offered (`voucher` or `profile`) and on what terms, and the Automation run that gave it, from its
-- issue_key: `automation-run:40`. A Campaign's Broadcast links its issue itself (slice 10b); slice 7's issues to a
-- Segment have no key, and a reward's (`reward:7`, slice 13d) is no outreach's. Empty until the first issue reaches
-- raw_cdp (cdp_optional_source).
select
    id as offer_issue_id,
    tenant_id,
    offer,
    issue_key,
    case
        when split_part(issue_key, ':', 1) = 'automation-run' then split_part(issue_key, ':', 2)::bigint
    end as automation_run_id,
    -- A profile offer's terms (D10): its points and its days.
    points,
    starts_on,
    ends_on,
    -- A profile offer's Members whose profile was complete when it went out, left out of it (D11).
    coalesce(already_complete, 0) as already_complete,
    issued_at
from {{ cdp_optional_source('offer_issues', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['offer', 'text'],
    ['issue_key', 'text'],
    ['points', 'integer'],
    ['starts_on', 'date'],
    ['ends_on', 'date'],
    ['already_complete', 'integer'],
    ['issued_at', 'timestamptz'],
]) }} as issues
