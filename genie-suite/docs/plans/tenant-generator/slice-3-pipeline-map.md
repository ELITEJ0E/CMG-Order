# Slice 3 map: Demo orders into the Dashboard's hourly graphs through a `genie` source

**Status:** exploration, 2026-12-02, read-only. Paths are from the repo root; `dp/` is `data-pipeline/`, `dbt/` is `data-pipeline/dbt/dashboard/`, `dash/` is `apps/dashboard/`. Already covered elsewhere and not repeated: [findings.md](findings.md) §1 and §4 (pipeline flow, `--full-refresh`), [slice-2-cdp-map.md](slice-2-cdp-map.md) §3 (CDP `pos_orders` columns with migration lines).

Dev warehouse facts (read-only `psql` on `genie_analytics`, 2026-12-02):
- Raw schemas: `raw_mk_eios`, `raw_hh_eios`, `raw_mk_mp_api`, `raw_sb_eios_mock`, `raw_sb_csv`, `raw_eios_mock`, `raw_gp_*`, `raw_csv_staging`, each with a dlt `<name>_staging` twin. All owned by `dashboard_raw_loader`.
- `core.batch_watermark`: Tenant 1 at 2026-05-04, Tenant 3 at 2026-10-22. So `speed_floor()` is 2026-05-04 today.
- `core.fct_orders`: `ordered_at`, `submitted_at`, `completed_at` are `timestamp without time zone`. Amounts are `numeric` in **ringgit**: the average `total_amount` is 110.12 for Tenant 1. Rows for data sources 101 and 103 only.
- `marts.mart_hourly_sales_by_outlet` columns: `business_date date, hour int, tenant_id bigint, outlet_id varchar, outlet_name text, channel, channel_display, order_type, order_type_display text`, then the measures, then `refreshed_at timestamptz`.

## §1 The hourly graph

**The pages and cards that read orders by hour.** All read `Mart::HourlySales` unless noted.

- **Overview "Live Updates"** (`CardId::TodayLiveUpdates`, `dash/app/Services/Cards/CardRegistry.php:182`; on the standard board, `:36-45`).
  - `LiveUpdatesCards` → `LiveTradingQuery` (`dash/app/Services/Sales/LiveTradingQuery.php:41`, `:84`, `:152`).
  - "Today" is the latest `business_date` in the hourly serving view, with `DateWindow::open()`, which has no bounds (`dash/app/Services/Dashboard/Mart/DateWindow.php:44-47`).
  - It compares against the same day a week earlier.
  - Outlets in scope come from `DimOutlet` (`LiveTradingQuery.php:128-143`: `start_operation_date` and `stop_operation_date` bound it).
- **Any trend chart with a one-day period.**
  - `TrendInterval::forDays` gives `Hour` for 1 day or less (`dash/app/Data/Shared/TrendInterval.php:26-35`).
  - `TrendSeries` then reads the mart's `hourly()` form (`dash/app/Services/Dashboard/TrendSeries.php:56-61`, `:161`). `Mart::hourly()` maps DailySales to HourlySales (`dash/app/Services/Dashboard/Mart/Mart.php:384-393`).
- **Sales "Daypart Mix" and the "Dayparts" section** (`CardRegistry.php:190`, `:219-222`).
  - `SalesMixLens::Daypart → Mart::HourlySales` (`dash/app/Services/Sales/SalesMixLens.php:80`). The daypart is `CASE WHEN hour BETWEEN …` (`:85-93`).
  - `SalesMixPage::tops` also reads the hourly mart (`dash/app/Services/Sales/SalesMixPage.php:165`).
- **Operations "By Hour" and "Weekday and Hour"** (`dash/app/Services/Operations/OperationsHours.php:12-58`).
  - These read `Mart::HourlyOrderLifecycle`, not sales.
  - They exist only for the time measures prep, serve and delivery (`OperationsMeasure::lifecycleColumn`, `dash/app/Services/Operations/OperationsMeasure.php:35-41`).
  - `HAVING SUM(<col>_order_count) > 0` (`OperationsHours.php:48`) drops every hour that has no timed order. See the open questions.
- **AI Daily Briefs** also read the hourly mart (`dash/app/Services/AiEngine/DailyBriefs.php:168`).

**Model and table.**
- `HourlySalesByOutlet` reads `marts.mart_serving_hourly_sales_by_outlet` (`dash/app/Models/Marts/HourlySalesByOutlet.php:13`). Its descriptor has outlet, channel and order type (`Mart.php:159`).
- `HourlyOrderLifecycleByOutlet`: `Mart.php:166`.
- **Every read goes through `MartScope::apply`** (`dash/app/Services/Dashboard/Mart/MartScope.php:26-85`):
  - `forTenant($tenantId)`: the Tenant's warehouse plus `where tenant_id = ?` (`dash/app/Models/WarehouseModel.php:26-29`). A missing Tenant throws `TenantNotPlaced` (`MartScope.php:47-49`).
  - then `whereIn('outlet_id' | 'channel' | 'order_type')` from the filters (`:56-77`);
  - then the date predicate of the grain;
  - under Today, also `hour <= LiveHour`.

