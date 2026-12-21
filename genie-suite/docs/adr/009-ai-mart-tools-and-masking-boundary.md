# ADR-009: AI mart tools separate from backoffice; masking only on the AI path

**Status:** Superseded by [ADR-042](042-the-ai-engine-reads-the-dashboards-own-queries.md) (accepted 2026-11-18). `ai-gateway` was retired on 2026-12-14, the AI Engine reading the Dashboard's cards since 2026-12-02.

**Date:** 2026-07-27

## Context

The AI engine needs a REST API set and/or MCP tools over warehouse marts. The backoffice (Laravel) already queries the same `marts.*` tables for dashboard UI. A natural question: standardize on one HTTP surface (the backoffice API) with a masking feature the AI can enable — so we do not duplicate endpoints.

Callers differ:

| Caller | Needs |
|---|---|
| Laravel backoffice (operators) | Real outlet/product/tenant names |
| AI engine / MCP / Ask Genie tools | Masked identifiers; reverse mapping stays server-side |

`ai-gateway` already masks mart rows and holds reverse mappings (`app/marts/masking.py`, `mapping_store`). ADR-001 places Python AI behind `ai-gateway`. The mart-tool contract describes an agent-facing intent API, not Inertia/dashboard payloads.

## Decision

1. **Do not** expose the backoffice / dashboard HTTP API as the AI engine’s data surface (with or without a `mask=` flag).
2. Build **AI-facing REST and/or MCP** as a thin tool layer (mart-tool style: intent + `scope_token`), not as clones of Sales/Overview controllers.
3. **Masking is always on** for any path the AI engine can call. Reverse-map cache stays in `ai-gateway` (or the AI API layer); never return the map to the model or the browser.
4. Laravel serves **unmasked** data to authenticated operators and **does not** route dashboard reads through the maskable AI API. “Masking disabled for Laravel” means Laravel never uses that surface — not a query-param toggle on a shared endpoint.
5. MCP is an adapter over the same AI tools (same ops, different transport).

## Consequences

### Positive

- One mis-set flag cannot send unmasked PII to the model.
- Dashboard stays UI-shaped; agents stay tool-shaped — no forced compromise payload.
- Aligns with ADR-001 and existing gateway masking work.
- MCP and REST can grow without rewriting Laravel dashboard controllers.

### Negative

- Two HTTP surfaces over marts (backoffice vs AI tools) must stay semantically aligned via catalog/scope rules (see ADR-010).
- AI REST/MCP is net-new work even when dashboard endpoints already exist.

## Alternatives considered

| Alternative | Why rejected |
|---|---|
| One backoffice API + `mask=true/false` | Leak risk; UI-shaped payloads for agents; dashboard would either hop through Python or share a dangerous toggle |
| Laravel applies mask then calls the model | Reverse-map and long-running agent I/O belong at the AI boundary (ADR-001); duplicates gateway masking |
| Port whole dashboard API into MCP 1:1 | Huge surface; duplicates UI contracts the agent does not need |

## Related documents

- [`001-ai-gateway-boundary.md`](001-ai-gateway-boundary.md)
- [`010-shared-mart-access-dual-runtimes.md`](010-shared-mart-access-dual-runtimes.md)
- [`../archive/genie-fastapi-mart-tool-contract.md`](../archive/genie-fastapi-mart-tool-contract.md)
- [`../project-planning/forward-schedule.md`](../project-planning/forward-schedule.md) (core #5)
