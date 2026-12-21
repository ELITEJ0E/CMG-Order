{{ config(indexes=[
    {'columns': ['tenant_id', 'campaign_id']},
    {'columns': ['tenant_id', 'automation_id']},
]) }}

-- What became of each Campaign Broadcast's and Automation run's messages, by day and channel (CDP K3): how many
-- Deliveries went each way (sent, delivered, failed, skipped, still queued or sending), why, and what they cost, in
-- sen with fractions of a sen. Up to the as-of date. Sums only: a Campaign's sends add up to the Campaign.
select
    deliveries.tenant_id,
    outreach.campaign_id,
    deliveries.broadcast_id,
    outreach.automation_id,
    outreach.automation_run_id,
    (deliveries.happened_at at time zone '{{ shared.business_timezone() }}')::date as day,
    deliveries.channel,
    deliveries.status,
    deliveries.reason,
    count(*)::integer as deliveries,
    sum(deliveries.cost) as cost
from {{ ref('int_cdp_deliveries') }} as deliveries
inner join {{ ref('int_cdp_outreach') }} as outreach
    on outreach.tenant_id = deliveries.tenant_id and outreach.broadcast_id = deliveries.broadcast_id
where (deliveries.happened_at at time zone '{{ shared.business_timezone() }}')::date <= {{ shared.cdp_as_of_date() }}
group by 1, 2, 3, 4, 5, 6, 7, 8, 9
