# AI Engine ↔ Dashboard data contract

**Status:** Live (Laravel producer, AI Engine consumer): the AI Engine reads only `/api/ai/v1` since its build of 2 December 2026 (T080), and `ai-gateway` was retired on 14 December. The *Today* column below and the Rollout are the cutover's record.

**Date:** 2026-11-20

## Scope

How the **AI Engine** reads one Tenant's data from the Dashboard while it answers a Question or writes a Daily Brief: the Dashboard's own cards, figure for figure, at `/api/ai/v1`. This replaces `ai-gateway` ([ADR-042](../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md)).

- The machine-readable half is the OpenAPI document, [`data-openapi.json`](data-openapi.json), generated from Laravel's code. Where this page and the document differ, the document is right.
- What replaces each gateway field: [`gateway-map.md`](../archive/gateway-map.md).
- Not covered: how the AI Engine streams an Answer to Laravel ([stream contract](stream-contract.md), unchanged).

Shared terms: Tenant in the [root glossary](../../CONTEXT.md); Question and Answer in [`apps/dashboard/CONTEXT.md`](../../apps/dashboard/CONTEXT.md). A **Mask Token** stands in for an outlet or product so its name never reaches the model ([ADR-042](../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md), decision 3).

## At a glance

| | Today (`ai-gateway`) | From the cutover (`/api/ai/v1`) |
|---|---|---|
| Base URL | `METRICS_API_BASE` | the Dashboard's URL + `/api/ai/v1` |
| Auth | `X-API-Key` (`GENIE_INSIGHT_API_KEY`, `METRICS_API_KEY`) | `Authorization: Bearer <data grant>` |
| Tenant | `tenant_id` parameter | from the grant; never sent |
| Data | `GET /{section}`, a page at a time | `GET /cards/{card}`, or up to 12 with `POST /cards/batch` |
| Discovery | hard-coded sections | `GET /openapi.json`: build one `fetch_cards` tool from it |
| Masking | `POST /masking/prepare`, `GET /masking/map` | the same paths and shapes, with the grant |
| Mask Tokens | the gateway's | Laravel's: they change once, at the cutover |

## Who starts a call

Every call starts in Laravel. The AI Engine never starts one, so it never chooses a Tenant.

- **Question:** an operator asks; Laravel calls `/ask`.
- **Daily Brief:** an operator presses Generate; Laravel calls `/business-brief/generate`. Laravel's schedule will start one after the Tenant's nightly build too, but isn't built yet. The AI Engine doesn't schedule briefs.
- **Investigation:** Laravel doesn't call `/investigator/investigate`. The AI Engine accepts `data_grant` there too, so a later caller passes one the same way.

## The data grant

Laravel issues a grant for each call and sends it to the AI Engine in the request body.

**Request field**, on `/ask` and `/business-brief/generate`:

```json
{ "data_grant": "9f2c…e41a" }
```

- **Opaque:** a string. Don't parse it, log it or store it beyond the call.
- **One call:** it reads the Tenant of the Question or Daily Brief it came with, and nothing else.
- **Short-lived:** it expires minutes after it's issued, and Laravel revokes it when the call ends. A grant from an earlier call answers 401.
- **Forward it** as the bearer on every `/api/ai/v1` request, the masking calls included:

  ```
  Authorization: Bearer 9f2c…e41a
  ```

- **Rollout:** your request models forbid unknown fields, so Laravel sends `data_grant` only once you accept it, behind a config flag on Laravel's side.

The `/ask` JWT (HS256, `JWT_SECRET`) is unchanged; it still proves the request came from Laravel.

## The document: `GET /openapi.json`

- It lists every card you can read: its id, a description, its parameters with their allowed values, and its response schema.
- It's read with a grant, so `Channel` and `OrderType` list that Tenant's own channels and order types as enums, and it lists only the cards the Tenant's plan includes: Members and Rewards cards need the CDP.
- It carries an `ETag`. Send `If-None-Match` and an unchanged document answers `304`, so reading it once per call is cheap.
- **Build one `fetch_cards` tool from it** rather than a tool per card: the card id is the tool's argument.

## Cards: `GET /cards/{card}`

