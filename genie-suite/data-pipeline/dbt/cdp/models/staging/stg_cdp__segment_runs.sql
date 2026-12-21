-- Each daily run of a Segment (CDP slice 8c): the version that ran, the as-of
-- date it used, and how many Members matched, entered and left. Empty until
-- the first run reaches raw_cdp (cdp_optional_source).
select
    id as run_id,
    tenant_id,
    segment_id,
    segment_version_id,
    as_of_date,
    members,
    entered,
    exited,
    ran_at
from {{ cdp_optional_source('segment_runs', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['segment_id', 'bigint'],
    ['segment_version_id', 'bigint'],
    ['as_of_date', 'date'],
    ['members', 'integer'],
    ['entered', 'integer'],
    ['exited', 'integer'],
    ['ran_at', 'timestamptz'],
]) }} as runs
