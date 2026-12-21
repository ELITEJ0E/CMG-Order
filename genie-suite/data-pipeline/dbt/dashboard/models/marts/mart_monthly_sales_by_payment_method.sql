{{
    config(
        unique_key=['tenant_id', 'month', 'outlet_id', 'payment_method'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ]
    )
}}

{{ payment_method_sales_rows(batch_orders('month'), 'month') }}
