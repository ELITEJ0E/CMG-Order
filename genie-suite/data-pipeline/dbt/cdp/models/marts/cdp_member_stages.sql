{{ config(indexes=[
    {'columns': ['tenant_id', 'member_id', 'started_on'], 'unique': True},
    {'columns': ['tenant_id', 'started_on']},
]) }}

-- Each Member's Lifecycle Stages over time, up to the as-of date: one row per period in a stage (CDP slice 12, D6).
-- The periods are cdp_member_stage_spans, merged: each day visited starts up to four spans, Active, Lapsing, At risk
-- and Dormant, cut short by the next Visit, and never visited runs from joining to the first Visit (that model has
-- the rule). A period's ended_on is its last day, null while it lasts.
with periods as (
    select tenant_id, member_id, stage, started_on, ended_on
    from {{ ref('cdp_member_stage_spans') }}
),

-- A Visit while Active continues the same stay in Active: consecutive periods in one stage are one period.
numbered as (
    select
        *,
        count(*) filter (where starts_stay) over (
            partition by tenant_id, member_id order by started_on
        ) as stay
    from (
        select
            *,
            stage is distinct from lag(stage) over (partition by tenant_id, member_id order by started_on) as starts_stay
        from periods
    ) as marked
)

select
    tenant_id::bigint as tenant_id,
    member_id::text as member_id,
    stage::text as stage,
    min(started_on)::date as started_on,
    (case
        when bool_or(ended_on is null) or max(ended_on) >= {{ shared.cdp_as_of_date() }} then null
        else max(ended_on)
    end)::date as ended_on
from numbered
group by tenant_id, member_id, stay, stage
