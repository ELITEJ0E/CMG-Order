# Warehouse indexes: working notes

Branch `chore/tenant-date-indexes`, worktree `../genie-suite-warehouse-indexes` (from main db9f11ef). Not committed:
the user commits.

## Done
- 46 dbt models get a tenant-leading index (43 by script, 3 facts by hand): facts `(tenant_id, business_date)`,
  delete+insert marts the first two columns of their unique_key, `mart_customer_rfm`/`mart_customer_cohorts`
  `(tenant_id)`. Model map: `model-map.md`.
- `data-pipeline/tests/test_tenant_indexes.py`: red on main's models (3 failed), green with the change (15 passed with
  test_raw_indexes, test_speed_layer_tables, test_warehouse_readers). Run: `cd data-pipeline && .venv/bin/pytest -q
  tests/test_tenant_indexes.py` (needs `uv sync --extra dev`).
- `indexes` is dbt-postgres config: read it as `node.config.get("indexes")`, not an attribute.

## Facts
- dbt makes an incremental model's indexes only at creation or `--full-refresh`
  (global_project incremental.sql:71). `table` models get them every run. Existing tables need a one-off migration.
- Docker VM disk: 13.9 GB free of 97.9 (85% used). Host: 165 GB free. genie_analytics is 13 GB: no clone.
- Dashboard warehouse cost ~5 KB/order on disk (kopitiam: 129 MB / 26,158 orders), CDP ~1.9 KB.
- Postgres 18.4 (skip scan exists). shared_preload_libraries empty: no pg_stat_statements without a restart.
- Measured before (shared genie_analytics, cold): 7-day one-tenant read of mart_daily_menu_performance_by_outlet
  297 ms (seq scan 1.64 M rows for 10.8 k); same on fct_orders 3.2 s.
- dbt target pool_1 database from `DBT_POOL_1_DATABASE` (data-pipeline/dbt/.env, profiles.yml).
- Tenant files: data-pipeline/tenants/<slug>.toml (genie source: data_source_id = tenant_id, dataset_name,
  demo_directory). Sync steps: data-pipeline/sync/run.py (ingest each source, then speed refresh).
- Registry entries need a Keycloak login (tools/tenant-generator/tests/Feature/RegistryRealmTest.php): the 10k
  Archetype is bundled but not registered.

## Bench (driver: bench/bench.py, run from data-pipeline/ with .venv/bin/python; results in bench/results.jsonl)
- Archetype `kopitiam-chain` NOT bundled (bundling: 3 pinned tests fail, core suite 5 s -> 22 s and needs 2 GB):
  bench/kopitiam-chain.yaml, generate by path. 919,565 orders over 90 days (10,217/day).
- Files in worktree .demo-tenants/: kopitiam-chain (90 d to 2026-11-29), kopitiam-chain-day (2026-11-30, 8,646),
  kopitiam (12,982), kopitiam-day (116).
- Scratch DB genie_bench_indexes, everything as postgres (host port 54321; dbt needs dbt/.env sourced or env set).
- Genie loads stamp every order with the run's ingested_at, so a reload of the 90-day Demo makes every period
  "changed": the 1-day Demo is the honest incremental night (re-load it for the same workload each time).
- Models: before = main (git checkout), after = `git apply bench/indexes.patch` (from data-pipeline/).
- Macro dbt/dashboard/macros/create_missing_indexes.sql: dry run on genie_analytics finds exactly the 46.
- Dashboard SQL capture: delegated to a worker -> bench/capture_dashboard_sql.php, bench/replay.py,
  bench/dashboard-sql-<tenant>.jsonl, bench/notes-capture.md.

## Findings so far
- Genie orders reach fct_orders but NOT fct_order_items (no genie items model): every menu mart is empty for genie
  tenants. The 10k tenant's marts are order-level and small (mart_daily_sales_by_outlet 4,500 rows / 90 d).
- Fresh warehouse: the speed models need core.batch_watermark, which build_batch_layer builds after the batch build:
  first build fails on fct_speed_* until `dbt run -s batch_watermark tag:speed`.
