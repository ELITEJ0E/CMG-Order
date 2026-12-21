{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_hourly_menu_subcategory'),
    'hour',
    menu_subcategory_rows(
        speed_order_items(),
        ref('fct_speed_orders'),
        'hour',
        'max(items.ingested_at)'
    )
) }}
