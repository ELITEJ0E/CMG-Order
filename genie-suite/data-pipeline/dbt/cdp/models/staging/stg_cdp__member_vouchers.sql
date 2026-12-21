-- Each copy of a Voucher in a Member's Wallet, and the Offer Issue it came from (CDP slices 11 and 13g).
select
    id as member_voucher_id,
    tenant_id,
    offer_issue_id
from {{ cdp_optional_source('member_vouchers', [
    ['id', 'text'],
    ['tenant_id', 'bigint'],
    ['offer_issue_id', 'bigint'],
]) }} as copies
