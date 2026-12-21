{{
    config(
        unique_key=['tenant_id', 'business_date', 'hour', 'outlet_id', 'payment_method'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

{{ payment_method_sales_rows(batch_orders('hour'), 'hour') }}
