{{
    config(
        unique_key=['tenant_id', 'month', 'outlet_id', 'channel', 'order_type', 'product_id', 'category_name'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'month']},
        ]
    )
}}

{{ menu_rows(batch_order_items('month'), ref('fct_orders'), 'month') }}
