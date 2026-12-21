{#
  Orders that count in sales: completed, and refunded in full (ADR-039: a refunded
  order counts in Orders and Gross Sales; its refund comes off Net Sales).
#}
{% macro is_complete_order(order_status_column) %}
    {{ order_status_column }} in ('completed', 'refunded')
{% endmacro %}
