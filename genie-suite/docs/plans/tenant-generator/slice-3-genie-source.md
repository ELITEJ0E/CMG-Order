# Slice 3: the `genie` source: a Demo Tenant's orders into the Dashboard's hourly graphs (slice map)

**Why:** the Dashboard's peak-hour graphs read only its own warehouse (`genie_analytics`, warehouse `pool_1`). The user chose a new source type `genie` (Genie POS) over EIOS-shaped rows (plan.md, decision 2). Where Genie orders will really come from (Back Office, CDP or the POS) is undecided, so this slice builds the warehouse side of the real Genie source and a loader that reads a Demo's files for now. Later only the loader changes.

**Start from** [slice-3-pipeline-map.md](slice-3-pipeline-map.md), the exploration with path:line evidence, cited as §n. In this file `dp/` is `data-pipeline/` and `dbt/` is `data-pipeline/dbt/dashboard/`.

**Scope:**
- Work in `data-pipeline/`, the root `.gitignore` if needed, `docs/adr/002-…` and `docs/adr/018-…` (one dated amendment each), and this folder's docs.
- Don't touch `apps/`.
- Don't change how EIOS, EIOS-HH, `mp_api` or `mp_db` load or stage. The only shared models that change are `int_orders_canonical` and `int_outlets_canonical`, and only by an added union branch.

## The user's decisions (2026-12-03)

