{#
  A model's schema is its custom schema as written (`+schema: marts` builds in
  `marts`, not dbt's `staging_marts`), or the target's schema when it has none.
  dbt ignores a package's generate_schema_name, so each project's own calls
  this one.
#}
{% macro generate_schema_name(custom_schema_name, node) -%}
    {%- set default_schema = target.schema -%}

    {%- if custom_schema_name is none -%}
        {{ default_schema }}
    {%- else -%}
        {{ custom_schema_name | trim }}
    {%- endif -%}
{%- endmacro %}
