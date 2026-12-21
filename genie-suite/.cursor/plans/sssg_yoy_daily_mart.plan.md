---
name: SSSG YoY daily mart
overview: Compute year-over-year same-store sales growth from `mart_daily_sales_by_outlet` for daily, weekly, and monthly periods, with outlet eligibility gated by operation dates in `dim_outlets`.
todos:
  - id: filter-ranges
    content: Add dateRange() on DashboardFilters for daily/weekly/monthly; samePeriodPreviousYearDateRange() for YoY comparison
    status: completed
  - id: daily-query
    content: Extend DailyMartQuery to filter by resolved business_date range; support outlet totals grouping
    status: completed
  - id: sssg-refactor
    content: Refactor outletPerformance/SSSG to daily mart using current range + same period prior year
    status: completed
  - id: dbt-dates
    content: Add start/stop_operation_date through stg → int → dim_outlets (+ schema.yml)
    status: completed
  - id: dim-outlet-model
    content: Add DimOutlet analytics model with date casts
    status: completed
  - id: sssg-filter
    content: Filter SalesOutletPerformanceQuery by maturity vs previousRange and stop vs currentRange
    status: completed
  - id: api-labels
    content: OutletPerformanceSummaryResource comparison labels (vs same day/week/month last year)
    status: completed
  - id: tests
    content: Unit tests for range resolution, YoY SSSG, eligibility exclusions, and sparkline
    status: completed
  - id: fake-source
    content: Add StoreStart/StopOperationDate to fake MasterStore rows
    status: completed
isProject: false
---

# YoY SSSG via daily sales mart + outlet eligibility

## Decisions

1. **One mart for SSSG:** use `mart_daily_sales_by_outlet` for all SSSG — one code path, no dual-mart routing.
2. **YoY comparison (locked):** compare current period to the **same calendar period one year earlier** via `samePeriodPreviousYearDateRange()`. Not prior day/week/month.
3. **Eligibility at query time:** filter stores via `core.dim_outlets` operation dates before aggregating growth.
4. **Summary KPIs unchanged:** keep [`SalesMetricsQuery::summary`](backend-laravel/app/Services/Sales/SalesMetricsQuery.php) on the monthly mart; only `outletPerformance` / SSSG uses the daily mart.

**Scope v1 periods:** `daily`, `weekly`, `monthly`. Skip quarterly / half-yearly / yearly / custom.

## Period → date ranges

[`DashboardFilters`](backend-laravel/app/Services/Dashboard/DashboardFilters.php) resolves current and YoY comparison ranges.

Add optional anchor `date` (Y-m-d) for daily/weekly. Monthly keeps existing `month` + `year`.

| Period | Current range (`dateRange`) | YoY comparison (`samePeriodPreviousYearDateRange`) |
|--------|----------------------------|-----------------------------------------------------|
| `daily` | that calendar day (`date`) | same calendar day one year earlier |
| `weekly` | ISO week containing `date` (Mon–Sun) | same ISO week one year earlier |
| `monthly` | calendar month from `month`+`year` | same calendar month one year earlier |

`previousDateRange()` (prior day/week/month) exists for other dashboard use but is **not** used for SSSG.

## Outlet eligibility (locked)

A store is included in SSSG / top-low only when **all** of:

1. **Mature vs YoY comparison period:** `start_operation_date <= previousRange.start − 12 months`  
   (the YoY comparison period is fully covered by ≥12 months of operating history)
2. **Open through current period:** `stop_operation_date` is null **or** `>= currentRange.end`
3. **Comparable sales:** present in current + YoY outlet totals, and YoY-period net > 0

Stores with null `start_operation_date` are **excluded**.

Example (monthly May 2026 → YoY May 2025): start on/before `2024-05-01`; stop null or on/after `2026-05-31`.

## Architecture

```mermaid
flowchart LR
  filters[DashboardFilters]
  current[dateRange]
  yoy[samePeriodPreviousYearDateRange]
  dim[dim_outlets dates]
  daily[mart_daily_sales_by_outlet]
  eligible[eligible source_outlet_ids]
  sssg[SSSG + top/low + sparkline]
  filters --> current
  filters --> yoy
  current --> eligible
  yoy --> eligible
  dim --> eligible
  current --> daily
  yoy --> daily
  daily --> sssg
  eligible --> sssg
```

## Data path (dbt)

Raw columns on [`MasterStore`](data-pipeline/docs/dlt_raw_eios_schema_handoff.json). Carried through:

1. [`stg_eios_outlets.sql`](data-pipeline/dbt/models/staging/stg_eios_outlets.sql) — cast `StoreStartOperationDate` / `StoreStopOperationDate`
2. [`int_outlets_canonical.sql`](data-pipeline/dbt/models/intermediate/int_outlets_canonical.sql) — pass through
3. [`dim_outlets.sql`](data-pipeline/dbt/models/core/dim_outlets.sql) — pass through
4. Document columns in [`schema.yml`](data-pipeline/dbt/models/core/schema.yml) under `dim_outlets`

No mart column changes; eligibility is applied at query time against `core.dim_outlets`.

## App path (Laravel)

1. [`SalesOutletPerformanceQuery`](backend-laravel/app/Services/Sales/SalesOutletPerformanceQuery.php) extends `DailyMartQuery`:
   - Load current + YoY outlet totals from the daily mart
   - Filter by eligible `source_outlet_id`s from [`DimOutlet`](backend-laravel/app/Models/Core/)
   - Aggregate same-store growth: `(currentTotal − yoyTotal) / yoyTotal × 100`
   - Monthly sparkline: MTD YoY same-store growth by day-of-month
2. [`OutletPerformanceSummaryResource`](backend-laravel/app/Http/Resources/OutletPerformanceSummaryResource.php) — comparison labels:
   - daily → "vs same day last year"
   - weekly → "vs same week last year"
   - monthly → "vs same month last year"

## Tests

- [`DashboardFiltersTest`](backend-laravel/tests/Unit/DashboardFiltersTest.php): `dateRange`, `samePeriodPreviousYearDateRange` for daily/weekly/monthly (edge: Jan → Dec prior year; week spanning year boundary)
- [`MonthlySalesMetricsQueryTest`](backend-laravel/tests/Unit/MonthlySalesMetricsQueryTest.php):
  - YoY ranking and aggregate SSSG via `rebuildDailySalesMart()`
  - Immature store excluded even when both periods have sales
  - Stopped store excluded when `stop_operation_date` < current period end
  - Monthly sparkline (MTD YoY by day)
- Seed `core.dim_outlets` in SSSG tests via `seedDimOutlets()`
- [`fake_source.py`](data-pipeline/eios/fake_source.py) — `StoreStartOperationDate` / `StoreStopOperationDate` on fake MasterStore rows

## Out of scope

- Prior-period SSSG (MoM / WoW / DoD) — YoY only
- Quarterly / half-yearly / yearly / custom period logic
- Cockpit UI for period/day/week pickers (backend + API filters only)
- Moving sales summary KPIs off the monthly mart
- New dbt mart models
- Laravel `outlets` / genie.dbml columns (analytics `dim_outlets` is the SSSG source of truth)
