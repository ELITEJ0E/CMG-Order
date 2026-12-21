# AI gateway refactor: staged plan

**Status:** Accepted 2026-11-18. Decision: [ADR-042](../../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md). Research: [research.md](research.md).

**Code:** `apps/dashboard`, on `main` (MR !9, merged 2026-11-20). It reads the Card registry the Dashboard built at its step 10 ([card-registry.md](../dashboard/card-registry.md)).

**Where it stands (2026-12-14):** done. The AI Engine reads only the Dashboard's cards since its build of 2 December (its T080), checked on staging by the user, and stage 7 deleted `ai-gateway`, its Redis, its compose service and CI build, and its login `ai_gateway_reader` (dropped by `infra/postgres/grants/warehouse.sql`; staging's one-time steps in `infra/staging/README.md`). The cutover's handoff and gateway map are in `docs/archive/`.

**Where it stood (2026-11-20; docs moved 2026-11-26):** stages 1–3 built, the CDP gate's route and document included, and stage 6's Laravel half, switched off until the AI Engine accepts `data_grant`. The contract is drafted; it and everything sent to the AI Engine team are in [`docs/ai-engine/`](../../ai-engine/README.md). Next: stage 0 (the AI Engine team agrees), the AI Engine's half of stage 6 (cut over), stage 7 (retire the gateway).

## Why

The AI Engine reads the warehouse through `ai-gateway`, which re-implements the Dashboard's queries in Python (`ai-gateway/app/pages/queries.py` and `extra_queries.py`, about 1,650 lines of SQL). Each change to a Dashboard figure has to be made again there, and it often isn't:

| | Laravel `app/Services` | `ai-gateway` |
|---|---|---|
| Commits since 2026-09-01 | 73 | 9 (last feature 2026-10-15) |
| Pages | My Dashboard, Sales, Operations, Outlets, Menu, Members, Rewards | overview, sales, menu, customers, performance, operations (IA v0.2 names; the Dashboard now redirects `/performance` and `/customers`) |
| Same-store growth | against a year before, its pill against the period before (798972b2) | against the compare window |
| Parity check | none | `test_laravel_snapshot_parity.py`, opt-in, against July 2026 fixtures |

The AI Engine can already give an operator a different figure from the one on the page they're looking at.

## Where we end up

```
Laravel ──/ask: Question + JWT (unchanged) + data grant──► AI Engine (masks and unmasks, as today)
   ▲                                                              │
   │  Answer                                                     │ grant as bearer
   │                                                              ▼
   │        /api/ai/v1: cards, cards/batch, openapi.json, masking/prepare, masking/map
   │           Laravel looks the grant up: Tenant, operator, entitlements
   └────────── the same query services, DashboardFilters, Card registry
```

- **One query.** `app/Services` stays the only code that reads the marts. Nothing in Python reads `marts.*`.
- **One Card, two readers.** A Card (`apps/dashboard/CONTEXT.md`) is one named query with a typed result. A Dashboard page is a list of card ids. The AI Engine asks for cards by the same ids, one or several at a time. A new card or a changed query reaches the AI Engine with no second change.
- **Ids by content, not by page.** Net Sales is `sales.net-sales` on My Dashboard and on Sales. The registry set them at step 10, and My Dashboard's saved layouts already hold them.
- **The OpenAPI document is the catalog.** Laravel generates it from the Card registry and serves it per grant, with the Tenant's own channels and order types as enums. The AI Engine builds its `fetch_cards` tool from it.
- **Masking keeps its interface.** Laravel serves `POST /masking/prepare` and `GET /masking/map` in the gateway's shapes, so the AI Engine's masking code (`mask_store.py`, `Shield`) stays as it is: it masks the Question, relabels tokens to `OUTLET_1` for the model and unmasks the Answer. The AI serializer can only write an outlet or product as its Mask Token, so card results carry no names.
- **A data grant per call.** When Laravel sends a Question or starts a Daily Brief, it records a grant: a random token stored hashed, the Tenant, the operator (none for a Daily Brief), the entitlements read then, an expiry. The AI Engine forwards it; Laravel looks it up and revokes it when the call ends. Nothing for the AI Engine to verify or mint, and every card read is logged against its call.
- **No Redis.** A Mask Token is an HMAC Laravel computes, so `prepare` has nothing to do; the Tenant's roster is cached in Laravel and served by `map` only for the grant's Tenant.
- **`ai-gateway` is deleted,** with its Redis, staging service, CI jobs and ADRs 001, 009, 010 and 011 superseded.

## What the AI Engine depends on today

