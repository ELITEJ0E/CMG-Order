# Tenant generator: what the code says today

**Status:** investigation, 2026-12-01. Read from genie-suite `main` (45206c33) and `feature/mp-cdp-integration`, genie-backoffice `main` (e6846b3) and `feature/mp-cdp-integration` (abce4fd), and `EIOS_BYOD_SVC`. Paths are relative to each repo. "(inferred)" marks what was reasoned, not read. The proposal built on this is in [plan.md](plan.md).

## Where each system lives

| System | Where | Stack | Orders? |
|---|---|---|---|
| CDP | genie-suite `apps/cdp` | Laravel, Postgres (`cdp_app` + `cdp_customer`) | Slim record of each completed order, from POS Events |
| Dashboard | genie-suite `apps/dashboard` + `data-pipeline/` | Laravel reads marts built by dlt (Python) + dbt | Reads `marts.mart_serving_daily_sales_by_outlet` |
| Tenant Portal | genie-suite `apps/tenant-portal` | Laravel, Keycloak | No |
| Back Office | genie-backoffice `apps/portal` (writes), `apps/api` (owns every migration) | Laravel, MySQL 8.4 `mini_app` | No |
| Mini Program Backend | genie-backoffice `apps/mini` (HTTP only, to `apps/api`) | Laravel | Only on `feature/mp-cdp-integration`: `orders`, `order_lines`, `cdp_events` in `apps/api` |
| POS | **Not in any of these repos.** The context map calls it an external service; the pipeline reads EIOS (MK, HH) from MSSQL | — | Owns orders (ADR-018) |
| EIOS_BYOD_SVC | its own repo | .NET 6, MySQL `emp` | A BYOD customer-ordering backend that posts to the store system (inferred from `DOCS/customer-order-process.html`); not the POS |

## 1. How orders reach the CDP and the Dashboard

**CDP: push, one path.** POS Events (ADR-018, contract `apps/cdp/resources/contracts/genie-pos-cdp/`).
- `POST /api/v1/events` for client `genie-pos` (`apps/cdp/routes/api.php:17`), `POST /api/v1/consumer/events` for `genie-mini-program` (`routes/consumer.php:73`).
- Middleware: Keycloak client-credentials JWT (`AuthenticateServiceClient`), `Genie-Tenant-Id` header with the CDP Entitlement (`SetApiTenant.php:33-45`), rate limit, mandatory `Idempotency-Key` (72 h replay).
- Body `{events:[1..100]}`, types `OrderCompleted`, `OrderVoided`, `OrderRefunded` v1. Money in sen (integer minor units) with `totals.currency`.
- `AcceptPosEvents` validates and inserts `pos_events`, dispatching `ProcessPosEvent` on the `customer` queue in the same transaction (`AcceptPosEvents.php:71-87`). `ApplyPosEvent` writes `pos_orders`, lines, payments, and every loyalty effect.
- No import, webhook or artisan command creates orders. `pos-events:retry` only re-queues stored events.

**Dashboard: pull, through the pipeline.** No app sends it anything.
- dlt pulls each Source's database on request (`ingestion/run.py:14`: `eios`, `eios_hh`, `mp_api`, `mp_db`) into `raw_<slug>_<source>`, stamping `tenant_id`, `data_source_id`, `ingested_at` (`ingestion/lineage.py`).
- dbt: `stg_eios_*` → `int_orders_canonical` → `core.fct_orders` (closed days) / `core.fct_speed_orders` (open day) → `marts.mart_daily_sales_by_outlet` → view `mart_serving_daily_sales_by_outlet` (`apps/dashboard/app/Models/Marts/DailySalesByOutlet.php:13`).
- Triggered through the `pipeline.runs` queue: the Sync button, or the nightly (off in dev). The runner (`python -m runner`) does the work.
- `standard_csv` (the push path) was removed by ADR-024 (tag `archive/csv-import`).
- **Mini Program orders reach no Dashboard mart.** `mp_db` is loaded but no Dashboard dbt model reads it, and `raw_cdp` (where `pos_orders` lands) is read only by the CDP's own dbt project (`dbt/cdp/`, `cdp_orders_daily`).
- **The `raw_genie_pos` Source of ADR-018 does not exist yet.**

**Timestamps: both paths keep the business time.**
- CDP keeps `occurred_at`, `completed_at`, `business_date` (`AcceptPosEvents.php:59`, `ApplyPosEvent.php:79-87`). Stamped with now: `pos_events.received_at`, `pos_orders.created_at/updated_at`, `point_entries.recorded_at` (`PointsLedger.php:416`). Tier move-up reads `BusinessDay::today()` (`MemberTiers.php:176`). No check rejects past or future dates.
- Pipeline: EIOS clocks are naive Malaysian time (MK `ORT_DATE` midnight + varchar `ORT_TIME`; HH `submitted_at`). `business_date` is the naive date; no timezone conversion. `ingested_at` is lineage only. Closed days are `business_date < current_business_date()` (dbt start time in Asia/Kuala_Lumpur, cut-off midnight).
- Mini Program (branch): sets `placed_at`/`paid_at` to `now()` on create; the event sends `paid_at` as `completed_at`, `business_date` converted to Asia/Kuala_Lumpur, currency hard-coded `MYR` (`apps/api/app/Cdp/OrderEvents.php:95-126`). Apps run in UTC.

## 2. Where POS and the Mini Program read stores and menus

