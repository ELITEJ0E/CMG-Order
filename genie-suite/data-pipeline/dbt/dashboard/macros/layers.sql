{#
  Batch, speed and serving layers (ADR-003). Each mart that reads today's
  orders keeps its aggregation in one macro (macros/mart_rows/) over an orders
  or order-lines input:

    batch mart    rows over batch_orders(grain): fct_orders, closed days only
    serving view  serving_rows(batch mart, grain, rows over speed_orders()):
                  the batch mart's closed days plus the open days after the
                  watermark, aggregated from the speed layer at read time

  so the two layers can't drift.
#}

{# The period a batch mart rebuilds when any of its orders changed. #}
{% macro affected_period(alias, grain) -%}
    {%- if grain == 'month' -%}
    date_trunc('month', {{ alias }}.business_date)
    {%- else -%}
    {{ alias }}.business_date
    {%- endif -%}
{%- endmacro %}

{# A mart's period columns at grain day, hour or month. #}
{% macro period_columns(alias, grain, month_from='ordered_at') -%}
    {%- if grain == 'month' -%}
    date_trunc('month', {{ alias }}.{{ month_from }}) as month
    {%- elif grain == 'hour' -%}
    {{ alias }}.business_date,
    extract(hour from {{ alias }}.ordered_at)::int as hour
    {%- else -%}
    {{ alias }}.business_date
    {%- endif -%}
{%- endmacro %}

{% macro period_group_by(alias, grain, month_from='ordered_at') -%}
    {%- if grain == 'month' -%}
    date_trunc('month', {{ alias }}.{{ month_from }})
    {%- elif grain == 'hour' -%}
    {{ alias }}.business_date,
    extract(hour from {{ alias }}.ordered_at)::int
    {%- else -%}
    {{ alias }}.business_date
    {%- endif -%}
{%- endmacro %}

{#
  Monthly rows carry the newest business date their build read, per Tenant.
  A month row can hold a day the watermark hasn't reached yet (the nightly
  build ran but didn't advance it), so a monthly serving view takes speed days
  only after the Tenant's latest one (open_rows). Daily and hourly serving views cut at the watermark
  instead, which they can do row by row.
#}
{% macro built_through_column(alias, grain) -%}
    {%- if grain == 'month' -%},
    max(max({{ alias }}.business_date)) over (partition by {{ alias }}.tenant_id) as built_through_date
    {%- endif -%}
{%- endmacro %}

{#
  fct_orders rows a batch mart rebuilds: every row, or on an incremental run
  the changed periods. The periods are a distinct join, not `in (...)`: Postgres
  estimates a distinct list of periods as small and narrows the fact table to
  them first, but plans a semi-join as if most periods changed and joins the
  whole history before filtering (4-5x slower with nothing to rebuild).
#}
{% macro batch_orders(grain) %}
select orders.*
from {{ ref('fct_orders') }} as orders
{%- if is_incremental() %}
inner join (
    select distinct changed.tenant_id, {{ affected_period('changed', grain) }} as period
    from {{ ref('fct_orders') }} as changed
    where changed.ingested_at > (select coalesce(max(refreshed_at), '1970-01-01'::timestamptz) from {{ this }})
) as affected
    on affected.tenant_id = orders.tenant_id
    and affected.period = {{ affected_period('orders', grain) }}
{%- endif %}
{% endmacro %}

{% macro batch_order_items(grain) %}
select items.*
from {{ ref('fct_order_items') }} as items
{%- if is_incremental() %}
inner join (
    select distinct changed.tenant_id, {{ affected_period('changed', grain) }} as period
    from {{ ref('fct_order_items') }} as changed
    where {{ fct_order_items_changed_since(this) }}
) as affected
    on affected.tenant_id = items.tenant_id
    and affected.period = {{ affected_period('items', grain) }}
{%- endif %}
{% endmacro %}

{#
  Speed layer rows on each Tenant's open days. The watermark is applied again
  at read time, so speed rows never overlap the batch marts, even in the moment
  between the nightly build advancing it and its refresh of the speed tables.
  month_mart: for a monthly serving view, also skip the days that mart was
  built through (built_through_column). A build rewrites whole months and
  reaches the newest closed day, so the Tenant's latest month row holds the
  furthest date; it is looked up once per Tenant in the speed table (a few),
  not per speed row, which would cost the plan enough to switch on JIT for a
  read of a few hundred rows. It doesn't rely on the watermark row: a first
  nightly build that fails before the watermark still leaves month rows.
#}
{% macro open_rows(relation, alias, month_mart=none) %}
select {{ alias }}.*
from {{ relation }} as {{ alias }}
{%- if month_mart is none %}
left join {{ ref('batch_watermark') }} as watermark
    on watermark.tenant_id = {{ alias }}.tenant_id
where {{ alias }}.business_date > coalesce(watermark.closed_through_date, '-infinity'::date)
{%- else %}
left join (
    select
        tenants.tenant_id,
        greatest(watermark.closed_through_date, built.built_through_date) as closed_through_date
    from (select distinct tenant_id from {{ relation }}) as tenants
    left join {{ ref('batch_watermark') }} as watermark
        on watermark.tenant_id = tenants.tenant_id
    left join lateral (
        select latest.built_through_date
        from {{ month_mart }} as latest
        where latest.tenant_id = tenants.tenant_id
        order by latest.month desc
        limit 1
    ) as built on true
) as closed
    on closed.tenant_id = {{ alias }}.tenant_id
where {{ alias }}.business_date > coalesce(closed.closed_through_date, '-infinity'::date)
{%- endif %}
{% endmacro %}

{% macro speed_orders(month_mart=none) %}
{{ open_rows(ref('fct_speed_orders'), 'orders', month_mart) }}
{% endmacro %}

{% macro speed_order_items(month_mart=none) %}
{{ open_rows(ref('fct_speed_order_items'), 'items', month_mart) }}
{% endmacro %}

{#
  A serving view: the batch mart's rows plus speed rows in its columns, matched
  by name. Daily and hourly rows stop at the watermark; monthly rows are all
  kept, and open_rows' month_mart keeps the speed side clear of them. A month
  still open has a batch row and a speed row per key, so readers sum.
#}
{% macro serving_rows(batch_mart, grain, speed_rows) %}
select {{ dbt_utils.star(batch_mart, relation_alias='batch') }}
from {{ batch_mart }} as batch
{%- if grain != 'month' %}
inner join {{ ref('batch_watermark') }} as watermark
    on watermark.tenant_id = batch.tenant_id
    and batch.business_date <= watermark.closed_through_date
{%- endif %}
union all
select {{ dbt_utils.star(batch_mart, relation_alias='speed') }}
from ({{ speed_rows }}) as speed
{% endmacro %}
