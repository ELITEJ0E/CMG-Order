{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date']},
]) }}

-- Stage Moves: Members entering a Lifecycle Stage per Tenant and day, by the stage they left (CDP slice 12), up to the
-- as-of date. from_stage is null on joining, the first period of a Member.
with moves as (
    select
        tenant_id,
        started_on as business_date,
        lag(stage) over (partition by tenant_id, member_id order by started_on) as from_stage,
        stage as to_stage
    from {{ ref('cdp_member_stages') }}
)

select
    tenant_id::bigint as tenant_id,
    business_date::date as business_date,
    from_stage::text as from_stage,
    to_stage::text as to_stage,
    count(*)::integer as members
from moves
group by tenant_id, business_date, from_stage, to_stage
