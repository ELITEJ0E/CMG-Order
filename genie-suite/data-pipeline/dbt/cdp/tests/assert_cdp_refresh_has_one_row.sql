-- The CDP reads one as-of date (slice 8a).
select count(*) as rows
from {{ ref('cdp_refresh') }}
having count(*) <> 1
