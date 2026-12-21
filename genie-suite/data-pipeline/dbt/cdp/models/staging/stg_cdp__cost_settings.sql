-- Each Tenant's Food Cost % (CDP slice 11, D6), when it has set one.
select
    tenant_id,
    food_cost_percent
from {{ cdp_optional_source('cost_settings', [
    ['tenant_id', 'bigint'],
    ['food_cost_percent', 'numeric'],
]) }} as settings
