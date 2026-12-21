{{ config(indexes=[
    {'columns': ['tenant_id', 'business_date']},
]) }}

-- The items of each Member's order up to the as-of date (CDP hi-fi Ordering Habits' Frequently Bought Together, HITL 3
-- group A, A4): one row per order, item and combo, so an item bought twice counts once. The orders are Visits
-- (`int_cdp_visits`: a Member's, not voided). `combo_id` is the combo the line was sold in, if any: two items of one
-- combo were bought as a set, not together by choice, so they never make a pair. No Member IDs.
select distinct
    visits.tenant_id,
    visits.pos_order_id,
    visits.business_date,
    visits.outlet_id,
    lines.item_id,
    lines.combo_id
from {{ ref('int_cdp_visits') }} as visits
inner join {{ ref('stg_cdp__pos_order_lines') }} as lines
    on lines.tenant_id = visits.tenant_id
    and lines.pos_order_id = visits.pos_order_id
