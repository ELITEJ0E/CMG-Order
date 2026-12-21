# Tenant-first warehouse indexes: before and after

Branch `chore/tenant-date-indexes` (worktree `../genie-suite-warehouse-indexes`), measured 7 Dec 2026.

**Conclusion.** Indexing every fact and mart table by Tenant first makes Dashboard queries 4× to 70× faster in a
shared warehouse. A small Tenant gains the most, because without an index it pays to scan everyone else's rows.

- **Builds:** no slower. A Tenant alone in its warehouse builds in the same time with or without the indexes, at about
  100 orders a day and at about 10,000. dbt's thread count matters more: 4 threads build a third faster than 1 for
  the small Tenant and a quarter faster for the large one.
- **Ingestion:** unchanged. 90 days of 10,000 orders a day load in 77 s.
- **Disk:** the indexes add 15 MB (0.8%) to the 10,000-a-day Tenant's 1.96 GB warehouse, and about 101 MB to a
  shared-pool copy.

One build in 41 got stuck, and the cause was a bad query plan, not threads. The indexes would have caused that
regression in production, and it is fixed in the same change: `mart_daily_member_overview` went from 3 s to over
11 minutes (see "A regression found and fixed").

## What changed

- 46 dbt models get a Tenant-first index:
  - every `delete+insert` mart: the first two columns of its `unique_key`, `(tenant_id, business_date)` or
    `(tenant_id, month)`
  - every fact: `(tenant_id, business_date)`
  - `mart_customer_rfm` and `mart_customer_cohorts`: `(tenant_id)`
- `data-pipeline/tests/test_tenant_indexes.py` enforces the rule for every `fct_*` and `mart_*` table. It also checks
  that `int_member_identity_links` stays an analyzed table.
- `int_member_identity_links` is now a table with `analyze` after each build, instead of an ephemeral CTE.
- `macros/create_missing_indexes.sql`: `dbt run-operation create_missing_indexes` adds configured indexes that an
  existing table lacks. dbt only creates an incremental model's indexes when it creates the table.

## How it was measured

- **Scratch databases** on the shared Postgres 18.4, one per Tenant: `genie_bench_indexes` and `genie_bench_10k`. dbt
  reads every Genie raw schema it finds, so a Tenant alone needs a database of its own. The live warehouse,
  `genie_analytics`, was only read.
- **"Off" and "on":** off is the dbt models on the `main` branch, before this change (no Tenant-first indexes,
  `int_member_identity_links` still an ephemeral CTE); on is this branch.
- **Tenant-alone matrix:** dbt threads (1, 4) × off/on, for two Tenants:
  - kopitiam-100 (9100): 1 outlet, 9,116 orders over 90 days (101 a day), from Archetype `bench/kopitiam-100.yaml`.
  - kopitiam-10k (9200): 25 outlets, 919,565 orders over 90 days (10,217 a day), 40,000 customers, from the
    profile now bundled as Archetype `kopitiam-chain` (tools/tenant-generator).
  - Each alone in a fresh warehouse.
  - Each run: a full refresh, then one night (load the 1-day file, then an incremental build).
  - Two repetitions, the second in reverse order.
- **Shared pool:** every other Tenant's marts, `fct_orders`, `fct_inventory_ending` and dims copied in from
  `genie_analytics`, including Tenant 3, its largest, with 2.29M orders. kopitiam (9001: 12,982 orders over 90 days)
  was loaded beside them.
  - These runs came earlier, at dbt's then-default 4 threads.
  - At the time the pool also held an earlier 10,000-orders-a-day test Tenant. It has since been removed, and its
    pool figures are left out of this report. kopitiam-10k was measured alone.
- **Dashboard queries:**
  - Every SQL statement the Dashboard runs was captured in-process: 46 pages, 101 AI cards, 3 period variants.
  - Each was replayed 5 times with `EXPLAIN ANALYZE`, so the times are Postgres execution time, without PHP or the
    network.
  - A page's time is the sum of its statements' medians.
- **Interleaving:** other sessions kept the machine's load average at 4 to 31. So the 46 indexes were dropped and
  recreated between runs (off, on, off, on), with the same model SQL. Each figure is the mean of 2 runs.
- **Stuck builds:** a statement running past 120 s counts as stuck. It is recorded with its model, wait event,
  blocking pid and the reason, then cancelled.

