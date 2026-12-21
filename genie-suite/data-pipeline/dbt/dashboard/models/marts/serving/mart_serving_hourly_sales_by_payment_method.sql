{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_hourly_sales_by_payment_method'),
    'hour',
    payment_method_sales_rows(
        speed_orders(),
        'hour',
        'max(orders.ingested_at)'
    )
) }}
