-- SCD2 ranges for the same item_code must not overlap.
select
    earlier.item_code,
    earlier.effective_from as earlier_effective_from,
    later.effective_from as later_effective_from
from {{ ref('seed_eios_hh_item_unit_costs') }} as earlier
inner join {{ ref('seed_eios_hh_item_unit_costs') }} as later
    on later.item_code = earlier.item_code
    and later.effective_from > earlier.effective_from
where coalesce(earlier.effective_to, '9999-12-31'::date) > later.effective_from
