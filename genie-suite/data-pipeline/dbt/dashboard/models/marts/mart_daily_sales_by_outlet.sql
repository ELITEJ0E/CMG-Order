{{
    config(
        unique_key=['tenant_id', 'business_date', 'outlet_id', 'channel', 'order_type'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

{{ sales_rows(batch_orders('day'), 'day') }}
