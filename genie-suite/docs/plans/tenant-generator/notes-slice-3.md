# Slice 3 notes (genie source)

Worker's notes: what I'll need again. The requirement is [slice-3-genie-source.md](slice-3-genie-source.md).

## Status

Resumed 2026-12-03 by a second worker: the first left only `genie/demo.py` (the Demo reader, kept as it is).

- [x] dp/genie/ (ids.py, source.py, pipeline.py, demo.py reader) + tests/test_genie_source.py (32 pass)
- [x] registration: ingestion/run.py, SPEED_LAYER_TABLES, runner/fingerprint.py + README table (sync/run.py needs
  nothing: it checks SUPPORTED_SOURCES)
- [x] tenant_config: duplicate data_source_id, no genie warning; tenants/kopitiam.toml; test fixes (test_runner's
  PLACED and installed Tenants pin the file set too)
- [x] dbt: discovery macro, stg_genie_raw_*, stg_genie_orders/outlets, value map (a macro, not a seed), canonical
  branches, 4 unit tests
- [x] raw index + speed tables tests extended (mutation-checked)
- [x] ADR-002, ADR-018 amendments (plan.md not edited: the brief's hard rule)
- [x] full pytest, dbt parse/compile, dbt unit tests, 182-day duckdb check

## Code facts (read 2026-12-03)

- `ingestion/run.py`: SUPPORTED_SOURCES :15, SPEED_LAYER_TABLES :19-21, load_tenant_source if-chain :24-56.
- `sync/run.py:28-33` checks SUPPORTED_SOURCES; passes `only_tables=SPEED_LAYER_TABLES.get(source)`.
- `ingestion/lineage.py` configure_resource(resource, tenant_id=, data_source_id=, ingested_at=).
- `ingestion/source_document.py`: PAYLOAD_COLUMN = "payload", PAYLOAD_COLUMN_HINT = {"data_type": "json"}.
- `ingestion/raw_indexes.py`: RawIndex(name, expression), raw_indexes_of(configs), create_raw_indexes(pipeline, indexes).
- `ingestion/destination.py`: tenant_pipeline(tenant_slug=, source_slug=, dataset_name=, destination=, pipeline_name=).
- `ingestion/tenant_config.py`: read_tenants :168-241, same_source_type_warnings :244-261, PIPELINE_DIR.
- `runner/fingerprint.py` INPUTS["dashboard"] lists source folders; README table lists them too.
- CDP ID rules: apps/cdp/database/seeders/DemoTenantSeeder.php:408-431 (Str::upper(Str::slug(name)); item `itm-` stripped,
  upper). voided_at = completed_at + 20 min (VOIDED_AFTER_MINUTES :45), order_version 2 when voided.
- Format reader (PHP): FormatVersion::isReadable = same major (`^\d+\.\d+$`, major 0). Registry entry
  `generateCommand()` = `php tools/tenant-generator/tenant-generator generate --archetype=%s --seed=%d --anchor=%s
  --days=%d --out=.demo-tenants/<name> --force`.
- dbt unit tests exist on ephemeral models (int_hh_synthetic_campaign_attribution.yml), inputs `format: sql`.

## Signatures

- `genie.source.build_genie_source(directory, tenant_id, data_source_id, ingested_at=None)`: opens the Demo first
  (InvalidDemoTenant before extraction); resources `outlets` (key `outlet_id`), `orders` (key `pos_order_id`, promoted
  `business_date` date), merge, `payload` json, lineage via configure_resource.
- `genie.pipeline.load_genie(*, tenant_slug, tenant_id, data_source_id, dataset_name, demo_directory, only_tables,
  destination, pipeline_name, ingested_at)`: arguments override tenants/<slug>.toml; then create_raw_indexes.
- `genie.ids`: outlet_id(name), item_id(ref), category_id(ref), pos_order_id(ref) (copy of GenieIds).
- dbt macros: `genie_raw_schema_pattern()` = `raw\_%\_genie`; `genie_raw_relations(table)`; `genie_raw_union(table,
  columns)` (typed `where false` fallback); `genie_value_maps()`, `map_genie_value(col, map_type)` (default
  'unknown'); `genie_ringgit(sen)` = round(x/100, 2).

## Payload fields

- orders: pos_order_id, order_version (2 if voided), outlet_id, business_date, placed_at, completed_at, voided_at
  (completed + 20 min), captured_offline false, channel, order_type, lines[line_id, item_id, category_id, combo_id
  null, qty, unit_price, promotion_discount, voucher_discount 0, net], totals[gross, promotion_discount,
  voucher_discount 0, service_charge, tax, collected, currency], payments[method, provider null, amount]. Sen.
- outlets: outlet_id, name, code, address (line1), city, state, postcode, country, phone, timezone, opened_on,
  closed_on.

## What slice 4's check reads

The hourly mart's hour is the local hour (business_timezone()) of coalesce(placed_at, completed_at), placed on the
order's business_date (an order placed after midnight in a trading day past it is hour 0 of its business_date).
Amounts are ringgit rounded to the sen; voided orders are order_status 'voided'.

## Decisions

- Value map as a macro (`map_genie_value.sql`), not a seed: the Sync runs `dbt run -s tag:speed` and seeds nothing, so
  a new seed in the speed path would break every Tenant's Sync until a full build loaded it.
- format_version: same major is readable (as the PHP FormatVersion and plan.md's "refuse an unknown major"), not
  exactly 0.1.
- `category_id` from menu_items.jsonl by item_ref, as the CDP seeder does.
- postcode, country, phone added to the outlet payload (the outlet contract has columns for them).
- `source_order_status` null: the contract has no status field; order_status comes from voided_at.
- `stg_genie_raw_*` split from the mapping models, so the mapping is unit-testable without discovery.
- `business_date` promoted beside the key for the raw index (`genie.orders.business_date` in fct_speed_orders' meta).
- `data_source_id` unique across every Tenant file (tenant_config refuses duplicates); genie is exempt from the
  one-schema-per-type warning (DISCOVERED_SOURCE_TYPES).

## Test commands

- `cd data-pipeline && uv run --extra dev pytest -q`: 405 passed, 5 failed; the 5 fail on HEAD too
  (test_eios_fake_source ort_product, test_eios_source dimension keys, 3 in test_reshape_hh_order_members).
- Touched files: `uv run --extra dev pytest -q tests/test_genie_source.py tests/test_tenant_config.py
  tests/test_raw_indexes.py tests/test_speed_layer_tables.py tests/test_sync.py tests/test_tenant_pipeline.py
  tests/test_runner.py`: 155 passed (test_genie_source 32).
- dbt, from data-pipeline/dbt with .env sourced and `DBT_PROFILES_DIR=$PWD`, in dashboard/, `--target-path
  /tmp/s3/target --log-path /tmp/s3/logs`: `dbt parse` ok; `dbt compile --select stg_genie_orders stg_genie_outlets
  stg_genie_raw_orders int_orders_canonical+ int_outlets_canonical+` ok; `dbt test --select test_type:unit` 42/42.

## Dev run (for the coordinator)

1. Create raw_kopitiam_genie and its grants to dashboard_transform (slice 5, `up` step 5) before the first load:
   without the grants the staging silently reads nothing from it.
2. Generate the Demo (`.demo-tenants/kopitiam`) from the Registry's command.
3. Restart the runner (it reads tenants/*.toml and the fingerprint at start).
4. `request dashboard sync --tenant-id 9001`, then `request dashboard batch_build --warehouse pool_1`.
