{{
    config(
        unique_key=['tenant_id', 'business_date', 'outlet_id', 'channel', 'order_type', 'order_status'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

{{ order_cancellation_rows(batch_orders('day'), 'day') }}
