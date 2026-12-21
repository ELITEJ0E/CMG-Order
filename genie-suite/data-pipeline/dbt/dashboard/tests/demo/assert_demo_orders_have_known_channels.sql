{#
  Each Demo order's channel and order type is one the genie maps know
  (macros/map_genie_value.sql). One they lack becomes 'unknown': its orders and
  money still reconcile, so no other Demo data test sees it, and every chart
  shows it as Unknown. A row per Demo Tenant and source channel.
#}
select
    tenant_id,
    source_channel,
    channel,
    order_type,
    count(*) as orders,
    format(
        '%s orders from channel %s have channel %s and order type %s: a value the genie map lacks (map_genie_value.sql)',
        count(*), coalesce(source_channel, 'null'), channel, order_type
    ) as problem
from {{ ref('fct_orders') }}
where tenant_id >= {{ shared.first_demo_tenant_id() }}
    and (channel = 'unknown' or order_type = 'unknown')
group by tenant_id, source_channel, channel, order_type
order by tenant_id, source_channel, order_type
