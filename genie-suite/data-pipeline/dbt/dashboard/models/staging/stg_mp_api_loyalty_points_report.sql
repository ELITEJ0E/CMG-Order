select
    tenant_id,
    data_source_id,
    ingested_at,
    "pointsEventId" as points_event_id,
    payload->>'pointsReference' as points_reference,
    payload->>'loyaltyPointsCustomerId' as source_customer_id,
    payload->>'accContact' as acc_contact,
    payload->>'storeName' as store_name,
    (payload->>'pointsCollected')::int as points_collected,
    (payload->>'pointsRedeemed')::int as points_redeemed,
    (payload->>'transactionDateTime')::timestamptz as transaction_at,
    payload->>'exchangeType' as exchange_type,
    payload->>'source' as source
from {{ source('mp_api_source', 'loyalty_points_report') }}
