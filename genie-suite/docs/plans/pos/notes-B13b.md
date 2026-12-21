# Notes for B13b: the `genie` source reads the POS

Worker notes. Map: [slice-B13.md](./slice-B13.md), Part B. After a compaction read this and the map before any code.

## State at handoff

- Built and checked; nothing staged. `uv run --extra dev pytest -q` in `data-pipeline`: 5 failed, 439 passed (baseline
  5 failed, 403 passed, 12 skipped; +24 new tests, +12 Demo tests that now run). The 5 failures are the baseline's.
- No linter or formatter is configured for data-pipeline. `uvx ruff check --select F,E9` (no config added) is clean
  on every changed Python file.
- `bin/setup`'s new block was run twice on a scratch copy of the secrets file: it adds `[sources.genie.pos]` once, then
  says it has it. Not run against the shared stack.
- Nothing was run against a live POS, Keycloak or the shared warehouse.

## Baseline (before B13b)

- pytest is the `dev` extra: plain `uv run pytest` finds none; use `uv run --extra dev pytest`.
- The 5 failures are older and outside genie (`test_eios_fake_source`, `test_eios_source`, 3 ×
  `test_reshape_hh_order_members`). The 12 skips were the Demo tests: `tools/tenant-generator` had no `vendor/`;
  `composer install` there (git-ignored) makes them run.
- Running the whole suite rewrites the `generated_at` of `data-pipeline/docs/dlt_raw_*_schema_handoff.json` (three
  files; older tests). Restored with `git checkout` after each run.

## Decisions (where the map was silent or the code said otherwise)

1. **Files beyond "genie/** and its tests"**: the map's own list (`ingestion/run.py`, `.dlt/config.toml`,
   `.dlt/secrets.toml.example`, `pyproject.toml`, `uv.lock`, `README.md`), plus `tests/test_tenant_pipeline.py`, whose
   genie dispatch test asserted the old `load_genie` kwargs (now `full_reload=False` too).
2. **`uv.lock` regenerated with uv 0.11.16** (`uvx --from uv==0.11.16 uv lock`), the Dockerfile's uv: the local uv 0.13
   rewrote the lock's revision and markers (44 lines); 0.11.16 adds only the two `jsonschema` lines.
3. **The key-presence test allows one key the POS doesn't serve: `totals.voucher_discount`.** `stg_genie_orders` reads it
   inside `coalesce(cast(… as numeric), 0)`, so a POS order counts no voucher discount; the test pins that it stays
   coalesced. The POS schema has no voucher fields (no vouchers at the POS yet).
4. **The personal-data check skips the outlet's top-level `phone`** (the outlet's business phone, always null: B13a
   decision 11) and asserts it is null; every other payload has none of `member`, `phone`, `email`, `first_name`, `note`.
5. **`build_genie_pos_source` takes `page_limit`** (default 500) beside the map's signature, so the paging test walks
   small pages; `load_genie` doesn't expose it.
6. **`completed_through` is refused for a POS Tenant** (ValueError): it is the Demo's cutoff and means nothing here.
   `full_reload` is accepted and harmless for a Demo (run.py passes it for every genie Tenant).
7. **The token is renewed 30 s before it expires** (`_ServiceToken`, a subclass of dlt's `OAuth2ClientCredentials`), so
   a request never carries one that lapses in flight. The token request goes through the same retrying session.
8. **The session is dlt's retrying `Client`, configured from `[runtime]`** (`request_max_attempts`,
   `request_backoff_factor`…), not RESTClient's default (which ignores config); the tests set backoff 0 and 3 attempts.
9. **The outlets are read once per load, cached**, even when `outlets` is not a selected resource (orders and refunds
   need them).
10. **An empty page yields no rows but still stores its cursor** (the POS's README: store even an empty page's).
11. **`CursorAhead` only when a cursor was sent**; a 409 without one is a `PosApiError`. A Tenant without `pos` fails the
    load with `403 pos_not_entitled` and the POS's detail. A wrong secret fails at the token endpoint as requests'
    `401 Client Error` (not wrapped).
12. **`full_reload` replaces the resource's cursors with an empty map** and fills it as it reads.
13. **dlt's state roll-back was checked first** (scratch probe, then the failing-load test): an exception during extract
    leaves every resource's state as it was; `with_resources` leaves the others' state alone.
