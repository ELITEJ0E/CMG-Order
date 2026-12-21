# ADR-011: Reverse mask map owned by ai-gateway (Redis; standalone prepare trigger)

**Status:** Superseded by [ADR-042](042-the-ai-engine-reads-the-dashboards-own-queries.md) (accepted 2026-11-18). `ai-gateway` was retired on 2026-12-14, the AI Engine reading the Dashboard's cards since 2026-12-02.

**Date:** 2026-08-12

## Context

AI mart tools mask outlet/product identity before data reaches the model (ADR-009). Today the reverse map (`token → name`) is built only from values seen in mart query results and held in process memory. That is incomplete for unmask and fragile across gateway replicas.

Options considered for a predetermined map: materialize hashes in dbt, have Laravel own/store the map, put an `ai` schema in the analytics warehouse, or keep generation in `ai-gateway` with an external store.

## Decision

1. **`ai-gateway` alone** mints Mask Tokens and owns the Reverse Mask Map. Laravel and dbt do not hash and do not persist `token → name`. Each outlet/product gets **one** token from HMAC over `kind|id|name`; mart/query APIs keep the name column only (`product_name` / `outlet_name` = token) and drop ids. Map values are names.
2. The Reverse Mask Map lives in **Redis**, keyed by `tenant_id` — not in warehouse `marts`/`core` and not in a new analytics `ai` schema.
3. **Mask Prepare** is triggered by a **standalone script** ([`ai-gateway/scripts/mask_prepare.py`](../../ai-gateway/scripts/mask_prepare.py)) that HTTP-POSTs `/masking/prepare` for a `tenant_id` (retry once, then exit non-zero). Run manually for now; later wire from the pipeline orchestrator after a successful tenant dbt build. dbt itself does not call prepare and does not hold `MASKING_SECRET`.
4. **Cold start:** document manual prepare for ops/local; **lazy-prepare** on first `/marts` if the tenant map is empty in Redis.
5. **Out of scope for now:** Laravel chat-session prepare, dbt `on-run-end` prepare, per-chat session salt / ai-engine `session_id` changes.

## Consequences

### Positive

- One HMAC implementation stays aligned with mart masking.
- Analytics DB stays free of AI reverse-map tables.
- Redis shares the map across gateway replicas.
- Pipeline freshness without teaching dbt to hash or coupling prepare into Jinja hooks.

### Negative

- Prepare must be invoked explicitly (manual or orchestrator) after dims change; lazy-prepare covers gaps until then.
- Redis is new infra for the AI path.
- Lazy-prepare can add latency on the first mart call after an empty store.

## Alternatives considered

| Alternative | Why rejected (for now) |
|---|---|
| dbt SQL/models mint hashes into warehouse | Python `repr` HMAC + secret in ETL; dual implementations; couples AI unmask to dbt model lifecycle |
| Laravel owns/stores the reverse map | Unmask is on the ai-engine ↔ gateway hot path; forces round-trips or a pushed copy into gateway anyway (ADR-009) |
| Postgres `ai` schema on analytics DB | Mixes AI operational state into the OLAP warehouse |
| In-memory only | Breaks multi-replica prepare/unmask sharing |
| dbt `on-run-end` HTTP hook | Jinja cannot reliably spawn/fail on external HTTP; prefer standalone script + future orchestrator |

## Related documents

- [`001-ai-gateway-boundary.md`](001-ai-gateway-boundary.md)
- [`009-ai-mart-tools-and-masking-boundary.md`](009-ai-mart-tools-and-masking-boundary.md)
- [`010-shared-mart-access-dual-runtimes.md`](010-shared-mart-access-dual-runtimes.md)
- [`003-dbt-refresh-orchestration.md`](003-dbt-refresh-orchestration.md)
