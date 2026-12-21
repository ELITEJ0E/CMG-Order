{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date']},
]) }}

-- The days each Member used the mobile app or the mini program, up to the as-of date (CDP HITL 14, group D2): the
-- Acquisition Funnel's App Users are the period's Members who used the mobile app in it. Only Members the CDP has, an
-- anonymised one too, whose figures still count (ADR-043). Member IDs only.
select
    tenant_id::bigint as tenant_id,
    member_id::text as member_id,
    business_date::date as business_date,
    case client when 'genie-mobile-app' then 'mobile_app' when 'genie-mini-program' then 'mini_program' end::text as app
from {{ ref('stg_cdp__member_app_days') }} as days
where business_date <= {{ shared.cdp_as_of_date() }}
    and client in ('genie-mobile-app', 'genie-mini-program')
    and exists (
        select from {{ ref('stg_cdp__members') }} as members
        where members.tenant_id = days.tenant_id and members.member_id = days.member_id
    )
