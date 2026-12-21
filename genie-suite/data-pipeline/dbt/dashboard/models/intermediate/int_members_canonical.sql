with customer_sources as (
    select
        customers.customer_key as source_key,
        customers.customer_key,
        cast(null as text) as loyalty_member_key,
        customers.tenant_id,
        customers.data_source_id,
        customers.ingested_at,
        customers.normalized_phone,
        customers.joined_at::timestamptz as joined_at
    from {{ ref('dim_customers') }} as customers
),

loyalty_sources as (
    select
        members.member_key as source_key,
        cast(null as text) as customer_key,
        members.member_key as loyalty_member_key,
        members.tenant_id,
        members.data_source_id,
        members.ingested_at,
        members.normalized_contact_no as normalized_phone,
        members.enrolled_at as joined_at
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

canonical_mapping as (
    select
        sources.source_key,
        sources.customer_key,
        sources.loyalty_member_key,
        sources.tenant_id,
        sources.data_source_id,
        sources.ingested_at,
        sources.normalized_phone,
        sources.joined_at,
        coalesce(
            phone_winners.member_key,
            sources.source_key
        ) as member_key
    from all_sources as sources
    left join phone_winners
        on phone_winners.tenant_id = sources.tenant_id
        and phone_winners.normalized_phone = sources.normalized_phone
        and sources.normalized_phone is not null
),

member_joined_at as (
    select
        mapping.member_key,
        min(mapping.joined_at) as joined_at
    from canonical_mapping as mapping
    group by mapping.member_key
),

ranked_members as (
    select
        mapping.member_key,
        mapping.tenant_id,
        mapping.data_source_id,
        mapping.normalized_phone,
        mapping.customer_key,
        mapping.loyalty_member_key,
        mapping.ingested_at,
        row_number() over (
            partition by mapping.member_key
            order by mapping.ingested_at desc, mapping.data_source_id asc
        ) as member_rank
    from canonical_mapping as mapping
)

select
    ranked_members.member_key,
    ranked_members.tenant_id,
    ranked_members.data_source_id,
    ranked_members.normalized_phone,
    ranked_members.customer_key,
    ranked_members.loyalty_member_key,
    ranked_members.ingested_at,
    member_joined_at.joined_at
from ranked_members
inner join member_joined_at
    on member_joined_at.member_key = ranked_members.member_key
where ranked_members.member_rank = 1
