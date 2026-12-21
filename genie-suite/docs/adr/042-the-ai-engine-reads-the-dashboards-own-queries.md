# ADR-042: The AI Engine reads the Dashboard's own queries

**Status:** Accepted, 2026-11-18 (proposed 2026-11-12). Done: the AI Engine reads only `/api/ai/v1` since 2026-12-02, and `ai-gateway` was deleted on 2026-12-14 ([plan](../plans/ai-gateway-refactor/plan.md), stage 7).

**Date:** 2026-11-12

**Supersedes:**
- [ADR-001](001-ai-gateway-boundary.md): the AI gateway as the Python boundary.
- [ADR-009](009-ai-mart-tools-and-masking-boundary.md): AI mart tools kept apart from the backoffice.
- [ADR-010](010-shared-mart-access-dual-runtimes.md): dual query runtimes.
- [ADR-011](011-reverse-mask-map-gateway-redis.md): the Reverse Mask Map in the gateway's Redis.

## Context

The AI Engine answers Ask Beely Questions from Page Snapshots served by `ai-gateway`. To produce them, the gateway re-implements the Dashboard's queries in about 1,650 lines of Python SQL.

ADR-010 accepted that duplication. It said to revisit "a single HTTP data-access service only when the same aggregations are repeatedly reimplemented in both languages". That has now happened, and the two copies disagree:

- Since September, the Dashboard's query services have had 73 commits and the gateway 9.
- The gateway still serves IA v0.2 pages: `/performance` and `/customers`, which the Dashboard now redirects.
- It computes same-store growth against a different window from the Dashboard (798972b2).

ADR-009 kept the AI surface apart because the AI needs a different shape (tools, not pages) and different masking. Neither reason holds any more:

- **Shape.** The gateway serves page-shaped snapshots anyway.
- **Masking.** The AI Engine itself holds every real name (`mask_store.py`), because it has to mask the staff user's Question. The boundary the model can't cross is the AI Engine's `to_llm()`, not the gateway.

The AI route lives in the same Laravel app that sends each Question to the AI Engine. Laravel already knows the Tenant, the staff user and the Tenant's Plan when it sends one, so the data API needs no way to rediscover them.

Research and the full comparison are in [research.md](../plans/ai-gateway-refactor/research.md).

## Decision

1. **The Dashboard's query services are the only code that reads the marts for the Dashboard or the AI Engine.** The AI Engine reads through `apps/dashboard` at `/api/ai/v1`. `ai-gateway` and its Python query layer are deleted.
2. **Each card is built once.** A Card is one named query with a typed result and an id by content (`sales.net-sales`, wherever it's shown). A Dashboard page is a list of card ids. One Card feeds two serializers: the Inertia props, with real names, and the AI serializer, with Mask Tokens. The AI Engine asks for cards, one or a batch, never a page. The Card registry is the Dashboard's own, built first for My Dashboard's customization ([card-registry.md](../plans/dashboard/card-registry.md)); the AI route reads it.
3. **Masking keeps its interface; the AI Engine still masks.** An outlet or product reaches the AI serializer as an id and a kind and is written only as its Mask Token: `{kind}_` and 12 hex of an HMAC over the Tenant, the kind and the id, keyed from the app key. Card results carry tokens, never names, and a test fails the build if any real name appears in one. Laravel serves `POST /masking/prepare` and `GET /masking/map` with the shapes the gateway has: the map is each token's name, and an outlet's postcode and coordinate. The AI Engine keeps masking the Question, relabelling tokens for the model and unmasking the Answer, as it does today. Names reach the AI Engine's process, never the model.
4. **A data grant, not a token the AI Engine can verify or mint.** When Laravel sends a Question or starts a Daily Brief, it records a grant against that call: a random token, stored hashed, with the Tenant, the staff user (none for a Daily Brief), the Plan's Entitlements read at that moment, and an expiry. The AI Engine forwards it as its bearer on `/api/ai/v1`; Laravel looks it up and revokes it when the call ends. A `tenant_id` parameter is never read. The `/ask` JWT is unchanged.
   - *Added 2026-11-19:* every call starts in Laravel, so the Tenant always comes from Laravel. A Question starts from the staff user's request. A Daily Brief starts from Generate or from Laravel's own schedule, after the Tenant's nightly build (the user chose this over the AI Engine scheduling briefs itself and exchanging a service credential for a Tenant's token). The AI Engine never starts a call, so it never picks a Tenant. The schedule isn't built yet (`DailyBriefApiCall::TRIGGER_SYNC` is modelled for it). What the grant is made of is still open: a stored random token, as above, or a JWT that only Laravel can sign.
5. **The AI traffic runs in its own process.** It uses the same image and release, a separate Octane service with only the API routes loaded, its own workers, and a read-only warehouse role.
   - *Added 2026-11-20:* deferred by the user. Until AI bursts are seen slowing the Dashboard's pages, the AI route runs in the Dashboard's own process ([plan](../plans/ai-gateway-refactor/plan.md), Later).
