-- One row per Tenant with a POS Order by the as-of date: the business date of its first, where the CDP's customer
-- analytics start (CDP slice 12, D12). Before it the CDP saw no Visit, so no stage or cohort could be judged.
select
    tenant_id::bigint as tenant_id,
    min(business_date)::date as first_order_on
from {{ ref('stg_cdp__pos_orders') }}
where business_date <= {{ shared.cdp_as_of_date() }}
group by tenant_id
