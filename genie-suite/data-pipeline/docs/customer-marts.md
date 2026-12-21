# Customer and member marts

Reference for **grain** (daily vs monthly vs timeless), **how to query** each mart, and **which Laravel consumers** read them. Vocabulary (Customer vs Member vs Guest) lives in [CONTEXT.md](./CONTEXT.md) — this doc does not repeat the full glossary.

Tenant coverage gaps for HH EIOS are in [HH_EIOS_MART_DATA_GAPS.md](./HH_EIOS_MART_DATA_GAPS.md).

## Upstream models

| Layer | Models | Role |
|-------|--------|------|
| Core dims | `dim_members`, `dim_customers` (HH POS), `dim_loyalty_members` (MK MP API) | Member identity and enrolment snapshots |
| Intermediate | `int_member_identity_links`, `int_member_visits`, `int_member_visit_returns` | Resolve orders → `member_key`; visit days and return gaps |
| Facts | `fct_orders` | Complete orders; member resolution via links + phone |

There is **no** `mart_daily_customers` master snapshot. HH POS roster is `dim_customers` (`int_customers_canonical` — HH only). MK has no Customer master; Members land from MP API into `dim_loyalty_members` → `dim_members`.

## Lineage (high level)

```mermaid
flowchart LR
  subgraph identity [Identity]
    dimMembers[dim_members]
    dimCustomers[dim_customers]
    dimLoyalty[dim_loyalty_members]
    links[int_member_identity_links]
    visits[int_member_visits]
  end
  subgraph daily [Daily business_date]
    visitsOutlet[mart_daily_customer_visits_by_outlet]
    activeDaily[mart_daily_active_members]
    activity[mart_daily_member_activity]
    channel[mart_daily_member_channel_breakdown]
    segment[mart_daily_sales_by_customer_segment]
  end
  subgraph monthlyOnly [Monthly only]
    overview[mart_monthly_member_overview]
    activeMonthly[mart_monthly_active_members]
    mix[mart_member_monthly_mix]
  end
  visits --> visitsOutlet
  visits --> activeDaily
  visits --> activity
  links --> visitsOutlet
  links --> channel
  dimMembers --> activity
```

## How to query daily grain

All daily marts live in Postgres schema `marts` after a dbt run (`dbt/dashboard/models/marts/*.sql`). Filter on `tenant_id` and `business_date` (or pass a `DateWindow` in Laravel).

```sql
SELECT *
FROM marts.mart_daily_customer_visits_by_outlet
WHERE tenant_id = :tenant_id
  AND business_date BETWEEN :start AND :end;
```

### Aggregation rules

| Pattern | When | Example |
|---------|------|---------|
| `SUM(...)` | Additive measures over the window | `net_sales`, `total_orders`, `reactivated_members` |
| `COUNT(DISTINCT …)` | Distinct people over the window | `customer_key`, `member_key` — **never SUM daily distinct counts** |
| Latest row in window | Point-in-time snapshot columns | `mart_daily_customer_churn`: `at_risk_members`, `churned_members`, `total_members` |
| `AVG` of mart ratios | **Avoid** for custom ranges | `repeat_visit_rate`, `avg_clv` on monthly overview — recompute or use daily building blocks |

Incremental strategy for most daily marts: `delete+insert` on `tenant_id` + `business_date` (+ extra unique-key columns per model).

## Laravel routing

- **Catalog:** `apps/dashboard/app/Services/Dashboard/Mart/Mart.php` (`Mart::*` enum → Eloquent model + `Grain`).
- **Queries:** `MartQuery` applies tenant, outlet, channel, and date filters.
- **Daily vs monthly:** `MartFamily::resolve($filters)` picks the daily or monthly table when `DashboardFilters::usesMonthlyMart()` is true (monthly period anchor). Families with daily + monthly siblings: `MemberChannelBreakdown`, `SalesByCustomerSegment`, `LoyaltyTiers`, `LoyaltyPoints`.
- **Daily-only marts** (no monthly sibling): read any period by filtering `business_date` — e.g. `TopMembers`, `MemberVisitFrequency`, `DailyCustomerAcquisition`, `DailyMembersByRegion`. Some panels pass an explicit `DateWindow` instead of the dashboard month anchor.

