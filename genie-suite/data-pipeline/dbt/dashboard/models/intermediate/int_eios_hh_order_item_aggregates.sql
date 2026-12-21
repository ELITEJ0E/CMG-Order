{#
  HH-equivalent of int_eios_order_item_aggregates: same output shape
  (data_source_id, business_date, source_outlet_id, source_order_id,
  total_before_discount_amount, discount_amount) so int_orders_canonical can
  union the two aggregate models and join against them uniformly. HH exposes
  discount_amount as a real column on txn_order_item rather than MK's
  negative-amount-line convention, so it's summed directly instead of derived.
  Sources txn_order/txn_order_item directly (not the staging models) to avoid
  re-deriving business_date twice; the coalesce(submitted_at, created_at)
  expression must stay identical to stg_eios_hh_orders/stg_eios_hh_order_items.
#}
select
    {{ dbt_utils.generate_surrogate_key([
        'items.data_source_id',
        'coalesce(orders.submitted_at, orders.created_at)::date',
        'orders.store_id',
        'cast(items.order_id as text)'
    ]) }} as order_key,
    items.data_source_id,
    coalesce(orders.submitted_at, orders.created_at)::date as business_date,
    orders.store_id as source_outlet_id,
    cast(items.order_id as text) as source_order_id,
    sum(items.line_total + coalesce(items.discount_amount, 0)) as total_before_discount_amount,
    sum(coalesce(items.discount_amount, 0)) as discount_amount
from {{ source('eios_hh_source', 'txn_order_item') }} as items
inner join {{ source('eios_hh_source', 'txn_order') }} as orders
    on orders.order_id = items.order_id
    and orders.data_source_id = items.data_source_id
where not items.is_voided
group by
    items.data_source_id,
    coalesce(orders.submitted_at, orders.created_at)::date,
    orders.store_id,
    items.order_id