6. **No Redis.** Tokens are computed, and the Tenant's roster is cached in Laravel. The Reverse Mask Map store goes; `prepare` stays only as the AI Engine's call and has nothing to do.
7. **Transport and contract:** REST, described by an OpenAPI 3.1 document that Laravel generates from the Card registry and serves per grant, listing only the cards the plan includes. The AI Engine builds one `fetch_cards` tool from it. An MCP server (`laravel/mcp`) can be added over the same classes if a client wants MCP. It would be a second transport, not a second implementation.
   - *Added 2026-11-19:* the document is Scramble's, as for every Laravel API ([ADR-026](026-api-reference-in-scalar.md)): the Dashboard registers it as Scramble's `ai` API, at `/docs/api/ai` in Scalar, and `php artisan scramble:export --api=ai` writes it to `docs/ai-engine/data-openapi.json`. From the routes alone Scramble infers one `cards/{card}`, so a document transformer (`DocumentAiCards`) writes the cards in its place from the Card registry and each card's AI schema; Scramble's paid laravel-data support isn't needed. Masking and the document's own route are as Scramble infers them.
   - *Added 2026-11-20:* the plan's only entitlement is the CDP. Members and Rewards cards need it on the grant: the document leaves them out without it, and the route answers 403 (the user's choice; [plan](../plans/ai-gateway-refactor/plan.md), stage 3's CDP gate).

## Considered options

| Option | Why not |
|---|---|
| Keep both runtimes and add a parity test in CI | Drift becomes a failing build instead of a wrong Answer, but every change is still written twice, in two languages |
| The gateway owns every mart query, and the Dashboard calls it unmasked | Every Dashboard page would depend on a Python service, and the 11k lines of measure services that the pages are built on would be rewritten |
| A semantic layer both read (Cube Core) | The only self-hosted option with a server API. It would mean rewriting the measures into Cube models and running another service, and its AI and MCP features are Cloud only, so masking and the AI surface would still be ours to build. Worth it when the consumers multiply, not for two. |
| A semantic layer with dbt MetricFlow | Without dbt Cloud it has no query server, so we'd have to embed it in Python, which brings the gateway back |
| Keep `ai-gateway` as a masking proxy in front of Laravel | A second service and hop whose only job is replacing ids we already know how to replace. And if the AI Engine ever uses provider-hosted MCP, results bypass both the proxy and the AI Engine. |
| One snapshot per page (the first draft of this ADR) | The AI Engine gets a whole page when it needs one figure, and can't ask for one card a page doesn't put next to another. The card is already the Dashboard's unit (deferred props, the glossary). |
| A measure query over a catalog of every mart | Deferred, not rejected (2026-11-18). It reaches slices no card has (busiest hour across a month, weekday against weekend), but needs a measure catalog that knows how each measure adds up, with parity tests against the Dashboard. Cards come first. |
| Forward the `/ask` JWT, with an audience claim for this API | The AI Engine verifies that JWT with PyJWT and no audience, which rejects any token carrying one, so every Question would fail. Without the claim, the AI Engine holds the signing secret and could mint a token for any Tenant. The plan's entitlements would also have to be carried into the queued job that sends the Question. |
| Laravel masks the Question and unmasks the Answer, so names never leave Laravel | Considered and dropped (2026-11-18). The AI Engine relabels tokens to `OUTLET_1` because the model garbles hex, so each name would be translated four times across two services, and both would have to switch masking at the same moment. Keeping `prepare` and `map` leaves the AI Engine's masking as it is; its guards (fail closed when the map won't load, a token-leak check before an Answer goes out) are the ones that run today. |
| Laravel masks with a `mask=` flag on the Dashboard's own routes | The leak ADR-009 was right to fear: one wrong flag and names reach the AI. The AI route has its own guard and its own serializer. |

## Consequences

- A Dashboard query or card change reaches Ask Beely in the same commit. A new card is in the OpenAPI document as soon as it's registered; a new Data class needs its AI transformer first, and a test enforces it.
- **The AI path depends on the Dashboard's codebase and release.** That is the intended direction: the Dashboard is the product and Ask Beely answers about it. The Dashboard does not depend on the AI path.
- **PHP serves one request per worker.** Agent bursts are capped by the AI service's own worker count, not the Dashboard's.
- **The boundary the model can't cross stays the AI Engine's `to_llm()`.** Laravel owns the tokens and which Tenant's names a caller gets: the map answers only for the grant's Tenant.
- **Mask Tokens change once, at cutover.** They no longer match the gateway's, so tokens held in AI Engine conversations from before the cutover stop resolving. With the Tenant in the HMAC, a token from another Tenant is simply unknown.
- **Every card read has a call behind it.** A grant belongs to one Question or Daily Brief, so the reads behind an Answer can be listed.
- **The AI Engine changes more than its base URL.** It forwards the grant (on the masking calls too), drops the up-front page fetch, builds `fetch_cards` from the document, reads the card envelope and runs ENRICH on card results. Its masking code stays. The plan's stage 6 lists the changes.
- **Card ids are a contract.** Removing or renaming one is a breaking change: deprecated in the document for a release before it goes.
- **Python data tooling has no place beside the data.** Any it needs belongs in the AI Engine.
