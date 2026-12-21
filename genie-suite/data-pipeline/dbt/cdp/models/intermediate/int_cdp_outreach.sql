-- One row per Campaign Broadcast and per Automation run that went out (CDP slices 11 and 10b): its Offer Issue and
-- its Broadcast, either of which may be missing, and when it went out. One join from issue to outreach, whatever was
-- offered: a Voucher or points for a complete profile (slice 13g, D9). Slice 7's issues and a
-- reward's are neither.
with campaign_broadcasts as (
    select
        broadcasts.tenant_id,
        broadcasts.campaign_id,
        cast(null as bigint) as automation_run_id,
        broadcasts.broadcast_id,
        issues.offer_issue_id,
        issues.offer,
        -- The offer goes first (slice 10, D6); an SMS alone goes when it is sent.
        least(issues.issued_at, broadcasts.sent_at) as went_out_at
    from {{ ref('stg_cdp__broadcasts') }} as broadcasts
    left join {{ ref('stg_cdp__offer_issues') }} as issues
        on issues.tenant_id = broadcasts.tenant_id and issues.offer_issue_id = broadcasts.offer_issue_id
    where broadcasts.campaign_id is not null
),

run_issues as (
    select tenant_id, automation_run_id, offer_issue_id, offer, issued_at
    from {{ ref('stg_cdp__offer_issues') }}
    where automation_run_id is not null
),

run_broadcasts as (
    select tenant_id, automation_run_id, broadcast_id, sent_at
    from {{ ref('stg_cdp__broadcasts') }}
    where automation_run_id is not null
),

automation_runs as (
    select
        coalesce(run_issues.tenant_id, run_broadcasts.tenant_id) as tenant_id,
        cast(null as bigint) as campaign_id,
        coalesce(run_issues.automation_run_id, run_broadcasts.automation_run_id) as automation_run_id,
        run_broadcasts.broadcast_id,
        run_issues.offer_issue_id,
        run_issues.offer,
        least(run_issues.issued_at, run_broadcasts.sent_at) as went_out_at
    from run_issues
    full outer join run_broadcasts
        on run_broadcasts.tenant_id = run_issues.tenant_id
        and run_broadcasts.automation_run_id = run_issues.automation_run_id
),

outreach as (
    select * from campaign_broadcasts
    union all
    select * from automation_runs
)

select
    outreach.tenant_id,
    outreach.campaign_id,
    outreach.broadcast_id,
    runs.automation_id,
    outreach.automation_run_id,
    outreach.offer_issue_id,
    -- voucher or profile; null when it offered nothing.
    outreach.offer,
    -- Which of an order's outreach went out last, which gets it (ADR-034, point 5).
    outreach.went_out_at,
    (outreach.went_out_at at time zone '{{ shared.business_timezone() }}')::date as sent_on
from outreach
left join {{ ref('stg_cdp__automation_runs') }} as runs
    on runs.tenant_id = outreach.tenant_id and runs.automation_run_id = outreach.automation_run_id
-- A scheduled, cancelled or failed Broadcast that issued nothing has not gone out.
where outreach.went_out_at is not null