**dbt lineage of the hourly view.**
```
mart_serving_hourly_sales_by_outlet (view)        dbt/models/marts/serving/mart_serving_hourly_sales_by_outlet.sql:3-11
 = serving_rows(mart_hourly_sales_by_outlet, 'hour', sales_rows(speed_orders(), 'hour', 'max(orders.ingested_at)'))
   batch rows ≤ watermark  ∪  speed rows > watermark            dbt/macros/layers.sql:148-159
 ├ mart_hourly_sales_by_outlet (incremental, delete+insert)   dbt/models/marts/mart_hourly_sales_by_outlet.sql:1-8
 │   sales_rows(batch_orders('hour'), 'hour')                 dbt/macros/mart_rows/sales_rows.sql:5-31
 │   └ core.fct_orders (merge on order_key, closed days)      dbt/models/core/fct_orders.sql:1-86
 │       └ int_orders_canonical (ephemeral)                   dbt/models/intermediate/int_orders_canonical.sql
 │           ├ stg_eios_orders  + int_eios_order_item_aggregates (← stg_eios_order_items)
 │           └ stg_eios_hh_orders + int_eios_hh_order_item_aggregates (← raw txn_order_item, txn_order)
 │                                + int_hh_synthetic_campaign_attribution
 ├ core.fct_speed_orders (tag speed, open days)             dbt/models/core/fct_speed_orders.sql:39-49  (← int_orders_canonical)
 ├ core.batch_watermark (max business_date per tenant from fct_orders)  dbt/models/core/batch_watermark.sql:18-23
 └ core.dim_outlets (left join on outlet_key for the outlet name)   sales_rows.sql:19-20
```
- **Hour:** `extract(hour from orders.ordered_at)::int` (`dbt/macros/layers.sql:27-29`).
- **`ordered_at`:** `business_date::timestamp + order_time::time` (`int_orders_canonical.sql:16`, `:70`). It is naive local time, always on the date of `business_date`.
- **Monthly marts** take `date_trunc('month', ordered_at)` (`layers.sql:24-26`). `assert_serving_grains_agree` checks that daily, hourly and monthly agree per Tenant and month (`dbt/tests/assert_serving_grains_agree.sql:1-20`).
- **Rows kept:** `is_complete_order`, `order_status = 'completed'` (`dbt/macros/is_revenue_order.sql:1-3`).
- **Measures:** `sales_measures` (`dbt/macros/sales_measures.sql:6-14`). `total_orders = count(*)`, and the sums cover `gross_amount`, `total_amount`, `discount_amount`, `service_charge_amount` and `tax_amount`.
- **Outlet name:** `coalesce(dim_outlets.display_name, orders.source_outlet_name)` (`sales_rows.sql:10`).
- **Lifecycle mart:** same grain and inputs (`dbt/macros/mart_rows/order_lifecycle_rows.sql:10-122`). It sums seconds only when `submitted_at`, `kitchen_at` and `ready_at` are set and ordered.

**What the page filters need.**
- **Outlet filter:** `core.dim_outlets` for the Tenant, by `source_outlet_id`, labelled `coalesce(display_name, outlet_name)` with `region_name` (`dash/app/Services/Dashboard/DashboardFilterOptions.php:32-49`).
  - `id` must equal the marts' `outlet_id` (= `fct_orders.source_outlet_id`), because the filter is `whereIn('outlet_id', …)`.
- **Channel and order-type filters:**
  - The options are `core.dim_eios_value_aliases` (from the seed `seed_eios_value_displays`). Only values present in `MonthlySalesByOutlet` for the Tenant are kept (`DashboardFilterOptions.php:117-172`).
  - When none of the present values is an alias, the raw values are shown as their own labels (`:150-156`).
  - Known aliases (`dbt/seeds/seed_eios_value_displays.csv`): channel `pos` → "POS", `store`, `qr`, `kiosk` and others; order_type `dinein` → "Dine-in", `takeaway` → "Takeaway", `pickup`, `delivery` and others.
  - **There is no `dine_in` alias.**
- **"Data available" caption:** `DataHorizon::read` = `min(business_date)` of `DailySalesByOutlet` for the Tenant (`dash/app/Services/Dashboard/DataHorizon.php:43-49`). It is cached per last Sync (`:35-38`).
- **Live Updates outlet count:** `DimOutlet` rows whose operation dates cover the day (`LiveTradingQuery.php:128-143`).

**Minimum staging inputs for non-empty hourly sales, with working filters:**
1. **Orders**, in `int_orders_canonical`'s column contract (§2). Each needs `order_status='completed'`, `business_date`, `ordered_at`, `source_outlet_id`, `channel` and `order_type` aliases, and `gross_amount`, `total_amount`, `discount_amount`, `service_charge_amount` and `tax_amount` in ringgit.
2. **Outlets**, in `int_outlets_canonical`'s contract (§2), with the same `source_outlet_id` and `data_source_id`, so `outlet_key` matches. Without them the marts still fill (the name falls back to `source_outlet_name`), but the outlet filter list is empty and Live Updates counts 0 outlets in scope.
3. **Payments:** only `orders.payment_method` (a text column on the order), for the payment-method marts (`dbt/macros/mart_rows/payment_method_sales_rows.sql:11`). No payments model exists.
4. **Order items and products:** not needed for any hourly sales graph. They feed menu marts and `fct_order_items` only (`dbt/macros/order_items_canonical.sql`, `dbt/models/intermediate/int_products_canonical.sql`). Without them the menu cards stay empty.
5. **Lifecycle clocks** (`submitted_at`, `kitchen_at`, `ready_at`): needed only for the Operations hour charts.

## §2 Canonical models that union per-source staging

Every union is hard-coded: `select * from ref('stg_eios_…') union all select * from ref('stg_eios_hh_…')`. Nothing toggles per source. There are no vars and no `enabled:` configs (`grep enabled|var(` finds only the three source-schema vars). The full list of staging refs outside staging is the `grep "ref('stg_"` result below.

**`int_orders_canonical`** (`dbt/models/intermediate/int_orders_canonical.sql`)
- **Structure:**
  - CTE `mk_orders` (`:1-53`) reads `stg_eios_orders` left join `int_eios_order_item_aggregates`.
  - CTE `hh_orders` (`:55-113`) reads `stg_eios_hh_orders` left join `int_eios_hh_order_item_aggregates` and `int_hh_synthetic_campaign_attribution`.
  - `orders` = `select * from mk_orders union all select * from hh_orders` (`:115-119`). The union is positional, so a new CTE must emit the same columns in the same order.
  - The final select adds `outlet_key`, `channel_display` and `order_type_display` (`:121-129`).
- **Column contract** (in order, `:3-46`):
  ```
  order_key, tenant_id, data_source_id, ingested_at, source_order_id, source_outlet_id, source_outlet_name,
  business_date, ordered_at, total_amount, total_before_rounding_amount, rounding_amount, gross_amount,
  discount_amount, tax_amount, order_status, channel, order_type, currency, payment_method, source_channel,
  source_coupon_name, coupon_name, coupon_amount, source_user_id, customer_phone, source_order_status,
  source_payment_method, service_charge_amount, tax_rate, submitted_at, kitchen_at, ready_at, completed_at
  ```
