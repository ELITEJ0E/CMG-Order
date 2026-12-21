{#
  Genie POS values → the fine aliases EIOS remaps to (map_eios_value), so
  display labels come from seed_eios_value_displays after the union
  (int_orders_canonical). Unmapped values become 'unknown', as for EIOS.
  Channels: the Mini Program is mobile_web, as Hungry House's (EIOS's own
  Mini Program stays mobile); the others keep their names. Hungry House's
  seven have the aliases its EIOS orders get (tests/assert_channel_aliases.sql):
  GrabFood is grabfood, not EIOS's grab, which has the same label.

  In a macro, not a seed: the speed layer reads genie on every Sync (`dbt run
  -s tag:speed`, which seeds nothing), so a seed would fail every Tenant's Sync
  until the next full build had loaded it.
#}
{% macro genie_value_maps() %}
    {{ return({
        'channel': {
            'pos': 'pos',
            'mini_program': 'mobile_web',
            'app': 'app',
            'qr': 'qr',
            'kiosk': 'kiosk',
            'grabfood': 'grabfood',
            'shopeefood': 'shopeefood',
            'foodpanda': 'foodpanda',
        },
        'order_type': {
            'dine_in': 'dinein',
            'takeaway': 'takeaway',
            'delivery': 'delivery',
        },
    }) }}
{% endmacro %}

{% macro map_genie_value(source_column, map_type, default_value='unknown') %}
    case cast({{ source_column }} as text)
    {%- for source_value, mapped_value in genie_value_maps()[map_type].items() %}
        when '{{ source_value }}' then '{{ mapped_value }}'
    {%- endfor %}
        else '{{ default_value }}'
    end
{% endmacro %}

{# A Genie POS amount in sen (an integer, as the contract has it) in ringgit, as every Dashboard amount: exact, to the sen. #}
{% macro genie_ringgit(sen_expression) -%}
    round(cast({{ sen_expression }} as numeric) / 100, 2)
{%- endmacro %}
