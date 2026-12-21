---
name: EIOS Raw To Canonical
overview: Build a config-driven Artisan ingestion that maps a source EIOS postgres schema into the canonical genie `orders` table via an editable column-to-column mapping file, with FK resolution, validation, upsert, and run/reject logging. The mapping engine is generic so the remaining canonical tables can reuse it.
todos:
  - id: source-conn
    content: Add eios_source pgsql connection to config/database.php driven by EIOS_DB_* env
    status: completed
  - id: mapping-config
    content: Create config/ingestion/eios.php with orders entity column-to-column mapping, value_maps, mapping_version (placeholders)
    status: completed
  - id: engine
    content: "Build MappingEngine + TransformRegistry under app/Services/Ingestion (transforms: datetime/date/decimal/string/map, derive hooks, required/on_fail handling)"
    status: completed
  - id: order-ingestor
    content: "Build OrderIngestor: chunked source read, engine map, outlet_id FK resolution, idempotent upsert on orders unique key, tenant/data_source/ingested_at stamping"
    status: completed
  - id: run-reject-logging
    content: Wire ingestion_runs lifecycle + ingestion_rejects writing with counts and statuses
    status: completed
  - id: command
    content: Flesh out IngestEiosData command with tenant/data-source/entity/dry-run options and summary output
    status: completed
  - id: tests
    content: Add Pest feature test covering successful upsert, run counts, and reject path
    status: in_progress
isProject: false
---

# EIOS Raw To Canonical Ingestion

## Goal
A configurable, column-to-column migration from a source EIOS postgres schema (schema A) into the canonical `genie` schema (schema B), starting with `orders` end-to-end. Mapping lives in an editable PHP config array; the engine is generic so `order_items`, `outlets`, `products` reuse it later.

## Architecture
```mermaid
flowchart LR
  sourceDb["EIOS source pgsql (eios_source conn)"] --> reader["Source reader (chunked select)"]
  reader --> engine["MappingEngine (config-driven transforms + validation)"]
  engine -->|"valid row"| fk["FK resolve (outlet_id from source_outlet_id)"]
  fk --> upsert["Upsert canonical orders (genie conn)"]
  engine -->|"invalid row"| reject["ingestion_rejects"]
  upsert --> run["ingestion_runs counts + status"]
  reject --> run
```

## 1. Source DB connection
Add a read-only source connection in [backend-laravel/config/database.php](backend-laravel/config/database.php) alongside the existing `genie` connection, driven by env (`EIOS_DB_*`):

```php
'eios_source' => [
    'driver' => 'pgsql',
    'host' => env('EIOS_DB_HOST', '127.0.0.1'),
    'port' => env('EIOS_DB_PORT', '5432'),
    'database' => env('EIOS_DB_DATABASE', 'eios'),
    'schema' => env('EIOS_DB_SCHEMA', 'public'),
    'search_path' => env('EIOS_DB_SCHEMA', 'public'),
    'username' => env('EIOS_DB_USERNAME', 'readonly'),
    'password' => env('EIOS_DB_PASSWORD', ''),
    'charset' => 'utf8',
    'sslmode' => env('EIOS_DB_SSLMODE', 'prefer'),
],
```

## 2. Mapping config (the editable column-to-column file)
New `config/ingestion/eios.php` returning a per-entity array. Each canonical field declares its `source` column, a `transform`, `required`, `default`, and `on_fail` behavior. This is the file the user edits to re-map columns.

```php
return [
    'mapping_version' => 'eios.v1',
    'entities' => [
        'orders' => [
            'source_table' => 'pos_orders',         // placeholder
            'source_key'   => 'id',                  // raw row id for reject logging
            // canonical_column => rule
            'fields' => [
                'source_order_id'   => ['source' => 'order_no', 'required' => true, 'on_fail' => 'reject'],
                'source_outlet_id'  => ['source' => 'store_id', 'required' => true, 'on_fail' => 'reject'],
                'ordered_at'        => ['source' => 'created_at', 'transform' => 'datetime', 'required' => true, 'on_fail' => 'reject'],
                'business_date'     => ['source' => 'business_day', 'transform' => 'date', 'derive' => 'business_date_from_ordered_at'],
                'total_amount'      => ['source' => 'grand_total', 'transform' => 'decimal', 'required' => true, 'on_fail' => 'reject'],
                'gross_amount'      => ['source' => 'subtotal', 'transform' => 'decimal', 'on_fail' => 'null'],
                'order_status'      => ['source' => 'status', 'transform' => 'map:order_status', 'default' => 'unknown'],
                'channel'           => ['source' => 'order_type', 'transform' => 'map:channel', 'default' => 'unknown'],
                'currency'          => ['source' => 'currency', 'default' => 'MYR'],
                'payment_method'    => ['source' => 'payment_type'],
                // raw passthroughs for lineage
                'source_channel'        => ['source' => 'order_type'],
                'source_order_status'   => ['source' => 'status'],
                'source_payment_method' => ['source' => 'payment_type'],
            ],
            // value maps used by transform 'map:*'
            'value_maps' => [
                'order_status' => ['paid' => 'completed', 'void' => 'voided', 'refund' => 'refunded'],
                'channel'      => ['dinein' => 'dine_in', 'takeaway' => 'takeaway', 'grab' => 'grab'],
            ],
        ],
    ],
];
```

