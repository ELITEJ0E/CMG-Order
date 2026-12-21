{{ config(materialized='ephemeral') }}

{#
  Genie POS refunds of sale lines, one row per refund, in ringgit. refund_net_amount is
  the refund's own net (what lowers net sales); refund_paid_back_amount is the money
  paid back, tax, service charge and rounding included. business_date is
  the day the refund was made; the sales marts take a refund off its order's own day
  (stg_genie_orders), so they do not read it. An order's collected is not reduced by
  these refunds (a payment refund shows in the order's payments instead).
#}
select
    raw.tenant_id,
    raw.data_source_id,
    raw.ingested_at,
    raw.pos_order_id as source_order_id,
    raw.refund_id,
    raw.payload ->> 'outlet_id' as source_outlet_id,
    raw.business_date,
    cast(raw.payload ->> 'refunded_at' as timestamp with time zone) as refunded_at,
    {{ genie_ringgit("raw.payload ->> 'net'") }} as refund_net_amount,
    {{ genie_ringgit("raw.payload ->> 'refund_total'") }} as refund_paid_back_amount,
    (
        select payment.value ->> 'method'
        from jsonb_array_elements(raw.payload -> 'payments') with ordinality as payment (value, position)
        order by cast(payment.value ->> 'amount' as numeric) desc, payment.position
        limit 1
    ) as payment_method,
    raw.payload -> 'lines' as lines
from {{ ref('stg_genie_raw_refunds') }} as raw