**Card ids** are `{area}.{card}`, plus a suffix for a card's view: `sales.net-sales`, `sales.net-sales.trend`, `sales.net-sales.breakdown`. Areas are `today`, `sales`, `operations`, `outlets`, `menu`, `members` and `rewards`. 99 cards are served (Today's Brief isn't: it is the AI Engine's own text).

**Ids are a contract.** A card that is renamed or removed is marked deprecated in the document for one release before it goes.

### Parameters

Every card takes the same filters:

| Parameter | Value |
|---|---|
| `start_date`, `end_date` | business days, `YYYY-MM-DD`. Today is the business day still trading. |
| `compare_start_date`, `compare_end_date` | the dates the period is compared with, `YYYY-MM-DD`. Send both or neither: with neither, the comparison is the period just before, matched by weekday. There is no `compare_period` parameter: for a year before, send that year's dates. |
| `outlet_tokens` | Mask Tokens, **comma-separated in one parameter**: `outlet_tokens=outlet_1a2b3c4d5e6f,outlet_…`. Leave it out for every outlet. (The gateway wanted it repeated; the cards don't.) |
| `channels`, `order_types` | comma-separated too; the values are the enums in the document. Leave them out for all. |

Some cards take more, as their schema says:

| Parameter | Cards | Value |
|---|---|---|
| `detail` | 25 KPI cards | `summary` (default) or `series`, which adds the figure's points over the period |
| `limit` | 41 cards with rows | rows to return: 25 by default, 500 at most |

**A filter a card can't apply isn't an error.** The card answers without it and lists it in `filters.not_applied`. A value that isn't allowed (an unknown channel, another Tenant's outlet token) is a 422.

### The card envelope

Every card answers in the same envelope:

```json
{
  "card": "sales.net-sales",
  "params": { "detail": "summary" },
  "filters": {
    "applied": {
      "period": { "start": "2026-11-01", "end": "2026-11-18" },
      "compare_period": { "start": "2026-10-14", "end": "2026-10-31" },
      "outlet_tokens": ["outlet_1a2b3c4d5e6f"]
    },
    "not_applied": []
  },
  "data_through": "2026-11-19T02:14:07+08:00",
  "data": { "…": "the card's figures, as its schema says" }
}
```

| Field | Meaning |
|---|---|
| `card` | the id asked for |
| `params` | the card's own parameters, as applied, with defaults filled in; `{}` for a card that takes none |
| `filters.applied` | the filters used, in the AI Engine's `AnswerFilters` shape, with the comparison's actual dates |
| `filters.not_applied` | filters this card ignored |
| `data_through` | when the Tenant's last Sync finished; `null` before the first |
| `data` | the figures. A table's rows come with `omitted`: how many rows `limit` left out. |

**Outlets and products appear only as Mask Tokens** (`outlet_…`, `product_…`), never by name or id. A test in Laravel's build fails if a real name reaches a card.

## Several cards: `POST /cards/batch`

Up to 12 cards under one set of filters, read together. A card the plan doesn't include makes the whole batch a 403.

```json
{
  "start_date": "2026-11-01",
  "end_date": "2026-11-18",
  "outlet_tokens": ["outlet_1a2b3c4d5e6f"],
  "cards": [
    { "card": "sales.net-sales" },
    { "card": "menu.items", "params": { "limit": 10 } }
  ]
}
```

In the body the lists are JSON arrays. The answer is `{ "cards": [ … ] }`: one envelope per card, in the order asked.

## Masking

Your mask store keeps working; only its bearer changes.

- **`POST /masking/prepare`**, with no body: there's nothing to prepare any more (tokens are computed). It answers `{ "results": [{ "tenant_id", "outlets", "products", "tokens" }] }` for the grant's Tenant.
- **`GET /masking/map`**: `{ "tenant_id", "tokens", "map": { "<token>": { "name", "postcode", "coordinate" } } }`. An outlet has a postcode and a coordinate (`latitude`, `longitude`, as strings), either of which can be `null`; a product has only its name.
- **Send no `tenant_id`**, as the document says: the grant names the Tenant, and both answers carry its `tenant_id` to cache under. (Laravel still refuses a `tenant_id` that isn't the grant's Tenant with a 403, so no cache can hold one Tenant's names under another's id.)
- **Mask Tokens** are `{kind}_` plus 12 hex characters. They are stable for a Tenant, and another Tenant's token is simply unknown. **They change once, at the cutover**: drop the mask store's cache then (a restart does it). Saved conversations are stamped with the token set they were masked with, and those from the gateway's set are dropped at the cutover. Laravel keeps sending a chat's `conversation_id`; one the AI Engine no longer holds starts a new conversation. The Dashboard's own History is unaffected: it keeps the Questions and Answers as text, never tokens.

