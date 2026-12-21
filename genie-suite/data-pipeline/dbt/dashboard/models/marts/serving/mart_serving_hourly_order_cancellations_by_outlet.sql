{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_hourly_order_cancellations_by_outlet'),
    'hour',
    order_cancellation_rows(
        speed_orders(),
        'hour',
        'max(orders.ingested_at)'
    )
) }}
