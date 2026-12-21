{#
  Order-grain cancel/refund: voided, cancelled, and refunded tickets, by outlet,
  channel and order type, as the sales marts, so a rate's two sides take the same filters.
  Amount is order total_amount. Line voids are not included.
  mart_daily_order_cancellations_by_outlet and its serving view (macros/layers.sql).
#}
{% macro order_cancellation_rows(orders, grain, refreshed_at='current_timestamp') %}
select
    {{ period_columns('orders', grain) }},
    orders.tenant_id,
    orders.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name) as outlet_name,
    orders.order_status,
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    sum(orders.total_amount) as cancel_refund_amount,
    count(*) as cancel_refund_orders,
    {{ refreshed_at }} as refreshed_at
    {{- built_through_column('orders', grain) }}
from ({{ orders }}) as orders
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = orders.outlet_key
where orders.order_status in ('voided', 'cancelled', 'refunded')
group by
    {{ period_group_by('orders', grain) }},
    orders.tenant_id,
    orders.source_outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name),
    orders.order_status,
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display
{% endmacro %}