- Bench DB needed the empty structure of every non-genie raw schema (pg_dump --schema-only) and schema `pipeline`
  (Sync status), both copied from genie_analytics; tenants/kopitiam_chain.toml (UNCOMMITTED, bench only) for the
  Dashboard to resolve 9002's warehouse.
- Machine load average 15-31 (other sessions): timings drift 2x. Hence ABAB: patch applied, toggle the 46 indexes
  with bench.py indexes-on / indexes-off (model SQL is identical; config only adds indexes).
- Before numbers: load 90 d chain 97.6 s; first build 37.2 s (fct_orders 12.6 s); nights 1-6 build 34/32/60/49/58/47 s,
  1-day loads 1.6-5.1 s. fct_orders ~9 s a night: its changed-since reads all raw JSON rows (raw side, untouched).
- Dashboard SQL: bench/dashboard-sql-bench-{9002,9001}.jsonl (7,171 statements, ~220 distinct, 0 failed captures);
  shared-DB captures dashboard-sql-{9001,3}.jsonl. Pages read mart_serving_* views (mart + batch_watermark +
  fct_speed_* + dims), never core.fct_* directly.

## Sequence
1. [done] loads, before-first, before nights 1-6. 2. [done] patch applied (models now = after config).
3. [done] phase-a-queries.sh: replay off1/on1/off2/on2 -> bench/replays/a-*.json; index creation timed (a-on1/2).
4. [done] nights ABAB: off 33.72/33.0 vs on 33.36/32.77 s. 5. [done] full refresh on/off: 37.08/36.94, 58.99(load outlier)/37.67, 37.32/37.22 s. State after: patch applied, bench tables WITHOUT the new indexes.
6. pool phase: copy other tenants' marts + fct_orders + dims rows from genie_analytics; replay tenant 3 + 9001 + 9002
   off/on; nights off/on; index creation time at pool size. 7. size. 8. report. 9. drop scratch DB; remove
   tenants/kopitiam_chain.toml; keep the patch applied.

## Phase B (shared pool) results so far
- copy_pool.py: other Tenants' rows (Tenant 3's 2.29M fct_orders etc.), ~1.5 min; DB 6.0 GB; indexes add 0.10 GB.
- create_missing_indexes at pool size: 7.13 / 6.79 / 7.28 s.
- Replays (default variant, sum of statement medians, off -> on): T3 pages 6902 -> 1701 ms (x4.1), AI 6347 -> 1680;
  9002 pages 5139 -> 523 (x9.8), AI 5703 -> 827; 9001 pages 4567 -> 65 (x70), AI 4837 -> 133.
