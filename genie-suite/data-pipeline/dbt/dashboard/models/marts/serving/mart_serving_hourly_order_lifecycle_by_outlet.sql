{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_hourly_order_lifecycle_by_outlet'),
    'hour',
    order_lifecycle_rows(
        speed_orders(),
        'hour',
        'max(orders.ingested_at)'
    )
) }}
