{#
  Operations prep / queue / serve / delivery panels: weighted sums + counts
  at the same grain as mart_hourly_sales_by_outlet. PHP computes period
  averages from sums ÷ counts. HH eios_hh fills clocks on fct_orders; MK
  rows contribute zeros (no lifecycle timestamps in source).
  Serve Time = total wait = Order Queue Time + Prep Time
  (submitted_at → ready_at). ready_at → completed_at includes eating.
  mart_hourly_order_lifecycle_by_outlet and its serving view (macros/layers.sql).
#}
{% macro order_lifecycle_rows(orders, grain, refreshed_at='current_timestamp') %}
select
    {{ period_columns('orders', grain) }},
    orders.tenant_id,
    orders.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, orders.source_outlet_name) as outlet_name,
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    sum(
        case
            when orders.submitted_at is not null
                and orders.kitchen_at is not null
                and orders.kitchen_at >= orders.submitted_at
                then extract(epoch from (orders.kitchen_at - orders.submitted_at))
            else 0
        end
    ) as queue_seconds_sum,
    sum(
        case
            when orders.submitted_at is not null
                and orders.kitchen_at is not null
                and orders.kitchen_at >= orders.submitted_at
                then 1
            else 0
        end
    ) as queue_order_count,
    sum(
        case
            when orders.kitchen_at is not null
                and orders.ready_at is not null
                and orders.ready_at >= orders.kitchen_at
                then extract(epoch from (orders.ready_at - orders.kitchen_at))
            else 0
        end
    ) as prep_seconds_sum,
    sum(
        case
            when orders.kitchen_at is not null
                and orders.ready_at is not null
                and orders.ready_at >= orders.kitchen_at
                then 1
            else 0
        end
    ) as prep_order_count,
    -- Serve Time = wait_seconds (submitted_at → ready_at).
    sum(
        case
            when orders.submitted_at is not null
                and orders.ready_at is not null
                and orders.ready_at >= orders.submitted_at
                then extract(epoch from (orders.ready_at - orders.submitted_at))
            else 0
        end
    ) as serve_seconds_sum,
    sum(
        case
            when orders.submitted_at is not null
                and orders.ready_at is not null
                and orders.ready_at >= orders.submitted_at
                then 1
            else 0
        end
    ) as serve_order_count,
    sum(
        case
            when orders.submitted_at is not null
                and orders.ready_at is not null
                and orders.ready_at >= orders.submitted_at
                then extract(epoch from (orders.ready_at - orders.submitted_at))
            else 0
        end
    ) as wait_seconds_sum,
    sum(
        case
            when orders.submitted_at is not null
                and orders.ready_at is not null
                and orders.ready_at >= orders.submitted_at
                then 1
            else 0
        end
    ) as wait_order_count,
    sum(
        case
            when orders.order_type = 'delivery'
                then {{ synthetic_delivery_seconds('orders.source_order_id') }}
            else 0
        end
    ) as delivery_seconds_sum,
    sum(
        case
            when orders.order_type = 'delivery'
                then 1
            else 0
        end
    ) as delivery_order_count,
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