## Errors

Every error body is `{ "message": "…" }`, and a 422 adds `errors`.

| Status | When | What to do |
|---|---|---|
| 401 | no grant, an unknown one, an expired one or a revoked one, all with the same body: `{"message":"Unauthenticated."}` | end the call. Don't retry with the same grant. |
| 403 | a card the Tenant's plan doesn't include (Members and Rewards cards without the CDP), alone or in a batch; or a masking `tenant_id` that isn't the grant's Tenant (send none) | tell the model it's not in the plan. The document leaves those cards out, so this is rare. |
| 404 | no such card | re-read the document |
| 422 | a bad parameter. `errors` names it, and its message lists the allowed values. | correct the parameter, or tell the model |
| 429 | only if a rate limit is configured, which it isn't by default. It counts cards a minute per Tenant; a batch counts each card. | wait for `Retry-After` |

## Evidence that points back to the Dashboard

*Proposed, to agree at stage 0.* An Answer's Evidence rows should open what they cite on the Dashboard. Today Laravel matches each Evidence name to an outlet or item after the fact, and drops `metric` rows. Every figure now comes from a card, so the AI Engine can say exactly where each row came from:

- **`EvidenceItem.ref`**, a string, copied from the card result the row came from:
  - a `metric` row: the envelope's `card` (`sales.net-sales`);
  - an `outlet` or `product` row: its Mask Token from the card (`outlet_1a2b3c4d5e6f`), as it was before unmasking.
- **`StructuredAnswer.filters`**: the `AnswerFilters` the Answer used, copied from the envelope's `filters.applied`, which already has that shape.
- **Set by your code, never by the model**, as `AnswerFilters` already is. To the AI Engine a `ref` is opaque: copy it, don't build or change one.
- **Laravel checks every `ref`.** An unknown card, a card outside the Tenant's plan, or a token that isn't the Tenant's is shown as plain text, with no link.
- **Both fields are additions.** A row with no `ref` is matched by name, as today, so they can ship after the cutover.

## What the AI Engine changes

In this order:

1. **Accept `data_grant`** on `/ask` and `/business-brief/generate`, and tell us; Laravel then turns the field on.
2. **Forward the grant** as the bearer on every `/api/ai/v1` call, the masking calls included. Drop `METRICS_API_KEY` and `GENIE_INSIGHT_API_KEY`, and send no `tenant_id`.
3. **Build `fetch_cards`** from `openapi.json` in place of `fetch_data`, cached by `ETag`. No up-front page fetch.
4. **One card client:** `genie/data/sources/dashboard_api.py` and `genie/data/client.py` become one client over the card envelope.
5. **ENRICH and Investigator V2** run on card results.
6. **`mask_store.py`:** unchanged but for the bearer and no `tenant_id`; drop its cache at the cutover, with the conversations saved under the gateway's tokens.
7. **Evidence `ref` and `StructuredAnswer.filters`** (proposed above): any time, cutover or after.

What stays the same: the `/ask` JWT, the stream contract, and the AI Engine's masking (masking the Question, relabelling tokens for the model, unmasking the Answer).

## Rollout

1. The AI Engine ships steps 1–6 against staging; Laravel turns `data_grant` on there.
2. It runs on staging for a week. **Rollback** is redeploying the AI Engine's step-1 build, which still reads the gateway and accepts `data_grant`, so Laravel changes nothing; `ai-gateway` stays up until step 4. The AI Engine keeps no gateway code past step 1.
3. Production cutover: Mask Tokens change, so the mask store's cache is dropped.
4. `ai-gateway` is retired.

## Figures that go

The gateway serves some figures no card will serve. The user dropped these as old designs: gross margin, gross sales, discounts, collected, P&L, total members, new menu items, members by region, and every by-hour figure. Customer analytics (RFM, cohorts, CLV, top members) belongs to the CDP. The full list is in [`gateway-map.md`](../archive/gateway-map.md).
