-- Every Member in the points marts has a profile row, in their own Tenant (slice 8a2).
select points.tenant_id, points.member_id
from (
    select tenant_id, member_id from {{ ref('cdp_member_points_daily') }}
    union
    select tenant_id, member_id from {{ ref('cdp_member_points_expiring') }}
) as points
left join {{ ref('cdp_member_profile') }} as profile
    on profile.tenant_id = points.tenant_id and profile.member_id = points.member_id
where profile.member_id is null
