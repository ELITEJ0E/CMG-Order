-- The payments of each order's current version (CDP v1.1 gaps W6, a Member's Preferred Payment): a newer version
-- deletes the order's payments in the CDP and inserts its own, while raw_cdp keeps every payment it has loaded, so a
-- payment counts only when its order_version is the order's, as stg_cdp__pos_order_lines keeps lines. How each was paid
-- and how much; never who carried it.
select
    payments.tenant_id,
    payments.pos_order_id,
    payments.position,
    payments.method,
    payments.amount
from {{ cdp_optional_source('pos_order_payments', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['pos_order_id', 'text'],
    ['order_version', 'integer'],
    ['position', 'integer'],
    ['method', 'text'],
    ['amount', 'bigint'],
]) }} as payments
inner join {{ ref('stg_cdp__pos_orders') }} as orders
    on orders.tenant_id = payments.tenant_id
    and orders.pos_order_id = payments.pos_order_id
    and orders.order_version = payments.order_version
