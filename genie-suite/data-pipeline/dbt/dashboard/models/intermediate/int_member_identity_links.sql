-- A table, not ephemeral, analyzed at each build: about twenty models join orders to it by phone. As a CTE its rows
-- were guessed at 3 (the member_rank = 1 filter), so with fct_orders indexed by (tenant_id, business_date) the planner
-- merge-joined on tenant_id alone and ran the phone match for every order against every link of its Tenant
-- (mart_daily_member_overview: 3 s -> cancelled at 11 min on a shared pool). Real statistics give a hash join.
{{ config(materialized='table', post_hook='analyze {{ this }}') }}

with customer_sources as (
    select
        customers.customer_key as source_key,
        customers.data_source_id,
        customers.source_customer_id,
        customers.tenant_id,
        customers.ingested_at,
        customers.normalized_phone
    from {{ ref('dim_customers') }} as customers
    where customers.source_customer_id not in ('0', '0.0')
),

loyalty_sources as (
    select
        members.member_key as source_key,
        members.data_source_id,
        cast(null as text) as source_customer_id,
        members.tenant_id,
        members.ingested_at,
        members.normalized_contact_no as normalized_phone
    from {{ ref('dim_loyalty_members') }} as members
),

all_sources as (
    select * from customer_sources
    union all
    select * from loyalty_sources
),

phone_winners as (
    select distinct on (sources.tenant_id, sources.normalized_phone)
        sources.tenant_id,
        sources.normalized_phone,
        sources.source_key as member_key
    from all_sources as sources
    where sources.normalized_phone is not null
    order by
        sources.tenant_id,
        sources.normalized_phone,
        sources.ingested_at desc,
        sources.data_source_id asc
),

source_fk_links as (
    select
        customers.data_source_id,
        customers.source_customer_id,
        cast(null as bigint) as tenant_id,
        cast(null as text) as normalized_phone,
        coalesce(
            phone_winners.member_key,
            customers.customer_key
        ) as member_key,
        'source_fk' as link_type
    from {{ ref('dim_customers') }} as customers
    left join phone_winners
        on phone_winners.tenant_id = customers.tenant_id
        and phone_winners.normalized_phone = customers.normalized_phone
        and customers.normalized_phone is not null
    where customers.source_customer_id not in ('0', '0.0')
),

phone_links as (
    select
        cast(null as bigint) as data_source_id,
        cast(null as text) as source_customer_id,
        members.tenant_id,
        members.normalized_phone,
        members.member_key,
        'phone' as link_type
    from {{ ref('int_members_canonical') }} as members
    where members.normalized_phone is not null
)

select * from source_fk_links
union all
select * from phone_links
