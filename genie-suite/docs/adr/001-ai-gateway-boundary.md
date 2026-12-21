# ADR-001: AI gateway as the Python boundary

**Status:** Superseded by [ADR-042](042-the-ai-engine-reads-the-dashboards-own-queries.md) (accepted 2026-11-18). `ai-gateway` was retired on 2026-12-14, the AI Engine reading the Dashboard's cards since 2026-12-02.

**Date:** 2026-07-02

## Context

The Genie dashboard needs AI-powered insights refresh and (later) chat tools that query warehouse marts. Laravel is the authenticated BFF for dashboard users. The Python AI engine must read `marts.*` with strict tenant and filter scoping.

Two integration options were considered:

1. **Genie AI** — Laravel calls a long-lived Python AI HTTP service at another repo (`ai-engine`).
2. **Laravel Process** — Laravel spawns Python as a subprocess per request.

The system design of the time (`docs/system-design.mmd`, removed as out of date; in git at 7e1a8867) already defines a separate **AI API Layer** (`aibackend`). Existing clients ([`GenieInsightClient`](../../backend-laravel/app/Services/Genie/GenieInsightClient.php), [`GenieAgentClient`](../../backend-laravel/app/Services/Genie/GenieAgentClient.php)) use HTTP.

## Decision

1. All Python AI capabilities run behind **`ai-gateway`** (FastAPI), deployed as a separate container.
2. Laravel integrates via **HTTP only** — no `Process` subprocess for AI workloads.
3. Insight generation ships **rules-first** (`INSIGHT_PROVIDER=rules`); an LLM provider may be added later behind a data-masking layer.
4. Scope tokens use **HMAC-signed JWT** (`GENIE_SCOPE_SIGNING_SECRET`), not Laravel `Crypt`, so FastAPI can validate tokens independently.

## Consequences

### Positive

- Aligns with the documented system architecture and existing HTTP clients.
- Mart enforcement logic is shared between insights and future chat mart-tools.
- AI service scales, restarts, and fails independently of PHP workers.
- Long-running insight refresh (up to 120s) and SSE chat streaming do not block PHP-FPM workers.

### Negative

- Another service to deploy, monitor, and configure.
- Requires JWT scope-token migration from Laravel `Crypt`.
- Local dev needs `ai-gateway` in Docker Compose alongside Laravel and Postgres.

## Alternatives considered

| Alternative | Why rejected |
|---|---|
| Laravel `Process` | Blocks PHP workers, cold-starts Python per request, cannot serve chat agent mart-tools, couples ML deps to PHP image |
| Rules-only in Laravel | Duplicates mart enforcement when chat mart-tool goes live in Python |
| Share `APP_KEY` with Python | Spreads Laravel master encryption key to another service |

## Related documents

- [`docs/glossary.md`](../glossary.md)
- [`docs/archive/genie-fastapi-mart-tool-contract.md`](../archive/genie-fastapi-mart-tool-contract.md)