- **`order_key`** = `generate_surrogate_key([data_source_id, business_date, source_outlet_id, source_order_id])` (`:3-8`). **`outlet_key`** = `surrogate(data_source_id, source_outlet_id)` (`:123-126`).
- **`tenant_id`, `data_source_id`, `ingested_at`:** passed straight from the raw lineage columns that dlt stamps (§4).
- **`business_date`:**
  - MK: `cast("ORT_DATE" as date)` (`dbt/models/staging/stg_eios_orders.sql:8`).
  - HH: `coalesce(submitted_at, created_at)::date` (`dbt/models/staging/stg_eios_hh_orders.sql:35`).
  - Neither converts the time zone; findings §1 says the EIOS clocks are naive Malaysian time.
- **`ordered_at`:** `business_date::timestamp + coalesce(order_time::time, '00:00')` (`:16`, `:70`). `order_time` is text: MK `"ORT_TIME"` (`stg_eios_orders.sql:9`), HH `to_char(…, 'HH24:MI:SS')` (`stg_eios_hh_orders.sql:36`).
- **`gross_amount`:** `subtotal_amount + aggregates.discount_amount`, null when 0 (`:20-23`). `discount_amount` comes from the item aggregates (`:24`).
- **Status, channel, order_type:**
  - MK: `map_eios_value(source_col, map_type)` over `seed_eios_value_maps`, default `'unknown'` (`dbt/macros/map_eios_value.sql:3-17`). HH: `map_eios_hh_value` over `seed_eios_hh_value_maps`.
  - order_type then goes through `eios_order_type_group`, which strips `_now` and `_timed` (`map_eios_value.sql:24-26`).
  - Seed values (`dbt/seeds/seed_eios_value_maps.csv`): status `NEW` and `COMPLETED` → `completed`, `VOID` → `voided`; channel `POS` → `pos`; order_type `DINE_IN` → `dinein`, `TAKEAWAY` → `takeaway`.
  - Any unmapped value becomes `unknown` and never counts.
- **`currency`:** the literal `'MYR'` (`:31`, `:83`). **`tax_rate`:** null.

**`int_order_items_canonical`** = macro `order_items_canonical()` (`dbt/macros/order_items_canonical.sql:10-118`)
- Unions `stg_eios_order_items` and `stg_eios_hh_order_items` (`:43-47`). It inner joins the union of `stg_eios_orders` and `stg_eios_hh_orders` (only `data_source_id, business_date, source_outlet_id, source_order_id, order_time`) for `order_time` (`:48-68`).
- **Line contract:** `tenant_id, data_source_id, ingested_at, source_order_id, source_outlet_id, business_date, source_line_seq, source_line_sub_seq, source_product_code, source_item_status, category_name, quantity, unit_price, gross_amount, line_total_amount` (`:12-27`).
  - MK staging also emits `data_stamp` (`dbt/models/staging/stg_eios_order_items.sql:17`), so `select *` from HH must have the same count. Check the HH model before adding a third.
- **Downstream:** `fct_order_items` and `fct_speed_order_items` → `cost_order_items()` (`dbt/macros/cost_order_items.sql`). That treats any `data_source_id` not in `stg_eios_hh_order_items` as MK (the recipe-cost path, `:33`), so a genie line would get no ideal cost.

**`int_eios_order_item_aggregates` / `int_eios_hh_order_item_aggregates`**: one per source, each joined by its own CTE in `int_orders_canonical`. Output: `order_key, data_source_id, business_date, source_outlet_id, source_order_id, total_before_discount_amount, discount_amount` (`dbt/models/intermediate/int_eios_hh_order_item_aggregates.sql:1-11` describes the shared shape).

**`int_outlets_canonical`** (`dbt/models/intermediate/int_outlets_canonical.sql`)
- `select * from stg_eios_outlets union all select * from stg_eios_hh_outlets` (`:27-31`). It left joins `stg_eios_regions` (MK only) on `data_source_id, source_region_id` (`:32-34`) and `int_outlet_display_aliases` (`:46-48`).
- **Staging contract** (`dbt/models/staging/stg_eios_hh_outlets.sql:1-20`):
  `tenant_id, data_source_id, ingested_at, source_outlet_id, outlet_name, outlet_code, outlet_address, outlet_city, outlet_state, outlet_zip, outlet_country, outlet_phone, outlet_email, timezone, source_region_id (bigint), outlet_status, start_operation_date (date), stop_operation_date (date)`.
  `dim_outlets.source_outlet_id` is `varchar`, `source_region_id` `bigint` (dev psql).
- **`int_outlet_display_aliases`** joins name-keyed seeds to MK and HH outlets only (`dbt/models/intermediate/int_outlet_display_aliases.sql:10-38`). A genie outlet gets no alias: `display_name = outlet_name`.
- **`dim_outlets`:** incremental merge on `outlet_key`, picking rows with `ingested_at` > that `data_source_id`'s max (`dbt/models/core/dim_outlets.sql:42-47`).

**`int_products_canonical`**: `stg_eios_products` (plus a null `item_class`) `union all stg_eios_hh_products` (`dbt/models/intermediate/int_products_canonical.sql:26-28`). Not needed for hourly.

**Channels, order types and status:** no union model. They are per-source macros over seeds, applied inside each source's CTE (above). Display labels come from `eios_channel_display` and `eios_order_type_display` over `seed_eios_value_displays` (`map_eios_value.sql:29-51`), applied once after the union (`int_orders_canonical.sql:127-128`).

**`fct_orders`** (`dbt/models/core/fct_orders.sql`)
- Merge on `order_key`; unique index; index on `(data_source_id, ingested_at)` (`:1-10`).
- Takes `business_date < current_business_date()` (`:37`). On incremental runs it takes rows with `ingested_at > max(ingested_at)` or `business_date > max(business_date)` of the same `data_source_id` (`:21-44`). A new `data_source_id` loads in full.
- Tested unique on `(data_source_id, business_date, source_outlet_id, source_order_id)` (`dbt/models/core/schema.yml:31-45`).

