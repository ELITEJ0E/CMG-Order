{% macro hh_eios_data_source_ids() %}
(
    select distinct data_source_id
    from {{ ref('stg_eios_hh_order_items') }}
)
{% endmacro %}

{% macro is_hh_eios_data_source(data_source_column) %}
{{ data_source_column }} in {{ hh_eios_data_source_ids() }}
{% endmacro %}

{% macro fct_order_items_changed_since(cutoff_relation) %}
(
    ingested_at > (
        select coalesce(max(refreshed_at), '1970-01-01'::timestamptz)
        from {{ cutoff_relation }}
    )
    or updated_at > (
        select coalesce(max(refreshed_at), '1970-01-01'::timestamptz)
        from {{ cutoff_relation }}
    )
)
{% endmacro %}
