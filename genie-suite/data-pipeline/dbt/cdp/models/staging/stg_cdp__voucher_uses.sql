-- Each Voucher copy an order used: its reservation, confirmed on that order (CDP slice 11). Only Voucher holds are
-- loaded; a released or expired one was never used. A copy a void or full refund gave back is not a use: like a voided
-- order, it credits no Campaign (slice 06b, D11).
select
    id as reservation_id,
    tenant_id,
    member_voucher_id,
    pos_order_id
from {{ cdp_optional_source('reservations', [
    ['id', 'text'],
    ['tenant_id', 'bigint'],
    ['member_voucher_id', 'text'],
    ['pos_order_id', 'text'],
    ['status', 'text'],
    ['returned_at', 'timestamptz'],
]) }} as reservations
where status = 'confirmed'
    and returned_at is null
