{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_daily_sales_by_payment_method'),
    'day',
    payment_method_sales_rows(
        speed_orders(),
        'day',
        'max(orders.ingested_at)'
    )
) }}
