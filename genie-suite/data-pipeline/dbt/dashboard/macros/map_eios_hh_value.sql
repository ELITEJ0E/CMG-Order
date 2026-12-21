{# Remap raw EIOS HH source values → fine aliases. Display labels live in
   seed_eios_value_displays (shared with MK). MK remaps use map_eios_value. #}
{% macro map_eios_hh_value(source_column, map_type, default_value='unknown') %}
    coalesce(
        nullif(
            (
                select value_map.mapped_value
                from {{ ref('seed_eios_hh_value_maps') }} as value_map
                where value_map.map_type = '{{ map_type }}'
                  and value_map.source_value = cast({{ source_column }} as text)
                limit 1
            ),
            ''
        ),
        '{{ default_value }}'
    )
{% endmacro %}
