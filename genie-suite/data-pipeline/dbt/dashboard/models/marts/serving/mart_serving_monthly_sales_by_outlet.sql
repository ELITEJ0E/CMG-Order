{{ config(materialized='view') }}

{{ serving_rows(
    ref('mart_monthly_sales_by_outlet'),
    'month',
    sales_rows(
        speed_orders(ref('mart_monthly_sales_by_outlet')),
        'month',
        'max(orders.ingested_at)'
    )
) }}