## Results, step by step

### 1. Ingestion (dlt): unchanged

The change does not touch raw tables.

| Load | Time |
|---|---|
| kopitiam-100, 90 days (9,116 orders) | 1.2 s |
| kopitiam-100, one night (86 orders) | 0.3 to 0.4 s |
| kopitiam-10k, 90 days (919,565 orders) | 77.3 s |
| kopitiam-10k, one night (8,646 orders) | 1.3 to 1.4 s (up to 5.9 s under machine load) |

### 2. dbt builds: threads × index state, Tenant alone

dbt build seconds, two repetitions each.

**kopitiam-100 (about 100 orders a day)**

| | Off, 1 thread | On, 1 thread | Off, 4 threads | On, 4 threads |
|---|---|---|---|---|
| Full refresh | 27.8 / 27.7 | 27.6 / 27.4 | 19.0 / 20.7 | 19.0 / 18.3 |
| Nightly build | 28.2 / 34.9* | 27.7 / 27.8 | 18.2 / 18.6 | 23.1* / 18.1 |
| Stuck | 0 of 4 | 0 of 4 | 0 of 4 | 0 of 4 |

\* Machine load: the extra time was spread over hundreds of nodes, at most 0.7 s on one.

**At this size the indexes don't matter.**
- A build is 724 nodes: 145 models, 524 tests, 42 unit tests and 13 seeds.
- Together they took 15.8 s on 1 thread; the median node took 15 ms.
- The whole warehouse is 45 MB. dbt's fixed cost per node dominates, and 4 threads overlap it.

**kopitiam-10k (about 10,000 orders a day)**

| | Off, 1 thread | On, 1 thread | Off, 4 threads | On, 4 threads |
|---|---|---|---|---|
| Full refresh | 56.8 / 53.4 | 53.1 / 57.5 | 42.0 / 67.9† | 40.9 / 56.9† |
| Nightly build | 48.5 / 48.3 | 48.3 / 47.5 | 35.7 / 54.6† | 43.7† / 63.3† |
| Stuck | 0 of 4 | 0 of 4 | 0 of 4 | 0 of 4 |

† Machine load: other sessions pushed the load average to 8–52 during the 4-thread runs, and 46 models each ran more
than 0.2 s slower in the second repetition. The 1-thread runs came on a quieter machine and agree within 5 s.
Postgres runs in Docker Desktop's VM, which has 4 of the Mac's 12 CPUs and is shared by every session's databases. 4 dbt
threads fill those 4 CPUs, so any other query on the cluster slows them; 1 thread leaves 3 spare.

**At 10,000 a day the indexes still don't change the total.**
- On 1 thread, the nightly build's models take 25.7 s without the indexes and 23.5 s with them. The rest of the 48 s
  is dbt's per-node overhead and the tests, the same as for the small Tenant.
- A few marts gain: `mart_daily_member_orders_by_outlet` 1.8 → 0.2 s, `mart_daily_members_by_region` 1.3 → 0.8 s,
  `mart_daily_customer_acquisition` 1.1 → 0.7 s. Their incremental delete now finds its rows by (Tenant, date).
- `fct_orders` pays for the upkeep: 10.1 → 10.8 s on a full refresh, 8.1 → 8.7 s a night.
- 4 threads gain less than for the small Tenant (a quarter, not a third): more of the time is real query work, and
  `fct_orders` alone is 8 to 10 s that cannot overlap anything before it.
- `create_missing_indexes` on an existing 10k warehouse: 46 indexes, 3.9 s including dbt's start-up.

**On the shared pool:**
- No model built more than 0.3 s slower with the indexes.
- The one-off index migration (`create_missing_indexes`) took 6.6 to 7.5 s.

### Stuck builds

| Run | Stuck | Why |
|---|---|---|
| kopitiam-100 alone, every setting | 0 of 16 | — |
| kopitiam-10k alone, every setting | 0 of 16 | — |
| Shared pool, 4 threads, before the fix, indexes off | 0 of 1 | — |
| Shared pool, 4 threads, before the fix, indexes on | 1 of 1 | `mart_daily_member_overview` ran on CPU, waiting on no lock: the bad plan described below |
| Shared pool after the fix | 0 of 7 | 5 nights on 4 threads, 2 on 1 thread |

One thread would not have prevented the hang: it was a single statement.

### 3. Dashboard queries: shared pool

