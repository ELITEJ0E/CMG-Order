-- Every complete order a Member placed, linked by customer id, else by phone, as int_member_visits and
-- mart_daily_customer_visits_by_outlet link them: the Members and Rewards marts' one source of member orders (step 18).
-- `outlet_id` is the POS's own outlet id, as every Dashboard mart keys outlets.
select
    orders.tenant_id,
    coalesce(fk_links.member_key, phone_links.member_key) as member_key,
    orders.order_key,
    orders.business_date,
    orders.ordered_at,
    orders.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name) as outlet_name,
    orders.channel,
    orders.channel_display,
    orders.gross_amount - coalesce(orders.discount_amount, 0) as net_sales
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
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = orders.outlet_key
where {{ is_complete_order('orders.order_status') }}
    and coalesce(fk_links.member_key, phone_links.member_key) is not null
