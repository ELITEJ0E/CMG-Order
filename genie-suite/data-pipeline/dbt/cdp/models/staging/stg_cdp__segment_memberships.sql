-- Each Member's period in a Segment (CDP slice 8c): from the as-of date they
-- first matched to the first as-of date they no longer did, which is null while
-- they are in it. Empty until the first run reaches raw_cdp
-- (cdp_optional_source).
select
    id as membership_id,
    tenant_id,
    segment_id,
    member_id,
    entered_on,
    entered_version_id,
    exited_on
from {{ cdp_optional_source('segment_memberships', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['segment_id', 'bigint'],
    ['member_id', 'text'],
    ['entered_on', 'date'],
    ['entered_version_id', 'bigint'],
    ['exited_on', 'date'],
]) }} as memberships
