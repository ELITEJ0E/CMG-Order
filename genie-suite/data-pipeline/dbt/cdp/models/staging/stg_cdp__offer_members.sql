-- Each Member a points offer reached (CDP slice 13g, D11), written when its Broadcast or Automation run went out. A
-- Voucher's reach is its copies (stg_cdp__member_vouchers). Empty until the first points offer reaches raw_cdp
-- (cdp_optional_source).
select
    tenant_id,
    offer_issue_id,
    member_id
from {{ cdp_optional_source('offer_members', [
    ['tenant_id', 'bigint'],
    ['offer_issue_id', 'bigint'],
    ['member_id', 'text'],
]) }} as reached
