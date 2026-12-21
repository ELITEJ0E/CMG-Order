{#
  business_date has no source column on txn_order (unlike MK's ORT_DATE);
  derived from submitted_at, falling back to created_at when submitted_at is null.
  Mirrored verbatim in stg_eios_hh_order_items and int_eios_hh_order_item_aggregates
  so the join key stays consistent across all three models.

  subtotal_amount maps to taxable_amount (post-discount), not the raw
  `subtotal` column -- txn_order.subtotal is actually the *pre*-discount
  gross amount (verified: subtotal - promo_discount = taxable_amount =
  sum(line_total) across items). int_orders_canonical's shared gross_amount
  formula is `subtotal_amount + aggregates.discount_amount`, which assumes a
  post-discount subtotal to reconstruct the pre-discount gross -- mapping the
  raw (already-gross) `subtotal` column there would double-count the discount.
  promo_discount equals sum(txn_order_item.discount_amount) exactly (verified
  against live data), so it isn't a distinct named-coupon amount. txn_order has
  no campaign_id, voucher_id, or coupon name — promo masters are config only;
  promo_voucher_redemption is not ingested. coupon_amount / source_coupon_name
  are null in staging; int_hh_synthetic_campaign_attribution overlays demo
  campaign names when promo_discount > 0 (see HH_EIOS_SEED_SUBSTITUTES.md).
  Per-order loyalty points are likewise absent; mst_customer.loyalty_points is a
  snapshot on dim_customers.

  service_charge_amount is txn_order.service_charge (feeds sales marts).

  source_channel / source_order_type carry channel_name (fallback channel_type) and
  service_name for map_eios_hh_value (not raw channel_id / service_type_id).
#}
select
    orders.tenant_id,
    orders.data_source_id,
    orders.ingested_at,
    cast(orders.order_id as text) as source_order_id,
    orders.store_id as source_outlet_id,
    store.store_name as source_outlet_name,
    coalesce(orders.submitted_at, orders.created_at)::date as business_date,
    to_char(coalesce(orders.submitted_at, orders.created_at), 'HH24:MI:SS') as order_time,
    cast(null as character varying) as source_coupon_name,
    cast(null as numeric) as coupon_amount,
    cast(orders.promo_discount as numeric) as promo_discount,
    cast(orders.customer_id as text) as source_user_id,
    customer.phone as customer_phone,
    orders.grand_total as total_amount,
    orders.grand_total - orders.rounding_adj as total_before_rounding_amount,
    orders.rounding_adj as rounding_amount,
    orders.taxable_amount as subtotal_amount,
    orders.tax_amount,
    orders.service_charge as service_charge_amount,
    payment_methods.payment_method,
    orders.order_status as source_order_status,
    coalesce(channel.channel_name, channel.channel_type) as source_channel,
    service_type.service_name as source_order_type,
    coalesce(orders.submitted_at, orders.created_at) as submitted_at,
    orders.kitchen_at,
    orders.ready_at,
    orders.completed_at
from {{ source('eios_hh_source', 'txn_order') }} as orders
left join {{ source('eios_hh_source', 'mst_store') }} as store
    on store.store_id = orders.store_id
    and store.data_source_id = orders.data_source_id
left join {{ ref('stg_eios_hh_customers') }} as customer
    on customer.customer_id = orders.customer_id
    and customer.data_source_id = orders.data_source_id
left join {{ source('eios_hh_source', 'mst_channel') }} as channel
    on channel.channel_id = orders.channel_id
    and channel.data_source_id = orders.data_source_id
left join {{ source('eios_hh_source', 'mst_service_type') }} as service_type
    on service_type.service_type_id = orders.service_type_id
    and service_type.data_source_id = orders.data_source_id
left join (
    select
        payments.order_id,
        payments.data_source_id,
        string_agg(
            coalesce(methods.method_name, lines.method_code),
            ', '
            order by lines.payment_line_id
        ) as payment_method
    from {{ source('eios_hh_source', 'txn_payment') }} as payments
    left join {{ source('eios_hh_source', 'txn_payment_line') }} as lines
        on lines.payment_id = payments.payment_id
        and lines.data_source_id = payments.data_source_id
    left join {{ source('eios_hh_source', 'mst_payment_method') }} as methods
        on methods.method_id = lines.method_id
        and methods.data_source_id = lines.data_source_id
    group by
        payments.order_id,
        payments.data_source_id
) as payment_methods
    on payment_methods.order_id = orders.order_id
    and payment_methods.data_source_id = orders.data_source_id
