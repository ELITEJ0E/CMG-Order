# Research: one query for the Dashboard and the AI Engine

**Date:** 2026-11-12. Primary sources only (vendor docs, GitHub, Packagist, vendor engineering blogs). Uncertain points are marked. Feeds [ADR-042](../../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md) and the [plan](plan.md).

## 1. What the code says

### Our measure services are already a semantic layer

`backend-laravel/app/Services` holds about 11,300 lines that read the marts. Their parts:

- **Measure enums:** `SalesMeasure`, `OperationsMeasure`, `MenuMeasure`, `MemberMeasure`, `RewardMeasure`. Each names its measures, their breakdown dimensions and whether they're additive.
- **One filter object:** `DashboardFilters`, covering period, comparison, outlets, channels and order types.
- **Typed results:** `spatie/laravel-data` objects, such as `MetricData` (value, previous, series) and `MeasureBreakdownRowData` (key, name, value, previous, change, share, margin).

That is what Cube or MetricFlow would give us: named measures, their dimensions, and one place that turns them into SQL. It's written in PHP rather than YAML.

### The gateway copies pages, not tools

ADR-009 asked for a thin, tool-shaped AI surface that wasn't a clone of the dashboard's controllers. What got built is six Page Snapshots that mirror the IA v0.2 pages, with about 1,650 lines of their own SQL (`queries.py`, `extra_queries.py`). So both reasons ADR-009 gave for keeping the two surfaces apart (different shapes, different masking needs) now apply to one page-shaped payload written twice.

### The AI Engine already holds every real name

`../ai-engine/genie/guardrails/mask_store.py` calls `/masking/prepare` and then `/masking/map`. It keeps each Tenant's full roster in process: name, postcode and coordinate. It needs that roster to:

- mask the operator's own Question, which names outlets in plain text;
- relabel hex tokens as `OUTLET_1`, because the model garbles hex tokens;
- unmask the Answer.

The boundary the model can't cross is `to_llm()` in the AI Engine, not the gateway. Masking at the data API is still worth having as a second layer:
- it keeps names out of every AI Engine data path except the one that masks the Question;
- it is required if the AI Engine ever uses provider-hosted MCP (see §4).

But "the data API must be a separate process so names can't leak to the AI Engine" was never true. The AI Engine is a trusted holder of names.

### The gateway trusts the caller's Tenant

`/overview` and its siblings take `tenant_id` as a query parameter behind one shared key (`GENIE_INSIGHT_API_KEY`). The AI Engine gets its Tenant from Laravel's HS256 JWT, then passes it on as a plain parameter. A bug there could read another Tenant's data, and nothing on the data side would notice.

### Runtime

The Dashboard runs on Octane with FrankenPHP (`backend-laravel/Dockerfile`, `docker/entrypoint.sh`: `--workers=auto --max-requests=500`). Running a second service for AI traffic means the same image with different flags. Laravel's cache, queue and sessions use the database, so Redis has no user except the gateway.

## 2. Laravel MCP (`laravel/mcp`)