## 3. Mapping engine + transforms (generic, reusable)
New service classes under `app/Services/Ingestion/`:

- `MappingEngine` — given an entity mapping + a source row, produce `[attributes, rejects]`. For each field: pull `source` value, apply `transform`, apply `default`/`derive`, enforce `required` with `on_fail` (`reject` | `null` | the default value).
- `TransformRegistry` — named transforms: `datetime`, `date`, `decimal`, `string`, `map:<value_map>` (value-map lookup, unmatched -> default/`unknown`), plus derive hooks like `business_date_from_ordered_at` (derive `business_date` from `ordered_at` + outlet timezone when source field missing).
- Validation aligns with the plan's rules in [.cursor/plans/raw_to_canonical_1c61b8d1.plan.md](.cursor/plans/raw_to_canonical_1c61b8d1.plan.md): missing `source_order_id`/outlet identity/`total_amount`/timestamp -> reject.

Engine returns either a canonical attribute array or a structured reject (`error_code`, `error_message`, `source_payload`).

## 4. Orders ingestor + FK resolution + upsert
New `OrderIngestor` (orchestration for the `orders` entity, callable by the command):
- Reads source rows from `eios_source` in chunks (`DB::connection('eios_source')->table(...)->orderBy('id')->chunkById(...)`).
- Runs each row through `MappingEngine`.
- Resolves `outlet_id` by looking up `outlets` (genie conn) on `(data_source_id, source_outlet_id)`; leave `outlet_id` null if no match (still keep row, per plan's partial-but-usable rules) while `source_outlet_id` is retained.
- Stamps `tenant_id`, `data_source_id`, `ingested_at`.
- Upserts into `orders` using the existing unique key `(data_source_id, source_outlet_id, business_date, source_order_id)` (see [create_orders_table](backend-laravel/database/migrations/2026_06_09_000005_create_orders_table.php)) via `Order::upsert(...)` so re-runs are idempotent.

## 5. Run + reject logging
- Create one `ingestion_runs` row at start (status `running`, `mapping_version` from config), update counts (`records_read/inserted/updated/failed`) and final status (`success`/`failed`) at end — see [IngestionRun](backend-laravel/app/Models/IngestionRun.php).
- Write each rejected row to `ingestion_rejects` with `source_entity='order'`, `source_record_id`, `source_payload`, `error_code/message` — see [IngestionReject](backend-laravel/app/Models/IngestionReject.php).

## 6. Wire up the Artisan command
Flesh out [IngestEiosData](backend-laravel/app/Console/Commands/IngestEiosData.php). Signature like `app:ingest-eios-data {--tenant=} {--data-source=} {--entity=orders} {--dry-run}`:
- Resolve the `DataSource` row (by id or `source_system=eios`).
- Dispatch to `OrderIngestor` for `--entity=orders` (switch generalizes to other entities later).
- `--dry-run` runs the engine and reports counts/sample rejects without writing canonical rows.
- Print a summary (read / inserted / updated / failed).

## 7. Tests
Pest feature test `tests/Feature/Ingestion/IngestOrdersTest.php`:
- Seed a `DataSource` + matching `Outlet`, insert fake rows into a source table (sqlite test conn standing in for `eios_source`), run the command, assert canonical `orders` rows, an `ingestion_runs` success row with correct counts, and that a deliberately invalid row lands in `ingestion_rejects`.

## Notes / decisions
- Mapping format: PHP config array (your choice). Transforms referenced by name keep the file declarative and editable.
- Engine is entity-agnostic; only `OrderIngestor` and the `orders` config block are built now. Adding `order_items`/`outlets`/`products` later = new config blocks + thin ingestor wiring.
- Source table/column names in the config are placeholders for you to edit.
- Run `vendor/bin/pint --dirty --format agent` after implementation per project rules.
