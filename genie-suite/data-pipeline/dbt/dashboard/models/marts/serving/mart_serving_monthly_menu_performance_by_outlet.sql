{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_monthly_menu_performance_by_outlet'),
    'month',
    menu_rows(
        speed_order_items(ref('mart_monthly_menu_performance_by_outlet')),
        ref('fct_speed_orders'),
        'month',
        'max(items.ingested_at)'
    )
) }}
