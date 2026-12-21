# Handoff to the AI Engine team: reading the Dashboard's cards

**Date:** 2026-11-20 · **From:** the Dashboard (Laravel) team · **Status:** ready to build against; staging date to follow

## In one paragraph

The AI Engine stops reading `ai-gateway` and reads the Dashboard's own cards instead, at `/api/ai/v1` on the Dashboard. Every figure the model sees will then be the figure the operator sees on the page. Laravel already serves everything on its side: 99 cards, a batch call, the masking endpoints and an OpenAPI document to build your tool from. What's left is your side. Laravel will start sending a **data grant** with each `/ask` and `/business-brief/generate` call. Forward it as your bearer to read that Tenant's cards, build one `fetch_cards` tool from the document, and drop the gateway.

## What's attached

| File | What it is |
|---|---|
| `data-contract.md` | **The contract.** Auth, the card envelope, parameters, batch, masking, errors and rollout. Read this first. |
| `data-openapi.json` | The machine-readable half, generated from Laravel's code. Where it and the contract differ, the JSON is right. |
| `gateway-map.md` (optional) | Which card replaces each `ai-gateway` field, and which figures go. |

## What changes for you, in order

| # | Change | Where (in your repo) | Done when |
|---|---|---|---|
| 1 | **Accept `data_grant`** (a string) on `/ask` and `/business-brief/generate`. The brief's request model forbids unknown fields (check `/ask`'s too), so this has to ship **first**. | the brief and ask request models | Both endpoints accept a body with `data_grant`, and still accept one without it. **Tell us**: Laravel only starts sending it after that. |
| 2 | **Forward the grant** as `Authorization: Bearer <grant>` on every `/api/ai/v1` call, the masking calls included. Send no `tenant_id` on card calls. Drop `METRICS_API_KEY` and `GENIE_INSIGHT_API_KEY`. | `mask_store.py` (`_headers()`), the data client | No call to the Dashboard uses an API key. |
| 3 | **Build one `fetch_cards` tool** from `GET /api/ai/v1/openapi.json`, with the card id as its argument, in place of `fetch_data`. Cache the document by `ETag` (`If-None-Match` gives a `304`). No up-front page fetch. | `genie/agent/tools.py`, `genie/data/fetch.py` | The model picks cards by id; the cards the document lists are the only ones offered. |
| 4 | **One card client** over the card envelope, replacing the section client. | `genie/data/sources/dashboard_api.py`, `genie/data/client.py` | One client; no `{section}` routes. |
| 5 | **ENRICH and Investigator V2 run on card results.** Contributions stay yours: cards carry no `contribution_pct`. | ENRICH, Investigator V2 | Same Answers, from cards. |
| 6 | **The mask store keeps working**, with the grant as the bearer and no `tenant_id`. Mask Tokens change once, at the cutover, so drop its cache then (a restart does it), and the conversations saved under the gateway's tokens. A `conversation_id` you no longer hold starts a new conversation. | `mask_store.py` | Unmasking works against the new base URL. |
| 7 | *Proposed, can come after the cutover:* **`EvidenceItem.ref`** and **`StructuredAnswer.filters`**, copied by your code from the card result, never written by the model. They let the Dashboard link each Evidence row to what it cites. | the Answer models | See the contract's "Evidence that points back to the Dashboard". |

What stays the same: the `/ask` JWT (`JWT_SECRET`), the stream contract, and your masking (masking the Question, the `OUTLET_1` labels, unmasking the Answer).

## The rules that matter most

