-- On the as-of date, the spans covering it, by stage, are the Members cdp_lifecycle_daily counts in each stage, for
-- every Tenant with an order, so the unmerged spans and the merged stages cannot drift (CDP v1.1 gaps W20a).
with spans as (
    select spans.tenant_id, spans.stage, count(*) as members
    from {{ ref('cdp_member_stage_spans') }} as spans
    inner join {{ ref('cdp_tenant_history') }} as history on history.tenant_id = spans.tenant_id
    where spans.started_on <= (select as_of_date from {{ ref('cdp_refresh') }})
        and (spans.ended_on is null or spans.ended_on >= (select as_of_date from {{ ref('cdp_refresh') }}))
    group by spans.tenant_id, spans.stage
),

as_of_day as (
    select tenant_id, stage, members
    from {{ ref('cdp_lifecycle_daily') }}
    where business_date = (select as_of_date from {{ ref('cdp_refresh') }})
)

select
    coalesce(as_of_day.tenant_id, spans.tenant_id) as tenant_id,
    coalesce(as_of_day.stage, spans.stage) as stage,
    as_of_day.members,
    spans.members as spans
from as_of_day
full join spans on spans.tenant_id = as_of_day.tenant_id and spans.stage = as_of_day.stage
where coalesce(as_of_day.members, 0) <> coalesce(spans.members, 0)
