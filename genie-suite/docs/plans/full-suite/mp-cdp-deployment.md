# Mini Program on the CDP: rolling it out

**Status:** built on both `feature/mp-cdp-integration` branches (genie-suite and genie-backoffice); not deployed. Steps 2 and 3 of the [order of work](./README.md#order-of-work): a mini program customer signs in as a CDP Member, and their paid order earns the CDP's points. Checked against genie-backoffice `fdc5cf7` (slices A, B, D and F) on 2026-12-01; what is still to build is in [`mp-user-flows.md`](./mp-user-flows.md).

## Why the order matters

Two repos, two deploys, one HTTP contract ([genie-mini-program-cdp.md](../customer-data-platform/contracts/genie-mini-program-cdp.md), v0.22). Each side is safe to deploy alone:

- **The CDP's change is additive:** one new read, `GET /members/{member}/standing`. Nothing calls it until the backoffice ships.
- **The backoffice's CDP calls are off until two things are set:** `CDP_URL` in `apps/api`'s env, and the Business's `tenant_id`, set with `php artisan business:link-tenant`. A Business not linked keeps working as today: guest orders and no sign-in. Its orders are stored either way.
- **Linking a Business is the feature switch.** It is per Business, takes effect at once, and `--unlink` turns it off. The mini program reads `customers.cdp` from the Business payload, so no mini deploy is needed to switch.

So no two deploys need to happen at once. The CDP goes first, then the backoffice, then the Businesses are switched on one at a time.

## Runbook, per environment (staging, then production)

| # | Where | What | Check |
|---|---|---|---|
| 1 | Keycloak | The `genie-mini-program` client exists in the `genie` realm (client credentials, its secret in the vault). Dev has it with `dev-genie-mini-program-secret`. | A token from `…/realms/genie/protocol/openid-connect/token` |
| 2 | genie-suite | Merge and deploy the CDP. | `GET {cdp}/api/v1/consumer/members/{id}/standing` answers 404 `member_not_found` for an unknown id, not 404 HTML |
| 3 | Tenant Portal | The Tenant is entitled to the CDP and has a Loyalty Programme whose `earn.channels` include `mini_program`. For points as money off: points-to-cash on, with `mini_program` in its spend channels. | The CDP's Loyalty page |
| 4 | genie-backoffice `apps/api` | Set `CDP_URL`, `CDP_TOKEN_URL`, `CDP_CLIENT_SECRET`, `ORDERS_DUMMY_PAYMENT` (`true` on staging, `false` in production; the API refuses to start with it `true` and `APP_ENV=production`, so check staging's `APP_ENV` is not `production`), and `CDP_PUBLIC_URL` when phones can't reach `CDP_URL` (the opt-out page is `{CDP_PUBLIC_URL}/o`); drop any `CDP_TENANTS` (no longer read). Deploy `api`, `api-web` and the new `api-scheduler` (one replica; genie-backoffice `deploy/README.md`, Scheduler). Run `php artisan migrate --force` in the `api` container: `orders`, `order_lines`, `cdp_events`, `businesses.tenant_id`, `orders.points_used`/`points_discount`, `points_holds`, the `orders.placed_at` index, `orders.cancelled_at`/`voided_at`/`closed_by`/`close_reason`, `orders.refunded`, `order_refunds`, `order_refund_lines`. Deploy `portal` with the same code (its Orders page reads these tables). The scheduler runs `cdp:deliver` and `cdp:release-points` every minute. | A Business payload has `customers.cdp: false`; `api-scheduler`'s log shows `cdp:deliver` each minute |
| 5 | genie-backoffice `apps/mini` | Deploy with `CUSTOMER_AUTH_DRIVER=external`; drop `CUSTOMER_AUTH_URL` / `CUSTOMER_AUTH_KEY`. Rebuild assets: the cart now carries each line's `item_id`. | A guest order still places |
| 6 | genie-backoffice `apps/api` | `php artisan business:link-tenant {slug} {tenant-id}` (Genie staff; it refuses a Tenant another Business has unless `--force`). | Its payload has `customers.cdp: true` |
| 7 | Test phone (staging) | Sign in at the Business's mini program; place an order and pay it online on the dummy payment page. | The order is in `orders` (`paid`, the server's prices) and its `cdp_events` row is `sent`; the Member is in the CDP, joined in the mini program at that store's `store_id`, with marketing consent yes on SMS, email and WhatsApp when the phone was new; the order is a POS Order with `channel: mini_program`; a few seconds later checkout's Rewards box shows the points it earned |
| 8 | Staging | Stop the CDP; place and pay another order; start the CDP. | Its `cdp_events` row stays `pending` (`attempts`, `next_attempt_at` grow), then turns `sent` within the backoff; the points arrive once |
| 9 | Staging, CDP | Make a pop-up for the Mini Program on the CDP's Banners and Pop-ups page. Open the mini program in a private window. | It shows on the first menu page within a minute, not again that session; with the CDP stopped, the menu loads with no pop-up |
| 10 | Test phone (staging) | Signed in, place an order; on the order-confirmed page tap "Stop marketing messages". | A new tab on the CDP's page says marketing has stopped; the Member's consent is off in the CDP; the tab's address holds no token |
| 11 | Test phone (staging) | Signed in as a Member with points, turn on "Use … points" at checkout; pay online on the dummy page. Then start another points order and abandon it on the payment page. | The order's `points_discount` matches checkout, its `points_holds` row is `spent` and listed on its `OrderCompleted`; the Member's points drop by that many. The abandoned hold is `expired` after `held_until` and the points are available again |

| 12 | Staging, portal | As the Business's owner, open Orders. Void the order from 7. Refund one item of the points order from 11, then the rest. Cancel an unpaid points order (pay at the counter, or abandon one on the payment page before `held_until`). | Each void and refund has a `cdp_events` row that turns `sent` within a minute or two, after the order's completion; the order's CDP card says so. The void takes back what the order earned and gives back the points it spent; each refund gives back that share of the spent points. The cancelled order sends nothing; its hold turns `released` |

**Rollback:** `php artisan business:link-tenant {slug} --unlink`: the Business is off at once. Events already queued for it keep their Tenant and are still delivered. Rolling back the code needs the migrations rolled back too (`orders`, `order_lines`, `cdp_events`, `points_holds`, `order_refunds` lose their rows).

## What the customer gets until a payment gateway exists

- **In production, no order earns yet.** With no payment gateway, an order paid online is not paid, and one paid at the counter is paid where nothing records it, so neither is reported (contract §3.2: an order earns once paid). Only an order with nothing to pay is. Customers can sign in and see their points.
- **On staging,** `ORDERS_DUMMY_PAYMENT=true` counts the dummy payment page as paid, so an order paid online there earns.
- **Cancels, voids and refunds in the portal.** The business owner records them; a refund is money they gave back by hand (Genie moves none), by items or by an amount. In production only orders with nothing to pay are paid, so there only Cancel and Void show (a refund needs something paid).
- **Points as money off, online only.** `customers.redeem` is on when the Tenant's programme lets points be spent on mini program orders (`GET /loyalty/programme`, cached 5 minutes). Points come off before service charge and SST. Pay at the counter takes none. In production (no dummy payment) the switch is offered only when the points pay the whole order; on staging, on any online order.

## What can go wrong, and what the customer sees

- **The CDP or Keycloak is down:** sign-in answers "unavailable"; a signed-in customer stays signed in; orders still place. A paid order's `OrderCompleted` waits in `cdp_events` as `pending`, and `cdp:deliver` sends it once the CDP is back (backoff 1, 2, 5, 15, 30, 60 minutes, then hourly). Nothing alerts on a row that stays `pending`, and nothing gives up: watch `select status, count(*) from cdp_events group by status`.
- **The CDP rejects an event:** the row is `rejected`, with the CDP's `code` and `errors` in `last_error`, and logged. It is not retried; after a fix, `php artisan cdp:deliver --all` sends it again, unchanged. The order is still placed.
- **Points can't be held or released:** the CDP down at checkout means no offer, or the order goes back to checkout with "We couldn't use your points just now"; nothing is stored. A hold whose order isn't stored or paid is released by `cdp:release-points` with backoff, never past `held_until` (30 minutes, `ORDERS_POINTS_HOLD_MINUTES`), when the CDP frees it by itself. Watch `select status, count(*) from points_holds group by status`.
- **`api-scheduler` is not running:** only the one try made as the order is paid goes out; the rest wait as `pending` until it runs. Voids and refunds have no first try: they go only through `cdp:deliver`, and a cancelled order's points holds are released only by `cdp:release-points`.
- **A void or refund waits:** it is sent only once its order's `OrderCompleted` is `sent` (the CDP fails a void or refund for an order it doesn't have yet). `cdp:deliver` prints how many are waiting; a completion `rejected` for good leaves its void or refund waiting until it is fixed and resent with `--all`.
- **A wrong Tenant ID for a Business** signs its customers up as another Tenant's Members. Only Genie staff run `business:link-tenant`; check the ID against the Tenant Portal first. A Tenant can be linked to one Business only.

## Decisions the build took meanwhile

The defaults in [`hitl.md`](./hitl.md), until the user answers them:

- **HITL 1:** the Business names its Tenant in `businesses.tenant_id`, set by Genie staff with `php artisan business:link-tenant` (slice B3; the env `CDP_TENANTS` it replaced is gone). No portal screen for it yet.
- **HITL 2:** the store's `store_id` is sent as `outlet_id` (option 1).
- **HITL 3:** the CDP's programme decides the points. For a Business on the CDP the checkout says "Sign in to earn …" or "You'll earn … on this order once it's paid", with no figure, under the CDP's name for points; the Rewards settings stay in the portal for Businesses not on it.
- **HITL 4:** the user had both sides built here (2026-11-30).

## Not built yet

In the order of [`mp-user-flows.md`](./mp-user-flows.md):

- **A payment gateway, and staff completing pay-at-counter orders** (slice C): `OrderCompleted` once paid.
- **The points an order will earn, before paying:** `GET /loyalty/programme` (contract v0.23) has the rate; showing a figure at checkout is a decision in the backlog (HITL 3's details).