14. **The fake's module is imported as `fake_pos_api`** (rootdir import, as `conftest.py` does with `queues`).

## Signatures and places

- `genie/pos_api.py`: `PosApiSettings(base_url, token_url, client_id, client_secret)` with `resolve()` (ValueError naming
  each missing `sources.genie.pos.<key>`); `pos_client(settings, tenant_id) -> RESTClient`; `pages(client, path,
  cursor=None, limit=PAGE_LIMIT) -> Iterator[PosPage]` (`documents`, `cursor`); `CursorAhead`, `PosApiError`;
  `PAGE_LIMIT = 500`.
- `genie/source.py`: `GenieTableConfig.document_key: tuple[str, ...]`; `GENIE_TABLE_CONFIGS` (five), `TABLES` (by name),
  `RAW_INDEXES` (orders only), `SPEED_LAYER_TABLES = ("outlets", "orders")` stated; `_resource`, `_row`;
  `build_genie_source` (Demo, unchanged behaviour); `CURSOR_TABLES`, `LIST_TABLES`;
  `build_genie_pos_source(tenant_id, data_source_id, *, settings, ingested_at=None, full_reload=False,
  page_limit=PAGE_LIMIT)`. State: `resources.<orders|refunds>.cursors = {outlet_id: cursor}`.
- `genie/pipeline.py`: `_resolve_genie_task` returns the directory or None; `load_genie(..., full_reload=False)`.
- `ingestion/run.py` `load_tenant_source`: genie gets `full_reload=incremental_start_date is not None`.
- Settings: `.dlt/config.toml` `[sources.genie.pos]` `base_url`, `token_url`; `.dlt/secrets.toml.example` `client_id`,
  `client_secret`; `bin/setup` writes the dev secret (`dev-data-pipeline-secret`) after the CDP warehouse block.
- Tests: `tests/fake_pos_api.py` (`FakePosApi`: `seed_examples`, `tenant()` → `FakeTenant.write_order`, `make_refund`,
  `restore`; `fail(path_regex, status, times=1)`, `clear_failures`; `api_requests(path, since)`, `token_requests`,
  `served`), `tests/test_genie_pos_source.py` (24 tests; the `api` fixture holds every served page to the schemas).

## For later slices

- **B13c / the Dashboard's dbt:** POS order lines have no `combo_id` or `voucher_discount` (the Demo's have both), and
  totals no `voucher_discount`; `stg_genie_order_items` must not expect them (or coalesce). Refunds keyed by
  (`pos_order_id`, `refund_id`) with their own `business_date`; adding `refunds` to `SPEED_LAYER_TABLES` needs a speed
  model reading it and then its raw index (`raw_indexes=` on the refunds config). Categories and items land with
  `active`. The rest as in the map's "Left for a later slice".
- **The end-to-end load** (coordinator, with the user's go-ahead; needs the POS on :8004 with migration 000014 run, and
  the `data-pipeline` client in the shared Keycloak): see the command in the report / below.

```sh
cd data-pipeline && mkdir -p /tmp/b13b-e2e && \
DLT_DATA_DIR=/tmp/b13b-e2e/dlt \
SOURCES__GENIE__POS__CLIENT_ID=data-pipeline SOURCES__GENIE__POS__CLIENT_SECRET=dev-data-pipeline-secret \
uv run python -c "
import dlt, genie.pipeline
genie.pipeline.LOADER_FILE_FORMAT = 'insert_values'  # duckdb has no csv loader
print(genie.pipeline.load_genie(tenant_id=3, data_source_id=403, dataset_name='raw_hh_genie',
      destination=dlt.destinations.duckdb('/tmp/b13b-e2e/pos.duckdb'), pipeline_name='b13b_e2e_genie'))
"
uv run python -c "
import duckdb; c = duckdb.connect('/tmp/b13b-e2e/pos.duckdb', read_only=True)
for (t,) in c.sql(\"select table_name from information_schema.tables where table_schema = 'raw_hh_genie' and table_name not like '_dlt%'\").fetchall():
    print(t, c.sql(f'select count(*) from raw_hh_genie.{t}').fetchone()[0])
"
```
