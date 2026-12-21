{{ config(materialized='table', indexes=[
    {'columns': ['tenant_id', 'member_key'], 'unique': True},
    {'columns': ['tenant_id', 'joined_on']},
]) }}

-- One row per Member (step 18, HITL 29): the day they joined and what their first order says about where and how they
-- joined, since no source records it. `first_outlet_id` is the outlet of their first order (New Members by outlet);
-- `joined_through` is its channel (Active, New and Retained Members by Joined Through). Both are null until the Member
-- orders.
with first_orders as (
    select distinct on (tenant_id, member_key)
        tenant_id,
        member_key,
        business_date,
        outlet_id,
        outlet_name,
        channel_display
    from {{ ref('int_member_orders') }}
    order by tenant_id, member_key, business_date, ordered_at, order_key
)

select
    members.tenant_id,
    members.member_key,
    members.joined_at::date as joined_on,
    first_orders.business_date as first_order_on,
    first_orders.outlet_id as first_outlet_id,
    first_orders.outlet_name as first_outlet_name,
    first_orders.channel_display as joined_through,
    current_timestamp as refreshed_at
from {{ ref('dim_members') }} as members
left join first_orders
    on first_orders.tenant_id = members.tenant_id
    and first_orders.member_key = members.member_key
where members.joined_at is not null
