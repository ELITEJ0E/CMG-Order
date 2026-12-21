{{ config(indexes=[
    {'columns': ['tenant_id', 'campaign_id']},
    {'columns': ['tenant_id', 'broadcast_id']},
    {'columns': ['tenant_id', 'automation_id', 'sent_on']},
]) }}

-- Campaign Results (CDP slice 11): one row per Campaign Broadcast (slice 10b, D12) and per Automation run that went
-- out by the as-of date, with what it offered and whom that reached, the orders credited to it (cdp_campaign_orders,
-- by ADR-045's 14 days), what its messages cost on every channel (D7; K3), and whom its push reached (slice 9c, D19). A profile offer (slice 13g, D18) adds whom it reached, its completions and their
-- points. The CDP works out ROI from these columns (D8; 13g, D19); nothing here is a ratio, so a Campaign's Broadcasts sum to the Campaign and an Automation's runs sum by month.
with copies as (
    select tenant_id, offer_issue_id, count(*)::integer as copies
    from {{ ref('stg_cdp__member_vouchers') }}
    group by tenant_id, offer_issue_id
),

reached as (
    select tenant_id, offer_issue_id, count(*)::integer as members
    from {{ ref('stg_cdp__offer_members') }}
    group by tenant_id, offer_issue_id
),

-- Points for a complete profile are earned once per Member, ever (D12): one entry each.
completions as (
    select tenant_id, offer_issue_id, count(*)::integer as completed, sum(points)::bigint as points_given
    from {{ ref('stg_cdp__point_entries') }}
    where kind = 'profile'
        and business_date <= {{ shared.cdp_as_of_date() }}
    group by tenant_id, offer_issue_id
),

-- What each Broadcast's messages cost, on every channel (K3), and whom its push reached (slice 9c, D19).
messages as (
    select
        tenant_id,
        broadcast_id,
        sum(cost) as cost,
        (count(*) filter (where channel = 'push' and status = 'sent'))::integer as push_sent
    from {{ ref('int_cdp_deliveries') }}
    -- As cdp_campaign_deliveries counts them, so the two add up.
    where (happened_at at time zone '{{ shared.business_timezone() }}')::date <= {{ shared.cdp_as_of_date() }}
    group by tenant_id, broadcast_id
),

credited as (
    select
        tenant_id,
        broadcast_id,
        automation_run_id,
        count(*)::integer as orders,
        sum(sales)::bigint as sales,
        sum(voucher_discount)::bigint as voucher_discount,
        sum(cash_voucher_paid)::bigint as cash_voucher_paid,
        sum(food_cost)::bigint as food_cost
    from {{ ref('cdp_campaign_orders') }}
    group by tenant_id, broadcast_id, automation_run_id
)

select
    outreach.tenant_id,
    outreach.campaign_id,
    outreach.broadcast_id,
    outreach.automation_id,
    outreach.automation_run_id,
    outreach.sent_on,
    coalesce(copies.copies, 0) as vouchers_issued,
    coalesce(credited.orders, 0) as orders,
    coalesce(credited.sales, 0) as sales,
    coalesce(credited.voucher_discount, 0) as voucher_discount,
    coalesce(credited.cash_voucher_paid, 0) as cash_voucher_paid,
    -- Null while the Tenant has not set its Food Cost %. Sales are before the Voucher discount (CDP HITL 93), so gross
    -- profit takes it off.
    case when settings.food_cost_percent is not null then coalesce(credited.food_cost, 0) end as food_cost,
    case
        when settings.food_cost_percent is not null
            then coalesce(credited.sales, 0) - coalesce(credited.voucher_discount, 0) - coalesce(credited.food_cost, 0)
    end as gross_profit,
    -- In sen, with fractions of a sen: rounded where it is shown.
    coalesce(messages.cost, 0) as messaging_cost,
    coalesce(messages.push_sent, 0) as push_sent,
    settings.food_cost_percent,
    outreach.offer::text as offer,
    -- A Voucher reaches the Members it gave a copy; a profile offer, those it recorded (D11).
    (case
        when outreach.offer = 'voucher' then coalesce(copies.copies, 0)
        when outreach.offer is not null then coalesce(reached.members, 0)
        else 0
    end)::integer as members_reached,
    coalesce(issues.already_complete, 0)::integer as already_complete,
    coalesce(completions.completed, 0)::integer as completed,
    coalesce(completions.points_given, 0)::bigint as points_given
from {{ ref('int_cdp_outreach') }} as outreach
left join {{ ref('stg_cdp__offer_issues') }} as issues
    on issues.tenant_id = outreach.tenant_id and issues.offer_issue_id = outreach.offer_issue_id
left join copies
    on copies.tenant_id = outreach.tenant_id and copies.offer_issue_id = outreach.offer_issue_id
left join reached
    on reached.tenant_id = outreach.tenant_id and reached.offer_issue_id = outreach.offer_issue_id
left join completions
    on completions.tenant_id = outreach.tenant_id and completions.offer_issue_id = outreach.offer_issue_id
left join credited
    on credited.tenant_id = outreach.tenant_id
    -- An Automation run's SMS-less row has no Broadcast, so the run's ID tells it apart.
    and credited.broadcast_id is not distinct from outreach.broadcast_id
    and credited.automation_run_id is not distinct from outreach.automation_run_id
left join messages
    on messages.tenant_id = outreach.tenant_id and messages.broadcast_id = outreach.broadcast_id
left join {{ ref('stg_cdp__cost_settings') }} as settings
    on settings.tenant_id = outreach.tenant_id
where outreach.sent_on <= {{ shared.cdp_as_of_date() }}
