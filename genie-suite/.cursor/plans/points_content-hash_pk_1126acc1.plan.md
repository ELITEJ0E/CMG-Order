---
name: Points content-hash PK
overview: Replace `pointsReference` as the merge key for `loyalty_points_report` with a synthetic `pointsEventId` = content hash of the API row plus a within-timestamp ordinal, assuming fixed `transactionDateTime DESC` ordering so same-time events stay distinct and re-fetches upsert idempotently.
todos:
  - id: hash-helper
    content: Add pointsEventId helper (canonical payload hash + sameTimestampIndex under DESC stream)
    status: completed
  - id: wire-source
    content: Change loyalty_points_report primary_key + stateful map before source-document wrap
    status: completed
  - id: dbt-staging
    content: Update staging SQL and mp_api_sources.yml for pointsEventId / payload pointsReference
    status: completed
  - id: tests-handoff
    content: Update fake source, unit/integration tests (incl. same-timestamp ties), and schema handoff
    status: completed
  - id: reload-note
    content: Note one-time raw table reload after PK change in commit/PR message
    status: completed
isProject: false
---

# Content-hash + same-timestamp ordinal PK for loyalty_points_report

## Why this approach

- API order is fixed: **`transactionDateTime DESC`** (recent → old).
- Global row ordinals are unsafe (new newer rows shift everything).
- No natural unique key, but merge/upsert is still wanted.
- **Content hash alone** already separates most same-time events (different customer/reference/amounts).
- Corner case: two events with the **same `transactionDateTime`** (and possibly identical payloads) must not collapse. Under fixed DESC ordering, assign a **within-timestamp ordinal** (`sameTimestampIndex`: 0, 1, 2… for consecutive equal timestamps) and fold it into the hash input.

```mermaid
flowchart LR
  apiStream["API stream txnDateTime DESC"] --> tieMap["Assign sameTimestampIndex"]
  tieMap --> hashMap["pointsEventId = sha256 payload + index"]
  hashMap --> wrap[wrap_source_document]
  wrap --> merge[dlt merge on pointsEventId]
```

Identity contract:

- Hash input = canonical JSON of raw API fields (sorted keys) **plus** `sameTimestampIndex`
- Re-fetch of the same ordered report → same indices among timestamp ties → same `pointsEventId` → upsert
- Different content at the same timestamp → different hash even if indices somehow differed; identical content at the same timestamp → still distinct via index
- Caveat: if the API mutates a row’s fields in place, new hash → new row (immutable event snapshot). If tie order among equal timestamps is not stable, same-time identical payloads can mis-key — we rely on the stated fixed ordering.

## Implementation

### 1. Hash + tie-index helper

Add helpers (prefer [`data-pipeline/ingestion/source_document.py`](data-pipeline/ingestion/source_document.py) or a small sibling under `ingestion/`):

- `canonical_payload_json(row) -> str` via `json.dumps(..., sort_keys=True, separators=(",", ":"), default=str)`
- `points_event_id(row, same_timestamp_index: int) -> str` = `sha256(f"{canonical}|{same_timestamp_index}").hexdigest()`
- A **stateful mapper** (closure) that walks the resource stream in API order:
  - Track previous `transactionDateTime`
  - If equal to previous → `index += 1`, else `index = 0`
  - Set `row["pointsEventId"] = points_event_id(row, index)` on the raw API row (do not persist `sameTimestampIndex` unless useful for debugging; keep it out of the stored payload if injected after copy — compute hash from a copy of API fields only, then set `pointsEventId` on the row before wrap)

Promoted column / PK name: `pointsEventId`.

### 2. Wire into mp_api source

In [`data-pipeline/mp_api/source.py`](data-pipeline/mp_api/source.py):

- `loyalty_points_report` → `primary_key=("pointsEventId",)`
- For that resource only: apply the stateful tie+hash map **before** `configure_source_document_resource(..., document_key="pointsEventId")`
- Keep `write_disposition="merge"`
- `loyalty_member_list` unchanged

### 3. Staging / dbt

- [`stg_mp_api_loyalty_points_report.sql`](data-pipeline/dbt/models/staging/stg_mp_api_loyalty_points_report.sql): `points_reference` from `payload->>'pointsReference'`; expose `"pointsEventId" as points_event_id`
- [`mp_api_sources.yml`](data-pipeline/dbt/models/staging/mp_api_sources.yml): test `pointsEventId` not_null (drop `pointsReference` column test)

### 4. Fake source + tests + handoff

- Fake generator: produce rows ordered by `transactionDateTime` DESC; include at least one same-timestamp pair in tests
- Unit tests:
  - identical payload + same index → same id
  - one field change → different id
  - two consecutive rows with same `transactionDateTime` → different ids (`index` 0 vs 1)
  - replaying the same ordered sequence → stable ids
- Update [`tests/test_mp_api_source.py`](data-pipeline/tests/test_mp_api_source.py), [`tests/test_mp_api_pipeline.py`](data-pipeline/tests/test_mp_api_pipeline.py), [`tests/test_mp_api_fake_source.py`](data-pipeline/tests/test_mp_api_fake_source.py)
- Update [`docs/dlt_raw_mp_api_schema_handoff.json`](data-pipeline/docs/dlt_raw_mp_api_schema_handoff.json)

### 5. Existing warehouse rows

One-time reload/drop of raw `loyalty_points_report` after deploy (old `pointsReference` keys will not match). Call out in commit/PR message only.
