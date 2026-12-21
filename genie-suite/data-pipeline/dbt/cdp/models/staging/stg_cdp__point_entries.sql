-- Each Points Ledger entry. An order's entries (earn, order_change, and points taken off it: redeem, given_back) carry
-- its pos_order_id; a profile offer's (profile: CDP slice 13g) carry the Offer Issue that gave them; a Reward's exchange
-- (a redeem: slice 13d) carries the copy of the Voucher it bought (CDP v1.1 gaps W10).
select
    id::bigint as entry_id,
    tenant_id::bigint as tenant_id,
    member_id::text as member_id,
    kind::text as kind,
    points::bigint as points,
    balance_after::bigint as balance_after,
    (recorded_at at time zone '{{ shared.business_timezone() }}')::date as business_date,
    pos_order_id::text as pos_order_id,
    offer_issue_id::bigint as offer_issue_id,
    member_voucher_id::text as member_voucher_id
from {{ source('cdp', 'point_entries') }}
