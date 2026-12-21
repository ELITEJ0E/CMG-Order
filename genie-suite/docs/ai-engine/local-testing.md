# Trying the AI refactor locally

How to try the AI data API ([ADR-042](../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md)) on your machine, with the AI Engine reading the Dashboard's `/api/ai/v1`. The Dashboard's side is on `main` (MR !9); the AI Engine's side is `~/dev/work/ai-engine` on `feature/dashboard-api-refactor`.

## The settings

`apps/dashboard/.env.example` has two variables for the AI data API.

| Variable | What it means | Example |
|---|---|---|
| `AI_ENGINE_SEND_DATA_GRANT` | Each Question and Daily Brief sends the AI Engine a data grant (`data_grant` in the request body), which it forwards as its bearer to read that Tenant's cards. Off by default: an AI Engine build without step 1 rejects the unknown field. Off, the calls are as before and no grant is issued. | `false` (`true` to try this) |
| `AI_DATA_API_PER_MINUTE` | The most cards a minute one Tenant's grants may read from `/api/ai/v1`; a batch counts each card. Past it, a `429` with `Retry-After`. Empty means no limit. | empty (`120` is a starting point for staging) |

Settings that aren't new but matter here: `AI_ENGINE_BASE_URL` (where Laravel calls the AI Engine), `AI_ENGINE_TENANT_BEARER_SIGNING_SECRET` (signs the `/ask` JWT; the AI Engine's `JWT_SECRET` must match), `AI_ENGINE_DAILY_BRIEF_DEMO` (shows Generate on Today's Brief) and `DASHBOARD_LOCAL_CDP` (whether the local merchant has the CDP, which the grant copies).

On the AI Engine's side (`~/dev/work/ai-engine`, branch `feature/dashboard-api-refactor`), its own guide covers its changes and steps: [`docs/dashboard-api-cutover-testing.md`](../../../ai-engine/docs/dashboard-api-cutover-testing.md) in that repo. Its `.env.example` adds `DASHBOARD_BASE_URL` (the Dashboard's base URL, without `/api/ai/v1`) and removes `METRICS_API_BASE` and `METRICS_API_KEY`: the grant is the bearer. `JWT_SECRET` is unchanged.

## Before you start

Every checkout shares Postgres, and with it the `jobs` table, so whichever checkout runs the Dashboard's workers takes your Question and Brief jobs and runs them with its own code and `.env`. Run the Dashboard from the checkout you are testing. If another checkout's `bin/dev` runs it, restart that one without the Dashboard:

```sh
bin/dev portal cdp
```

## 1. The Dashboard's `.env`

In `apps/dashboard/.env`:

```dotenv
APP_URL=http://localhost:8000
AI_ENGINE_BASE_URL=http://localhost:8099
AI_ENGINE_TENANT_BEARER_SIGNING_SECRET=<the AI Engine's JWT_SECRET>
AI_ENGINE_SEND_DATA_GRANT=true
AI_ENGINE_DAILY_BRIEF_DEMO=true
DASHBOARD_LOCAL_CDP=true
```

Then `php artisan config:clear` in `apps/dashboard`.

## 2. Migrations

```sh
cd apps/dashboard
php artisan migrate:status | grep ai_data_grants   # Ran; if Pending, run php artisan migrate
```

The one table the AI data API adds is `ai_data_grants`; `bin/setup` migrates it.

## 3. Start the Dashboard

```sh
cd apps/dashboard
composer run dev
```

It serves `http://localhost:8000` with its queue workers (`daily-brief` among them) and Vite.

## 4. Start the AI Engine

In `~/dev/work/ai-engine`, on `feature/dashboard-api-refactor`, set in its `.env`:

```dotenv
DASHBOARD_BASE_URL=http://localhost:8000
JWT_SECRET=<the same secret as AI_ENGINE_TENANT_BEARER_SIGNING_SECRET>
```

Remove `METRICS_API_BASE` and `METRICS_API_KEY`, then start it on 8099 (the Dashboard has 8000):

```sh
python -m uvicorn api:app --port 8099
```

Mask Tokens are now Laravel's, so start it fresh: a restart drops the mask store's cache.

**Rollback.** Before redeploying the engine's step-1 build (`d294ff0`), delete its `.cache/conversations/`. That build doesn't read the stamp saved conversations now carry, so it would read the Dashboard's labels against the gateway's tokens. See the engine guide's "3. Rollback".

