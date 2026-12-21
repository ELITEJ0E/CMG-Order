{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date', 'stage'], 'unique': True},
]) }}

-- Members in each Lifecycle Stage at the end of each day, from the Tenant's first POS Order to the as-of date (CDP
-- slice 12, D6, D12), with every stage on every day, 0 included. Counted from cdp_member_stages as Members entering
-- and leaving each stage, so it costs a row per period, not per Member per day.
with changes as (
    select tenant_id, started_on as business_date, stage, 1 as change
    from {{ ref('cdp_member_stages') }}
    union all
    select tenant_id, ended_on + 1, stage, -1
    from {{ ref('cdp_member_stages') }}
    where ended_on is not null
),

-- Changes before the first order count on its day, so the first day starts with the Members who joined before it.
daily_changes as (
    select
        changes.tenant_id,
        greatest(changes.business_date, history.first_order_on) as business_date,
        changes.stage,
        sum(changes.change) as change
    from changes
    inner join {{ ref('cdp_tenant_history') }} as history
        on history.tenant_id = changes.tenant_id
    group by changes.tenant_id, greatest(changes.business_date, history.first_order_on), changes.stage
),

days as (
    select history.tenant_id, day::date as business_date, stages.stage
    from {{ ref('cdp_tenant_history') }} as history
    cross join generate_series(history.first_order_on, {{ shared.cdp_as_of_date() }}, interval '1 day') as day
    cross join (values ('never_visited'), ('active'), ('lapsing'), ('at_risk'), ('dormant')) as stages (stage)
)

select
    days.tenant_id::bigint as tenant_id,
    days.business_date::date as business_date,
    days.stage::text as stage,
    (sum(coalesce(daily_changes.change, 0)) over (
        partition by days.tenant_id, days.stage order by days.business_date
    ))::integer as members
from days
left join daily_changes
    on daily_changes.tenant_id = days.tenant_id
    and daily_changes.business_date = days.business_date
    and daily_changes.stage = days.stage
