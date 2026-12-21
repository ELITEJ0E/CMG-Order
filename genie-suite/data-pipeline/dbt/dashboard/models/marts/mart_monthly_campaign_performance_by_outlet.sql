{{
    config(
        unique_key=['tenant_id', 'month', 'outlet_id', 'channel', 'order_type', 'coupon_name'],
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
)

select
    date_trunc('month', orders.ordered_at) as month,
    orders.tenant_id,
    orders.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name) as outlet_name,
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    orders.coupon_name,
    sum(orders.gross_amount) as gross_sales,
    sum(orders.total_amount) as amount_collected,
    count(*) as total_orders,
    sum(orders.gross_amount) - coalesce(sum(orders.discount_amount), 0) as net_sales,
    (sum(orders.gross_amount) - coalesce(sum(orders.discount_amount), 0)) / nullif(count(*), 0) as avg_order_value,
    sum(orders.discount_amount) as total_discounts,
    sum(orders.coupon_amount) as total_coupon_amount,
    sum(orders.service_charge_amount) as service_charge_amount,
    sum(orders.tax_amount) as tax_amount,
    current_timestamp as refreshed_at
from {{ ref('fct_orders') }} as orders
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = orders.outlet_key
{% if is_incremental() %}
inner join affected_periods
    on affected_periods.tenant_id = orders.tenant_id
    and affected_periods.month = date_trunc('month', orders.ordered_at)
{% endif %}
where {{ is_complete_order('orders.order_status') }}
group by
    date_trunc('month', orders.ordered_at),
    orders.tenant_id,
    orders.source_outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name),
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    orders.coupon_name
