{{ config(indexes=[
    {'columns': ['tenant_id', 'joined_month', 'months_after'], 'unique': True},
]) }}

-- Join cohorts (CDP slice 12): the Members who joined in each calendar month, and how many of them visited in each of
-- the 12 months after it (months_after 0 is the month they joined), up to the as-of date's month, which may be partly
-- over. A Visit before joining does not count.
with cohort_members as (
    select tenant_id, member_id, date_trunc('month', joined_on)::date as joined_month
    from {{ ref('stg_cdp__members') }}
    where joined_on <= {{ shared.cdp_as_of_date() }}
),

sizes as (
    select tenant_id, joined_month, count(*) as members
    from cohort_members
    group by tenant_id, joined_month
),

months as (
    select sizes.tenant_id, sizes.joined_month, sizes.members, months_after
    from sizes
    cross join generate_series(0, 12) as months_after
    where sizes.joined_month + make_interval(months => months_after) <= {{ shared.cdp_as_of_date() }}
),

visit_months as (
    select distinct tenant_id, member_id, date_trunc('month', business_date)::date as visited_month
    from {{ ref('int_cdp_visits') }}
),

visited as (
    select
        cohort_members.tenant_id,
        cohort_members.joined_month,
        (
            extract(year from age(visit_months.visited_month, cohort_members.joined_month)) * 12
            + extract(month from age(visit_months.visited_month, cohort_members.joined_month))
        )::integer as months_after,
        count(*) as visited
    from cohort_members
    inner join visit_months
        on visit_months.tenant_id = cohort_members.tenant_id
        and visit_months.member_id = cohort_members.member_id
        and visit_months.visited_month >= cohort_members.joined_month
    group by 1, 2, 3
)

select
    months.tenant_id::bigint as tenant_id,
    months.joined_month::date as joined_month,
    months.months_after::smallint as months_after,
    months.members::integer as members,
    coalesce(visited.visited, 0)::integer as visited
from months
left join visited
    on visited.tenant_id = months.tenant_id
    and visited.joined_month = months.joined_month
    and visited.months_after = months.months_after
