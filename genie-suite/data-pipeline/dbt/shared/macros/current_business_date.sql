{#
  The timezone business dates are calendar days in, for both projects. A var
  set in this package would never reach them (dbt scopes a var to the project
  that defines it), so it is held here; `--vars '{business_timezone: ...}'`
  still overrides it for one invocation.
#}
{% macro business_timezone() -%}
    {{- var('business_timezone', 'Asia/Kuala_Lumpur') -}}
{%- endmacro %}

{#
  The business date a dbt invocation runs on, in business_timezone(), as a
  SQL date literal. Fixed for the whole invocation (it reads run_started_at), so
  every model in one build closes the same days. Not Postgres current_date: that
  is UTC, which would close the Malaysian day at 08:00.

  Business days change at midnight. A later cutover hour (late-trading outlets)
  has to shift here and in the business_date derivation in staging together.
#}
{% macro current_business_date() -%}
    {%- set local_now = run_started_at.astimezone(modules.pytz.timezone(shared.business_timezone())) -%}
    date '{{ local_now.strftime("%Y-%m-%d") }}'
{%- endmacro %}

{#
  The as-of date of the member marts, the CDP's (CDP slice 8a) and the
  Dashboard's: the last Closed Day, the day before the business date this
  invocation runs on. Every window and every "days quiet" counts back from it,
  so a missed refresh never shrinks a window. The open day's orders count from
  the next build.

  var('cdp_as_of_date') pins it, for unit tests, or to see today's figures in
  dev (`--vars '{cdp_as_of_date: 2026-11-27}'`).
#}
{% macro cdp_as_of_date() -%}
    {%- if var('cdp_as_of_date', none) -%}
    date '{{ var("cdp_as_of_date") }}'
    {%- else -%}
    ({{ shared.current_business_date() }} - 1)
    {%- endif -%}
{%- endmacro %}
