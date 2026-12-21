{{ config(materialized='ephemeral') }}

{#
  Genie POS orders, one row per order, from the order document
  (data-pipeline/genie/source.py: the CDP's OrderCompleted v1 data, without
  member, with placed_at and voided_at), for int_orders_canonical's genie branch.

  - Money: the document's sen ÷ 100, in ringgit as every Dashboard amount. The
    contract has no rounding, so those columns are null.
  - The hour: an order counts at the local time it was placed, or completed
    when the source gives no placed time (plan decision 2), on its business_date
    as EIOS orders do, so an order placed after midnight stays in its trading day
    (and month: assert_serving_grains_agree).
  - Times are naive local time in business_timezone(), as the EIOS clocks are.
  - A voided order is the order's later version with voided_at set. Its collected is 0,
    so its total_amount is the bill it was written off at: gross less the promotion
    discount, plus service charge and tax (a void that collected something keeps it).
  - A refund of sale lines is taken off its own order, on the order's business_date
    (ADR-039): refund_net_amount sums the order's refunds' nets, ingested_at is the newer of the
    order's and its refunds' (so a closed day's order is read again), and the order is
    refunded once the money paid back reaches what it collected, else it stays completed.
  - No personal data: the raw document has no member (docs/PRODUCT.md).
#}
with orders as (
    select
        raw.tenant_id,
        raw.data_source_id,
        raw.ingested_at,
        raw.pos_order_id,
        raw.business_date,
        raw.payload,
        raw.payload -> 'totals' as totals,
        cast(raw.payload ->> 'placed_at' as timestamp with time zone)
            at time zone '{{ shared.business_timezone() }}' as placed_at,
        cast(raw.payload ->> 'completed_at' as timestamp with time zone)
            at time zone '{{ shared.business_timezone() }}' as completed_at
    from {{ ref('stg_genie_raw_orders') }} as raw
),

refunds as (
    select
        data_source_id,
        source_order_id,
        sum(refund_net_amount) as refund_net_amount,
        sum(refund_paid_back_amount) as refund_paid_back_amount,
        max(ingested_at) as ingested_at
    from {{ ref('stg_genie_refunds') }}
    group by data_source_id, source_order_id
)

select
    orders.tenant_id,
    orders.data_source_id,
    greatest(orders.ingested_at, refunds.ingested_at) as ingested_at,
    orders.pos_order_id as source_order_id,
    orders.payload ->> 'outlet_id' as source_outlet_id,
    outlets.outlet_name as source_outlet_name,
    orders.business_date,
    cast(coalesce(orders.placed_at, orders.completed_at) as time) as order_time,
    orders.business_date + cast(coalesce(orders.placed_at, orders.completed_at) as time) as ordered_at,
    {{ genie_ringgit(
        "case when orders.payload ->> 'voided_at' is not null"
        ~ " and coalesce(cast(orders.totals ->> 'collected' as numeric), 0) = 0"
        ~ " then coalesce(cast(orders.totals ->> 'gross' as numeric), 0)"
        ~ " - coalesce(cast(orders.totals ->> 'promotion_discount' as numeric), 0)"
        ~ " + coalesce(cast(orders.totals ->> 'service_charge' as numeric), 0)"
        ~ " + coalesce(cast(orders.totals ->> 'tax' as numeric), 0)"
        ~ " else cast(orders.totals ->> 'collected' as numeric) end"
    ) }} as total_amount,
    cast(null as numeric) as total_before_rounding_amount,
    cast(null as numeric) as rounding_amount,
    {{ genie_ringgit("orders.totals ->> 'gross'") }} as gross_amount,
    {{ genie_ringgit(
        "coalesce(cast(orders.totals ->> 'promotion_discount' as numeric), 0)"
        ~ " + coalesce(cast(orders.totals ->> 'voucher_discount' as numeric), 0)"
    ) }} as discount_amount,
    {{ genie_ringgit("orders.totals ->> 'tax'") }} as tax_amount,
    {{ genie_ringgit("orders.totals ->> 'service_charge'") }} as service_charge_amount,
    coalesce(refunds.refund_net_amount, 0) as refund_net_amount,
    case
        when orders.payload ->> 'voided_at' is not null then 'voided'
        when coalesce(cast(orders.totals ->> 'collected' as numeric), 0) > 0
            and coalesce(refunds.refund_paid_back_amount, 0) * 100 >= cast(orders.totals ->> 'collected' as numeric)
            then 'refunded'
        else 'completed'
    end as order_status,
    {{ map_genie_value("orders.payload ->> 'channel'", 'channel') }} as channel,
    {{ map_genie_value("orders.payload ->> 'order_type'", 'order_type') }} as order_type,
    orders.totals ->> 'currency' as currency,
    (
        select payment.value ->> 'method'
        from jsonb_array_elements(orders.payload -> 'payments') with ordinality as payment (value, position)
        order by cast(payment.value ->> 'amount' as numeric) desc, payment.position
        limit 1
    ) as payment_method,
    orders.payload ->> 'channel' as source_channel,
    orders.payload ->> 'order_type' as source_order_type,
    cast(null as text) as source_coupon_name,
    cast(null as text) as coupon_name,
    cast(null as numeric) as coupon_amount,
    cast(null as text) as source_user_id,
    cast(null as text) as customer_phone,
    {# The contract has no status: voided_at says it. #}
    cast(null as text) as source_order_status,
    cast(null as numeric) as tax_rate,
    orders.placed_at as submitted_at,
    cast(null as timestamp) as kitchen_at,
    cast(null as timestamp) as ready_at,
    orders.completed_at
from orders
left join refunds
    on refunds.data_source_id = orders.data_source_id
    and refunds.source_order_id = orders.pos_order_id
left join {{ ref('stg_genie_outlets') }} as outlets
    on outlets.data_source_id = orders.data_source_id
    and outlets.source_outlet_id = orders.payload ->> 'outlet_id'
