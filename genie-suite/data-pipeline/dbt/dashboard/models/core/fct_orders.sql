{{
    config(
        unique_key='order_key',
        incremental_strategy='merge',
        indexes=[
            {'columns': ['order_key'], 'unique': True},
            {'columns': ['data_source_id', 'ingested_at']},
            {'columns': ['tenant_id', 'business_date']},
        ]
    )
}}

{#
  Batch layer: closed business days only. Today's orders stay out until the
  first build after midnight; until then the speed layer (fct_speed_orders)
  carries them. Orders are picked up when ingested after the newest here, or
  when their day is newer than any day here yet: a day closes even if none of
  its orders were ingested again after midnight.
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
orders as (
    select src.*
    from {{ ref('int_orders_canonical') }} as src
    {% if is_incremental() %}
    left join watermark
        on watermark.data_source_id = src.data_source_id
    {% endif %}
    where src.business_date < {{ shared.current_business_date() }}
    {% if is_incremental() %}
        and (
            watermark.data_source_id is null
            or src.ingested_at > watermark.max_ingested_at
            or src.business_date > watermark.max_business_date
        )
    {% endif %}
)

select
    orders.order_key,
    orders.outlet_key,
    orders.tenant_id,
    orders.data_source_id,
    orders.ingested_at,
    orders.source_order_id,
    orders.source_outlet_id,
    orders.source_outlet_name,
    orders.business_date,
    orders.ordered_at,
    orders.submitted_at,
    orders.kitchen_at,
    orders.ready_at,
    orders.completed_at,
    orders.gross_amount,
    orders.discount_amount,
    orders.refund_net_amount,
    orders.service_charge_amount,
    orders.currency,
    orders.tax_amount,
    orders.tax_rate,
    orders.total_before_rounding_amount,
    orders.rounding_amount,
    orders.total_amount,
    orders.order_status,
    orders.channel,
    orders.channel_display,
    orders.order_type,
    orders.order_type_display,
    orders.payment_method,
    orders.source_channel,
    orders.source_coupon_name,
    orders.coupon_name,
    orders.coupon_amount,
    orders.source_user_id,
    orders.customer_phone,
    orders.source_order_status,
    orders.source_payment_method,
    current_timestamp as updated_at
from orders
