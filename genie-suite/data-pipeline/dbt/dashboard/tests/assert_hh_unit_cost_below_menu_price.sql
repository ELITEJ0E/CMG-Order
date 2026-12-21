{{ config(severity='warn', store_failures=true) }}

-- As-of Ideal Unit Cost should stay below the sold line unit_price when priced.
select
    items.data_source_id,
    items.source_order_id,
    items.source_line_seq,
    items.source_product_code,
    items.business_date,
    items.unit_price,
    book.ideal_unit_cost
from {{ ref('stg_eios_hh_order_items') }} as items
inner join {{ ref('seed_eios_hh_item_unit_costs') }} as book
    on book.item_code = items.source_product_code
    and items.business_date >= book.effective_from
    and (
        book.effective_to is null
        or items.business_date < book.effective_to
    )
where items.unit_price is not null
    and items.unit_price > 0
    and book.ideal_unit_cost >= items.unit_price
