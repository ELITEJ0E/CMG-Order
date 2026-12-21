# Handoff: split sales marts into a batch layer and a speed layer

**Repo / branch:** `feature/dashboard` (Genie warehouse, Hungry House, tenant 3)
**Builds on:** Sync commit `67c397f` (dlt ingest, then `dbt build`)

> **Status (2026-10-22): built.** ADR-003 "Batch and speed layers" records what was built and why it differs from this plan:
> - The batch boundary sits in `fct_orders` and `fct_order_items`, not in each mart.
> - The speed layer is a table refreshed on Sync (`fct_speed_orders`, `dbt run -s tag:speed`) with views over it, not views over raw. Views over raw took 2.9 s per read, and dbt's `DROP ... CASCADE` would remove views built on staging views.
> - Monthly marts still group by `ordered_at`. Both branches derive `ordered_at` from `business_date`, so the month is the same either way.
> - Dashboard reads (period KPIs, Live Updates) are the dashboard session's.

## Problem

Today the Sync button runs the full pipeline: dlt ingest, then `dbt build` over the whole project. That causes two problems:

1. **Open and closed periods are mixed.** Today's unfinished business day is written into the same `mart_daily_*`, `mart_hourly_*` and `mart_monthly_*` tables as closed days. Period KPIs include partial figures.
2. **Sync is too slow and expensive.** Every click recompiles and runs every model and every test, even though only the current day has changed.

## Decision: Lambda-style layering

| Layer | Holds | Refreshed | Materialization |
|---|---|---|---|
| **Batch layer** | Closed business days only (`business_date <= watermark`) | Nightly job (03:00 MYT) | Existing incremental marts |
| **Speed layer** | Open business days only (`business_date > watermark`) | On every Sync | Lightweight models, recomputed in full |
| **Serving layer** | Batch rows plus speed rows, for "period to now" reads | On read | `UNION ALL` view |

The **watermark** is the last business date the batch layer has closed. The speed layer is defined relative to the watermark, **not the wall clock**. That keeps the two layers disjoint and gap-free:

- Between midnight and the nightly run, yesterday is not closed yet. It stays in the speed layer, so it doesn't disappear from the dashboard.
- If a nightly run fails, the speed layer temporarily covers two or more days until the batch layer catches up.
- Use one watermark per tenant, not per outlet. With a per-outlet watermark, outlets with no sales on a day would drift apart.

## Tasks

### 0. Measure first (before writing code)

Time a current Sync and break it down: dlt ingest, `dbt` parse/compile, model runs, tests. Report the numbers. This decides how far task 3 goes. If ingest dominates, the speed-layer savings are small and we should talk before continuing.

### 1. One definition of the business date

- Add a dbt macro `current_business_date()` that returns the date in `Asia/Kuala_Lumpur`. Make it able to take a cutover hour later (default midnight).
- Don't use Postgres `current_date`: it is in UTC and would close the day at 08:00 MYT.
- Monthly marts group by `ordered_at`, while daily marts use `business_date`. Move the monthly marts to `business_date`.

### 2. Batch layer (closed days only)

- Every historical mart filters `business_date < {{ current_business_date() }}`.
- Fix period closing in `affected_periods`. Today the marts rebuild only dates that received new rows, so yesterday would never be closed after midnight. Also take every closed date newer than the mart's current maximum:
  ```sql
  or (business_date > (select max(business_date) from {{ this }})
      and business_date < {{ current_business_date() }})
  ```
- Expose the watermark, for example a small model or view `batch_watermark(tenant_id, closed_through_date)`. Downstream models and the app read it from there instead of repeating `max()` queries.
- Tag batch models `batch`. The nightly job runs `dbt build -s tag:batch+` with tests.

Files: `dbt/models/marts/mart_daily_sales_by_outlet.sql`, `mart_hourly_*`, `mart_monthly_*`

### 3. Speed layer (open days only)

- Add `mart_speed_sales_hourly` and `mart_speed_sales_by_outlet`, filtered `business_date > (select closed_through_date from batch_watermark)`.
- Tag them `speed`.
- Preferred: make them **views over the raw/staging tables dlt writes**. Then Sync is dlt ingest only, with no dbt run. Check first that the staging models they depend on are views. They must not read `fct_orders`, because that table only refreshes when dbt runs. dlt already merges on `order_id`, so raw is deduplicated.
- Fallback, if views are too slow on read: tables, with Sync running `dbt run -s tag:speed` (no `build`, no tests, no upstream selection).
- Use the same `order_status = 'completed'` sales definition as the batch marts. Put it in a shared macro so the two layers can't drift.

### 4. Serving layer

- Add serving views (`UNION ALL` of batch plus speed) only for reads that need "period to now". The layers are disjoint by construction, so no dedup is needed.

### 5. Sync and dashboard wiring

- **Sync button:** dlt ingest, then the speed refresh (nothing, if views; `dbt run -s tag:speed`, if tables).
- **Nightly job:** dlt ingest, then `dbt build -s tag:batch+`.
- **Period KPIs** (`SalesMetricsQuery::salesCoverageAsOf`): read the batch layer, labelled with the watermark, for example "to 21 Oct". Or read the serving view if the product wants today included. Ask before choosing.
- **Live Updates band** (`LiveTradingQuery`, currently uncommitted in the dashboard agent's work): read the speed layer. Its "same time last week" comparison reads the batch hourly mart.

## Acceptance criteria

- No row with `business_date > watermark` exists in any batch mart.
- No row with `business_date <= watermark` exists in any speed model.
- For a test day, the serving totals equal a full-rebuild total computed directly from `fct_orders`.
- A Sync between 00:00 and 03:00 still shows yesterday.
- Sync wall time is reported before and after.

## Known trade-off (accepted)

A late change to a closed day (a refund or unvoid on an order from a past day) reaches the batch layer at the next nightly run, not on Sync. History is eventually consistent overnight. Today's figures are near-real-time.

## Out of scope / open (don't decide these)

- **Late-arriving changes in ingestion:** moving the `txn_order` cursor from `created_at` to `updated_at` and re-reading `txn_order_item`/`txn_payment` by changed `order_id`. This is blocked until EIOS confirms that `updated_at` changes on void, unvoid and refund. Local data can't confirm it, because every HH order has `updated_at` = 10 Aug 2026.
- **Refund status mapping:** the HH status map has only `COMPLETED`/`VOID`/`VOIDED`, so refunds would map to `unknown`. This waits for EIOS.
- **Business-day cutover hour** (midnight vs 04:00 for late-trading outlets).
- **Which day a late refund changes** (the order's own day vs the refund date).
