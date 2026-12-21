{{
    config(
        unique_key=['tenant_id', 'month', 'outlet_id', 'segment'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ],
    )
}}

with affected_periods as (
    select distinct
        tenant_id,
        date_trunc('month', ordered_at) as month
    from {{ ref('fct_orders') }}
    {% if is_incremental() %}
    where ingested_at > (select coalesce(max(refreshed_at), '1970-01-01'::timestamptz) from {{ this }})
    {% endif %}
),

affected_orders as materialized (
    select orders.*
    from {{ ref('fct_orders') }} as orders
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = orders.tenant_id
        and affected_periods.month = date_trunc('month', orders.ordered_at)
    {% endif %}
    where {{ is_complete_order('orders.order_status') }}
)

select
    date_trunc('month', orders.ordered_at) as month,
    orders.tenant_id,
    orders.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name) as outlet_name,
    case when coalesce(fk_links.member_key, phone_links.member_key) is not null then 'member' else 'guest' end as segment,
    sum(orders.gross_amount) as gross_sales,
    sum(orders.total_amount) as amount_collected,
    count(*) as total_orders,
    sum(orders.gross_amount) - coalesce(sum(orders.discount_amount), 0) as net_sales,
    (sum(orders.gross_amount) - coalesce(sum(orders.discount_amount), 0)) / nullif(count(*), 0) as avg_order_value,
    sum(orders.discount_amount) as total_discounts,
    sum(orders.service_charge_amount) as service_charge_amount,
    sum(orders.tax_amount) as tax_amount,
    current_timestamp as refreshed_at
from affected_orders as orders
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = orders.outlet_key
left join {{ ref('int_member_identity_links') }} as fk_links
    on fk_links.link_type = 'source_fk' and fk_links.data_source_id = orders.data_source_id
    and fk_links.source_customer_id = orders.source_user_id
    and orders.source_user_id is not null and orders.source_user_id not in ('0', '0.0')
left join {{ ref('int_member_identity_links') }} as phone_links
    on phone_links.link_type = 'phone' and phone_links.tenant_id = orders.tenant_id
    and phone_links.normalized_phone = {{ normalize_malaysian_phone('orders.customer_phone') }}
    and orders.customer_phone is not null
group by
    date_trunc('month', orders.ordered_at),
    orders.tenant_id,
    orders.source_outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name),
    case when coalesce(fk_links.member_key, phone_links.member_key) is not null then 'member' else 'guest' end