Laravel **does not build** marts; it reads Postgres. Refresh by running the dbt marts project.

## Mart inventory

### Customer (Members + Guests)

| dbt model | Grain | Scope | Laravel | Panel / query |
|-----------|-------|-------|---------|----------------|
| `mart_daily_customer_visits_by_outlet` | `tenant_id, business_date, outlet_id, channel, order_type, customer_key` | Member → `member_key`; Guest / unidentified → `order_key` (one Customer per complete order) | `Mart::DailyCustomerVisits` | Performance › Customers KPI — `CustomersQuery` |
| `mart_daily_sales_by_customer_segment` | `tenant_id, business_date, outlet_id, segment` (`member` / `guest`) | Outlet | `MartFamily::SalesByCustomerSegment` | Members-worth, member penetration — `MemberOverviewQuery` |

**Period Customer count:** `COUNT(DISTINCT customer_key)` over the selected date range (not `SUM` of daily rows).

### Member — daily (or hourly) grain

| dbt model | Grain | Scope | Laravel | Notes |
|-----------|-------|-------|---------|-------|
| `mart_daily_active_members` | `tenant_id, business_date` | Tenant | `Mart::DailyActiveMembers` | Column `active_members` = distinct visitors in the 90 days ending that day. `total_members` = cumulative first visits as of that day. Headline KPIs use the latest row on or before the filter end date. Sparkline is the daily `active_members` series. `returning_members` is still same-day 30-day returns (return-cycle copy). Outlet filter does not slice — tenant-wide by design. |
| `mart_daily_member_activity` | `tenant_id, business_date` | Tenant | `Mart::DailyMemberActivity` | New vs returning by `dim_members.joined_at` vs visit day. **Not** the same as Overview `new_members` (source enrolment on `dim_customers` / `dim_loyalty_members`). |
| `mart_daily_member_channel_breakdown` | `tenant_id, business_date, outlet_id, channel` | Outlet + channel | `MartFamily::MemberChannelBreakdown` | Member-identified orders only |
| `mart_member_visit_frequency` | `tenant_id, business_date, member_key` | Member | `Mart::MemberVisitFrequency` | Visit bands, cadence — `MemberBehaviourQuery`, repeat-rate sparkline logic |
| `mart_top_members` | `tenant_id, business_date, member_key` | Member | `Mart::TopMembers` | `lifetime_net_sales` = per-member CLV (full history, not bounded to `business_date`) |
| `mart_daily_customer_acquisition` | `tenant_id, business_date, channel` | Tenant + channel | `Mart::DailyCustomerAcquisition` | Channel = first identified **order** channel (proxy; no enrolment-channel in source) |
| `mart_daily_members_by_region` | `tenant_id, business_date, state_code` | State | `Mart::DailyMembersByRegion` | Regional retention/growth **not** in mart (returned as 0 in UI) |
| `mart_daily_customer_churn` | `tenant_id, business_date` | Tenant | `Mart::DailyCustomerChurn` | Snapshot as of run date; sum `reactivated_members`; latest row for at-risk/churned/total |
| `mart_hourly_member_activity` | `tenant_id, business_date, hour` | Tenant | `Mart::HourlyMemberActivity` | Members by time of day — average per hour in query layer |
| `mart_daily_loyalty_tiers` | `tenant_id, business_date, tier` | Tenant | `MartFamily::LoyaltyTiers` | HH `member_count` = enrolled roster that day (as-of `int_hh_synthetic_member_tier_history`); sales transacting. MK transacting fallback. Laravel snapshots last day in the filter. |
| `mart_monthly_loyalty_tiers` | `tenant_id, month, tier` | Tenant | `MartFamily::LoyaltyTiers` | Month-end roster snapshot; sales transacting |
| `mart_daily_loyalty_points` | `tenant_id, business_date` | Tenant | `MartFamily::LoyaltyPoints` | MK MP API; HH synthetic overlay (`fct_hh_order_loyalty_points`) |
| `mart_monthly_loyalty_points` | `tenant_id, month` | Tenant | `MartFamily::LoyaltyPoints` | Monthly sibling |
| `mart_daily_member_overview` | `tenant_id, business_date` | Tenant | `Mart::DailyMemberOverview` | Additive enrolment (`new_members`) + member receipt spend (`total_net_sales`, `receipt_count`, `visitor_members`). Tenant-wide — outlet filter does not slice. Overview New members sparkline uses this mart's daily `new_members` (same enrolment rule as the headline). Overview KPIs on daily/weekly/custom: `MemberOverviewQuery::summary()` sums additives and recomputes person-metrics (`period_returning_members`, `repeat_visit_rate`, `avg_clv`) from `mart_member_visit_frequency` + `mart_top_members` over the window — do not SUM daily KPI ratios or `visitor_members` for returning counts. |

