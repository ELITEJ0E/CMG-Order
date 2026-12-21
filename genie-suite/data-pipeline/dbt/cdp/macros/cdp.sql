{#
  Each Member's most visited value of `column` among `visits`, with its share
  of their Visits. A tie goes to the value visited more recently.
#}
{% macro cdp_top_by_visits(visits, column) -%}
select tenant_id, member_id, value as top_value, share as top_share
from (
    select
        tenant_id,
        member_id,
        {{ column }} as value,
        count(*)::numeric / sum(count(*)) over (partition by tenant_id, member_id) as share,
        row_number() over (
            partition by tenant_id, member_id
            order by count(*) desc, max(completed_at) desc, {{ column }}
        ) as rank
    from {{ visits }}
    group by tenant_id, member_id, {{ column }}
) as ranked
where rank = 1
{%- endmacro %}

{#
  A raw_cdp table that may not exist yet, as a subquery with `columns` cast to
  their types (CDP slice 8c). dlt creates a table only once it has rows, and the
  Segment membership history has none until a Segment has run, which needs the
  marts built first. So until the table exists this is an empty subquery with
  the same columns, and the CDP's build never fails for want of it. In a unit
  test the source is the test's fixture, a relation with no database, which
  always has the columns (CDP slice 06b).

  columns: a list of [name, type] pairs.
#}
{% macro cdp_optional_source(table, columns) -%}
    {%- set relation = source('cdp', table) -%}
    {%- set exists = execute and (relation.database is none or adapter.get_relation(
        database=relation.database,
        schema=relation.schema,
        identifier=relation.identifier,
    ) is not none) -%}
    (
        select
            {%- for name, type in columns %}
            {% if exists %}{{ name }}{% else %}null{% endif %}::{{ type }} as {{ name }}{{ "," if not loop.last }}
            {%- endfor %}
        {% if exists %}from {{ relation }}{% else %}where false{% endif %}
    )
{%- endmacro %}

{#
  The Day Part of a moment (CDP slice 12, D14), in Malaysian time, on CDP
  prototype v1.1's hours (CDP v1.1 gaps W7b): breakfast from 07:00, lunch from
  11:00, tea from 15:00, dinner (Evening) from 17:00 and supper (Late night)
  from 21:00 until 07:00, so an order after midnight is the night's supper.
  v1.1 starts lunch at 11:30 and ends Late night at close; the half hour
  before is lunch's and the hours to 07:00 Late night's, so every order has a
  Day Part. Fixed and the same for every Tenant.
#}
{% macro cdp_day_part(at) -%}
    (case
        when ({{ at }} at time zone '{{ shared.business_timezone() }}')::time < time '07:00' then 'supper'
        when ({{ at }} at time zone '{{ shared.business_timezone() }}')::time < time '11:00' then 'breakfast'
        when ({{ at }} at time zone '{{ shared.business_timezone() }}')::time < time '15:00' then 'lunch'
        when ({{ at }} at time zone '{{ shared.business_timezone() }}')::time < time '17:00' then 'tea'
        when ({{ at }} at time zone '{{ shared.business_timezone() }}')::time < time '21:00' then 'dinner'
        else 'supper'
    end)
{%- endmacro %}
