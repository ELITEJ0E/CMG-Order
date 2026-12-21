{{ config(materialized='table', indexes=[
    {'columns': ['tenant_id', 'business_date', 'outlet_id', 'joined_through'], 'unique': True},
]) }}

-- Members who joined each day (step 18, HITL 29), by the outlet of their first order and the channel it came through
-- (mart_members), since no source records where a Member joined. Members with no order yet have an empty outlet and
-- channel, so they count in the Tenant's total but in no outlet.
select
    tenant_id::bigint as tenant_id,
    joined_on as business_date,
    coalesce(first_outlet_id, '')::text as outlet_id,
    max(first_outlet_name)::text as outlet_name,
    coalesce(joined_through, '')::text as joined_through,
    count(*)::integer as new_members,
    current_timestamp as refreshed_at
from {{ ref('mart_members') }}
group by tenant_id, joined_on, coalesce(first_outlet_id, ''), coalesce(joined_through, '')