- Night off1 (main's ephemeral identity links, no new indexes): build 77.0 s (+9.2 s watermark/speed).
- REGRESSION FOUND: night on1 hung in mart_daily_member_overview (3.1 s off -> cancelled at 654 s). Cause: ephemeral
  int_member_identity_links estimated at 3 phone links (real 21,905: member_rank = 1 filter guess); the new
  fct_orders (tenant_id, business_date) index gave a tenant-ordered path, so the planner merge-joined on tenant_id
  alone with the phone regexp as a join filter (orders x links per Tenant). Fix: int_member_identity_links is a
  table + post_hook analyze -> hash join on (tenant_id, phone). Same join in int_member_orders and
  mart_monthly_member_overview (also fixed by the same table).
- Re-running the nights with the fix: phase-b-nights.sh (labels b2-*).
- data-pipeline pytest: 412 pass, 5 fail unrelated (test_eios_fake_source, test_reshape_hh_order_members: ingestion
  code); with tenants/kopitiam_chain.toml present 4 more fail (tenant registry tests) -> delete it at cleanup. Tests
  rewrite data-pipeline/docs/dlt_raw_*_handoff.json: restore with git checkout after a run.
- Pool nights with the fix, 4 threads (b2-*): off 77.9/81.4 vs on 74.5/77.0 s; summed model time 150.9 -> 141.5 s;
  no model >0.3 s slower with indexes. Guard test added (identity links table + analyze), red/green checked.
  indexes.patch regenerated (47 files, includes int_member_identity_links).
- report.md drafted (4-thread build figures).
- USER changed dbt/profiles.yml DBT_THREADS default 4 -> 1 (unstaged, theirs; all earlier builds ran 4 threads).
  phase-c.sh reruns at 1 thread: pool nights (c-pool-*), strip_pool.py, alone nights (c-alone-*), full refresh
  (c-full-*; "off" reverts only index config via --exclude int_member_identity_links). Update report.md after.

## Direction change (user, after 1-thread pool rerun started)
- 1-thread pool nights (stopped early): off0 156.8 s, off1 191.7 s vs ~78 s at 4 threads. create_missing_indexes 17.8 s.
- User: too long; drop the 10k benchmark for now, use a ~100/day Tenant; parameters = index state (off = main, the
  state before) x dbt threads; record how often a build gets stuck and why.
- CLEANED: .demo-tenants/kopitiam-chain{,-day}, tenants/kopitiam_chain.toml, bench-dlt state, old scratch DB (all its
  pool/9001/9002 data). Kept bench/kopitiam-chain.yaml (definition) and the old results/replays files.
- New: bench/kopitiam-100.yaml (126000/month, 1 outlet) -> .demo-tenants/kopitiam-100 (9,116 orders, 101.3/day),
  kopitiam-100-day (86, 2026-11-30). Tenant 9100, slug kopitiam_100.
- bench.py: create-db now copies the raw/pipeline structure; build --threads N --stuck-after S (watchdog thread: any
  statement > S s recorded as step "stuck" with why + node, then cancelled; build records outcome/error/stuck count;
  self-tested). phase-d.sh: index {off,on} x threads {1,4}, full refresh + night each, 2 reps (2nd reversed).
- Phase D results (kopitiam-100 alone, 45 MB DB; build seconds excl. watermark+speed; r1, r2):
  full refresh t1 off 27.78/27.70 on 27.62/27.38; t4 off 19.02/20.73 on 19.04/18.33.
  night t1 off 28.15/34.94 on 27.65/27.82; t4 off 18.19/18.60 on 23.10/18.13. Stuck 0 of 16; failed 0 of 16 (only
  d-first, the known fresh-warehouse fct_speed_* failure). Outliers (34.94, 23.10) spread over hundreds of nodes, max
  +0.37/+0.70 s on one: machine load. A build = 724 nodes (145 models, 524 tests, 42 unit tests, 13 seeds), summed node
  time 15.8 s, median node 15 ms: dbt's per-node overhead dominates; indexes irrelevant at this size, 4 threads ~1/3
  faster. Patch left applied.
- Report published: https://claude.ai/artifact/2jgE77jzGdbCHuwts1u7ya (slug 0e0e8d04-c9fa-4609-8c2c-87f2468acac9, from report.html; republish via a copy in $CLAUDE_JOB_DIR/tmp, the worktree is outside the session's readable dirs).
- Report v2 (version 1796619657-b39e): kopitiam-chain removed from every comparison, plus figures measured with its data in the warehouse (phase A alone, pool nights, 1-thread pool, disk %); pool Dashboard figures for Tenant 3 and kopitiam kept with a note. Stuck tally now 1 of 25.

## kopitiam-10k (user asked after the report)
- bench/kopitiam-10k.yaml (replaces kopitiam-chain.yaml, same numbers: 25 outlets x 511000/month, 40000 customers).
  .demo-tenants/kopitiam-10k: 919,565 orders (10,217/day; generation 15 s); kopitiam-10k-day 8,646.
- bench.py: BENCH_DB env (genie_bench_* only); phase-d.sh takes <slug> <tenant> <demo name> <label prefix>.
- Run: BENCH_DB=genie_bench_10k phase-d.sh kopitiam_10k 9200 kopitiam-10k e (labels e-*), own DB, alone.
- Later: the profile became the bundled Archetype kopitiam-chain (the kopitiam-chain Demo Tenant, Thong Kee Kopitiam, 9002); bench/kopitiam-10k.yaml
  removed, and the bench files moved to .demo-tenants/bench-kopitiam-10k{,-day} (phase-d.sh's header).
- Results (e-*, 7 Dec): load 90 d 77.26 s; nights 1.29-5.85 s. Builds (s, r1/r2): full t1 off 56.77/53.38 on 53.10/57.49;
  full t4 off 42.01/67.85 on 40.92/56.92; night t1 off 48.51/48.27 on 48.32/47.47; night t4 off 35.73/54.64 on 43.70/63.34.
  Stuck 0 of 16. The 4-thread r2 runs (and on-t4-r1 night) ran under load 8-52: 46 models >0.2 s slower, so noise.
- Per model, 1 thread: night model sum off 25.7 -> on 23.5; mart_daily_member_orders_by_outlet 1.8 -> 0.2,
  mart_daily_members_by_region 1.3 -> 0.8, mart_daily_customer_acquisition 1.1 -> 0.7; fct_orders 10.1 -> 10.8 (full), 8.1 -> 8.7.
- size step recorded new_index_bytes 0: NEW_INDEXES holds the pool's names, and the last build was off. Ran
  create_missing_indexes on genie_bench_10k afterwards (patch on): 46 indexes, 3.9 s; Tenant-first indexes 15 MB, DB 1.96 GB.
- Report (md + html) updated with a kopitiam-10k matrix; stuck tally now 1 in 41. Artifact version 1796621545-fabd.
- The bench's 90-day kopitiam (anchor 2026-11-29) moved to .demo-tenants/bench-kopitiam: .demo-tenants/kopitiam now holds
  the Registry's kopitiam (182 days through 2026-12-03, copied from the tenant-sim checkout), which the shared CDP holds.

## kopitiam-chain's first pool_1 build (to analyze: is 29.6 min abnormal?)
- `bin/demo-tenant up kopitiam-chain`, run 9 (batch_build, pool_1), the user's runner at DBT_THREADS=1:
  dbt build 16:26:48 to 16:56:25 = 29 min 35 s, PASS=724. The runner's 1800 s limit then cut the step after it
  (watermark advanced, fct_speed_orders rolled back); a Sync of 9002 (run 10, 2 min 25 s) refreshed the speed layer.
  Both checks pass (Dashboard 896,887 orders, CDP 901,174 and 268,009).
- pool_1's fct_orders then: Tenant 1 2,187,266; 9002 911,202 (its 90-day backfill, first build); 3 106,360; 9001 26,158.
- Per node: bench/build-pool1-kopitiam-chain.txt (711 of 724 parsed, sum 1,765 s). By kind: tests 766 s,
  incremental 657 s, table 339 s, views 3 s.
- Leads, not yet analyzed:
  - Five tests on `core.fct_hh_order_loyalty_points` (a VIEW) take 123 to 130 s each, 629 s in all (36%): each test
    re-runs the view's query. Not Tenant 9002's data (HH). Check: is it slow in every build, and on main?
  - `mart_daily_member_orders_by_outlet` (table, rebuilt in full each night) 312 s: grows with every Tenant's members.
  - `mart_daily_loyalty_points` 136 s, `mart_monthly_loyalty_points` 126 s (incremental).
  - `fct_order_items` 65 s, `fct_orders` 45 s: 9002's backfill.
  - Compare with a nightly build (no backfill), and with the benchmark's Tenant-alone 10k builds (report.md, step 2).
- 2026-12-10: the 9002 Demo setup (demo-tenants.yaml, tenants/kopitiam_chain.toml, its Keycloak Organization and login)
  left the branch before merging: how demo data is generated on staging is still being worked out (tenant-generator
  plan, 7j). The Archetype `kopitiam-chain` stays, as a profile; the dev warehouses still hold the 9002 rows this build
  loaded.
- 2026-12-14: that setup is saved for 7j, rebuilt on main's files, as `docs/plans/tenant-generator/7j-kopitiam-chain-9002.patch`
  (`git apply` it from the repo root). `dbt/profiles.yml`'s `DBT_THREADS` default is now 1, as staging already runs
  (`infra/docker/docker-compose.yml`): 1 thread's builds agreed within 5 s where 4 threads swung 36 to 63 s under other
  load (report.md, step 2). The worktree and branch are removed.