## 5. Read the cards with a grant issued by hand

This checks the Dashboard's side on its own, before the AI Engine is involved. Tenant 3 (Hungry House) is the test Tenant; its mock data runs to 2026-10-22.

```sh
cd apps/dashboard
GRANT=$(php artisan ai:grant 3 | tail -n 1)   # an hour; add --without-cdp to try the plan gate
# or: sign in at /docs/api/ai and press Get a 24-hour grant (your Tenant, your plan)
B=http://localhost:8000/api/ai/v1

curl -si -H "Authorization: Bearer $GRANT" $B/openapi.json | grep -i etag
curl -s  -H "Authorization: Bearer $GRANT" "$B/cards/sales.net-sales?start_date=2026-10-01&end_date=2026-10-22"
curl -s  -H "Authorization: Bearer $GRANT" -H 'Content-Type: application/json' -X POST $B/cards/batch \
  -d '{"start_date":"2026-10-01","end_date":"2026-10-22","cards":[{"card":"sales.net-sales"},{"card":"menu.items","params":{"limit":5}}]}'
curl -s  -H "Authorization: Bearer $GRANT" $B/masking/map | head -c 400
curl -s  -H "Authorization: Bearer $GRANT" -X POST $B/masking/prepare
```

Expect:

- an `ETag` on the document;
- a card envelope (`card`, `params`, `filters`, `data_through`, `data`) with outlets and products only as `outlet_…` and `product_…` tokens;
- the batch in the order asked;
- the map turning those tokens into names;
- `prepare` answering the counts.

With `--without-cdp`, `cards/rewards.member-sales-share` is a `403`.

## 6. One Question

Sign in at `http://localhost:8000`, open Ask Beely and ask *"How were net sales last week?"*.

- The answer arrives, and the AI Engine's log shows it reading cards from `/api/ai/v1`.
- The grant was issued for the call and revoked when the answer came:

  ```sh
  php artisan tinker --execute 'dump(App\Models\AiDataGrant::query()->latest("id")->first(["tenant_id", "user_id", "chatbot_api_call_id", "entitlements", "expires_at", "revoked_at"])->toArray());'
  ```

  You should see your Tenant, your user id, a `chatbot_api_call_id`, `["dashboard","cdp"]` and a `revoked_at`.

## 7. One Generate

On My Dashboard, Today's Brief, press **Generate**, pick 2026-10-22 and confirm. The brief is written on the `daily-brief` queue in about a minute.

- The brief appears on the card.
- Run the same `tinker` line: the latest grant has a `daily_brief_api_call_id` (add it to the column list), `user_id` null, your entitlements and a `revoked_at`.

## Optional checks

- **The plan gate.** Set `DASHBOARD_LOCAL_CDP=false`, run `php artisan config:clear` and ask about members. The grant's entitlements are `["dashboard"]`, the document the AI Engine reads has no Members or Rewards cards, and reading one is a `403`.
- **Switched off.** Set `AI_ENGINE_SEND_DATA_GRANT=false` and clear the config. Laravel sends no `data_grant` and issues no grant. An AI Engine past step 1 then has nothing to read with, which is expected.

## When something's off

| What you see | Why |
|---|---|
| The AI Engine answers `/ask` with a `422` on `data_grant` | Its build lacks step 1. Set `AI_ENGINE_SEND_DATA_GRANT=false` until it has it. |
| A reply stays pending | No Dashboard worker runs, or another checkout's took the job: see Before you start. |
| `401 Unauthenticated.` from `/api/ai/v1` | The grant expired, was revoked when its call ended, or is mistyped. A grant issued by hand lasts an hour by default. |
| `403` reading a Members or Rewards card | The grant has no CDP: `DASHBOARD_LOCAL_CDP=false`, or `ai:grant --without-cdp`. |
| "Vite manifest not found" | The front end was never built: `pnpm run build` in `apps/dashboard`. |
| The AI Engine can't reach the Dashboard | `DASHBOARD_BASE_URL` must be `http://localhost:8000`, with no `/api/ai/v1`. |

Grants are pruned a day after they expire, hourly with the Excel exports. When you're done, stop both. If you restarted another checkout's `bin/dev` without the Dashboard, start it again with no app names.