Read from `../ai-engine` (779d0bd, 2026-11-18). Every stage below keeps these working until stage 6 moves them:

| AI Engine code | Calls | Needs |
|---|---|---|
| `api.py` | verifies Laravel's HS256 JWT on `/ask`, `/business-brief/generate` and `/investigator/investigate` with `JWT_SECRET` and no audience | unchanged by this plan |
| `genie/agent/tools.py` `fetch_data` → `genie/data/fetch.py` → `genie/data/sources/dashboard_api.py` | `GET {METRICS_API_BASE}/{section}` with `tenant_id`, dates, `compare_period`, repeated `outlet_tokens` | the section envelope: `filters` echo, `kpis.{key}`, breakdown rows keyed by a `*_token` field |
| `genie/data/client.py` (Investigator V2) | `GET {METRICS_API_BASE}{path}` with `METRICS_API_KEY` | rows under `rows` or `data` |
| `genie/guardrails/mask_store.py` | `POST /masking/prepare`, then `GET /masking/map` | every token's real name, to mask the Question and unmask the Answer; postcode (holidays) and coordinate (`get_weather`) |
| `genie/business_brief/models.py`, `genie/investigator/models.py` | request models with `extra="forbid"` | an unknown field in the request body is a 422 |

## Stages

Each stage ends green and is committed on its own. Stages 1–3 change nothing the AI Engine sees.

### Stage 0: agree the contract

- The ADR is accepted (2026-11-18).
- The AI Engine team gets the guideline (what changes on their side, in order) and agrees:
  - the base URL (`/api/ai/v1`), the card routes and the card envelope (stage 3);
  - the card id scheme, `{area}.{card}`, and that ids are stable: a removed card is deprecated in the document for one release before it goes;
  - reading `GET /api/ai/v1/openapi.json` and building one `fetch_cards` tool from it;
  - a `data_grant` field on `/ask` and `/business-brief/generate`, forwarded as the bearer on `/api/ai/v1`;
  - `/masking/prepare` and `/masking/map` at the new base URL, same shapes, with the grant as the bearer (`mask_store.py`'s `_headers()`) and no `tenant_id` (a foreign one is still a 403);
  - Mask Tokens change once at cutover, so the mask store's cache is dropped then (a restart).
  - *Proposed 2026-11-20:* Evidence that points back to the Dashboard: an `EvidenceItem.ref` copied from the card result (the card id for a `metric` row, the Mask Token for an outlet or product), and `StructuredAnswer.filters` copied from `filters.applied`. Laravel checks each `ref` against the Tenant and its plan; a row with none is matched by name, as today. Additive, so it can ship after the cutover.
- **Drafted** (2026-11-20, f8f2f0bf): [`docs/ai-engine/data-contract.md`](../../ai-engine/data-contract.md), beside the stream contract, with the generated [`docs/ai-engine/data-openapi.json`](../../ai-engine/data-openapi.json) as its machine-readable half. The user has approved sending it (2026-11-19). Left: the AI Engine team's agreement.

### Stage 1: the AI route's foundation (built)

In `apps/dashboard`:

1. `routes/ai.php`, registered in `bootstrap/app.php`, prefix `api/ai/v1`, no session or CSRF middleware.
2. **Data grants.** An `ai_data_grants` table: the SHA-256 of a random token (the token itself is never stored), the Tenant, the operator (nullable), the entitlements, the call it serves (a Question's or a Daily Brief's API call), `expires_at` and `revoked_at`. `AiDataGrants::issue()` returns the plain token once; `revoke()` ends it.
3. **Guard** `AuthorizeAiDataGrant`: looks up the bearer's hash. Missing, unknown, expired or revoked is a 401, all with the same body. It binds the grant, whose Tenant every read uses. Any `tenant_id` parameter is ignored.
4. **`MaskToken`**: `{kind}_` + the first 12 hex of HMAC-SHA256 over `{tenant}|{kind}|{id}`, keyed by a key derived from `APP_KEY` for this purpose. Laravel's own: with the gateway gone, it doesn't match the gateway's. The Tenant in the message means the same outlet id in two Tenants gives two tokens.
5. **`TenantRoster`**: a Tenant's outlets and products (the Dashboard's ids: `source_outlet_id`, `source_product_code`), with name, token, postcode and coordinate, read from the dims as the gateway's Mask Prepare reads them, and cached per Tenant under its batch build: the key holds the Tenant's Watermark `refreshed_at`, which the nightly build writes last, after the dims, so a build that passes moves it (a Sync's speed refresh doesn't touch the dims). A day's expiry covers dims rebuilt outside that build. It serves `map` and resolves `outlet_tokens` to outlet ids. A token that isn't the Tenant's gets the same 422 as a token that doesn't exist.
6. **`GET /api/ai/v1/masking/map`**: the gateway's shape, `{tenant_id, tokens, map: {token: {name, postcode, coordinate}}}` (an outlet has postcode and coordinate, as strings in the warehouse's own digits; a product only its name). `tenant_id` is optional; one that isn't the grant's Tenant is refused, so the AI Engine can't cache one Tenant's names under another's id. **`POST /api/ai/v1/masking/prepare`**: nothing to prepare; answers `{results: [{tenant_id, outlets, products, tokens}]}` for the grant's Tenant.
7. **Rate limit** per Tenant on the route group (`ThrottleAiData`), off unless `AI_DATA_API_PER_MINUTE` is set.

