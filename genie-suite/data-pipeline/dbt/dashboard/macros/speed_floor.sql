{#
  The earliest watermark of any Tenant, as a date literal: every speed table
  reads only days after it. A literal, not a subquery, so Postgres can estimate
  how few raw rows qualify, use the raw date indexes (ingestion/raw_indexes.py) and keep
  the plan small. dbt compiles each model just before running it, so a nightly
  run sees the watermark it advanced moments earlier. Before the first batch
  build there is no watermark and every day qualifies.
#}
{% macro speed_floor() -%}
    {%- set floor = none -%}
    {%- if execute -%}
        {%- set watermark = adapter.get_relation(
            database=ref('batch_watermark').database,
            schema=ref('batch_watermark').schema,
            identifier=ref('batch_watermark').identifier,
        ) -%}
        {%- if watermark is not none -%}
            {%- set floor = run_query('select min(closed_through_date) from ' ~ watermark).columns[0].values()[0] -%}
        {%- endif -%}
    {%- endif -%}
    {%- if floor is not none -%}
    date '{{ floor }}'
    {%- else -%}
    '-infinity'::date
    {%- endif -%}
{%- endmacro %}
