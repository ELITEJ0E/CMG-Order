-- On the as-of date, the Members in each stage are the profiles in it, for every Tenant with an order (slice 12).
with profiles as (
    select profile.tenant_id, profile.lifecycle_stage as stage, count(*) as members
    from {{ ref('cdp_member_profile') }} as profile
    inner join {{ ref('cdp_tenant_history') }} as history on history.tenant_id = profile.tenant_id
    where profile.joined_on <= (select as_of_date from {{ ref('cdp_refresh') }})
        or profile.first_visit_on is not null
    group by profile.tenant_id, profile.lifecycle_stage
),

as_of_day as (
    select tenant_id, stage, members
    from {{ ref('cdp_lifecycle_daily') }}
    where business_date = (select as_of_date from {{ ref('cdp_refresh') }})
)

select as_of_day.tenant_id, as_of_day.stage, as_of_day.members, profiles.members as profiles
from as_of_day
full join profiles on profiles.tenant_id = as_of_day.tenant_id and profiles.stage = as_of_day.stage
where coalesce(as_of_day.members, 0) <> coalesce(profiles.members, 0)
