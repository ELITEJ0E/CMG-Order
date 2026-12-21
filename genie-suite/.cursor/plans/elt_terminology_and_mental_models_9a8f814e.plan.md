---
name: elt terminology and mental models
overview: Reframe the existing EIOS pipeline with correct ELT terminology, evaluate the current transform-stage architecture (including FK-resolution functions like resolveOrderId and key strategy), and lay out mental models that carry forward into a future dbt/Python implementation.
todos: []
isProject: false
---

# ELT Terminology, Architecture Evaluation, and Mental Models

This is a conceptual and design document, not an implementation plan. No code changes are proposed yet.

## 1. Terminology Reset

Your stages, named correctly:

- Extract and Load (EL): the POS source is extracted and landed into `raw_eios.*` by a separate upstream process. `raw_eios` lives in the same Postgres instance as `genie` (see [config/database.php](backend-laravel/config/database.php): both connections share `DB_DATABASE` and differ only by `search_path` / `schema`). That makes `raw_eios` genuine raw landing inside your own warehouse.
- Transform (T): `raw_eios.*` is mapped, validated, and conformed into `genie.*`. This is what `EiosOrderIngestor`, `EiosOrderItemIngestor`, and the `BaseOrder*Ingestor` classes actually do.
- Serve (mart): `genie.orders` and `genie.order_items` feed the `monthly_sales_by_outlet` materialized view, which serves the dashboard.

The real shape is therefore `EL | T | serve`, which is ELT. Your instinct was right.

Are you doing ELELT? No.

- The second "L" you imagine (writing canonical rows) is not a separate stage. In ELT the transform always materializes its output, so persisting `genie.*` is the tail of T, not a new Load.
- `ingestion_run_id` on `genie.*` is lineage metadata, not a stage marker.
- There is one real naming defect: the run concept tracks a transform pass over raw, but it is named "ingestion run" (`IngestionRun`, [IngestionRunRecorder.php](backend-laravel/app/Services/Ingestion/IngestionRunRecorder.php)). It should read as a transform or model run.

Name corrections to adopt:

- Rename `Ingestor` to `Transformer`, since these classes only perform T (EL happens upstream).
- Rename the `App\Services\Ingestion` namespace to `App\Services\Transform` (or `Modeling`).
- Keep the `IngestionRun` table but reframe it as a generic "pipeline run" with a `stage` value (for now `transform`), so a future extract stage can reuse it.
- Keep `IngestionReject`, since quarantine is stage-agnostic.

## 2. Current Architecture Evaluation

What is sound:

- The declarative mapping ([config/ingestion/eios.php](backend-laravel/config/ingestion/eios.php) plus [MappingResolver.php](backend-laravel/app/Services/Ingestion/MappingResolver.php) and [SourceValue.php](backend-laravel/app/Services/Ingestion/SourceValue.php)) keeps the spec separate from code. This is the heart of T and transfers to any future engine.
- Canonical idempotency keys exist: `orders` is unique on `(data_source_id, business_date, source_outlet_id, source_order_id)`, and `order_items` adds `source_order_item_id`. These drive `upsert()`, so re-running T over the same raw is safe.
- Quarantine via `IngestionReject` keeps bad rows out of canonical.
- Lineage is present: `data_source_id`, `ingestion_run_id`, and source keys live on canonical rows.

The FK-resolution functions (your earlier question):

- `resolveOrderId` ([BaseOrderItemIngestor.php](backend-laravel/app/Services/Ingestion/BaseOrderItemIngestor.php) around line 194) maps an item's source order natural key to the canonical `orders.id` surrogate and rejects the item if no parent exists (`missing_canonical_order`). This is correct referential-integrity behavior: orphan items must not enter canonical.
- However, it is a row-by-row read-after-write against T output. Implications:
  - Stage ordering is implicit. Orders must be transformed before items, but nothing enforces this except call order in [IngestEiosData.php](backend-laravel/app/Console/Commands/IngestEiosData.php).
  - It is imperative lookup, not set logic. It works, but it is exactly the pattern that becomes a JOIN in SQL / dbt.
  - `resolveOrderId` is cached (`orderCache`), which is acceptable. `resolveOutletIdFromOrder` ([BaseOrderItemIngestor.php](backend-laravel/app/Services/Ingestion/BaseOrderItemIngestor.php) around line 218) is not cached, producing one query per item and an N+1 pattern.