### Member — timeless (no `business_date`)

| dbt model | Grain | Laravel | Notes |
|-----------|-------|---------|-------|
| `mart_customer_rfm` | `tenant_id, member_key` | `Mart::CustomerRfm` | Trailing 12 months; full rebuild; R×F segments + `net_sales_12m` |
| `mart_customer_cohorts` | `tenant_id, cohort_month, period_offset` | `Mart::CustomerCohorts` | Enrolment month × months since; not filtered to dashboard period |

### Monthly-only (no daily sibling)

| dbt model | Grain | Laravel | Daily/custom period behaviour |
|-----------|-------|---------|--------------------------------|
| `mart_monthly_member_overview` | `tenant_id, month` | `Mart::MonthlyMemberOverview` | Overview KPI row for **monthly** period: `new_members` (enrolment), `period_returning_members`, `repeat_visit_rate`, `avg_spend_per_visit`, `avg_clv`. Daily/weekly/custom periods use `mart_daily_member_overview` + query-time recompute (`Mart::DailyMemberOverview`, `MemberVisitFrequency`, `TopMembers`). Sparklines use daily marts. |
| `mart_monthly_active_members` | `tenant_id, month` | `Mart::MonthlyActiveMembers` | Return-cycle percentiles for Active Member subtext; daily headline + sparkline from `mart_daily_active_members` as of filter end date |
| `mart_member_monthly_mix` | `tenant_id, month` | `Mart::MonthlyMemberMix` | New vs returning — 6-month panel; daily analog is `mart_daily_member_activity` (8-day growth trend) |

Do not `SUM` or `AVG` monthly overview rows across days to approximate a custom range. For non-month periods use `mart_daily_member_overview` additives plus window recompute — not a query trick on monthly tables.

## Common recipes

**Performance Customers (any daily/weekly/custom range):**

```sql
SELECT COUNT(DISTINCT customer_key)
FROM marts.mart_daily_customer_visits_by_outlet
WHERE tenant_id = :tenant_id
  AND business_date BETWEEN :start AND :end;
```

**Member channel breakdown:** `MartFamily::MemberChannelBreakdown` → `SUM(net_sales)`, `SUM(total_orders)` grouped by channel.

**Churn panel:** latest `business_date` in window for at-risk/churned/total; `SUM(reactivated_members)` across window.

**Refresh:** from `data-pipeline/dbt/dashboard`, set up the environment as `data-pipeline/AGENTS.md` says, then run dbt for the marts you need (e.g. `dbt run --select mart_daily_customer_visits_by_outlet+`).

## Related docs

- [CONTEXT.md](./CONTEXT.md) — Customer / Member / Guest glossary
- [HH_EIOS_MART_DATA_GAPS.md](./HH_EIOS_MART_DATA_GAPS.md) — HH mart coverage
- [docs/dashboard-missing-marts.md](../../docs/dashboard-missing-marts.md) — product panels vs mart backlog (repo root)
