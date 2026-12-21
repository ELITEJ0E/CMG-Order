with mk_orders as (
    select
        {{ dbt_utils.generate_surrogate_key([
            'orders.data_source_id',
            'orders.business_date',
            'orders.source_outlet_id',
            'orders.source_order_id'
        ]) }} as order_key,
        orders.tenant_id,
        orders.data_source_id,
        orders.ingested_at,
        orders.source_order_id,
        orders.source_outlet_id,
        orders.source_outlet_name,
        orders.business_date,
        orders.business_date::timestamp + coalesce(orders.order_time::time, time '00:00:00') as ordered_at,
        orders.total_amount,
        orders.total_before_rounding_amount,
        orders.rounding_amount,
        case
            when coalesce(orders.subtotal_amount, 0) + coalesce(aggregates.discount_amount, 0) = 0 then null
            else coalesce(orders.subtotal_amount, 0) + coalesce(aggregates.discount_amount, 0)
        end as gross_amount,
        aggregates.discount_amount,
        orders.tax_amount,
        {{ map_eios_value('orders.source_order_status', 'order_status') }} as order_status,
        {{ map_eios_value('orders.source_channel', 'channel') }} as channel,
        {# Remap source → fine alias, then strip _now/_timed into canonical order_type.
           Schedule fidelity stays on source_order_type. #}
        {{ eios_order_type_group(map_eios_value('orders.source_order_type', 'order_type')) }} as order_type,
        'MYR' as currency,
        orders.payment_method,
        orders.source_channel,
        orders.source_coupon_name,
        nullif(orders.source_coupon_name, '') as coupon_name,
        orders.coupon_amount,
        orders.source_user_id,
        orders.customer_phone,
        orders.source_order_status,
        orders.payment_method as source_payment_method,
        orders.service_charge_amount,
        cast(null as numeric) as tax_rate,
        orders.submitted_at,
        orders.kitchen_at,
        orders.ready_at,
        orders.completed_at,
        cast(0 as numeric) as refund_net_amount
    from {{ ref('stg_eios_orders') }} as orders
    left join {{ ref('int_eios_order_item_aggregates') }} as aggregates
        on aggregates.data_source_id = orders.data_source_id
        and aggregates.business_date = orders.business_date
        and aggregates.source_outlet_id = orders.source_outlet_id
        and aggregates.source_order_id = orders.source_order_id
),

hh_orders as (
    select
        {{ dbt_utils.generate_surrogate_key([
            'orders.data_source_id',
            'orders.business_date',
            'orders.source_outlet_id',
            'orders.source_order_id'
        ]) }} as order_key,
        orders.tenant_id,
        orders.data_source_id,
        orders.ingested_at,
        orders.source_order_id,
        orders.source_outlet_id,
        orders.source_outlet_name,
        orders.business_date,
        orders.business_date::timestamp + coalesce(orders.order_time::time, time '00:00:00') as ordered_at,
        orders.total_amount,
        orders.total_before_rounding_amount,
        orders.rounding_amount,
        case
            when coalesce(orders.subtotal_amount, 0) + coalesce(aggregates.discount_amount, 0) = 0 then null
            else coalesce(orders.subtotal_amount, 0) + coalesce(aggregates.discount_amount, 0)
        end as gross_amount,
        aggregates.discount_amount,
        orders.tax_amount,
        {{ map_eios_hh_value('orders.source_order_status', 'order_status') }} as order_status,
        {{ map_eios_hh_value('orders.source_channel', 'channel') }} as channel,
        {{ eios_order_type_group(map_eios_hh_value('orders.source_order_type', 'order_type')) }} as order_type,
        'MYR' as currency,
        orders.payment_method,
        orders.source_channel,
        campaign_attribution.campaign_name as source_coupon_name,
        nullif(campaign_attribution.campaign_name, '') as coupon_name,
        case
            when campaign_attribution.campaign_name is not null
                then orders.promo_discount
        end as coupon_amount,
        orders.source_user_id,
        orders.customer_phone,
        orders.source_order_status,
        orders.payment_method as source_payment_method,
        orders.service_charge_amount,
        cast(null as numeric) as tax_rate,
        orders.submitted_at,
        orders.kitchen_at,
        orders.ready_at,
        orders.completed_at,
        cast(0 as numeric) as refund_net_amount
    from {{ ref('stg_eios_hh_orders') }} as orders
    left join {{ ref('int_eios_hh_order_item_aggregates') }} as aggregates
        on aggregates.data_source_id = orders.data_source_id
        and aggregates.business_date = orders.business_date
        and aggregates.source_outlet_id = orders.source_outlet_id
        and aggregates.source_order_id = orders.source_order_id
    left join {{ ref('int_hh_synthetic_campaign_attribution') }} as campaign_attribution
        on campaign_attribution.data_source_id = orders.data_source_id
        and campaign_attribution.business_date = orders.business_date
        and campaign_attribution.source_outlet_id = orders.source_outlet_id
        and campaign_attribution.source_order_id = orders.source_order_id
),

{# Genie POS (stg_genie_orders: every raw_%_genie schema): its hour is its placed time, else its completed time. #}
genie_orders as (
    select
        {{ dbt_utils.generate_surrogate_key([
            'orders.data_source_id',
            'orders.business_date',
            'orders.source_outlet_id',
            'orders.source_order_id'
        ]) }} as order_key,
        orders.tenant_id,
        orders.data_source_id,
        orders.ingested_at,
        orders.source_order_id,
        orders.source_outlet_id,
        orders.source_outlet_name,
        orders.business_date,
        orders.ordered_at,
        orders.total_amount,
        orders.total_before_rounding_amount,
        orders.rounding_amount,
        orders.gross_amount,
        orders.discount_amount,
        orders.tax_amount,
        orders.order_status,
        orders.channel,
        orders.order_type,
        orders.currency,
        orders.payment_method,
        orders.source_channel,
        orders.source_coupon_name,
        orders.coupon_name,
        orders.coupon_amount,
        orders.source_user_id,
        orders.customer_phone,
        orders.source_order_status,
        orders.payment_method as source_payment_method,
        orders.service_charge_amount,
        orders.tax_rate,
        orders.submitted_at,
        orders.kitchen_at,
        orders.ready_at,
        orders.completed_at,
        orders.refund_net_amount
    from {{ ref('stg_genie_orders') }} as orders
),

orders as (
    select * from mk_orders
    union all
    select * from hh_orders
    union all
    select * from genie_orders
)

select
    orders.*,
    {{ dbt_utils.generate_surrogate_key([
        'orders.data_source_id',
        'orders.source_outlet_id'
    ]) }} as outlet_key,
    {{ eios_channel_display('orders.channel') }} as channel_display,
    {{ eios_order_type_display('orders.order_type') }} as order_type_display
from orders