- Recommendation: keep the orphan-rejection intent, but model it as a join. Left join item-raw to canonical orders on the natural key; a null parent routes to quarantine. Drop the per-row outlet lookup and carry `outlet_id` from the joined order in a single set operation.

Carry-over defects still relevant to T quality:

- Hardcoded debug filters freeze T to a single order ([EiosOrderIngestor.php](backend-laravel/app/Services/Ingestion/EiosOrderIngestor.php) around line 48, [EiosOrderItemIngestor.php](backend-laravel/app/Services/Ingestion/EiosOrderItemIngestor.php) around line 56).
- The failed item-T run is never recorded (commented `finish(false)`, [BaseOrderItemIngestor.php](backend-laravel/app/Services/Ingestion/BaseOrderItemIngestor.php) around line 74), leaving the run stuck in `running`.
- The materialized view is refreshed inside every chunk ([BaseOrderIngestor.php](backend-laravel/app/Services/Ingestion/BaseOrderIngestor.php) around line 127); it should refresh once after T.
- Idempotency depends on `business_date` being non-null, but the column is nullable and is part of the unique key (a null breaks uniqueness in Postgres). The guarantee is only enforced in `validate()`.
- `MappingResolver::readSource` throws on a missing column, aborting the whole T run instead of rejecting a single row.

## 3. Keys: Surrogate vs Natural vs Hash

This addresses the follow-up about `raw_eios.order_items` having no tracked unique key.

The roles, kept distinct:

- Surrogate key: `genie.order_items.id` (the auto-increment). Its only job is stable internal identity for joins and foreign keys inside `genie`. It already does this. It is never used to match a raw row.
- Natural (business) key: the composite `(data_source_id, business_date, source_outlet_id, source_order_id, source_order_item_id)`, where `source_order_item_id` is the concat `ODT_DATE|ODT_STORE_ID|ODT_ORDERID|ODT_SEQ` (see [config/ingestion/eios.php](backend-laravel/config/ingestion/eios.php) line 43). This composite is the idempotency key for upsert and the pointer back to the raw record.

So you need both, and you already have both. A surrogate identifies the row internally; a natural key re-identifies the same source row on every re-run. Do not conflate them.

On adding a `row_hash`, there are two different hashes that solve different problems:

- key_hash: a hash of the natural-key columns. This is only a convenience that collapses the composite into one fixed-width column. It carries no new information; your existing concat already does the same job in a human-readable form. It maps back to raw by hashing the same source columns, or simply by keeping those columns (which you already persist).
- content_hash (or diff_hash): a hash of all mutable source attributes. This is used only for change detection (skip no-op updates, or drive slowly-changing-dimension logic). It cannot map back to raw on its own and must always be paired with the key.

Recommendation:

- Do not add a `row_hash` for identity. The surrogate `id` plus the existing composite unique key already cover identity and idempotency.
- Map-back to raw is already guaranteed: every `genie.order_items` row stores its `source_*` columns, so you can always reconstruct which `raw_eios` row produced it.
- Optionally add a `content_hash` later, purely to avoid rewriting unchanged rows on each transform. Store the same hash logic so it is reproducible from raw, and compare old vs new before upserting.
- If `ODT_SEQ` is ever unstable or repeats within an order, the composite breaks; in that case fix the business key definition first (a hash of unreliable columns is still unreliable). A hash never rescues a bad key choice.

### Known failure: ODT_SEQ repeats on distinct rows

Confirmed behavior: within `(ODT_DATE, ODT_STORE_ID, ODT_ORDERID)`, `ODT_SEQ` can repeat, and the repeating rows are legitimately different line items (not duplicate records). The current composite therefore collapses distinct lines into one, and the `order_items` upsert keeps only the last writer. The key is too coarse for the real grain; a hash of the same columns would collapse them identically and does not help.

Resolution order:

1. Find a finer source-provided key first. POS detail tables usually expose a true row identifier (a row id, GUID, or a sub-sequence such as `ODT_LINE` / `ODT_SUBSEQ`), or the repeats are modifier / combo / tax-component lines distinguished by another column (for example `ODT_ITEMID` or a line-type flag). If such a column exists, extend the natural key with it. This is the correct, stable fix.
2. If no distinguishing column exists, the grain is "a physical line in the order." Mint a deterministic ordinal: `row_number()` partitioned by `(ODT_DATE, ODT_STORE_ID, ODT_ORDERID)` ordered by a total ordering of the business columns plus `ODT_SEQ`. This is only deterministic if the ordering is total; two byte-identical rows cannot be told apart across re-extracts.
3. Decide the grain explicitly for truly identical lines: either collapse them (sum quantity and amount) or keep them separate via the ordinal from step 2. This is a business decision, not a technical one.

