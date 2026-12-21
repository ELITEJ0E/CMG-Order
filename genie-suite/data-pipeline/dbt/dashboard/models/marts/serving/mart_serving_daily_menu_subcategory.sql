{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_daily_menu_subcategory'),
    'day',
    menu_subcategory_rows(
        speed_order_items(),
        ref('fct_speed_orders'),
        'day',
        'max(items.ingested_at)'
    )
) }}
