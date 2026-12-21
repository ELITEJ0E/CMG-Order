{#
  The sales measures every sales mart reports, batch and speed alike, so the
  two layers can't drift. Aggregate over completed or refunded orders only
  (is_complete_order). An order's net sales are gross less discounts and the nets
  of its refunds, a refund never taking it below nothing (ADR-039): the same as
  gross less discounts when nothing was refunded.
#}
{% macro order_net_sales(orders) %}
    ({{ orders }}.gross_amount - coalesce({{ orders }}.discount_amount, 0)
        - least(
            coalesce({{ orders }}.refund_net_amount, 0),
            greatest({{ orders }}.gross_amount - coalesce({{ orders }}.discount_amount, 0), 0)
        ))
{%- endmacro %}

{% macro sales_measures(orders) %}
    sum({{ orders }}.gross_amount) as gross_sales,
    sum({{ orders }}.total_amount) as amount_collected,
    count(*) as total_orders,
    sum({{ order_net_sales(orders) }}) as net_sales,
    sum({{ order_net_sales(orders) }}) / nullif(count(*), 0) as avg_order_value,
    sum({{ orders }}.discount_amount) as total_discounts,
    sum({{ orders }}.service_charge_amount) as service_charge_amount,
    sum({{ orders }}.tax_amount) as tax_amount
{%- endmacro %}
