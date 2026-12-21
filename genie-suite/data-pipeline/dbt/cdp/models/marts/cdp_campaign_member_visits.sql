{{ config(indexes=[
    {'columns': ['tenant_id', 'campaign_id']},
    {'columns': ['tenant_id', 'automation_id']},
]) }}

-- The Visits of each Member a Campaign or an Automation reached, around it (CDP K6b, the Campaign page's Goal Result):
-- the Members it messaged (cdp_campaign_members) and those with an order credited to it, by message or by its Voucher
-- (int_cdp_order_credits). Each of their Visits from 35 days before its first message or credited order to the as-of
-- date, so a goal can compare the weeks before with the days after: the average order, orders per Member a month, a
-- new Member's second order. `credited`: the Visit is credited to it.
with reached as (
    select tenant_id, campaign_id, automation_id, member_id, messaged_on
    from {{ ref('cdp_campaign_members') }}
    union
    select distinct credits.tenant_id, credits.campaign_id, credits.automation_id, credits.member_id, cast(null as date)
    from {{ ref('int_cdp_order_credits') }} as credits
    where credits.member_id is not null
        and not exists (
            select 1
            from {{ ref('cdp_campaign_members') }} as messaged
            where messaged.tenant_id = credits.tenant_id
                and messaged.campaign_id is not distinct from credits.campaign_id
                and messaged.automation_id is not distinct from credits.automation_id
                and messaged.member_id = credits.member_id
        )
),

credited as (
    select tenant_id, campaign_id, automation_id, pos_order_id, business_date
    from {{ ref('int_cdp_order_credits') }}
),

-- Its first day: its first message's, or, for one that sends none, its first credited order's.
started as (
    select tenant_id, campaign_id, automation_id, min(first_day) as started_on
    from (
        select tenant_id, campaign_id, automation_id, messaged_on as first_day from reached where messaged_on is not null
        union all
        select tenant_id, campaign_id, automation_id, business_date from credited
    ) as days
    group by tenant_id, campaign_id, automation_id
)

select
    reached.tenant_id::bigint as tenant_id,
    reached.campaign_id::bigint as campaign_id,
    reached.automation_id::bigint as automation_id,
    reached.member_id::text as member_id,
    members.joined_on::date as joined_on,
    reached.messaged_on::date as messaged_on,
    visits.pos_order_id::text as pos_order_id,
    visits.business_date::date as business_date,
    visits.collected::bigint as collected,
    exists (
        select 1
        from credited
        where credited.tenant_id = visits.tenant_id
            and credited.pos_order_id = visits.pos_order_id
            and credited.campaign_id is not distinct from reached.campaign_id
            and credited.automation_id is not distinct from reached.automation_id
    ) as credited
from reached
inner join started
    on started.tenant_id = reached.tenant_id
    and started.campaign_id is not distinct from reached.campaign_id
    and started.automation_id is not distinct from reached.automation_id
inner join {{ ref('stg_cdp__members') }} as members
    on members.tenant_id = reached.tenant_id and members.member_id = reached.member_id
inner join {{ ref('int_cdp_visits') }} as visits
    on visits.tenant_id = reached.tenant_id
    and visits.member_id = reached.member_id
    and visits.business_date >= started.started_on - 35
