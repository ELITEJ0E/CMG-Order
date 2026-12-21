{{
    config(
        unique_key=['tenant_id', 'business_date', 'outlet_id', 'channel', 'order_type', 'product_id', 'category_name'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

{{ menu_rows(batch_order_items('day'), ref('fct_orders'), 'day') }}
