{#
  The genie source (Genie POS) lands per Tenant, in raw_<slug>_genie (ADR-002
  and ADR-018, amended 2026-12-03; data-pipeline/genie/). The genie staging
  reads every such schema, found here when a model compiles: a new Tenant's
  rows reach the marts at the next run, with no var or source to add.

  Only the ephemeral stg_genie_raw_* models call these, so every model that
  reads genie compiles the list again on each run: a Sync (`dbt run -s
  tag:speed`) picks up a Tenant loaded since the last build. A view would keep
  the list it was built with.

  information_schema lists only the tables the transform may read, so a schema
  it has no grant on is not found (its rows are missing, nothing fails): a new
  schema needs its grants before the first build (infra/postgres/grants/).
#}

{# raw_<anything>_genie, with LIKE's `_` escaped: dlt's raw_<slug>_genie_staging twin doesn't match. #}
{% macro genie_raw_schema_pattern() -%}
    raw\_%\_genie
{%- endmacro %}

{# Each raw_%_genie.<table> the transform can read, by schema name; none at parse time. #}
{% macro genie_raw_relations(table) %}
    {%- set relations = [] -%}
    {%- if execute -%}
        {%- set query -%}
            select table_schema
            from information_schema.tables
            where table_schema like '{{ genie_raw_schema_pattern() }}' escape '\'
                and table_name = '{{ table }}'
            order by table_schema
        {%- endset -%}
        {%- for schema in run_query(query).columns[0].values() -%}
            {%- do relations.append(api.Relation.create(database=target.database, schema=schema, identifier=table)) -%}
        {%- endfor -%}
    {%- endif -%}
    {{ return(relations) }}
{% endmacro %}

{#
  `columns` ((name, type) pairs) of every raw_%_genie.<table>, union all. The
  columns are selected as they are, so the raw indexes match (business_date:
  data-pipeline/genie/source.py); with no such table, or at parse time, the
  same columns typed and empty, so the project builds without any genie Tenant.
#}
{% macro genie_raw_union(table, columns) %}
    {%- set relations = genie_raw_relations(table) -%}
    {%- if relations | length == 0 %}
select
    {%- for name, type in columns %}
    cast(null as {{ type }}) as {{ name }}{{ "," if not loop.last }}
    {%- endfor %}
where false
    {%- else -%}
    {%- for relation in relations %}
select
    {%- for name, type in columns %}
    {{ name }}{{ "," if not loop.last }}
    {%- endfor %}
from {{ relation }}
{{ "union all" if not loop.last }}
    {%- endfor -%}
    {%- endif %}
{% endmacro %}
