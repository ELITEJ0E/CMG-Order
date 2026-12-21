-- Each day's points earned across the Order Channels, and its points spent as cash and on Rewards' Vouchers, are
-- cdp_points_daily's earned and spent (CDP v1.1 gaps W10): Loyalty Performance's figure pages split the one into the
-- others, so a kind of entry left out of one would show as rows that do not add up to the figure.
select coalesce(days.tenant_id, channels.tenant_id) as tenant_id, coalesce(days.business_date, channels.business_date) as business_date
from {{ ref('cdp_points_daily') }} as days
full join (
    select tenant_id, business_date, sum(points_earned) as earned, sum(points_spent_cash + points_spent_voucher) as spent
    from {{ ref('cdp_points_channels_daily') }}
    group by tenant_id, business_date
) as channels
    on channels.tenant_id = days.tenant_id
    and channels.business_date = days.business_date
where coalesce(days.points_earned, 0) <> coalesce(channels.earned, 0)
    or coalesce(days.points_spent, 0) <> coalesce(channels.spent, 0)
