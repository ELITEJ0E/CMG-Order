{{
    config(
        unique_key='member_key',
        incremental_strategy='merge'
    )
}}

select
    members.member_key,
    members.tenant_id,
    members.data_source_id,
    members.ingested_at,
    members.source_account_id,
    members.contact_no,
    members.normalized_contact_no,
    members.enrolled_at,
    current_timestamp as updated_at
from {{ ref('int_loyalty_members_canonical') }} as members
{% if is_incremental() %}
where members.ingested_at > (
    select coalesce(max(existing.ingested_at), '1970-01-01'::timestamptz)
    from {{ this }} as existing
    where existing.data_source_id = members.data_source_id
)
{% endif %}
