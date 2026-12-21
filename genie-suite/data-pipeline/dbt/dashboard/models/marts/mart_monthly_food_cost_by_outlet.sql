{{
    config(
        unique_key=['tenant_id', 'month', 'outlet_id'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ],
    )
}}

with affected_periods as (
    select distinct
        tenant_id,
        date_trunc('month', business_date) as month
    from {{ ref('fct_inventory_ending') }}
    {% if is_incremental() %}
    where ingested_at > (select coalesce(max(refreshed_at), '1970-01-01'::timestamptz) from {{ this }})
    {% endif %}
)

select
    date_trunc('month', ending.business_date) as month,
    ending.tenant_id,
    ending.source_outlet_id as outlet_id,
    coalesce(outlets.display_name, ending.source_outlet_id) as outlet_name,
    coalesce(sum(ending.food_cost), 0) as food_cost,
    coalesce(sum(ending.ideal_food_cost), 0) as ideal_food_cost,
    current_timestamp as refreshed_at
from {{ ref('fct_inventory_ending') }} as ending
left join {{ ref('dim_outlets') }} as outlets
    on outlets.outlet_key = ending.outlet_key
{% if is_incremental() %}
inner join affected_periods
    on affected_periods.tenant_id = ending.tenant_id
    and affected_periods.month = date_trunc('month', ending.business_date)
{% endif %}
group by
    date_trunc('month', ending.business_date),
    ending.tenant_id,
    ending.source_outlet_id,
    coalesce(outlets.display_name, ending.source_outlet_id)
