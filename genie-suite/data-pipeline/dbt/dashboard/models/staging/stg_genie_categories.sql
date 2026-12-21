{{ config(materialized='ephemeral') }}

{# Genie POS categories: the name a line's or item's category_id resolves to. #}
select
    raw.tenant_id,
    raw.data_source_id,
    raw.category_id as source_category_id,
    raw.payload ->> 'name' as category_name
from {{ ref('stg_genie_raw_categories') }} as raw
