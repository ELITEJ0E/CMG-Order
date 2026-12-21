{{
    config(
        unique_key=['tenant_id', 'business_date', 'hour', 'outlet_id', 'channel', 'order_type', 'subcategory'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

{{ menu_subcategory_rows(batch_order_items('hour'), ref('fct_orders'), 'hour') }}
