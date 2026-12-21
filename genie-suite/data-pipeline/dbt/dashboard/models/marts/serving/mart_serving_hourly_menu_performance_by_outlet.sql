{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_hourly_menu_performance_by_outlet'),
    'hour',
    menu_rows(
        speed_order_items(),
        ref('fct_speed_orders'),
        'hour',
        'max(items.ingested_at)'
    )
) }}
