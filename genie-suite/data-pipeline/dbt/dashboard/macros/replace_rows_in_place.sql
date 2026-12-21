{#
  Pre-hook for a small table that is recomputed in full on every run but must
  keep its identity: materialized='incremental', incremental_strategy='append',
  pre_hook="{{ replace_rows_in_place() }}". dbt's table materialization swaps in
  a new table and drops the old one with CASCADE, which drops every view reading
  it. Here the delete and the insert share one transaction, so readers see the
  old rows or the new ones, and the views stay.
#}
{% macro replace_rows_in_place() -%}
    {% if is_incremental() %}delete from {{ this }}{% endif %}
{%- endmacro %}