Sum of statement medians over all pages and AI cards, default period, without → with indexes:

| Tenant | Pages | AI cards |
|---|---|---|
| Tenant 3 (2.3M orders) | 6,902 → 1,701 ms (×4.1) | 6,347 → 1,680 ms (×3.8) |
| kopitiam (about 140 orders a day) | 4,567 → 65 ms (×70) | 4,837 → 133 ms (×36) |

- The 30-day and month variants are within 15% of these.
- `summarize.py b 3 9001` prints them all from the replays (`bench/phase-b.sh` writes them to `bench/replays/`).
- The Tenant-alone warehouses' Dashboard queries have not been replayed yet.

Slowest pages:

| Tenant | Page | Without → with |
|---|---|---|
| Tenant 3 | menu item detail | 471 → 44 ms |
| Tenant 3 | preview item | 451 → 24 ms |
| Tenant 3 | My Dashboard | 394 → 87 ms |
| kopitiam | My Dashboard | 323 → 3.7 ms |
| kopitiam | gross profit | 289 → 1.4 ms |

With the indexes on, only small tables are still seq-scanned: dims, `batch_watermark` and today's `fct_speed_*`.

## A regression found and fixed

**What happened.** In the first shared-pool night with the indexes on, `mart_daily_member_overview` ran for 11 minutes
until it was cancelled. Without the indexes it takes 3 s.

**Why.**
- About twenty models join orders to `int_member_identity_links` by normalized phone.
- As an ephemeral CTE, its rows were estimated at 3 (it has 21,905), because of a `member_rank = 1` filter.
- The new `fct_orders (tenant_id, business_date)` index made a Tenant-ordered read cheap. So the planner merge-joined
  on `tenant_id` alone, with the phone regexp as a join filter: every order checked against every link of its Tenant.

**Fix.** `int_member_identity_links` is a table, analyzed after each build. The plan is now a hash join on (Tenant,
phone), and the guard test fails if the model goes back to ephemeral.

**What it shows.** An index adds an access path, and a bad row estimate can turn that path into a disaster. A
tenant-alone warehouse cannot show this; the shared pool did.

## Rollout

1. Merge the change together: models, the identity-links table, the test and the macro.
2. Let one build run with the new code (the nightly Sync, or a manual one). It creates `int_member_identity_links` as a
   table. Do not run step 3 on a warehouse still building with the old models.
3. Outside a build or Sync window, as the warehouse's dbt user, from `data-pipeline/dbt/dashboard` with `../.env`
   loaded:
   ```
   dbt run-operation create_missing_indexes --profiles-dir .. --target pool_1 --args '{dry_run: true}'   # lists 46
   dbt run-operation create_missing_indexes --profiles-dir .. --target pool_1
   ```
   About 7 s at today's shared-pool size. `CREATE INDEX` blocks writes to each table while it runs, but not reads.
4. New warehouses and `--full-refresh` builds get the indexes from the config. The test keeps new marts in line.

## Caveats

- **Machine load:** timings drift up to 2× under other sessions' load, hence the interleaving. The Dashboard gains are
  far larger than the spread between runs.
- **Genie Tenants have no order items:** the genie source has no items model, so their menu marts are empty. Without
  an index their menu pages still scanned the whole mart (about 278 ms → 1 ms). A Tenant with items would gain on those
  pages too.
- **Genie re-stamps `ingested_at`:** every genie load stamps all orders with the run's `ingested_at`, so a full
  re-read makes every period "changed". The nights used a one-day Demo file to model an honest incremental night.
- **Fresh warehouse, existing issue:** the speed models need `core.batch_watermark` first, so a first build fails on
  `fct_speed_*` until `dbt run -s batch_watermark tag:speed` (also on main).
- **Unrelated test failures:** `test_eios_fake_source` and `test_reshape_hh_order_members` fail in this checkout
  (5 tests, ingestion code).
- **Possible follow-ups:**
  - `dim_members`, about 30 s a night on the shared pool.
  - Two date-unfiltered reads of `mart_serving_monthly_sales_by_outlet` (distinct channel and order type) that run on
    every page.

Raw data: `bench/results.jsonl` (every step's time). The phase scripts also write each build's per-model times
(`bench/runs/`), the captured Dashboard SQL and its replays (`bench/replays/`); about 100 MB, so they stay out of git.