- **Mini Program** (`apps/mini`): from `apps/api` over HTTP only (`app/Services/GenieApi.php`: `/v1/businesses/{id}`, `/menu?store=`, `/products`). `apps/api` reads the Back Office tables.
- **genie-suite POC** (`apps/mini-program`): a static `data/menu.json`; outlet from env `CDP_OUTLET_ID`.
- **POS / EIOS:** its own `MasterStore` and `ORT_PRODUCT` (what the pipeline loads). The Back Office's menu is not read by any POS here. The full-suite ownership map leaves "the Menu across POS and the Mini Program" open with the PM.

## 3. ID types

- **CDP:** `tenants.id` bigint set to the Keycloak org ID; `members.id` UUID (+ per-tenant `number` by trigger); `member_vouchers`, `reservations` UUID; `pos_orders`, `pos_events`, `point_entries`, `point_lots`, `vouchers` bigint auto-increment. `pos_order_id`, `outlet_id`, `item_id` are opaque `string(100)`. One database, `tenant_id` column + global scope.
- **Dashboard (Laravel):** `tenants.id`, `data_sources.id` bigIncrements; `users.tenant_id` must equal the tenant file's `tenant_id`.
- **Warehouse:** natural source IDs kept (`source_order_id`, `outlet_id` = source outlet ID); `order_key`/`outlet_key` md5 surrogates over `data_source_id` + natural keys.
- **Back Office:** every table bigint auto-increment. Public IDs are strings: `businesses.slug`, `stores.store_id` (unique per business). Branch `orders.uuid` comes from the browser.
- **EIOS:** `ort_id` int auto-increment, `ORT_STORE_ID`/`StoreID` varchar.

## 4. What fires when an order is created, and what a bulk insert skips

**CDP** (no observers; all inline in `ApplyPosEvent`; only model hook is `Member::creating`):

| Skipped by a raw insert into `pos_orders` | Rebuild exists? |
|---|---|
| Points earned, spent, returned; `tally` (`points_earned`, `tier`, `points_expire_on` on the order) | **No.** `point_entries` is append-only (refuse_change trigger) |
| Tier move-up + `tier_up` Moment | No |
| Reservation confirm, voucher use/give-back, `SettleReferral` job | No |
| `member_rhythms` (visits, spend, first/last visit) + `first_visit` Moment | `rhythms:rebuild` (writes no Moments) |
| Offline-capture sign-up, consents, `joined` Moment | No |
| `pos_events` row (audit, dedupe) | No |

Downstream: Moments feed `automations:run` (SMS, WhatsApp, push, vouchers); Moments due more than 2 days ago are skipped as stale (`RunAutomation.php:33`), so backdated history mostly won't fire automations (inferred). The CDP's warehouse load reads `pos_orders` by `updated_at` with a one-hour lookback (`data-pipeline/cdp/source.py:117-145`): rows inserted with an old `updated_at` are missed after the first load (inferred). `ExpirePoints` (nightly) expires lots whose expiry has passed.

For a **Walk-in** order (`member: null`) `ApplyPosEvent` writes only the order, lines and payments, so a raw insert skips nothing but `pos_events` (inferred from the list above).

**Back Office branch** (`OrderController::store`): no observers, listeners, jobs or mail. A raw insert skips pricing (`OrderPricer`), the per-business `number` sequence, the `cdp_events` outbox row and its after-commit send.

**Dashboard:** nothing fires; dlt loads in bulk by design. After a load: `dbt build` + `batch_watermark` + speed models; marts are incremental and never delete, so a reload with different IDs or dates needs `--full-refresh`. Laravel caches `DataHorizon`, `TenantRoster` (keyed by last Sync, 24 h). Daily Briefs are stored snapshots, not regenerated.

## 5. Seeders, factories and precedents

- **CDP:** `MemberSeeder` (tenant 3 "Hungry House", deterministic Faker `ms_MY`, backdated times, bulk-inserts `pos_orders`, so no events, points or rhythms); `MemberBenchmarkSeeder` (500k members, raw SQL); `PosOrderFactory::visitOf($member)`, `MemberFactory`, `TenantFactory`.
- **Dashboard:** `DashboardSeeder`/`UserSeeder` hard-code tenants 1–4; `TenantFactory`, `UserFactory`. No demo command.
- **Pipeline:** `generate_mock_eios.py` → `eios/fake_source.py` (seeded `random.Random`, uniform 10:00–22:59, 10 products, dates relative to today, status `PAID` which maps to `unknown` so no mock order ever counts as revenue, and missing columns the staging models select); `generate_mock_mp_api.py` (members, points); `scripts/hh_eios_standin.py orders` (seedable). `tenants/sb.toml` is a mock tenant whose rows never reach the marts (below).
- **Back Office:** only `UserFactory` and a Test User seeder; branch `tests/Feature/Concerns/SeedsMenus.php`; portal store CSV import; branch `business:link-tenant`.

## Blockers found

- **One raw schema per POS type in the Dashboard's dbt** (`dbt/dashboard/dbt_project.yml:31`, `eios_raw_schema: raw_mk_eios`): a second `eios` Tenant never reaches the marts. Listed as a follow-up in `docs/plans/data-pipeline/README.md` ("Two Tenants of one POS type in one warehouse").
- **EIOS staging needs every column and table it selects**, including inventory and recipe tables; there is no optional-source macro.
- **`ORT_STATUS` must be `NEW` or `COMPLETED`** to count as revenue (`seed_eios_value_maps.csv`).
- **Revenue grain** in the mart is `tenant_id, business_date, outlet_id, channel, order_type`; `net_sales = gross − discounts` (no tax, service charge or rounding); `amount_collected` = grand total. Only `completed` orders.
