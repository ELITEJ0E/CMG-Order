{{
    config(
        materialized='table'
    )
}}

{#
  Serve-layer lookup: curated alias → display label from
  seed_eios_value_displays. Remap lives in seed_eios_value_maps; outlet
  curation in seed_outlets → dim_outlets.display_name.
  Filter contract: id = alias, label = display_value.
#}
select
    map_type,
    alias,
    display_value
from {{ ref('seed_eios_value_displays') }}