Independent but related bug (same root cause): `ODT_SEQ` is also the chunk cursor via `BaseOrderItemIngestor::sourceKey()` feeding `chunkById(..., 'ODT_SEQ')`. A non-unique cursor makes `chunkById` skip rows once more than one order is processed. Decouple the chunk cursor from the natural key: chunk by the real source row id, or by `ODT_ORDERID`, regardless of how the natural key is fixed.

## 4. Mental Models To Keep In Mind

- Stage purity: EL lands bytes as-is with no business logic. T applies all meaning (mapping, casting, validation, conforming). Serve only aggregates. Do not leak business rules into EL or aggregation into T.
- Raw is immutable truth: never edit `raw_eios`. T is a pure, repeatable function from raw to canonical. Anything you cannot reproduce by re-running T from raw does not belong in T.
- Idempotency equals a deterministic upsert on a natural key. A re-run must converge to the same canonical state and never duplicate. The natural key must be non-null and stable; enforce it in the schema, not only in app code.
- Set-based over row-based: "check if the order exists, then insert the item" is a JOIN, not a loop. FK resolution is joining a natural key to a surrogate key. Orphans are a left join where the parent is null, routed to quarantine. This removes N+1 and implicit ordering.
- Surrogate vs natural keys: source systems own natural keys (`ORT_ORDER_ID`, store, date). You own surrogate ids (`orders.id`). T's job is to bridge the two, and lineage columns preserve the link.
- DAG ordering, not call ordering: items depend on orders. Today that dependency is implicit in command call order. It should be declared as a dependency edge so the runner orders stages, not a human.
- Quarantine over crash: one bad row rejects that row and never the whole run. (The current `readSource` throw violates this.)
- Lineage on every modeled row: record which source and which run produced it. You already do this; keep it as a hard rule.
- Separate run state from data: run status and counts (`IngestionRun`) are observability; canonical tables are data. Do not infer one from the other.

## 5. Translating To Future Work (dbt / Python)

The mapping spec and these mental models port cleanly. A likely target is EL by a tool (Airbyte, Fivetran, or custom Python) into `raw_eios`, then T in dbt on Postgres.

- EL (Python or an EL tool):
  - Owns the source connection and incremental extract (a watermark on a source modified or date column), landing `raw_eios` verbatim with no mapping logic.
  - Records an extract run, reusing the `stage` concept on the run table.
- T (dbt models on the `genie` schema):
  - staging models (`stg_eios_orders`, `stg_eios_order_items`): one model per raw table doing column rename, cast, and value-map. This is exactly [config/ingestion/eios.php](backend-laravel/config/ingestion/eios.php) re-expressed as SQL `select ... as ...` and `case` maps; the config could even generate them.
  - intermediate models: derived aggregates (order gross and discount from items) and FK resolution. `resolveOrderId` becomes an item model joined to the orders model on the natural key, with orphans split out via a left join into a reject model.
  - marts models: `orders`, `order_items`, then `monthly_sales_by_outlet` as a dbt model (incremental or materialized), replacing the manual matview refresh.
  - Idempotency: dbt `incremental` models with a `unique_key` set to your natural key give the same guarantee as `upsert()`, declaratively.
  - Key strategy: `dbt_utils.generate_surrogate_key([...])` is the dbt equivalent of your concat / key_hash; use it for the natural key, and keep `genie`-owned surrogate ids for internal joins.
  - Ordering: dbt `ref()` builds the DAG, so the orders model runs before the items model automatically, removing the implicit call-order dependency.
  - Quality: dbt tests (`not_null`, `unique`, `relationships`) replace ad hoc `validate()`, and failing rows route to quarantine via tests and reject models.
  - Lineage: dbt provides model and column lineage for free; keep `data_source_id` and run id columns for row-level provenance.
- Orchestration: a scheduler (Airflow or Dagster, or cron) runs EL and then `dbt build`. The Artisan command remains only as a thin trigger if you keep PHP in the loop.

Net: the PHP `Transformer` classes map almost one-to-one onto dbt staging, intermediate, and mart layers, and the declarative config is the bridge that makes that port low-risk.