**`fct_speed_orders`** (`dbt/models/core/fct_speed_orders.sql`)
- `int_orders_canonical` where `business_date > speed_floor()` and after the Tenant's watermark, or every day when the Tenant has none (`:39-49`).
- Recomputed in full on each refresh (`replace_rows_in_place`, tag `speed`).
- `meta.raw_indexes` names the raw date indexes it relies on (`:11-16`).

**Time zones.**
- No model converts a time zone. Business dates are calendar days in `shared.business_timezone()`, which is `var('business_timezone', 'Asia/Kuala_Lumpur')`.
- `current_business_date()` is `run_started_at` in that zone (`dp/dbt/shared/macros/current_business_date.sql:7-23`).
- **Implied for genie:** `placed_at`/`completed_at` arrive as `+08:00` ISO strings. dlt may type them `timestamptz` (unverified; pin with column hints). Staging must turn them into naive local time (`at time zone` the outlet's or the Tenant's zone) before `ordered_at` is built.
- To keep `ordered_at` on `business_date`'s date, as EIOS does, build it as `business_date + (placed_at local)::time`. An order placed after midnight then stays in its trading day's month, as `assert_serving_grains_agree` expects.

**ADRs that bind a new source.**
- **ADR-004** (`docs/adr/004-canonical-key-composition-and-source-retention.md:27-30`, `:45-51`):
  - Every surrogate key leads with `data_source_id`; `tenant_id` is never in a key.
  - `order_key = surrogate(data_source_id, business_date, source_outlet_id, source_order_id)`.
  - `data_source_id` must be stable: reusing one keeps keys, a new one re-keys history and duplicates rows (merge never retires keys).
- **ADR-007** (`docs/adr/007-source-document-raw-landing.md:20-34`):
  - "Document sources (REST APIs, document databases)" land as a document key column + lineage + `payload jsonb` (the complete document), with a latest-only merge on the key. Staging extracts the fields.
  - "Tabular sources" land relational and verbatim.
  - Helper: `dp/ingestion/source_document.py:39-52`. `mp_api` uses it; the `csv` loader carries `jsonb`, as `raw_mk_mp_api` shows.
  - A Genie POS order is a nested JSON document (order + lines + payments), so ADR-007 points to the `payload` shape. See the open questions.
- **ADR-018 decision 6** (`docs/adr/018-cdp-data-ownership-and-flow.md:29`): "**POS → warehouse:** `raw_genie_pos`, like any other Source." That names one schema, not `raw_<slug>_genie`. See the open questions.
- **PRODUCT.md:48-49:** "Each product owns its data. No product reads a table another one builds." and "Personal data stays in the CDP's own database." So the Dashboard's raw has no customer phone, name or email. `fct_orders.customer_phone` and `source_user_id` would be null for genie.

## §3 Source selection in dbt

- **Vars** (`dbt/dbt_project.yml:28-33`):
  ```yaml
  vars:
    isolated_tenants: []          # unused anywhere (grep)
    eios_raw_schema: raw_mk_eios
    eios_hh_raw_schema: raw_hh_eios
    mp_api_raw_schema: raw_mk_mp_api
  ```
