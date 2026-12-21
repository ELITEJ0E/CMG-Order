{{
    config(
        unique_key=['tenant_id', 'business_date', 'hour', 'outlet_id', 'channel', 'order_type'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

{{ order_lifecycle_rows(batch_orders('hour'), 'hour') }}