1. **One raw schema per Tenant, `raw_<slug>_genie`**, found by schema discovery. Not one shared `raw_genie_pos`.
   - This departs from ADR-002's default (a shared `raw_{source}`) and from ADR-018 decision 6 (`raw_genie_pos`).
   - Add a dated amendment to each, in the style of their existing "Revised 2026-11-27" notes. It says that Genie POS lands per Tenant and that the Dashboard's genie staging reads every `raw_%_genie` schema.
   - In ADR-002, add to the consequence at `:97` (two Tenants of one POS type can't share a warehouse) that `genie` is the exception.
2. **The hour comes from the placed time when the source gives one, and from the completed time otherwise.**
   - The raw order may carry `placed_at`, which the CDP's `OrderCompleted` contract lacks.
   - `ordered_at` = `business_date` + the local time of `coalesce(placed_at, completed_at)`.

## Calls made for this slice

### Raw: `raw_<slug>_genie`, as ADR-007 document landing (§2 "ADRs", §6)

**Table `orders`:**

| Column | Holds |
|---|---|
| `pos_order_id` | The document key. `primary_key`, `write_disposition="merge"` (ADR-007 latest-only). |
| `business_date` | A `date`, the trading day. A top-level column beside the key, so the speed layer can filter raw by date with a raw index (§4 "Raw indexes"). It is the one field promoted, for that reason. Record this in notes. |
| lineage | `tenant_id`, `data_source_id`, `ingested_at`, through `configure_resource` (`dp/ingestion/lineage.py`). |
| `payload jsonb` | The order as of its latest version. |

**The payload** is the `OrderCompleted` v1 `data` document (§6) with these differences:
- **No `member`.** Personal data stays in the CDP (PRODUCT.md, "Personal data stays in the CDP's own database"). No `customer_ref` either.
- **Added `placed_at`:** ISO date-time with offset, or null (decision 2).
- **Added `voided_at`:** ISO date-time, or null. A voided order keeps `order_version` 2, as in the CDP seeder.

Money stays in **sen** integers, as in the contract.

**Table `outlets`:**
- `outlet_id` is the key, merged.
- Lineage as for orders.
- `payload jsonb`: `outlet_id`, `name`, `code`, `address`, `city`, `state`, `timezone`, `opened_on` and `closed_on`, taken from `outlets.jsonl`. Use what the file has, and null for what it lacks.

**IDs** are the same as the CDP seeder's, so one POS gives one ID across the suite:
- `outlet_id` = the outlet's name in upper kebab case (`KOPI-LANE-BANGSAR`);
- `item_id` = `item_ref` without `itm-`, upper case;
- `pos_order_id` = `order_ref`.

Copy the rules from `apps/cdp/database/seeders/DemoTenantSeeder.php:408-431` and test them against the same examples.

### Loader: `dp/genie/` (§4 "Source module layout")

- **Module layout:** `source.py` and `pipeline.py`, laid out like `mp_db/`.
  - `build_genie_source(directory, tenant_id, data_source_id, ingested_at)` yields the two resources, each wrapped in `configure_resource`.
  - `load_genie(*, tenant_slug, …)` follows `load_mp_db`: resolve the Tenant's source, `tenant_pipeline(...)`, `pipeline.run(..., loader_file_format=LOADER_FILE_FORMAT)`, then `create_raw_indexes`.
- **Reading a Demo** (Python has no reader, §4):
  1. Open `manifest.json`. Refuse unless `format` is `genie.demo-tenant` and `format_version` is `0.1`.
  2. Check each listed file's sha256 against the manifest.
  3. Stream `outlets.jsonl` and `orders.jsonl`. `menu_items.jsonl` isn't needed: lines carry `item_ref`. `customers.jsonl` isn't read.
  
  A wrong format or a hash mismatch fails, naming the file and the `tenant-generator generate` command from the Registry. A missing directory fails the same way. Don't call PHP.
- **Tenant setting:** `demo_directory`, a path relative to the repo root (e.g. `.demo-tenants/kopitiam`). This is the only Demo-specific setting. A later real loader replaces it.
- **Registration:**
  - `SUPPORTED_SOURCES` and the if-chain in `dp/ingestion/run.py:15`, `:24-56`;
  - the check in `dp/sync/run.py:28-33`;
  - `SPEED_LAYER_TABLES`: genie loads both tables on every Sync. The Demo is small, and a real loader can narrow this later.
- **Rows:** one `ingested_at` per run, as `eios/fake_source.py:344` does.

### Tenant file: `dp/tenants/kopitiam.toml`, committed

```toml
[tenant]
tenant_id = 9001
warehouse = "pool_1"

[sources.genie]
data_source_id = 9001          # a Demo's genie source uses its Tenant ID: clear of 101–301
dataset_name = "raw_kopitiam_genie"
demo_directory = ".demo-tenants/kopitiam"
```

**Why committed.** The runner loads it only on request in dev, where the nightly is off (`PIPELINE_NIGHTLY_AT` empty). Staging loads only the Tenants listed in `PIPELINE_TENANTS` (§8). The Dashboard's placement of 9001 is harmless.

**Slugs** use underscores. A Registry name with hyphens (`family-restaurant`) becomes `family_restaurant`, so schema names never need quoting (§8 "Slugs").

**Config checks** (`dp/ingestion/tenant_config.py`):
- `read_tenants` refuses a `data_source_id` used twice across files (§8). Today nothing checks it.
- `same_source_type_warnings` gives no warning for `genie`, because its staging reads every schema. The EIOS warnings stay as they are.
- A pytest checks that each Tenant file with a `genie` source has a `tenant_id` named in `demo-tenants.yaml` (read with PyYAML if `dp` already depends on it; otherwise compare the IDs another way and say how in notes). This keeps the file and the Registry in step.
- Fix `dp/tests/test_tenant_config.py:145-152` and `:218-226`, which assert the exact Tenant set and warnings: add kopitiam to the expected set.

### Staging: `stg_genie_orders` and `stg_genie_outlets`, ephemeral, over every `raw_%_genie` schema (§3)

**Discovery.** A macro, e.g. `genie_raw_relations(table)`, returns the relations `raw_%_genie.<table>`.
- It uses `dbt_utils.get_relations_by_pattern` (1.4.1 is installed), or a `run_query` on `information_schema` under `if execute`, as `speed_floor()` does (`dbt/macros/speed_floor.sql:9-26`).
- The pattern must not catch dlt's `<dataset>_staging` twins. `raw\_%\_genie`, anchored, doesn't; prove it in a test.

**Ephemeral, not views.** The models are compiled into each model that uses them on every run. A Sync (`tag:speed` only, `dp/sync/transform.py:95-100`) therefore picks up a new Tenant's schema without a full build. A view would freeze the schema list when it was built (§3).

**Empty fallback.** When there are no relations, or at parse time (`execute` false), each model returns its full column list, typed, `where false`. The project then parses and builds with no genie schema at all, as it does today.

**`stg_genie_orders`**, one row per order, from `payload`:

| Column | From |
|---|---|
| amounts | `totals.*` sen ÷ 100, as `numeric`: the Dashboard is in ringgit (§8). `gross` → gross; `promotion_discount + voucher_discount` → discount; `collected` → total; `service_charge`, `tax`. Rounding columns are null; the contract has none. |
| `order_status` | `voided` when `voided_at` is set, otherwise `completed`. |
| `channel`, `order_type` | Mapped through a new seed, `seed_genie_value_maps.csv`: `dine_in` → `dinein`, `takeaway`, `delivery`, channel `pos`. Unmapped values become `unknown`, as `map_eios_value` does. Add a macro beside `map_eios_value`. Display labels then come from the existing `seed_eios_value_displays` after the union. |
| times | `placed_at` and `completed_at` (`+08:00`) become naive local time with `at time zone shared.business_timezone()`. `order_time` = the time of `coalesce(placed_at, completed_at)`. `submitted_at` = local `placed_at`, `completed_at` = local `completed_at`; `kitchen_at` and `ready_at` are null. |
| `payment_method` | The method of the largest payment. Null with no payments. |
| `source_outlet_name` | From `stg_genie_outlets` by `data_source_id` and outlet id. |
| always null | `customer_phone`, `source_user_id`, coupons. |
| `currency` | `totals.currency`. |
| `tax_rate` | null. |

**`stg_genie_outlets`:** the 18-column outlet staging contract, in order (§2, `stg_eios_hh_outlets.sql:1-20`). `source_outlet_id` = `outlet_id`; `start_operation_date` = `opened_on`; `source_region_id` is null (`bigint`).

### Canonical models: one added branch each (§2)

- **`int_orders_canonical`:** add a `genie_orders` CTE that emits the **34 columns in the order of `:3-46`**, and `union all` it into `orders` (`:115-119`). `order_key` and `outlet_key` keep the macros the other CTEs use (ADR-004).
- **`int_outlets_canonical`:** `union all select * from stg_genie_outlets` (`:27-31`).
- **Out of scope:**
  - **Order lines into `order_items_canonical`.** The menu marts and the cost path (`cost_order_items.sql:33` would treat genie lines as MK). The Demo's menu cards stay empty.
  - **The Operations lifecycle charts**, which are prep and serve times, not order counts (decision 8). `submitted_at` and `completed_at` are filled, so nothing blocks them later.

### Raw indexes and the manifest tests (§3, §4)

- Declare the `orders` index on `(business_date)` in `dp/genie/source.py`'s `RAW_INDEXES`, and list it in `meta.raw_indexes` of the speed models that read genie raw.
- `dp/tests/test_raw_indexes.py:70-92` and `test_speed_layer_tables.py:15-32` walk `source()` dependencies, which a discovered relation doesn't have.
  - Extend them to treat genie's discovered relations explicitly, for example by naming `genie` as a discovered source checked against `dp/genie/source.py`'s `RAW_INDEXES`.
  - Keep them failing when a declared index and the meta disagree.
  - Don't weaken them for the other sources.

### Grants (§8)

- In dev, dlt loads as `postgres`, so a new `raw_<slug>_genie` isn't readable by `dashboard_transform` until `infra/postgres/grants/warehouse.sql` runs again.
- Don't change grants. Note in notes-slice-3.md that a new Demo schema must be readable by `dashboard_transform` before its first build. Without that, discovery finds no relation and the build quietly yields no Demo rows. Slice 5 creates the schema with its grants before the first load (slice-5-one-command.md, `up` step 5).
- Pin the ID rule: a pytest asserts that the kopitiam's outlet loads as `outlet_id` `KOPI-LANE-TAMAN-TUN-DR-ISMAIL`, the same as the core's `GenieIds` (slice 4).

## Tests

**pytest, duckdb or mocks, no shared database** (copy `dp/tests/test_eios_fake_source.py` and `test_mp_db_pipeline.py`, §7):
- **Build the fixture** in `tmp_path`: run `php tools/tenant-generator/tenant-generator generate --archetype=kopitiam --seed=42 --anchor=2026-11-30 --days=3 --out=<tmp>`. If PHP isn't available, skip with a clear reason.
- **The loader:**
  - one `orders` row per order and one `outlets` row per outlet;
  - lineage on every row;
  - no `member` or `customer_ref` in any payload;
  - `placed_at` and `voided_at` set as in the files;
  - sen unchanged;
  - IDs as the CDP's.
- **Refusals:** a tampered file (hash mismatch), a wrong format version, a missing directory.
- **Two Demo Tenants,** e.g. kopitiam and cafe, loaded into two datasets in one duckdb. Neither touches the other's rows.
- **Dispatch and config:**
  - `load_tenant_source` routes `genie`;
  - `run_sync` plans `ingest:genie`;
  - a duplicate `data_source_id` across files is refused;
  - no warning for two genie Tenants;
  - the Registry match check.

**dbt:**
- `dbt parse` and `dbt compile --select stg_genie_orders stg_genie_outlets int_orders_canonical+` pass with no genie schema present (the empty fallback).
- **Unit tests in YAML** (§7) for `stg_genie_orders`'s mapping:
  - sen to ringgit;
  - `dine_in` → `dinein`;
  - an unknown order type → `unknown`;
  - voided status;
  - `ordered_at` from `placed_at`, and from `completed_at` when `placed_at` is null;
  - an order placed at 23:50 and completed at 00:20 the next day stays in its `business_date`.
  
  If discovery makes the model hard to unit-test, put the mapping in a macro or a CTE over one relation and test that. Unit tests may run against `genie_analytics` (they read only fixtures). Don't run `dbt build`, `dbt run` or `dbt seed` against it.
- The existing `dp/` pytest suite passes: `uv run pytest`. It skips the queue tests when Postgres is unreachable, and touches only `genie_runner_testing_*`.

## Done when

- The tests above pass. `ruff` passes if the project uses it (see `dp/pyproject.toml`), and `sqlfluff` or the project's SQL lint if there is one.
- Generating kopitiam's 182 days and loading it with the genie loader into a **duckdb** works, and the row counts match `expected.json`'s totals.
- ADR-002 and ADR-018 carry their dated amendments.
- `plan.md`: slice 3's bullets name the calls above, decision 2 names the hour rule, and one Log line is added.
- `notes-slice-3.md` records:
  - signatures (`build_genie_source`, `load_genie`, the discovery macro);
  - the payload's fields;
  - what slice 4's `demo-tenant:check` reads: the hourly mart's hour = the `coalesce(placed_at, completed_at)` hour;
  - the dev run steps, in order:
    1. the raw schema and its grants (slice 5, `up` step 5);
    2. restart the runner;
    3. `request dashboard sync --tenant-id 9001` (the genie loader keeps no cursor, so a Sync loads everything);
    4. `request dashboard batch_build --warehouse pool_1`.
- **Don't** load into `genie_analytics`, run dbt builds against it, or start or stop the runner. The coordinator does the dev run with the user: it writes a shared warehouse and rebuilds every Tenant's batch marts.