- **Source definitions:** `schema: "{{ var('eios_raw_schema', 'raw_mk_eios') }}"` (`dbt/models/staging/eios_sources.yml:4-6`), likewise `eios_hh_sources.yml:4-6` and `mp_api_sources.yml:6`. Each has `quoting: identifier: true` (EIOS's mixed-case table names).
- **No model is disabled when its source is missing.** Every staging model is a view (`dbt_project.yml:37-40`), so the build needs every raw schema and table that staging selects (findings "Blockers").
- **Raw schema names:** `raw_<tenant_slug>_<source_slug>` by default, overridable by `dataset_name` in the Tenant's file (`dp/ingestion/tenant_config.py:66-67`, `:122-124`). The slug is the file stem.
- **dlt `_staging` twins:** dlt makes `<dataset>_staging` for merge loads (dev psql shows `raw_hh_eios_staging` and others). A schema pattern must not catch them. `raw\_%\_genie` anchored at the end (LIKE, `_` escaped) does not match `raw_x_genie_staging`.
- **Schema discovery:**
  - **No macro in the project discovers schemas.** The only run-time introspection is `speed_floor()`, which uses `adapter.get_relation` + `run_query` under `if execute` (`dbt/macros/speed_floor.sql:9-26`).
  - dbt_utils **1.4.1** is installed (`dbt/package-lock.yml`). It has `get_relations_by_pattern(schema_pattern, table_pattern)` and `union_relations(relations)`. Both introspect when the model compiles.
  - The shared package (`dp/dbt/shared/macros/`) holds `current_business_date`, `generate_schema_name` and `lifecycle_stage`.
  - Consequences of compile-time discovery:
    - It returns nothing at parse time (`execute` false), so the model needs a typed, empty fallback when no `raw_%_genie` schema exists yet.
    - A staging **view** bakes in the schema list when it is built. A Sync runs only `dbt run --select tag:speed` (`dp/sync/transform.py:95-100`), so a new Tenant's schema reaches a view only at the next full build. An **ephemeral** model is compiled into each speed model on every run.
    - Tests that walk `source()` dependencies in the manifest (`dp/tests/test_raw_indexes.py:70-92`, `dp/tests/test_speed_layer_tables.py:15-32`) cannot see relations found by introspection.
- **Build scope is per warehouse, never per Tenant:**
  - `build_warehouse` runs `dbt build` over the whole project in one target (`dp/sync/transform.py:86-92`).
  - `refresh_speed_layer` runs `dbt run --select tag:speed` (`:95-100`).
  - `build_batch_layer` runs `build --exclude batch_watermark`, then `run --select batch_watermark tag:speed` (`:103-113`).
  - Targets are warehouses in `dp/dbt/profiles.yml` (`pool_1` → `genie_analytics`, user `dashboard_transform`).
- **Batch and speed:**
  - `batch_orders(grain)` rebuilds the periods whose `fct_orders` rows have `ingested_at` after the mart's `max(refreshed_at)` (`layers.sql:66-78`).
  - `batch_watermark` holds `max(business_date)` per Tenant from `fct_orders` (`batch_watermark.sql:18-23`).
  - Serving views take batch rows `≤ closed_through_date` plus speed rows `>` it (`layers.sql:106-159`).
  - `speed_floor()` is the minimum `closed_through_date` of every Tenant, as a literal (`speed_floor.sql:9-26`).
  - `fct_orders` and the facts never delete (merge or append). Batch marts `delete+insert` by key only for affected periods. So a reload with other IDs or dates needs `--full-refresh` (findings §4), and that rebuilds every Tenant in the warehouse.

## §4 Ingestion

**Tenant file** (`dp/tenants/<slug>.toml`; format documented at `dp/ingestion/tenant_config.py:1-16`). Example `dp/tenants/hh.toml`:
```toml
[tenant]
tenant_id = 3
warehouse = "pool_1"

[sources.eios_hh]
data_source_id = 103
lookback_days = 7
dataset_name = "raw_hh_eios"
incremental_start_date = "2025-01-01"

[sources.eios_hh.databases]
eios_menu = "eios_menu"
eios_transaction = "eios_transaction"
```
- **A Tenant declares its source types** by the `[sources.<slug>]` keys; the key is the source type. Every key other than `data_source_id` and `dataset_name` becomes `settings` (`tenant_config.py:125-129`).
- **Existing `data_source_id`s:** 101, 102, 103 (POS), 201, 202 (`mp_api`), 301 (`mp_db`). Nothing checks that a `data_source_id` is unique across files: `read_tenants` checks `tenant_id` and `(warehouse, dataset)` only (`:223-237`).
- **`read_tenants`** checks every file together (`:168-241`):
  - `tenant_id` is a positive int, so 9001 is fine;
  - `warehouse` is a target of the `dashboard` profile;
  - no two Tenants share a dataset in one warehouse.
- **`same_source_type_warnings`** warns per warehouse and source type when more than one Tenant loads it (`:244-261`).
- **Readers of the file:**
  - the Dashboard (`TenantFilePlacements`, §5);
  - the runner (`dp/runner/work.py:203-205`, `dp/runner/settings.py:80-94`);
  - `find_tenant_slug(tenant_id)`, which globs `*.toml` (`tenant_config.py:142-148`).

**Dispatch** (`dp/ingestion/run.py`)
- `SUPPORTED_SOURCES = ("mp_api", "eios", "eios_hh", "mp_db")` (`:15`). It is also the CLI's `choices` (`:72`).
- `load_tenant_source(tenant_slug, source_slug, …)` is an if-chain per source (`:24-56`); an unknown source raises `ValueError`.
- `SPEED_LAYER_TABLES` (`:19-21`): a source not listed ingests every table on a Sync.
- `dp/tenant_pipeline.py:1-4` just calls `ingestion.run.main`.
- **Register a new type in:**
  - `SUPPORTED_SOURCES` and the if-chain in `run.py`;
  - `sync/run.py` validates against `SUPPORTED_SOURCES` (`dp/sync/run.py:28-33`);
  - optionally `LEGACY_PIPELINE_NAMES` in `dp/ingestion/destination.py:33-38`. It is only for carrying over old state; a missing key skips that.

**Lineage** (`dp/ingestion/lineage.py:8-41`)
- `configure_resource(resource, tenant_id=, data_source_id=, ingested_at=)` adds a map that stamps every row.
- Column hints: `tenant_id bigint`, `data_source_id bigint`, `ingested_at timestamp with timezone`.
- One `ingested_at` per run (`pendulum.now("UTC")`), for example `dp/eios/fake_source.py:344`.

**Destination** (`dp/ingestion/destination.py:44-80`)
- `tenant_pipeline(tenant_slug=, source_slug=, dataset_name=, destination=None, pipeline_name=None)`. The pipeline name is `<tenant>_<source>` (`tenant_config.py:70-74`); the destination is `dlt.destinations.postgres(destination_name=<warehouse>)`.
- Every `pipeline.run` passes `loader_file_format=LOADER_FILE_FORMAT` (`"csv"`, `dp/ingestion/loader.py:10`).
- dlt naming is `direct` (`dp/.dlt/config.toml`, `dp/ingestion/naming.py`).
- In dev, `[destination.pool_1.credentials]` signs in as **`postgres`** (`dp/.dlt/secrets.toml:15-20`), not `dashboard_raw_loader`. See §8.

**Source module layout** (`eios/`, `eios_hh/`, `mp_db/`)
- `source.py`:
  - a frozen dataclass of table configs (`EiosTableConfig`: `table_name, primary_key, database_key, incremental_cursor, cursor_is_date, outlet_column, raw_indexes`, at `dp/eios/source.py:20-31`);
  - a tuple of configs (`:33-…`);
  - `RAW_INDEXES = raw_indexes_of(CONFIGS)` (`:100`);
  - a `build_<x>_source(...)` returning `@dlt.source(name=…)` that yields `configure_resource(...)` per table. `mp_db` resources are `write_disposition="merge"` with `primary_key` (`dp/mp_db/source.py:151-219`).
- `pipeline.py`:
  - `_resolve_<x>_task` reads `resolve_tenant_source(tenant_slug, "<x>")`, with fallbacks to `dlt.config` (`dp/mp_db/pipeline.py:39-86`);
  - `load_<x>(*, tenant_slug, …, destination=None, pipeline_name=None, ingested_at=None)` builds the source, then `tenant_pipeline(...)`, `pipeline.run(source, loader_file_format=…)`, `create_raw_indexes(pipeline, RAW_INDEXES)` and an optional schema handoff JSON under `dp/docs/` (`dp/eios/pipeline.py:131-206`, `dp/mp_db/pipeline.py:101-150`).
- **A file-reading precedent:** `dp/eios/fake_source.py:331-400` builds rows in Python and yields `dlt.resource(rows, name=…, write_disposition="replace", primary_key=…)`, each wrapped in `configure_resource`. That is the closest shape for a `genie` source that reads `.demo-tenants/<name>/*.jsonl`.
  - The JSONL **reader and its hash checks exist only in PHP** (`tools/tenant-generator/core/src/Format/Reader.php`, `Manifest.php`). Python has none.
- **Raw indexes** (`dp/ingestion/raw_indexes.py:1-77`): declared on the table configs. The load makes each index as the table owner, named `<table>__<name>`. Speed models list them in `meta.raw_indexes` as `<source_name>.<table>.<index>`. `dp/tests/test_raw_indexes.py:26` maps `source_name` to `RAW_INDEXES` and fails when the two disagree.

**Runner** (`dp/runner/work.py`)
- Kinds (`:3-8`, `:180-185`):

  | Kind | Function | What it does |
  |---|---|---|
  | `dashboard sync` | `dashboard_sync` | `tenant_sync(all_tables=False)` |
  | `dashboard full_sync` | `dashboard_full_sync` | `all_tables=True` |
  | `dashboard batch_build` | `dashboard_batch_build` | `build_batch_layer(warehouse)` |
  | `cdp build` | `cdp_build` | the CDP's load and build |

- `tenant_sync` (`:123-143`): `find_tenant_slug(run.tenant_id)` → `sync.run.run_sync`.
- `run_sync` (`dp/sync/run.py:37-82`):
  - plans `ingest:<source>` for each source in file order, then `transform` (`:19-34`);
  - checks that the Tenant's warehouse equals the run's;
  - each ingest is `load_tenant_source(slug, source, only_tables=SPEED_LAYER_TABLES.get(source) unless all_tables)`;
  - `transform` = `refresh_speed_layer(warehouse)`, **the speed layer only**.
- **Nightly** (`dp/runner/nightly.py:43-61`): a `full_sync` per installed Tenant in the warehouse, in ID order, then one `batch_build`.
- **Installed Tenants:** `PIPELINE_TENANTS`, defaulting to every `tenants/*.toml` (`dp/runner/settings.py:9`, `:80-94`). They are read when the runner starts.
  - `request`/`claim` refuse a Tenant not installed (`dp/runner/__main__.py:93`, `dp/runner/service.py:158`).
- CLI: `python -m runner request dashboard sync|full_sync --tenant-id ID` or `request dashboard batch_build --warehouse pool_1` (`dp/runner/__main__.py:1-15`).

## §5 Dashboard registration (for slice 4)

- **Placement (what ties a Tenant to the pipeline):**
  - `TenantFilePlacements` reads `data-pipeline/tenants/*.toml` `[tenant].tenant_id` and `warehouse` (`dash/app/Services/Warehouse/TenantFilePlacements.php:18-54`). Path: `config('database.tenant_files')` = `env('TENANT_FILES_PATH', base_path('../../data-pipeline/tenants'))` (`dash/config/database.php:226`).
  - No file means `TenantNotPlaced` on every mart read (`MartScope.php:47-49`; `dash/tests/Feature/WarehousesTest.php:75-81`).
  - The join key is **`tenant_id` only**. The slug is the pipeline's alone.
  - The files are read once per process (singleton), so the Dashboard must restart after a file is added.
- **`tenants`** (`dash/database/migrations/2026_06_09_000000_create_tenants_table.php`): `id bigIncrements, tenant_name, tenant_status, timestamps`.
  - Under SSO, `ProvisionSsoUser` creates the row with the Keycloak claim's ID (`forceFill(['id' => …])`) on first sign-in (`dash/app/Auth/ProvisionSsoUser.php:23-30`).
  - `users.tenant_id` is set from the claim (`:41-47`).
- **`data_sources`** (`…_000001_create_data_sources_table.php`): `id bigIncrements, tenant_id FK, source_system, source_type, connector_version, connection_name, status, timestamps`.
  - Used only by `Tenant::dataSources()` (`dash/app/Models/Tenant.php:31-34`). Nothing reads it to pick sources, and its `id` is **not** the pipeline's `data_source_id` (the seeder gives 1..4, the files 101..301).
- **Seeders:** `DashboardSeeder` makes Tenants 1–4 with data_sources `eios`, `eios`, `eios_hh`, `csv` (`dash/database/seeders/DashboardSeeder.php:19-54`). `UserSeeder` hard-codes `tenant_id` 1–4 (`:21-42`).
- **`TenantSync`** (`dash/app/Services/Sync/TenantSync.php:13-22`, `:95-106`): inserts `pipeline.runs (product 'dashboard', kind 'sync', tenant_id, requested_by 'dashboard', requested_by_user)` over the Tenant's warehouse connection.
- **`DataHorizon`** (`dash/app/Services/Dashboard/DataHorizon.php:11-49`): `min(business_date)` of the daily sales serving view, cached under `dashboard:data-horizon:<tenant>:<last Sync>` for at most a day.
- **`TenantRoster`** (`dash/app/Services/AiData/TenantRoster.php:11-21`, `:93`): outlets and products from the dims for the AI mask store, cached per Tenant under the watermark's `refreshed_at`.
- **Leftover:** `dash/config/ingestion/sources.php` (EIOS entities) and `config/database.php:147-179` (`raw_eios`, `source_eios`) are not referenced by `app/` (grep).

## §6 The Genie POS order contract (CDP)

- **Endpoint:** `POST /api/v1/events` (`apps/cdp/routes/api.php:17`). Validated by JSON Schema, not a FormRequest (`apps/cdp/app/Customer/Pos/PosEventSchemas.php:20`, `:61-79`). Schemas are in `apps/cdp/resources/contracts/genie-pos-cdp/events/`.
- **Envelope** (`envelope.schema.json`), all required:
  - `event_id` uuid; `event_type` string 1–50; `event_version` int ≥ 1;
  - `tenant_id` string `^[1-9][0-9]{0,17}$`; `occurred_at` date-time;
  - `producer` enum `genie-pos`, `genie-mini-program`; `data` object.
- **`OrderCompleted` v1 `data`** (`OrderCompleted.v1.schema.json`). Required fields are at `:6`. `posId` = string 1–100; `sen` = integer ≥ 0 (`:120-121`).

  | Field | Type | Req |
  |---|---|---|
  | `pos_order_id` | posId | ✓ |
  | `order_version` | int ≥ 1 | ✓ |
  | `outlet_id` | posId | ✓ |
  | `business_date` | date, "the outlet's local trading date" (`:11`) | ✓ |
  | `completed_at` | date-time (`:12`) | ✓ |
  | `captured_offline` | bool | ✓ |
  | `channel` | string 1–30, e.g. `pos` (`:14`) | ✓ |
  | `order_type` | string 1–30, e.g. `dine_in`, `takeaway`, `delivery` (`:15`) | ✓ |
  | `member` | null \| `{member_id uuid}` \| `{phone ≤30, first_name?, email?, consent{sms,email,whatsapp}, asked_by{pos_staff_id}}` (`:16-45`) | ✓ |
  | `lines[]` | `{line_id posId ✓, item_id posId ✓, category_id posId\|null, combo_id posId\|null, qty int≥1 ✓, unit_price sen ✓, promotion_discount sen, voucher_discount sen, net sen ✓}` (`:46-63`) | ✓ |
  | `totals` | `{gross ✓, promotion_discount, voucher_discount, service_charge, tax, collected ✓ (sen), currency ✓ ^[A-Z]{3}$}` (`:64-76`) | ✓ |
  | `payments[]` ≤ 50 | `{method ✓ enum cash\|ewallet\|card\|cash_voucher\|duitnow\|loyalty\|other, provider string\|null, reservation_id (only for cash_voucher), amount sen ✓}` (`:77-111`) | — |
  | `reservations[]` | string 1–100 | — |

- **`OrderVoided` v1:** `{pos_order_id, order_version}` (`OrderVoided.v1.schema.json`). `OrderRefunded` v1 has its own schema.
- **Not in the contract:** `placed_at` (or any order-open time), `totals.net`, `totals.rounding`, and item, outlet or category **names** (IDs only).
- **CDP tables** (from [slice-2-cdp-map.md](slice-2-cdp-map.md) §3):
  - `pos_orders` keeps the same fields plus `items`, `voided_at` and the points columns;
  - `pos_order_lines` adds `position` and `order_version`;
  - `pos_order_payments` is `(position, method, provider, amount, reservation_id)`.
- **CDP ID mapping used in slice 2:**
  - `outlet_id` = the outlet name in upper kebab case (`Str::upper(Str::slug(name))`, `apps/cdp/database/seeders/DemoTenantSeeder.php:408-425`);
  - `item_id` = `item_ref` without `itm-`, upper case (`:427-431`);
  - `pos_order_id` = `order_ref`.
- **Demo files vs contract:**
  - The Demo has `placed_at`, `totals.net`, `totals.rounding`, `discount` (not split into promotion and voucher), `order_type` `dine_in`/`takeaway`, `channel` `pos`, `status` `completed`/`voided`, and `customer_ref`.
  - Outlets, with names, codes, addresses and hours, are in `outlets.jsonl`. Money is in sen.

## §7 Tests

- **pytest:** `dp/pyproject.toml:26-28` (`testpaths=["tests"]`, `pythonpath=["."]`). Run with `uv run pytest`.
- **Source-mapping tests to copy:**
  - `dp/tests/test_eios_fake_source.py`: pure row-builder asserts (`:37-60`), plus a `pipeline` fixture on **duckdb in `tmp_path`** (`:25-33`) to load the `@dlt.source` and read it back.
  - `dp/tests/test_eios_pipeline_integration.py`: a dlt resource with `configure_resource` and lineage asserts.
  - `dp/tests/test_mp_db_pipeline.py:15-120`: `load_*` with Tenant config, overrides, and the duckdb schema handoff.
- **Dispatch and config tests:**
  - `dp/tests/test_tenant_pipeline.py` (`load_tenant_source` per source, an unknown source rejected, `:133`);
  - `dp/tests/test_sync.py` (`plan_steps`, `run_sync`, speed-only transform, `:49-129`);
  - `dp/tests/test_tenant_config.py` (writes temp files with `write_tenant(tmp_path, slug, body)`, `:140-142`).
- **Tests that reach a database:**
  - Only the runner queue tests: `dp/tests/conftest.py` and `dp/tests/queues.py` connect to dev Postgres `127.0.0.1:54321`, databases `genie_runner_testing_{pool_1,silo_mk,cdp_warehouse}`, and **skip** when it is unreachable. They drop and migrate schema `pipeline` in those test databases only.
  - `test_raw_indexes.py` and `test_speed_layer_tables.py` run `dbt parse` into a tmp target (no database writes).
  - Everything else is duckdb or mocks.
- **dbt:**
  - Unit tests live in model YAML (`unit_tests:` in 17 files, e.g. `dbt/models/intermediate/int_hh_synthetic_campaign_attribution.yml:1-30`, `given: input: ref(...) format: sql rows: |`). They run with `dbt build`/`dbt test` against the target warehouse.
  - Singular tests are in `dbt/tests/`: `assert_serving_grains_agree`, `assert_daily_sales_closes_every_fct_orders_day`, `assert_batch_layer_holds_closed_days_only` and others.
  - Seeds are in `dbt/seeds/` (`+schema: staging`).
  - No separate dbt test database; dbt runs against `genie_analytics` (`dp/dbt/profiles.yml:13-24`).
- **Dashboard (Pest):** `dash/tests/Feature/WarehousesTest.php:84-91` reads the real `tenants/` folder and asserts Tenants 1 and 3 → `pool_1`. Adding a file does not break it.

## §8 Risks for a second POS type and Tenant 9001

- **Hard-coded Tenant lists:**
  - `dp/tests/test_tenant_config.py:145-152` asserts that `read_tenants()` is exactly mk(1), sb(2), hh(3). A `tenants/kopitiam.toml` breaks it.
  - `:218-226` asserts the exact source-type warnings. A unique `genie` type adds none; a second genie Tenant would add one unless the warning learns that genie reads every schema.
  - `DashboardSeeder` and `UserSeeder` hard-code 1–4.
- **The one-schema-per-type warning** (`tenant_config.py:244-261`) is still true for `eios`, `eios_hh` and `mp_api`. Its message names `eios_raw_schema`.
- **`PIPELINE_TENANTS`:** the default is every file (`dp/runner/settings.py:9`). It is read when the runner starts, so a new file needs a runner restart. A non-empty `PIPELINE_TENANTS` must list 9001 (`infra/docker/.env.example:35`, `infra/docker/docker-compose.yml:37`).
- **Nightly:** an installed Demo Tenant gets a `full_sync` every night (`dp/runner/nightly.py:43-61`). Its loader re-reads the files each night.
- **The Sync button builds only the speed layer** (`dp/sync/transform.py:95-100`). 182 closed days need a `batch_build` (or `dbt build --full-refresh`) before the batch marts and the watermark have them.
  - Before the Demo's first batch build, `fct_speed_orders` takes only its days after `speed_floor()`, the minimum watermark of every Tenant (`fct_speed_orders.sql:27-37`). That is 2026-05-04 in dev today.
  - After it, a Demo with an old anchor keeps the floor low for every Tenant. That costs performance only.
- **Incremental models never delete** (findings §4).
  - A regenerated Demo with another anchor or seed leaves its old days and keys in `fct_orders`, `dim_outlets` and the marts.
  - `--full-refresh` is per warehouse and rebuilds every Tenant (`transform.py:86-92`). Deleting by `data_source_id` / `tenant_id` from the core and mart tables is the narrower alternative (inferred).
  - ADR-004 requires a stable `data_source_id`.
- **Grants:**
  - `infra/postgres/grants/warehouse.sql:79-144`: the loader owns every `^raw_` schema. Default privileges `for role dashboard_raw_loader` let `dashboard_transform` read new raw schemas and tables (`:131-134`). Readers never read raw (`:146-149`).
  - **In dev, dlt loads as `postgres`** (`dp/.dlt/secrets.toml:15-20`) while dbt runs as `dashboard_transform` (`dp/dbt/.env:7`). A new `raw_<slug>_genie` made by `postgres` gets no default grant: dbt can't read it until `warehouse.sql` runs again. It moves owners and grants usage and select (`:86-144`); `bin/setup:62` runs it.
  - On staging, `dashboard-db-init` runs it on every `up` (`infra/docker/docker-compose.yml:375`).
- **Raw indexes:** only the table owner can index (`raw_indexes.py:5-7`). In dev the owner is `postgres` until the grants script moves it. `test_raw_indexes.py` ties `meta.raw_indexes` to `source()` names; a union of introspected relations has none (§3).
- **Slugs:** the file stem is the slug, unvalidated (`tenant_config.py:184-221`). Registry names with hyphens (`family-restaurant`, `bubble-tea`) would give `raw_family-restaurant_genie` and pipeline `family-restaurant_genie`, which need quoting in SQL. `kopitiam` is safe.
- **`data_source_id` uniqueness** across files is unchecked (§4). A clash merges two sources' orders under one key space (ADR-004).
- **Money units:** the Dashboard is in ringgit (dev psql); Demo and contract amounts are sen (`OrderCompleted.v1.schema.json:121`).
- **Status and alias values:** the contract's and Demo's `dine_in` is not a Dashboard alias (`dinein`). Unmapped values become `'unknown'` and never count (`map_eios_value.sql:15`). Voided orders need `order_status = 'voided'` for the cancellation marts.
- **Speed tables** are recomputed per refresh for every Tenant in the warehouse. A Demo with 26k orders over 182 days, all closed, adds nothing to the speed tables after its batch build (inferred).
- **4-digit Tenant ID:** no width assumption found. `tenant_id` is `bigint` everywhere in the warehouse (dev psql), an `int` in the TOML (`TenantFilePlacements.php:42-46`), and the CDP envelope pattern allows up to 18 digits.

## Open questions and contradictions

1. **Where `ordered_at` (the hour) comes from.** The Genie POS contract has only `completed_at` (plus the envelope's `occurred_at`), and no `placed_at` (`OrderCompleted.v1.schema.json:6-15`). The Demo has both, 18–35 minutes apart in the sample rows, which can shift orders across an hour.
   - Either the raw genie order carries a `placed_at` the contract lacks, or the Dashboard's hour is the completion hour.
   - The plan's `demo-tenant:check` compares counts per hour with `orders.jsonl`, so it needs the same choice.
2. **Operations "Weekday × Hour" is a time measure,** not an order count (`OperationsHours.php:12-58`). It is empty unless staging fills `submitted_at`, `kitchen_at` and `ready_at`. plan.md lists it as a target (Goal, decision 8). Either map `placed_at` → `submitted_at` and `completed_at` → `ready_at` (serve time only; prep stays empty without `kitchen_at`), or drop it from the target.
3. **Raw shape: ADR-007 document (`payload jsonb`) or relational tables** (order, lines and payments as dlt child tables or separate resources)? A Genie POS order is a JSON document. The user said "shaped like a Genie POS order".
4. **Schema name:** ADR-018 decision 6 says `raw_genie_pos` (one schema, `docs/adr/018-cdp-data-ownership-and-flow.md:29`). The user chose `raw_<slug>_genie` (per Tenant, the default dataset naming). ADR-018 may need an update.
5. **Discovery timing:** a staging view over `get_relations_by_pattern('raw\_%\_genie', …)` is frozen at build time, and Syncs don't rebuild staging (§3). An ephemeral staging, or a `run_query` in the speed models, rediscovers on each run. Neither is visible to the manifest-based raw-index tests.
6. **Personal data:** `customer_ref` is a Demo pseudonym, not a phone. Should the Dashboard's raw keep it (as `source_user_id`) or drop it? Should `member` be absent from the raw genie order? PRODUCT.md:49 keeps personal data in the CDP.
7. **Outlet IDs across products:** the CDP got `KOPI-LANE-…` upper kebab. Should the Dashboard's `source_outlet_id` be the same, `outlet_ref` (`ot-001`) or `code` (`TTD`)? The check per outlet needs one mapping, and `dim_outlets.display_name` will show `outlets.jsonl` `name` either way.
8. **Python has no reader for the Demo format.** Either the genie loader re-implements the manifest and hash checks, or it shells out to `tenant-generator verify`.
9. **The genie raw has items, but nothing downstream uses them for hourly.** Adding genie lines to `order_items_canonical` means matching `select *` column counts with MK's extra `data_stamp`, and every genie line goes through the MK cost path, which gives no cost (`cost_order_items.sql:33`).
10. **`isolated_tenants` var** (`dbt_project.yml:30`) is declared but unused. ADR-004:42 mentions isolated `core_t42` schemas. These are not relevant unless the Demo is isolated.
