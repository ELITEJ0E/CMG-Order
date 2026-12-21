-- Each Member's own rhythm as of their last Visit: the number of days they visited and their Usual Gap, from
-- int_cdp_visit_days, so today's gap and the stage history's past gaps are one rule. The CDP's Customer API keeps the
-- same rule in App\Customer\Moments\Rhythm, and `rhythms:check` compares the two.
select
    tenant_id,
    member_id,
    days_visited,
    usual_gap_days
from {{ ref('int_cdp_visit_days') }}
where next_visit_on is null
