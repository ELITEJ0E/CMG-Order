-- One row per order: its latest order_version (the CDP keeps one row per order, so this only guards a late load).
select
    tenant_id,
    pos_order_id,
    member_id,
    order_version,
    outlet_id,
    business_date,
    completed_at,
    channel,
    order_type,
    gross,
    promotion_discount,
    voucher_discount,
    collected,
    refunded,
    voided_at,
    cash_voucher_paid
from (
    select
        tenant_id::bigint as tenant_id,
        pos_order_id::text as pos_order_id,
        member_id::text as member_id,
        order_version::integer as order_version,
        outlet_id::text as outlet_id,
        business_date::date as business_date,
        completed_at::timestamptz as completed_at,
        channel::text as channel,
        order_type::text as order_type,
        gross::bigint as gross,
        promotion_discount::bigint as promotion_discount,
        voucher_discount::bigint as voucher_discount,
        collected::bigint as collected,
        refunded::bigint as refunded,
        voided_at::timestamptz as voided_at,
        -- What cash vouchers paid (ADR-041): a payment, not a discount, so sales keep it.
        coalesce(cash_voucher_paid, 0)::bigint as cash_voucher_paid,
        row_number() over (
            partition by tenant_id, pos_order_id
            order by order_version desc, updated_at desc, id desc
        ) as latest
    from {{ source('cdp', 'pos_orders') }}
) as orders
where latest = 1
