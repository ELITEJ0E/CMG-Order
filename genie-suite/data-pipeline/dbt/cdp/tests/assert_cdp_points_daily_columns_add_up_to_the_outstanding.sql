-- Each day's points earned, less spent and expired, plus adjusted, is the change in outstanding (slice 12): every kind
-- of ledger entry is in one column, so a new kind (as slice 13g's profile was) cannot go uncounted.
select tenant_id, business_date
from (
    select
        *,
        points_outstanding - coalesce(
            lag(points_outstanding) over (partition by tenant_id order by business_date), 0
        ) as change
    from {{ ref('cdp_points_daily') }}
) as days
where points_earned - points_spent - points_expired + points_adjusted <> change
