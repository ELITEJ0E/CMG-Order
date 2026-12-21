{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_daily_order_cancellations_by_outlet'),
    'day',
    order_cancellation_rows(
        speed_orders(),
        'day',
        'max(orders.ingested_at)'
    )
) }}
