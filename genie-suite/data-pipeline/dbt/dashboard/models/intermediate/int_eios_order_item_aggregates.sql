select
    {{ dbt_utils.generate_surrogate_key([
        'items.data_source_id',
        'items.business_date',
        'items.source_outlet_id',
        'items.source_order_id'
    ]) }} as order_key,
    items.data_source_id,
    items.business_date,
    items.source_outlet_id,
    items.source_order_id,
    sum(case when items.gross_amount > 0 then items.gross_amount else 0 end) as total_before_discount_amount,
    abs(sum(case when items.gross_amount < 0 then items.gross_amount else 0 end)) as discount_amount
from {{ ref('stg_eios_order_items') }} as items
group by
    items.data_source_id,
    items.business_date,
    items.source_outlet_id,
    items.source_order_id
