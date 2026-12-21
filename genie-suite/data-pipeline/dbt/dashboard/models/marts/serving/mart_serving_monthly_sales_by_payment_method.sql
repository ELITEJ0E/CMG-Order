{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_monthly_sales_by_payment_method'),
    'month',
    payment_method_sales_rows(
        speed_orders(ref('mart_monthly_sales_by_payment_method')),
        'month',
        'max(orders.ingested_at)'
    )
) }}
