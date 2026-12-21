-- Every Member with a day of Visits has a profile row, in their own Tenant (slice 8a).
select daily.tenant_id, daily.member_id
from {{ ref('cdp_member_daily') }} as daily
left join {{ ref('cdp_member_profile') }} as profile
    on profile.tenant_id = daily.tenant_id and profile.member_id = daily.member_id
where profile.member_id is null
