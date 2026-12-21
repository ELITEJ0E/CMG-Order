{#
  Each serving view family adds up the same at every grain: per Tenant and
  month, its daily, hourly and monthly views hold the same totals. The monthly
  views take speed days only after the Tenant's latest built_through_date and the
  daily and hourly views only after the watermark, so a gap or a double count
  between the layers shows up here as a mismatch, and a month missing from
  one view as a short count of views.
#}
{% set families = [
    {'name': 'sales', 'measures': ['total_orders', 'net_sales'], 'views': [
        ref('mart_serving_daily_sales_by_outlet'),
        ref('mart_serving_hourly_sales_by_outlet'),
        ref('mart_serving_monthly_sales_by_outlet'),
    ]},
    {'name': 'payment_method', 'measures': ['total_orders', 'net_sales'], 'views': [
        ref('mart_serving_daily_sales_by_payment_method'),
        ref('mart_serving_hourly_sales_by_payment_method'),
        ref('mart_serving_monthly_sales_by_payment_method'),
    ]},
    {'name': 'cancellations', 'measures': ['cancel_refund_orders', 'cancel_refund_amount'], 'views': [
        ref('mart_serving_daily_order_cancellations_by_outlet'),
        ref('mart_serving_hourly_order_cancellations_by_outlet'),
    ]},
    {'name': 'menu', 'measures': ['quantity', 'gross_amount'], 'views': [
        ref('mart_serving_daily_menu_performance_by_outlet'),
        ref('mart_serving_hourly_menu_performance_by_outlet'),
        ref('mart_serving_monthly_menu_performance_by_outlet'),
        ref('mart_serving_daily_menu_subcategory'),
        ref('mart_serving_hourly_menu_subcategory'),
        ref('mart_serving_monthly_menu_subcategory'),
    ]},
] %}

with totals as (
{%- for family in families %}
{%- set family_loop = loop %}
{%- for view in family.views %}
    select
        '{{ family.name }}' as family,
        '{{ view.identifier }}' as view_name,
        {{ family.views | length }} as family_views,
        tenant_id,
        {% if 'monthly' in view.identifier %}month::date{% else %}date_trunc('month', business_date)::date{% endif %} as month,
        {%- for measure in family.measures %}
        coalesce(sum({{ measure }}), 0) as measure_{{ loop.index }}{% if not loop.last %},{% endif %}
        {%- endfor %}
    from {{ view }}
    group by 1, 2, 3, 4, 5
    {% if not (family_loop.last and loop.last) %}union all{% endif %}
{%- endfor %}
{%- endfor %}
)

select
    family,
    tenant_id,
    month,
    count(distinct view_name) as views,
    min(measure_1) as min_measure_1,
    max(measure_1) as max_measure_1,
    min(measure_2) as min_measure_2,
    max(measure_2) as max_measure_2
from totals
group by family, tenant_id, month
having count(distinct view_name) <> max(family_views)
    or max(measure_1) - min(measure_1) > 0.005
    or max(measure_2) - min(measure_2) > 0.005
