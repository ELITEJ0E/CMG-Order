-- Each Tenant's points outstanding on its latest day is what its Members' profiles hold (slice 12).
with latest as (
    select distinct on (tenant_id) tenant_id, points_outstanding
    from {{ ref('cdp_points_daily') }}
    order by tenant_id, business_date desc
),

balances as (
    select tenant_id, sum(points_balance) as points
    from {{ ref('cdp_member_profile') }}
    group by tenant_id
)

select coalesce(latest.tenant_id, balances.tenant_id) as tenant_id, latest.points_outstanding, balances.points
from latest
full join balances on balances.tenant_id = latest.tenant_id
where coalesce(latest.points_outstanding, 0) <> coalesce(balances.points, 0)
