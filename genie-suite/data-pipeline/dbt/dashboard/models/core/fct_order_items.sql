{{
    config(
        unique_key='order_item_key',
        incremental_strategy='merge',
        indexes=[
            {'columns': ['order_item_key'], 'unique': True},
            {'columns': ['data_source_id', 'ingested_at']},
            {'columns': ['data_source_id', 'updated_at']},
            {'columns': ['tenant_id', 'source_product_code', 'business_date']},
            {'columns': ['tenant_id', 'business_date']},
        ]
    )
}}

{#
  Filter to the incremental batch once, then compute ideal food cost only for
  that batch. MK: ingested_at watermark (ADR-005), plus closed days newer
  than any here (see fct_orders). HH: every line each run so seed edits
  reprice history (ADR-015). Watermark is a non-correlated CTE so Postgres
  cannot nest-loop max() per row. Closed business days only, like fct_orders.
#}
with
{% if is_incremental() %}
watermark as (
    select
        data_source_id,
        max(ingested_at) as max_ingested_at,
        max(business_date) as max_business_date
    from {{ this }}
    group by data_source_id
),
{% endif %}
items as (
    select src.*
    from {{ ref('int_order_items_canonical') }} as src
    {% if is_incremental() %}
    left join watermark
        on watermark.data_source_id = src.data_source_id
    {% endif %}
    where src.business_date < {{ shared.current_business_date() }}
    {% if is_incremental() %}
        and (
            {{ is_hh_eios_data_source('src.data_source_id') }}
            or watermark.data_source_id is null
            or src.ingested_at > watermark.max_ingested_at
            or src.business_date > watermark.max_business_date
        )
    {% endif %}
),

{{ cost_order_items() }}
