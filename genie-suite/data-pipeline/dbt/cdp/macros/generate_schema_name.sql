{# The shared rule (../shared/macros/generate_schema_name.sql): dbt only uses a project's own. #}
{% macro generate_schema_name(custom_schema_name, node) -%}
    {{ return(shared.generate_schema_name(custom_schema_name, node)) }}
{%- endmacro %}
