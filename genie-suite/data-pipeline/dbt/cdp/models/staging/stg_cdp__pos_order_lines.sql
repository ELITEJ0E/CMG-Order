-- The lines of each order's current version (HITL 3 group A, A4): a newer version deletes the order's lines in the CDP
-- and inserts its own, while raw_cdp keeps every line it has loaded, so a line counts only when its order_version is
-- the order's. Items only: no prices.
select
    lines.tenant_id::bigint as tenant_id,
    lines.pos_order_id::text as pos_order_id,
    lines.position::integer as position,
    lines.item_id::text as item_id,
    lines.category_id::text as category_id,
    lines.combo_id::text as combo_id,
    lines.qty::integer as qty
from {{ source('cdp', 'pos_order_lines') }} as lines
inner join {{ ref('stg_cdp__pos_orders') }} as orders
    on orders.tenant_id = lines.tenant_id::bigint
    and orders.pos_order_id = lines.pos_order_id::text
    and orders.order_version = lines.order_version::integer
