{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date', 'sms', 'whatsapp', 'push'], 'unique': True},
]) }}

-- Members a Campaign could reach at the end of each day, by the combination of broadcast channels they had marketing
-- consent on, SMS, WhatsApp and app push (CDP v1.1 gaps W6, the Reachable Members page): a row per combination with at
-- least one of them, each Member in one. From the Tenant's first POS Order to the as-of date, every combination on
-- every day, 0 included. Consent alone, as the Campaign builder's Reach counts SMS and WhatsApp: whether a number is
-- on WhatsApp is known only as a message goes out. The CDP leaves push out for a Tenant without the Mobile App. Read from the consent history, each change on the business day it
-- was recorded: a Member's consent on a channel at the end of a day is their latest change on it by then. Withdrawals
-- come with Do Not Direct Market and anonymising, so neither needs reading apart. Counted, as cdp_lifecycle_daily
-- counts stages, from Members entering and leaving each reach, so it costs a row per change, not per Member per day.
-- Email is not a broadcast channel.
with changes_by_day as (
    -- Each Member's last change per channel per day.
    select tenant_id, member_id, business_date, channel, granted
    from (
        select
            tenant_id,
            member_id,
            channel,
            granted,
            (recorded_at at time zone '{{ shared.business_timezone() }}')::date as business_date,
            row_number() over (
                partition by tenant_id, member_id, channel, (recorded_at at time zone '{{ shared.business_timezone() }}')::date
                order by recorded_at desc, consent_id desc
            ) as latest
        from {{ ref('stg_cdp__member_consents') }}
        where channel in ('sms', 'whatsapp', 'push')
    ) as changes
    where latest = 1
),

member_days as (
    -- The days each Member's consent changed, with what changed: null for a channel that did not.
    select
        tenant_id,
        member_id,
        business_date,
        bool_or(granted) filter (where channel = 'sms') as sms,
        bool_or(granted) filter (where channel = 'whatsapp') as whatsapp,
        bool_or(granted) filter (where channel = 'push') as push
    from changes_by_day
    group by tenant_id, member_id, business_date
),

runs as (
    -- Each channel's run: from one of its changes to the next.
    select
        *,
        count(sms) over (partition by tenant_id, member_id order by business_date) as sms_run,
        count(whatsapp) over (partition by tenant_id, member_id order by business_date) as whatsapp_run,
        count(push) over (partition by tenant_id, member_id order by business_date) as push_run
    from member_days
),

consent as (
    -- Each channel as it stood at the end of the day: its run's change, none before its first.
    select
        tenant_id,
        member_id,
        business_date,
        coalesce(bool_or(sms) over (partition by tenant_id, member_id, sms_run), false) as sms,
        coalesce(bool_or(whatsapp) over (partition by tenant_id, member_id, whatsapp_run), false) as whatsapp,
        coalesce(bool_or(push) over (partition by tenant_id, member_id, push_run), false) as push
    from runs
),

reaches as (
    select
        tenant_id,
        member_id,
        business_date,
        -- The combination as one key, null with none: its letters are SMS, WhatsApp and push, in that order.
        nullif(
            case when sms then 's' else '' end || case when whatsapp then 'w' else '' end || case when push then 'p' else '' end,
            ''
        ) as reach
    from consent
),

moves as (
    select
        *,
        lag(reach) over (partition by tenant_id, member_id order by business_date) as was
    from reaches
),

changes as (
    select tenant_id, business_date, reach, 1 as change
    from moves
    where reach is not null and reach is distinct from was
    union all
    select tenant_id, business_date, was, -1
    from moves
    where was is not null and reach is distinct from was
),

-- Changes before the first order count on its day, so the first day starts with the Members reachable before it.
daily_changes as (
    select
        changes.tenant_id,
        greatest(changes.business_date, history.first_order_on) as business_date,
        changes.reach,
        sum(changes.change) as change
    from changes
    inner join {{ ref('cdp_tenant_history') }} as history
        on history.tenant_id = changes.tenant_id
    group by changes.tenant_id, greatest(changes.business_date, history.first_order_on), changes.reach
),

days as (
    select history.tenant_id, day::date as business_date, reaches.reach
    from {{ ref('cdp_tenant_history') }} as history
    cross join generate_series(history.first_order_on, {{ shared.cdp_as_of_date() }}, interval '1 day') as day
    cross join (values ('s'), ('w'), ('p'), ('sw'), ('sp'), ('wp'), ('swp')) as reaches (reach)
)

select
    days.tenant_id::bigint as tenant_id,
    days.business_date::date as business_date,
    (strpos(days.reach, 's') > 0)::boolean as sms,
    (strpos(days.reach, 'w') > 0)::boolean as whatsapp,
    (strpos(days.reach, 'p') > 0)::boolean as push,
    (sum(coalesce(daily_changes.change, 0)) over (
        partition by days.tenant_id, days.reach order by days.business_date
    ))::integer as members
from days
left join daily_changes
    on daily_changes.tenant_id = days.tenant_id
    and daily_changes.business_date = days.business_date
    and daily_changes.reach = days.reach
