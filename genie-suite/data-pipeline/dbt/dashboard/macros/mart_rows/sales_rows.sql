{#
  Sales by outlet, channel and order type: mart_{daily,hourly,monthly}_sales_by_outlet
  and their serving views (macros/layers.sql).
#}
{% macro sales_rows(orders, grain, refreshed_at='current_timestamp') %}
select
    {{ period_columns('orders', grain) }},
    orders.tenant_id,
    orders.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name) as outlet_name,
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    {{ sales_measures('orders') }},
    {{ refreshed_at }} as refreshed_at
    {{- built_through_column('orders', grain) }}
from ({{ orders }}) as orders
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = orders.outlet_key
where {{ is_complete_order('orders.order_status') }}
group by
    {{ period_group_by('orders', grain) }},
    orders.tenant_id,
    orders.source_outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name),
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display
{% endmacro %}
