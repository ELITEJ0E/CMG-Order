{#
  The batch layer holds closed business days only: nothing on or after the
  business date this build runs on. Open days belong to the speed layer.
#}
{% set batch_relations = [
    ref('fct_orders'),
    ref('fct_order_items'),
    ref('mart_daily_sales_by_outlet'),
    ref('mart_hourly_sales_by_outlet'),
    ref('mart_daily_sales_by_payment_method'),
    ref('mart_hourly_sales_by_payment_method'),
    ref('mart_daily_order_cancellations_by_outlet'),
    ref('mart_hourly_order_cancellations_by_outlet'),
    ref('mart_hourly_order_lifecycle_by_outlet'),
    ref('mart_daily_menu_performance_by_outlet'),
    ref('mart_hourly_menu_performance_by_outlet'),
    ref('mart_daily_menu_subcategory'),
    ref('mart_hourly_menu_subcategory'),
] %}

{% for relation in batch_relations %}
select '{{ relation.identifier }}' as relation, tenant_id, business_date
from {{ relation }}
where business_date >= {{ shared.current_business_date() }}
{% if not loop.last %}union all{% endif %}
{% endfor %}