- **The grant is opaque and short-lived.** Don't parse it, log it or keep it past the call. It expires minutes after it's issued and is revoked when your reply ends. A grant from an earlier call answers `401`: end that call, don't retry with it.
- **The grant picks the Tenant.** You never send or choose one: no `tenant_id` on card or masking calls, as the OpenAPI document has it (`POST /masking/prepare` takes no body).
- **The grant carries the Tenant's plan.** Members and Rewards cards need the CDP. Without it, the document leaves those cards out and reading one is a `403`, so the model only sees what the Tenant pays for.
- **Outlets and products come only as Mask Tokens** (`outlet_…`, `product_…`). Names come back only through `GET /masking/map`.
- **Filters:** `outlet_tokens`, `channels` and `order_types` are **comma-separated in one query parameter** (the gateway wanted them repeated). In a batch body they're JSON arrays. A filter a card can't apply comes back in `filters.not_applied`, not as an error.
- **Card ids are a contract.** A renamed or removed card is marked deprecated in the document for one release before it goes.

## How to check your side

With a grant (see "Getting a grant" below), against the Dashboard's base URL:

1. `GET /api/ai/v1/openapi.json` answers `200` with an `ETag`. Sent back as `If-None-Match`, the same ETag gives `304`.
2. `GET /api/ai/v1/cards/sales.net-sales?start_date=…&end_date=…` answers the card envelope: `card`, `params`, `filters.applied`, `filters.not_applied`, `data_through`, `data`.
3. `POST /api/ai/v1/cards/batch` with two cards answers `{ "cards": [ … ] }` in the order asked.
4. `GET /api/ai/v1/masking/map` turns every token you got in steps 2–3 back into a name.
5. After your reply ends, the same grant answers `401`.

## Getting a grant

**To try the cards in the docs,** open `/docs/api/ai` on staging (or your local copy), sign in to the Dashboard from the panel at the bottom right, and press **Get a 24-hour grant**. It does what `ai:grant <your Tenant> --minutes=1440` does, for the signed-in user's own Tenant and plan, and puts the grant into Authorize, so Try it works at once; **Copy** hands it to curl or your client. Production has no docs page, so no button.

**To test your card client on its own** (steps 2–6, and the checks above), use that grant, or ask us for one issued by hand. Whoever runs the Dashboard (on staging, or your own local copy) runs:

```sh
php artisan ai:grant <tenant-id> [--minutes=60] [--without-cdp]
```

- It prints one line about the grant, then the token on its own last line. Send that as `Authorization: Bearer <token>` to `/api/ai/v1`.
- It reads one Tenant for 60 minutes by default, and a day at most (`--minutes=1440`). After that it answers `401`, like any expired grant.
- By default it includes the CDP, so every card is readable. `--without-cdp` leaves it out: the document drops the Members and Rewards cards, and reading one is a `403`, which is how you test the plan gate.
- It isn't tied to a Question or a Daily Brief, so nothing revokes it early: it simply expires.
- In a script: `GRANT=$(php artisan ai:grant 3 | tail -n 1)`.

**For an end-to-end test,** run a Dashboard with `AI_ENGINE_BASE_URL` pointing at your engine and `AI_ENGINE_SEND_DATA_GRANT=true`, then ask a Question in Ask Beely or press Generate on Today's Brief. Your engine receives `data_grant` in the request body, as it will in production.

## Rollout

1. **You ship step 1** and tell us. Laravel switches `data_grant` on (on staging first).
2. You ship steps 2–6 against staging.
3. It runs on staging for a week. **Rollback:** redeploy your step-1 build, which still reads the gateway and accepts `data_grant`; Laravel changes nothing. `ai-gateway` stays up until step 5.
4. **Production cutover.** Mask Tokens change, so the mask store's cache is dropped.
5. `ai-gateway` is retired.

## What we need back from you

- **Agreement on the contract**, or what you'd change: the base URL, card ids and their stability, `fetch_cards` from the document, `data_grant` as the bearer, masking at the new base URL, and the one-time token change.
- **Yes or no on step 7** (the Evidence `ref` and `StructuredAnswer.filters`).
- **When step 1 ships**, so we switch the field on.
- **Where the AI Engine runs on staging**, so we can make sure it reaches the Dashboard's `/api/ai/v1`.