- **Status:** stable.
  - v1.0.0 shipped 2026-09-14; v1.2.0 shipped 2026-11-10 ([Packagist](https://packagist.org/packages/laravel/mcp)).
  - It requires PHP ^8.2 and Illuminate ^12.41.1 or ^13. We're on `laravel/framework ^13.7`.
  - It supports MCP protocol 2026-07-28 back to 2024-11-05.
- **Tools** are classes with a JSON Schema input and an optional output schema.
  - `handle()` gets dependency injection, so `SalesKpis` and its siblings can be injected as they are.
  - `Response::structured()` returns structuredContent.
  - Servers are mounted in `routes/ai.php` with `Mcp::web()` ([docs](https://laravel.com/docs/12.x/mcp)).
- **Auth** is ordinary route middleware: Sanctum, Passport OAuth 2.1 (one `mcp:use` scope), or a custom bearer guard. With one machine client, a custom guard is enough.
- **Testing:** `Server::tool(...)` with structured-content assertions, plus `php artisan mcp:inspector`.
- **Fit with PHP:** MCP 2026-07-28 dropped sessions, the `initialize` handshake and the GET stream ([changelog](https://modelcontextprotocol.io/specification/2026-07-28/changelog)). It's now stateless request/response, which suits PHP's share-nothing workers. In 2025, sessions made PHP a poor host.

**For us:** an MCP adapter is cheap once the AI route exists, because it would call the same classes. The AI Engine already calls tools: REASON (`genie/reasoning/analysis.py`) gives the model `fetch_data` for up to `MAX_TOOL_ROUNDS = 3` rounds, on top of the snapshot EXTRACT fetched up front. It calls them through each provider's native tool API, not MCP, so MCP stays "later"; the card API in §7 is what its tool calls.

## 3. Semantic layers without dbt Cloud

| | Server API without Cloud | Multi-tenancy | AI / MCP | PHP access | Fit |
|---|---|---|---|---|---|
| **Cube Core** (Apache-2.0) | SQL API over Postgres wire (primary going forward, per [Cube, May 2026](https://cube.dev/blog/cube-core-and-cube)); REST kept but frozen | `securityContext` from JWT, `queryRewrite` tenant filter, per-tenant caches (`cube.js` config; whether all of it is Core-supported is mildly uncertain) | MCP server and AI API are Cube Cloud only; community MCP wrappers exist | `pdo_pgsql` to the SQL API, as just another connection | The only credible self-hosted option. We'd rewrite about 11k lines of measures into Cube models, add a service, and still build masking and the AI surface ourselves. |
| **dbt MetricFlow** (Apache-2.0 since v0.209.0, [2025-10-14](https://www.getdbt.com/blog/dbt-labs-affirms-commitment-to-open-semantic-interchange-by-open-sourcing-metricflow)) | None. `mf query` is a CLI; downstream query APIs need a dbt platform account | n/a | `dbt-mcp`'s Semantic Layer tools appear to need the platform (uncertain) | None | We'd have to embed it in our own Python service, which brings back a Python gateway |
| **Boring Semantic Layer** (MIT) | A Python library, not a server | None | "MCP-friendly" | None | Python only |
| **Malloy Publisher** | Yes, REST plus built-in `/mcp` | Unverified | Built in | HTTP | A new modelling language; tenancy unknown |

**For us:** a semantic layer pays off when consumers multiply: BI tools, other apps, analysts writing queries. Today there are two consumers, and one of them already owns the measures.

## 4. Industry pattern

**Agents read governed metric definitions, not free-form SQL, for any figure that has to match a dashboard.** The evidence (all vendor-reported, on small or internal sets):

- **dbt Labs** ([2026](https://docs.getdbt.com/blog/semantic-layer-vs-text-to-sql-2026)): text-to-SQL scored 84–90%, against 98–100% grounded in a semantic layer. Its key point: text-to-SQL fails with plausible wrong answers, while a semantic layer refuses out-of-scope questions.
- **Snowflake Cortex Analyst** ([evaluation](https://www.snowflake.com/en/blog/engineering/cortex-analyst-text-to-sql-accuracy-bi/)): 51% single-shot against more than 90% with a semantic model.
- **Looker**: its semantic layer cuts NL-query data errors "by as much as two-thirds" ([blog](https://cloud.google.com/blog/products/business-intelligence/how-lookers-semantic-layer-enhances-gen-ai-trustworthiness)).

The shared architecture is "headless BI": one metric definition behind both the app's API and the agent's tools. Anthropic's [tool-design guidance](https://www.anthropic.com/engineering/writing-tools-for-agents) favours a few consolidated, high-signal tools over raw query access, which matches snapshot-shaped reads built on existing measures.

The industry argument is about **not having two definitions**. It isn't about buying a particular product. Our two definitions are the problem, not our lack of Cube.

## 5. Pseudonymization at the tool boundary

- **Masking in the data API:** for structured data whose sensitive columns are known, mask at serialization, deterministically. A separate proxy (Kong AI Sanitizer, Presidio, vault products) is for unknown PII in free text, or for policy the server can't hold. We know exactly which fields are outlets and products.
- **MCP security guidance** ([spec](https://modelcontextprotocol.io/specification/latest/basic/security_best_practices)) rules out token passthrough and wants audience-bound tokens. So the data server owns authentication and Tenant scoping. Plan stage 1 adds an `aud` claim.
- **Provider-hosted MCP** (Anthropic's MCP connector, OpenAI's `HostedMCPTool`) sends tool results straight to the model provider, bypassing the AI Engine's `to_llm()`. If that's ever used, masking in the data server is the only masking.
- **AES-SIV instead of HMAC** ([Google SDP](https://docs.cloud.google.com/sensitive-data-protection/docs/pseudonymization)): deterministic encryption can be reversed with the key alone, so no reverse map would need storing. It doesn't help us, because the AI Engine needs the whole roster up front to mask the operator's Question, not one token at a time. HMAC with a roster computed from the dims (no Redis) is simpler, and it keeps every token issued today.

## 6. Laravel vs FastAPI for the AI route

| | Laravel (same app, its own process) | FastAPI (today) |
|---|---|---|
| Copies of each query | One | Two, and they drift |
| A Dashboard change reaches the AI | In the same commit | Only if someone remembers |
| Concurrency | One Octane worker per request; agent bursts are capped by the worker count, so the AI gets its own process and workers (plan stage 5) | async, with a small DB pool (`MARTS_DB_MAX_CONNECTIONS=5`) |
| Isolation from the Dashboard | Its own process, workers and DB role, but the same image and release | Its own service, release and language |
| Tenant scoping | Verified from the bearer | A query parameter behind a shared key |
| Masking state | None: tokens computed, roster cached | Redis map, Mask Prepare, Lazy Prepare |
| Python data tooling (pandas, forecasting) beside the data | No; any it needs belongs in the AI Engine | Available, but unused: the gateway only runs SQL and masks |
| MCP | `laravel/mcp` v1.2, stable | The reference Python SDK |
| Leak boundary | Typed: the AI serializer can't read a name; plus a no-names test | Process: the gateway masks every row it reads |

**The real costs of Laravel:**
- The AI's data path depends on the Dashboard's codebase and release.
- PHP's worker model needs a sized, separate pool.
- The masking boundary becomes a type and a test, not a process. That's acceptable because the AI Engine already holds every name.

## 7. A card-level API

**Date:** 2026-11-12, after the first draft. The question: can the Dashboard and the AI Engine share the query services at the grain of one card, not one page?

### What the code says

The Dashboard's side (cards that are one service call, KPI bundles, shared results, `once()`) and the precedents (Metabase, Looker, Cube) moved to the Dashboard's [card-registry.md](../dashboard/card-registry.md) ("Why cards: the code and the precedents"), because the registry is the Dashboard's and is built first. The AI Engine's side:

- **The AI Engine calls tools, and needs the data in its grounding.** REASON's `fetch_data` takes one section today. Its results go through `to_llm()`, and `_merge_fetched` adds their keys and figures to the grounding sets `check_answer` uses, so an Answer built only from tool results is checked the same way. ENRICH (`genie/data/enrichment.py`: contributions, data quality, the prompt summary) runs over the up-front snapshot only.

### Tool design for the AI Engine

From Anthropic's [Writing tools for agents](https://www.anthropic.com/engineering/writing-tools-for-agents):

- A few consolidated tools beat one per endpoint: one `fetch_cards` tool whose card ids are an enum, not about fifty tools.
- Make the implicit explicit, with strict input models: each card's parameters as a schema, and the filters it ignores stated in its result.
- A `response_format` of concise or detailed: daily series only on request.
- Pagination or truncation for large results, with errors that say what to do instead: a row `limit`, a per-call card cap.

### OpenAPI as the contract

- **OpenAPI 3.1's Schema Object is JSON Schema 2020-12** ([OpenAPI v3.1 and JSON Schema](https://apisyouwonthate.com/blog/openapi-v3-1-and-json-schema/)), which is the dialect of a tool's `input_schema`. The AI Engine can build `fetch_cards` from the document: inline the `$ref`s, wrap the per-card `oneOf` under a top-level object (a tool's schema must be an object), and turn the `discriminator` into a `const` on `card`, since plain JSON Schema has no discriminator ([Redocly](https://redocly.com/learn/openapi/openapi-visual-reference/discriminator)).
- **Generating it from Laravel:**
  - **Scramble** (`dedoc/scramble`) infers a document from routes and outputs OpenAPI 3.1. Its spatie/laravel-data support is a paid Pro feature ([Scramble: Laravel Data](https://scramble.dedoc.co/packages/laravel-data)); community bridges exist, Laravel 13 support unconfirmed ([scramble-extras](https://packagist.org/packages/pjadanowski/scramble-extras)).
  - **Route inference can't see the cards anyway.** One route, `/cards/{card}`, serves every card, so its parameters and result type depend on the id, and only the Card registry knows them.
  - **So the registry generates the document.** Each card's parameters are already enums (`BreakdownDimension`, `SalesMixLens`), and its result is a laravel-data class that `spatie/typescript-transformer` already reads for `types/generated`. A JSON Schema writer over the same metadata is about the size of a TypeScript one.
- **Per Tenant.** The document is the catalog, so it lists only the cards the bearer's plan includes. A committed full copy (every card) is the reviewed contract.

**For us:** the card is already the Dashboard's unit, in the code (deferred props) and the glossary (`backend-laravel/CONTEXT.md`: KPI Card, Card). Making it the API's unit costs a registry and request-scoped memoization, and the same registry serves My Dashboard customization later.
