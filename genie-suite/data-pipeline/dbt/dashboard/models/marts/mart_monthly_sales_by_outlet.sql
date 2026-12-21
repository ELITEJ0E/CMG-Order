{{
    config(
        unique_key=['tenant_id', 'month', 'outlet_id', 'channel', 'order_type'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ]
    )
}}

{{ sales_rows(batch_orders('month'), 'month') }}
