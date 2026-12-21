-- HH txn_order lifecycle clocks must be monotonic when all four are present.
-- Fails if staging maps corrupt submitted → kitchen → ready → completed.

select
    orders.order_id
from {{ source('eios_hh_source', 'txn_order') }} as orders
where orders.submitted_at is not null
    and orders.kitchen_at is not null
    and orders.ready_at is not null
    and orders.completed_at is not null
    and (
        orders.kitchen_at < coalesce(orders.submitted_at, orders.created_at)
        or orders.ready_at < orders.kitchen_at
        or orders.completed_at < orders.ready_at
    )
