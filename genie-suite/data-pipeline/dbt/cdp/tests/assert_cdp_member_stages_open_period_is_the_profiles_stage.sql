-- Each Member who joined or visited by the as-of date has exactly one open stage period, and it is the profile's
-- Lifecycle Stage, so the stage history and today's stage cannot drift (slice 12, D6).
with open_periods as (
    select tenant_id, member_id, count(*) as periods, min(stage) as stage
    from {{ ref('cdp_member_stages') }}
    where ended_on is null
    group by tenant_id, member_id
)

select profile.tenant_id, profile.member_id, profile.lifecycle_stage, open_periods.stage, open_periods.periods
from {{ ref('cdp_member_profile') }} as profile
left join open_periods
    on open_periods.tenant_id = profile.tenant_id and open_periods.member_id = profile.member_id
where (profile.joined_on <= (select as_of_date from {{ ref('cdp_refresh') }}) or profile.first_visit_on is not null)
    and (open_periods.periods is distinct from 1 or open_periods.stage is distinct from profile.lifecycle_stage)
