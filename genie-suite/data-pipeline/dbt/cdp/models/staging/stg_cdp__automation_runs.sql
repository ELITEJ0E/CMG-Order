-- Each Automation run, and its Automation (CDP slice 11).
select
    id as automation_run_id,
    tenant_id,
    automation_id
from {{ cdp_optional_source('automation_runs', [
    ['id', 'bigint'],
    ['tenant_id', 'bigint'],
    ['automation_id', 'bigint'],
]) }} as runs
