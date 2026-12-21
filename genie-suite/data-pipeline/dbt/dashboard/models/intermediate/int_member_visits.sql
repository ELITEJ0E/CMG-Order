{{
    config(
        materialized='incremental',
        unique_key=['tenant_id', 'member_key', 'visit_date'],
        incremental_strategy='merge'
    )
}}

with order_members as (
    select
        orders.tenant_id,
        orders.data_source_id,
        orders.business_date,
        orders.ingested_at,
        coalesce(fk_links.member_key, phone_links.member_key) as member_key
    from {{ ref('fct_orders') }} as orders
    left join {{ ref('int_member_identity_links') }} as fk_links
        on fk_links.link_type = 'source_fk'
        and fk_links.data_source_id = orders.data_source_id
        and fk_links.source_customer_id = orders.source_user_id
        and orders.source_user_id is not null
        and orders.source_user_id not in ('0', '0.0')
    left join {{ ref('int_member_identity_links') }} as phone_links
        on phone_links.link_type = 'phone'
        and phone_links.tenant_id = orders.tenant_id
        and phone_links.normalized_phone = {{ normalize_malaysian_phone('orders.customer_phone') }}
        and orders.customer_phone is not null
    where {{ is_complete_order('orders.order_status') }}
        and coalesce(fk_links.member_key, phone_links.member_key) is not null
    {% if is_incremental() %}
        and orders.ingested_at > (
            select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
            from {{ this }} as existing
        )
    {% endif %}
)

select distinct
    order_members.tenant_id,
    order_members.data_source_id,
    order_members.member_key,
    order_members.business_date as visit_date,
    max(order_members.ingested_at) as ingested_at
from order_members
group by
    order_members.tenant_id,
    order_members.data_source_id,
    order_members.member_key,
    order_members.business_date
