{{
    config(
        unique_key=['tenant_id', 'business_date', 'state_code'],
        incremental_strategy='delete+insert',
        indexes=[
            {'columns': ['tenant_id', 'business_date']},
        ],
    )
}}

-- Regional member performance for the Members by region map (Customers >
-- Geography). Every complete order is joined through fct_orders.outlet_key ->
-- dim_outlet_geo (postcode-centroid state resolution, see dim_outlet_geo.sql)
-- to attribute it to a state; orders whose outlet has no resolved state
-- (dim_outlet_geo.state_code is null) are excluded from every region here —
-- an outlet that cannot be placed on the map cannot move a region's numbers
-- either. Member identity uses the same int_member_identity_links source_fk +
-- phone resolution mart_daily_sales_by_customer_segment.sql uses.
--
-- total_receipts is EVERY complete order in the state (member + guest) — the
-- penetration denominator; member_receipts / member_net_sales are the
-- member-only subset, for avg member spend per visit. member_count is
-- distinct members active in the state on this business_date — summed across
-- days for a period read, the same across-day double-counting simplification
-- mart_daily_active_members.sql already accepts elsewhere in this codebase.
--
-- Retention rate and member growth per-region are NOT computed here — they
-- need the visit-frequency/cohort logic (int_member_visit_returns) at
-- regional grain, which this mart does not carry. See
-- docs/dashboard-missing-marts.md.

with affected_periods as (
    select distinct
        tenant_id,
        business_date
    from {{ ref('fct_orders') }}
    {% if is_incremental() %}
    where ingested_at > (
        select coalesce(max(refreshed_at), '1970-01-01'::timestamptz)
        from {{ this }}
    )
    {% endif %}
),

order_regions as (
    select
        orders.tenant_id,
        orders.business_date,
        orders.order_key,
        geo.state_code,
        geo.state_name,
        coalesce(fk_links.member_key, phone_links.member_key) as member_key,
        orders.gross_amount - coalesce(orders.discount_amount, 0) as net_sales
    from {{ ref('fct_orders') }} as orders
    inner join {{ ref('dim_outlet_geo') }} as geo
        on geo.outlet_key = orders.outlet_key
        and geo.state_code is not null
    left join {{ ref('int_member_identity_links') }} as fk_links
        on fk_links.link_type = 'source_fk'
        and fk_links.data_source_id = orders.data_source_id
        and fk_links.source_customer_id = orders.source_user_id
        and orders.source_user_id is not null
        and orders.source_user_id not in ('0', '0.0')
    left join {{ ref('int_member_identity_links') }} as phone_links
        on phone_links.link_type = 'phone'
        and phone_links.tenant_id = orders.tenant_id
        and phone_links.normalized_phone = {{ normalize_malaysian_phone('orders.customer_phone') }}
        and orders.customer_phone is not null
    {% if is_incremental() %}
    inner join affected_periods
        on affected_periods.tenant_id = orders.tenant_id
        and affected_periods.business_date = orders.business_date
    {% endif %}
    where {{ is_complete_order('orders.order_status') }}
)

select
    order_regions.tenant_id,
    order_regions.business_date,
    order_regions.state_code,
    order_regions.state_name,
    count(distinct order_regions.member_key) as member_count,
    count(*) filter (where order_regions.member_key is not null) as member_receipts,
    coalesce(sum(order_regions.net_sales) filter (where order_regions.member_key is not null), 0) as member_net_sales,
    count(*) as total_receipts,
    current_timestamp as refreshed_at
from order_regions
group by
    order_regions.tenant_id,
    order_regions.business_date,
    order_regions.state_code,
    order_regions.state_name
