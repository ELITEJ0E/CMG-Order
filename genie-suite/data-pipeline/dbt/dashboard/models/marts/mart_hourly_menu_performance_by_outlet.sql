{{
    config(
        unique_key=['tenant_id', 'business_date', 'hour', 'outlet_id', 'channel', 'order_type', 'product_id', 'category_name'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date', 'product_id']},
        ]
    )
}}

{{ menu_rows(batch_order_items('hour'), ref('fct_orders'), 'hour') }}
