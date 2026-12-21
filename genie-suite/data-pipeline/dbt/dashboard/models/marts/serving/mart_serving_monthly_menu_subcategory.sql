{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_monthly_menu_subcategory'),
    'month',
    menu_subcategory_rows(
        speed_order_items(ref('mart_monthly_menu_subcategory')),
        ref('fct_speed_orders'),
        'month',
        'max(items.ingested_at)'
    )
) }}