Tests, at three seams: the masking routes over HTTP (the guard's 401s, only the grant's Tenant, a foreign `tenant_id` refused, the rate limit); `MaskToken` against fixed vectors; token-to-id resolution (another Tenant's token answers exactly as a made-up one).

### Stage 2: the Dashboard's Card registry (done)

Built by the Dashboard at its step 10 ([card-registry.md](../dashboard/card-registry.md)). The AI route reads its ids as they are (`sales.net-sales.breakdown`, `sales.channels.by-outlet`). A breakdown card answers with every one of its tabs, so it takes no `by` parameter.

### Stage 3: the card routes, the AI serializer and the OpenAPI document (built)

In `apps/dashboard/app/Services/AiData`:

1. **One AI transformer per Data class** (`AiTransformer`, `AiTransformers`), not per page or card: an allowlist of the fields the AI Engine reads, under snake_case names. An outlet or product is written only as its Mask Token, never its id or name, so a field added to a Data class for a page doesn't reach the AI Engine until it is listed.
2. **Global filters** (`CardFilters`), as the Dashboard's cards take them: `start_date`, `end_date`, `compare_start_date` and `compare_end_date` (both or neither: with neither, the period just before; they replaced `compare_period` on 2026-11-23, agreed with the AI Engine team), and `outlet_tokens`, `channels` and `order_types`, each comma-separated in one parameter. A filter a card can't apply isn't an error: the card answers without it and lists it in `filters.not_applied`.
3. **A card's own parameters** (`CardParams`): `detail` (`summary` or `series`) on KPI cards, `limit` (25 by default, 500 at most) on cards with rows.
4. **The card envelope:** `card`, `params` as applied, `filters.applied` (in the AI Engine's `AnswerFilters` shape, with the comparison's dates), `filters.not_applied`, `data_through` (the Tenant's last Sync) and `data`. Rows that `limit` left out are counted in `omitted`.
5. **Routes** (`routes/ai.php`): `GET cards/{card}`, `POST cards/batch` (up to 12 cards under one set of filters) and `GET openapi.json`. An unknown card is a 404. A bad parameter is a 422 that names its allowed values.
6. **The OpenAPI 3.1 document** is Scramble's `ai` API (ADR-026, ADR-042 decision 7). `DocumentAiCards` writes one operation per card from the registry and each card's Shape, plus the batch, in place of the `cards/{card}` Scramble infers. It's served per grant, with the Tenant's channels and order types as enums and an `ETag`. `php artisan scramble:export --api=ai` writes it to `docs/ai-engine/data-openapi.json`, committed. The page is `/docs/api/ai` (local only).
7. **Tests** (`tests/Feature/AiData`):
   - **completeness:** every card but Today's Brief is served, every Data class in a card has a transformer, and the committed document is the one the code generates;
   - **contract:** every card's body, its series and rows, and the batch validate against their schemas in the document, over three periods;
   - **no names:** every outlet and product name and id in the fixture holds a sentinel, and no card, batch or document contains one.

### Stage 3: the CDP gate (route and document built)

The user chose to gate (2026-11-20). The route and the document are built; the grant is filled in at stage 6. The Dashboard shows Members and Loyalty only to a Tenant with the CDP (`CdpAccess`), and AI reads follow it:

- **On the route** (built). A Members or Rewards card (areas `members` and `rewards`) needs `cdp` in the grant's `entitlements` (`AiDataGrant::hasCdp()`). Without it, `GET cards/{card}` is a 403, and so is a batch that asks for one. The rule is `CardRegistry::inPlan()`, the one Add Cards and saved layouts use.
- **In the document** (built). The document a grant reads leaves those cards out, with their batch entries, their area tags and every schema nothing else points at, so the model doesn't ask for them; its `ETag` differs with the entitlements. The exported `docs/ai-engine/data-openapi.json` keeps every card, each marked as needing the CDP, with the 403 (`NotInPlan`). Tested in `AiCardCdpGateTest`.
- **On the grant** (built at stage 6). A Question and a Daily Brief from Generate copy the operator's entitlements, read when they ask or press Generate, as `CdpAccess` reads them (`TenantPlan`: `Identity`, or `dashboard.local_cdp` outside SSO).
- **A scheduled Daily Brief** has no operator. *Not decided:* where it reads the Tenant's entitlements. The precedent is `Genie\Auth\Tenants\TenantDirectory` (in `genie/auth` since POS B3a, used by the CDP and the POS), which reads the Tenant's Keycloak Organization with a view-only service account, cached for 5 minutes; the Dashboard would need its own view-only account. It's built with the schedule.

### Stage 4: dropped

The parity command against the gateway is dropped (2026-11-20). Cards come from the Dashboard's own query services, so they can't differ from the pages. A diff against the gateway could only find its bugs (accepted as fixed) or figures the user dropped ([gateway-map.md](../../archive/gateway-map.md)). The week side by side on staging in stage 6 is the check.

### Stage 5: moved to Later

Isolating the AI traffic in its own process is under [Later](#later-not-in-this-plan). Stages 6 and 7 don't depend on it.

### Stage 6: cut the AI Engine over

**Laravel, first** (built 2026-11-20, off until the AI Engine accepts the field):

- Every call to the AI Engine carries a grant for its Tenant (`AiDataGrants::during`): a Question (`ChatSession::fulfil`) and a Daily Brief (`DailyBriefs::write`, ADR-042 decision 4). It is revoked when the call ends, answered or failed, and expires a minute past the call's own timeout in case the worker dies.
- **The job carries the asker's entitlements, not the grant.** The controller reads the plan (`TenantPlan`), the only place it can; the worker issues the grant just before the call. So the token never sits in the jobs table, and its minutes start when the call does, not when the job was queued. A Daily Brief's grant has no operator (`user_id` null); a Question's has the asker.
- `data_grant` goes in the request body only, never in the request payload recorded on the call: the grant is stored only as its hash.
- `AI_ENGINE_SEND_DATA_GRANT` (`ai_engine.data_api.send_grant`) switches it on, once the AI Engine accepts the field: its brief and investigator request models forbid unknown fields. Off, the calls are as today and no grant is issued.
- Tested in `AiDataGrantSendTest`.
- Grants are pruned a day after they expire, hourly with the Excel exports (`routes/console.php`). `ScheduleTest` fails if a `Prunable` model is left off the schedule.
- `php artisan ai:grant <tenant>` issues a grant by hand (no call, an hour by default, a day at most, `--without-cdp` for the gate), so the AI Engine can test its card client without Laravel calling it. Tested in `AiGrantCommandTest`.
- A scheduled Daily Brief has no caller yet. `DailyBriefs::request` without entitlements issues a grant with none, so it reads no Members or Rewards card: see the open question.

**The AI Engine** (its team's change, against the stage 0 contract and the guideline):

- Accept `data_grant` on `/ask` and `/business-brief/generate`, and forward it as the bearer on every `/api/ai/v1` call, the masking calls included. No `METRICS_API_KEY`, and no `tenant_id` on card calls.
- `fetch_cards` replaces `fetch_data`: one tool built from `openapi.json`, cached by its `ETag`. No up-front page fetch.
- `dashboard_api.py` and `genie/data/client.py` become one card client over the card envelope.
- ENRICH and Investigator V2 run on card results.
- `mask_store.py`: unchanged but for the bearer. Its cache is dropped at cutover, because the tokens change.

Run it on staging for a week. Rollback is redeploying the AI Engine's step-1 build, which still reads the gateway and accepts `data_grant`, so Laravel changes nothing; the gateway stays up until stage 7. Saved AI Engine conversations are stamped with their Mask Token set, and the gateway's are dropped at cutover; the Dashboard's History keeps its text.

### Stage 7: retire `ai-gateway`

- Delete `ai-gateway/`, its `infra/docker/docker-compose.yml` service, `.env.staging`, its Redis (no other service uses it: Laravel's cache, queue and sessions are on the database), and the commented CI jobs in `.gitlab-ci.yml`.
- ADR-001, 009, 010 and 011: marked *Superseded by ADR-042* (done 2026-11-26).
- Move `docs/ai-engine/gateway-map.md` and `cutover-handoff.md` to `docs/archive/`: they describe the move off the gateway. *Done 2026-12-14, with the rest of this stage.*
- Update `CONTEXT-MAP.md` (AI Engine → Dashboard, not the AI Gateway), `apps/dashboard/CONTEXT.md` (Ask Genie section: Mask Token and data grant move here from `ai-gateway/CONTEXT.md`; Page Snapshot is retired, and Card gains its id and its AI read), the root `CLAUDE.md` project list, `infra/staging/README.md`, `.cursor/skills/verify-genie`, `README.md`'s gateway steps and `docs/app-index.html`'s gateway tile.
- Update `docs/plans/customer-data-platform/02-architecture.md`'s follow-up and slice 12's note about `GET /customers`, which already point here.

### Later, not in this plan

- **A measure query** over a catalog of every mart (ADR-042, considered options): deferred, not rejected.
- **An MCP adapter.** `laravel/mcp` can expose the same cards as tools over the same classes and guard. Another transport, not another implementation. See research.md §2.
- **Isolate the AI traffic** (was stage 5, deferred by the user): an `ai-data` service from the same image, `APP_ROLE=ai-data` loading only `routes/ai.php`, its own Octane workers and a read-only warehouse role (ADR-042 decision 5). Do it when the staging week or production shows AI bursts slowing the Dashboard's pages.

## Settled

- **Members and Rewards stay on the Dashboard** (the user, 2026-11-12), shown to a Tenant whose plan includes them. Their cards reach the AI Engine only on a grant with the CDP (the user, 2026-11-20): see stage 3's CDP gate.
- **The card is the API's unit, with ids by content** (the user, 2026-11-12, confirmed 2026-11-18): cards first, a measure query not straight away.
- **Inventory is left out** of the registry and the API (the user, 2026-11-12).
- **The AI Engine fetches only the cards it asks for** (the user, 2026-11-12), from a tool built from the OpenAPI document. No page snapshot, no section routes.
- **Cards follow the Dashboard's filter behaviour** (the user, 2026-11-18): a filter a card can't take goes in `filters.not_applied`. Every card takes the same global filters, and new cards are discovered from the OpenAPI document.
- **The data API is reached with a grant** (the user, 2026-11-18): the AI route is in the same app that sends the Question, so the round trips that rediscover the Tenant and the plan are cut.
- **Masking keeps its interface** (the user, 2026-11-18): Laravel serves `masking/prepare` and `masking/map`, and the AI Engine keeps masking. Laravel masking the Question itself was dropped: with the AI Engine's `OUTLET_1` labels it meant four translations across two services and a joint switch.
- **`ai-gateway` is removed** (the user, 2026-11-18), so Mask Tokens are Laravel's own.
- **An unknown token and another Tenant's token answer the same** (the user, 2026-11-18).
- **Insights is being removed** (the user, 2026-11-12). The Daily Brief reads with a grant that has no operator.

- **Every AI call starts in Laravel** (the user, 2026-11-19): a Daily Brief from Generate or Laravel's schedule, so the AI Engine never picks a Tenant.
- **The gateway's gap figures are dropped** (the user, 2026-11-19) as old designs ([gateway-map.md](../../archive/gateway-map.md)).
- **Contributions stay in the AI Engine** (2026-11-20): ENRICH keeps working out each breakdown row's share of the change; cards carry no `contribution_pct`.
- **The Investigator is outside this plan** (2026-11-20): Laravel never calls `/investigator/investigate`, and `genie/data/client.py` has no live calls. The AI Engine accepts `data_grant` there too (flagged as probably unused), so a later caller passes one as `/ask` does.
- **The AI Engine team's calls on the handoff** (2026-11-20), building steps 1–6 on their `feature/dashboard-api-refactor`: rollback is redeploying their step-1 build, with no gateway code kept; `data_grant` is accepted on `/investigator/investigate` too; saved conversations are stamped with their Mask Token set and the gateway's set is dropped at cutover; masking calls send no `tenant_id`, as the OpenAPI document has it. None changes Laravel's code.

## Open questions

1. **Where a scheduled Daily Brief reads the Tenant's entitlements** (stage 3's CDP gate).

## What stays the same

- The AI Engine's masking: `mask_store.py`, `Shield`, the `OUTLET_1` labels, and `to_llm()` as the only path to a model, checking every outbound payload.
- The `/ask` JWT and its verification in the AI Engine.
- The Dashboard's own pages, props and figures. Its browser still reads Inertia props, never the AI route.
