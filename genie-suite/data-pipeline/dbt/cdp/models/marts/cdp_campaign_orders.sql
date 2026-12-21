{{ config(indexes=[
    {'columns': ['tenant_id', 'campaign_id']},
    {'columns': ['tenant_id', 'broadcast_id']},
    {'columns': ['tenant_id', 'automation_id']},
]) }}

-- Each order credited to a Campaign's Broadcast or an Automation run (ADR-045, int_cdp_order_credits): to the latest
-- message its Member was sent in the 14 days before it, else to the Voucher copy it used. Up to the as-of date.
--
-- Sales are the items after promotions, before the Voucher discount (CDP HITL 93: Attributable Sales are the order's
-- value before any voucher discount; the discount is a cost of the outreach), before service charge and tax, less
-- refunds (slice 11, D5). The food cost is the Tenant's Food Cost % of the items before any discount, since a discount does not change what
-- the dishes cost; a refund does not reduce it (D6). Null while the Tenant has not set its %. When Genie POS reports
-- each item's cost, food_cost changes source here and nothing that reads it does.
--
-- No Member ID: a Member anonymised later (ADR-043) leaves the Campaign's results as they were.
select
    credits.tenant_id,
    credits.campaign_id,
    credits.broadcast_id,
    credits.automation_id,
    credits.automation_run_id,
    orders.pos_order_id,
    orders.business_date,
    credits.credited_by,
    credits.channel,
    credits.used_voucher,
    orders.gross,
    orders.voucher_discount,
    -- What cash vouchers paid (ADR-041): a cost of the outreach, like the discount, but not off sales: the bill was
    -- paid in full.
    orders.cash_voucher_paid,
    greatest(orders.gross - orders.promotion_discount - orders.refunded, 0)::bigint as sales,
    round(orders.gross * settings.food_cost_percent / 100)::bigint as food_cost
from {{ ref('int_cdp_order_credits') }} as credits
inner join {{ ref('stg_cdp__pos_orders') }} as orders
    on orders.tenant_id = credits.tenant_id and orders.pos_order_id = credits.pos_order_id
left join {{ ref('stg_cdp__cost_settings') }} as settings
    on settings.tenant_id = orders.tenant_id
