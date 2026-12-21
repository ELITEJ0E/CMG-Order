{% macro synthetic_delivery_seconds(source_order_id) %}
(
    (abs(hashtext({{ source_order_id }}::text)) % 2701) + 900
    + case
        when (abs(hashtext({{ source_order_id }}::text)) % 100) < 5
            then (abs(hashtext('outlier-' || {{ source_order_id }}::text)) % 2701)
        else 0
    end
)::numeric
{% endmacro %}
