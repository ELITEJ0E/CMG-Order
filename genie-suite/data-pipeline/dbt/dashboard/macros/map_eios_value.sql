{# Remap raw EIOS source values → fine aliases. Display labels live in
   seed_eios_value_displays (and seed_outlets for outlets). #}
{% macro map_eios_value(source_column, map_type, default_value='unknown') %}
    coalesce(
        nullif(
            (
                select value_map.mapped_value
                from {{ ref('seed_eios_value_maps') }} as value_map
                where value_map.map_type = '{{ map_type }}'
                  and value_map.source_value = cast({{ source_column }} as text)
                limit 1
            ),
            ''
        ),
        '{{ default_value }}'
    )
{% endmacro %}

{#
  Strip schedule suffix from a remapped order_type alias
  (delivery_now / delivery_timed → delivery). Apply after map_eios_value;
  raw schedule fidelity stays on source_order_type.
#}
{% macro eios_order_type_group(order_type_expression) %}
    regexp_replace({{ order_type_expression }}, '_(now|timed)$', '')
{% endmacro %}

{# Curated UI label for a remapped channel / order_type alias. #}
{% macro eios_display(map_type, alias_expression, default_value='Unknown') %}
    coalesce(
        nullif(
            (
                select displays.display_value
                from {{ ref('seed_eios_value_displays') }} as displays
                where displays.map_type = '{{ map_type }}'
                  and displays.alias = cast({{ alias_expression }} as text)
                limit 1
            ),
            ''
        ),
        '{{ default_value }}'
    )
{% endmacro %}

{% macro eios_channel_display(channel_expression, default_value='Unknown') %}
    {{ eios_display('channel', channel_expression, default_value) }}
{% endmacro %}

{% macro eios_order_type_display(order_type_expression, default_value='Unknown') %}
    {{ eios_display('order_type', order_type_expression, default_value) }}
{% endmacro %}
