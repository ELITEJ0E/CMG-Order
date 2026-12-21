{{ config(indexes=[
    {'columns': ['tenant_id', 'member_id'], 'unique': True},
]) }}

-- One row per Member, Members who never visited included: the facts with one value per Member, as of the as-of
-- date (slice 8, D2, D3, D6, D7, D14).
with visits as (
    select * from {{ ref('int_cdp_visits') }}
),

-- The 364 days to the as-of date, for the favourite outlet, the main channel and order type, and their shares.
recent_visits as (
    select * from visits
    where business_date > {{ shared.cdp_as_of_date() }} - 364
),

totals as (
    select
        tenant_id,
        member_id,
        min(business_date) as first_visit_on,
        max(business_date) as last_visit_on,
        count(*)::integer as visits_total,
        sum(collected)::bigint as collected_total
    from visits
    group by tenant_id, member_id
),

favourite_outlet as ({{ cdp_top_by_visits('recent_visits', 'outlet_id') }}),

main_channel as ({{ cdp_top_by_visits('recent_visits', 'channel') }}),

main_order_type as ({{ cdp_top_by_visits('recent_visits', 'order_type') }}),

-- When they usually come in (CDP slice 15, D12), as cdp_member_daily splits the day.
main_day_part as ({{ cdp_top_by_visits('recent_visits', cdp_day_part('completed_at')) }}),

-- How each recent Visit was paid: the method that paid most of it, the first of them on a tie (CDP v1.1 gaps W6). A
-- Visit whose producer sent no payments has none, and does not count towards the Preferred Payment.
paid_visits as (
    select recent_visits.*, paid.method
    from recent_visits
    inner join (
        select distinct on (tenant_id, pos_order_id) tenant_id, pos_order_id, method
        from {{ ref('stg_cdp__pos_order_payments') }}
        order by tenant_id, pos_order_id, amount desc, position
    ) as paid
        on paid.tenant_id = recent_visits.tenant_id and paid.pos_order_id = recent_visits.pos_order_id
),

-- How they usually pay: the method of most of their paid Visits.
main_payment as ({{ cdp_top_by_visits('paid_visits', 'method') }}),

-- The channel of each Member's first Visit (Member Trends' First Order Channels, HITL 3 group A).
first_channel as (
    select distinct on (tenant_id, member_id) tenant_id, member_id, channel
    from visits
    order by tenant_id, member_id, completed_at, pos_order_id
),

-- The latest row per channel is the Member's Consent; with no row there is none.
consents as (
    select
        tenant_id,
        member_id,
        bool_or(granted) filter (where channel = 'sms') as sms,
        bool_or(granted) filter (where channel = 'email') as email,
        bool_or(granted) filter (where channel = 'whatsapp') as whatsapp,
        bool_or(granted) filter (where channel = 'push') as push
    from (
        select
            tenant_id,
            member_id,
            channel,
            granted,
            row_number() over (
                partition by tenant_id, member_id, channel order by recorded_at desc, consent_id desc
            ) as latest
        from {{ ref('stg_cdp__member_consents') }}
    ) as history
    where latest = 1
    group by tenant_id, member_id
),

-- Members with a phone push can reach: one the app has registered and is still active (slice 9c, D17, D20).
push_devices as (
    select distinct tenant_id, member_id
    from {{ ref('stg_cdp__push_devices') }}
    where active
),

rhythm as (
    select
        totals.*,
        gaps.usual_gap_days,
        {{ shared.cdp_as_of_date() }} - totals.last_visit_on as days_quiet,
        {{ shared.cdp_stage_gap_days('gaps.usual_gap_days') }} as stage_gap_days
    from totals
    inner join {{ ref('int_cdp_member_gaps') }} as gaps
        on gaps.tenant_id = totals.tenant_id and gaps.member_id = totals.member_id
)

select
    members.tenant_id::bigint as tenant_id,
    members.member_id::text as member_id,
    members.joined_on::date as joined_on,
    members.joined_outlet_id::text as joined_outlet_id,
    members.join_source::text as join_source,
    extract(month from members.birthday)::smallint as birth_month,
    coalesce(consents.sms, false) as consent_sms,
    coalesce(consents.email, false) as consent_email,
    coalesce(consents.whatsapp, false) as consent_whatsapp,
    coalesce(consents.push, false) as consent_push,
    -- As the devices were when the warehouse loaded, not as of the as-of date: the CDP keeps no history of them.
    push_devices.member_id is not null as push_device,
    rhythm.first_visit_on::date as first_visit_on,
    first_channel.channel::text as first_channel,
    rhythm.last_visit_on::date as last_visit_on,
    coalesce(rhythm.visits_total, 0)::integer as visits_total,
    coalesce(rhythm.collected_total, 0)::bigint as collected_total,
    rhythm.usual_gap_days::numeric as usual_gap_days,
    rhythm.stage_gap_days::numeric as stage_gap_days,
    {{ shared.cdp_lifecycle_stage('rhythm.days_quiet', 'rhythm.stage_gap_days') }}::text as lifecycle_stage,
    favourite_outlet.top_value::text as favourite_outlet_id,
    round(favourite_outlet.top_share, 4)::numeric as top_outlet_share,
    main_channel.top_value::text as main_channel,
    main_order_type.top_value::text as main_order_type,
    main_day_part.top_value::text as main_day_part,
    main_payment.top_value::text as main_payment,
    loyalty.tier::text as tier,
    loyalty.tier_reached_on::date as tier_reached_on,
    coalesce(loyalty.points_balance, 0)::bigint as points_balance,
    -- As the Member's profile is now, not as of the as-of date: the CDP keeps no history of it (slice 13g, D20).
    members.profile_complete::boolean as profile_complete,
    -- Anonymised at their request (ADR-043): their figures count, but the CDP leaves them out of Segments.
    members.anonymised
from {{ ref('stg_cdp__members') }} as members
left join consents
    on consents.tenant_id = members.tenant_id and consents.member_id = members.member_id
left join push_devices
    on push_devices.tenant_id = members.tenant_id and push_devices.member_id = members.member_id
left join rhythm
    on rhythm.tenant_id = members.tenant_id and rhythm.member_id = members.member_id
left join favourite_outlet
    on favourite_outlet.tenant_id = members.tenant_id and favourite_outlet.member_id = members.member_id
left join main_channel
    on main_channel.tenant_id = members.tenant_id and main_channel.member_id = members.member_id
left join main_order_type
    on main_order_type.tenant_id = members.tenant_id and main_order_type.member_id = members.member_id
left join main_day_part
    on main_day_part.tenant_id = members.tenant_id and main_day_part.member_id = members.member_id
left join main_payment
    on main_payment.tenant_id = members.tenant_id and main_payment.member_id = members.member_id
left join first_channel
    on first_channel.tenant_id = members.tenant_id and first_channel.member_id = members.member_id
left join {{ ref('int_cdp_member_loyalty') }} as loyalty
    on loyalty.tenant_id = members.tenant_id and loyalty.member_id = members.member_id
