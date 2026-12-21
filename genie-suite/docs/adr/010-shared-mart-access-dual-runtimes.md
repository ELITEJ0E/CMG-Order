# ADR-010: Shared mart access via dbt + catalog; dual query runtimes

**Status:** Superseded by [ADR-042](042-the-ai-engine-reads-the-dashboards-own-queries.md) (accepted 2026-11-18). `ai-gateway` was retired on 2026-12-14, the AI Engine reading the Dashboard's cards since 2026-12-02.

**Date:** 2026-07-27

## Context

Laravel and `ai-gateway` (FastAPI) both query `marts.*` today with separate implementations:

- **Laravel** — Eloquent mart models + `DailyMartQuery` / `MonthlyMartQuery` / `HybridMartQuery` (UI aggregates, dashboard filters).
- **FastAPI** — raw SQL in `ai-gateway/app/marts/` then mask + mapping store (row tools for AI).

PHP and Python cannot share one library. Options for “one place that hits marts” ranged from a single HTTP query service to accepting dual clients over a shared warehouse.

## Decision

1. **The shared implementation is the warehouse product:** dbt-built `marts.*` tables plus a **mart catalog** (mart name, grain, columns, metrics, dimensions) — not a shared application module.
2. **Keep dual query runtimes** for now:
   - Laravel reads marts **unmasked** for the backoffice.
   - `ai-gateway` reads marts for AI tools, then **masks** (ADR-009).
3. Share across runtimes:
   - Mart catalog / naming (aligned with the mart-tool contract and dashboard consumers)
   - Scope semantics (`tenant_id` + filter bounds / `scope_token`)
   - Business rules pushed into **dbt** so neither app reimplements food cost, SSSG, etc.
4. **Do not** make Laravel call `ai-gateway` with masking disabled for dashboard loads, and **do not** make the gateway the sole owner of all mart SQL unless duplication pain justifies a later ADR.
5. Revisit a single HTTP data-access service only when the **same** aggregations are repeatedly reimplemented in both languages.

## Consequences

### Positive

- No big rewrite of dashboard mart queries or gateway SQL.
- Dashboard latency/reliability stay independent of the AI service.
- Catalog + dbt give one place to evolve metrics without merging PHP/Python.
- Matches ADR-009 (separate AI surface with masking).

### Negative

- Some query duplication (filter clauses, SELECT lists) will persist across languages.
- Catalog drift is a process risk — must be updated when marts or tools change.
- Agent row-tools and dashboard KPI aggregates will intentionally differ in shape.

## Alternatives considered

| Alternative | Why rejected (for now) |
|---|---|
| Laravel owns all mart HTTP; AI calls Laravel | Couples agent tools to PHP; forces UI-shaped or dual response modes in Laravel |
| Gateway owns all mart HTTP; Laravel calls with `mask=off` | Rewrites dashboard data path; every page load depends on Python; wrong dependency direction |
| Extract shared polyglot query package | Not practical across PHP and Python |
| Duplicate business metrics in both apps | Rejected — push logic into dbt marts instead |

## Related documents

- [`001-ai-gateway-boundary.md`](001-ai-gateway-boundary.md)
- [`002-multi-tenant-warehouse-topology.md`](002-multi-tenant-warehouse-topology.md)
- [`003-dbt-refresh-orchestration.md`](003-dbt-refresh-orchestration.md)
- [`009-ai-mart-tools-and-masking-boundary.md`](009-ai-mart-tools-and-masking-boundary.md)
- [`../archive/genie-fastapi-mart-tool-contract.md`](../archive/genie-fastapi-mart-tool-contract.md)
- [`../dashboard-missing-marts.md`](../dashboard-missing-marts.md)
