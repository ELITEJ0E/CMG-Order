-- Every HH sold line must match exactly one SCD2 book row as-of business_date.
with sold_lines as (
    select
        items.data_source_id,
        items.source_order_id,
        items.source_line_seq,
        items.source_product_code,
        items.business_date,
        count(book.item_code) as book_matches
    from {{ ref('stg_eios_hh_order_items') }} as items
    left join {{ ref('seed_eios_hh_item_unit_costs') }} as book
        on book.item_code = items.source_product_code
        and items.business_date >= book.effective_from
        and (
            book.effective_to is null
            or items.business_date < book.effective_to
        )
    group by
        items.data_source_id,
        items.source_order_id,
        items.source_line_seq,
        items.source_product_code,
        items.business_date
)

select *
from sold_lines
where book_matches <> 1
