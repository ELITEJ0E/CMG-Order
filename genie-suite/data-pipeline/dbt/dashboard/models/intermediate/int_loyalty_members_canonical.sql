select
    {{ dbt_utils.generate_surrogate_key([
        'members.data_source_id',
        'members.source_account_id'
    ]) }} as member_key,
    members.tenant_id,
    members.data_source_id,
    members.ingested_at,
    members.source_account_id,
    members.contact_no,
    {{ normalize_malaysian_phone('members.contact_no') }} as normalized_contact_no,
    members.enrolled_at
from {{ ref('stg_mp_api_loyalty_members') }} as members
