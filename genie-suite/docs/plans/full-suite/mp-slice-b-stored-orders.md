# Slice B: the Mini Program Backend stores its orders

**Status:** done 2026-12-01 (B1 `a3e07db`, B2 `dd99ce9`, B3 `abce4fd`); staging check (Done when, first point) not run. Slice B of [`mp-user-flows.md`](./mp-user-flows.md#order-of-work). Built in genie-backoffice, worktree `/Users/bx.chiew/dev/work/genie-backoffice-mp-cdp`, branch `feature/mp-cdp-integration` (after `898b56c`).

## Why

ADR-029 makes the Mini Program Backend the owner of its orders. Today `apps/api` stores none: `POST /v1/businesses/{business}/orders` checks the lines, reports a paid order to the CDP once, and forgets it. Prices come from the browser, and a report the CDP can't take is lost. Slices C (payment), D (points as money off) and E (voids, refunds) all need a stored order with a state.

## Rules for every sub-slice

- **The mini program's design will change (the user, 2026-12-01):** put the work in `apps/api` (and the portal later). Change `apps/mini` only where nothing else works, and say so. B's only mini change is sending each line's `options`.
- `apps/api` owns every migration (genie-backoffice `docs/changelog/0005-single-migration-owner.md`).
- **Follow `docs/CONVENTIONS.md`:**
  - read `docs/CHANGELOG.md` first;
  - add an entry and a `docs/changelog/NNNN-slug.md` detail file;
  - match the existing style (Pint flags rules this code doesn't follow; don't reformat untouched code).
- Tests in `apps/api/tests/Feature`. Fake the CDP with `Http::fake`; `tests/Feature/Concerns/SignsMemberTokens.php` signs Member Tokens. Run `php artisan test` in `apps/api` and `apps/mini`. `apps/mini`'s `ExampleTest` fails on `main` too; leave it.
- Contract: genie-suite `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md` §3.2 and §3.4, and the POS contract's §4 for the event envelope.
- Don't commit: the coordinator reviews the diff and commits. No AI attribution anywhere.

## B1. Orders are stored, priced by the server

- **Tables:** migrations for `orders` and `order_lines`.
  - An order has: its UUID from the browser (`order_id`, unique per business), the business, the store, a server number (e.g. per-business sequence), service type and table, payment channel, Member (`member_id`, nullable), state, money in sen (`subtotal`, `service_charge`, `tax`, `total`), `client_total` (what the browser showed), and `placed_at`, `paid_at`.
  - A line has: `menu_item_id`, title, options (JSON names), qty, unit price, net.
- **Pricing:** `POST orders` prices each line itself from the menu.
  - The unit price is the item's tier price for the store's tier, plus each chosen option's price, the option found by name in the item's modifier groups.
  - Charges are the store's applicable `tax_1..3` rates on the subtotal, rounded to the sen, as `MenuController::chargesPayload` and checkout do.
  - An unknown option is a 422 on that line.
  - The browser's `price` and `charges` are no longer trusted. When its total differs from the server's, store `client_total` and log it; the order still places, since the payment is still the dummy. Slice C charges the server's total.
- **States:** `placed`, then `paid` (the rule `OrderController::paid()` has now: nothing to pay, or online with `orders.dummy_payment`). Leave room for `completed`, `cancelled`, `refunded` (C, E) without building them.
- **Idempotent:** placing the same `order_id` again answers the stored order, unchanged.
- **The answer** adds `number` and the server's totals; keep the existing keys.
- **Mini:** `partials/place-order-script.blade.php` sends each line's `options` (the cart already has them). Nothing else in `apps/mini`.
- **The CDP report** reads the stored order (lines with `menu_item_id`, the server's totals). It still goes out at once for a paid order, until B2.

## B2. A retry queue for the CDP's events

- **Table:** `cdp_events`, written in the same transaction that makes an order `paid`. Columns:
  - `event_id` (unique, the existing uuid5 of order_id|completed);
  - `order_id`, `tenant_id`, `event_type`, `payload` (JSON);
  - `status` (`pending`, `sent`, `rejected`), `attempts`, `last_error`, `next_attempt_at`, `sent_at`.
- **Delivery:** one try straight after the commit (after the response if that is simpler); the CDP's `202` per event decides:
  - `accepted` or `duplicate` → `sent`;
  - `rejected` → `rejected`, with its `code` and `errors` in `last_error`, not retried;
  - no answer or 5xx → stays `pending`, with backoff.
- **`php artisan cdp:deliver`:** sends due `pending` rows, scheduled every minute in `apps/api`'s scheduler. `--all` also resends `rejected` rows, after a fix.
- **Deploy:** check how genie-backoffice's `deploy/` runs the scheduler, and add it if missing (say what you changed).
- The event ID stays the idempotency key, so a resend never earns twice.

## B3. A Business names its Tenant in the database

- **Migration:** a nullable `tenant_id` on `businesses`, unique when set.
- **`php artisan business:link-tenant {business} {tenant-id}`**, and `--unlink`:
  - it refuses a Tenant another Business has, unless `--force`;
  - only Genie staff run it.
- `CdpClient::tenantFor()` reads the column. `CDP_TENANTS` and its parsing in `config/cdp.php` go, with a note in the changelog to run the command for each Business that was listed.

## Done when

- A paid order on staging is stored with the server's prices, reaches the CDP through `cdp_events` (`sent`), and its Member's points show at checkout. With the CDP stopped, its row stays `pending` and is sent by `cdp:deliver` once the CDP is back, and the points arrive once.
- [`mp-cdp-deployment.md`](./mp-cdp-deployment.md) and [`mp-user-flows.md`](./mp-user-flows.md) are updated to match.

## Log

- 2026-12-01: planned. Slice A is `898b56c`.
- 2026-12-01: B1 committed as `a3e07db`: `orders`/`order_lines`, `App\Orders\OrderPricer`, per-business numbers, the same order_id again answers the stored order (200). Left for later: required groups and `min_select`, item time windows and the store's `receive_order` are not checked; the mini still shows its own random order number. For B2: `OrderController` still builds the event and reports it at once, and replaying a paid order's `order_id` sends its report again (the only retry until B2).
- 2026-12-01: B2 committed as `dd99ce9`: `cdp_events` + `App\Cdp\OrderEvents` (records `OrderCompleted` in the paying transaction, one try after commit) + `App\Cdp\EventDelivery` / `cdp:deliver` (every minute; backoff 1, 2, 5, 15, 30, 60 min then hourly; `--all` resends rejected). Replaying an order sends nothing; `reported` = its event is `sent`. Deploy: new `api-scheduler` service (`schedule:work`). genie-backoffice `docs/changelog/0018-cdp-event-queue.md`. Left for later: no alert and no give-up limit on a row that stays `pending`; `--all` resends the stored payload unchanged (a fix to the payload means editing the row); the first try runs inside the order request, adding the CDP's latency; `scripts/dev.sh` runs no scheduler.
- 2026-12-01: B3 committed as `abce4fd`: migration `businesses.tenant_id` (unsigned bigint, nullable, unique; not fillable), `php artisan business:link-tenant {business} {tenant-id?} {--unlink} {--force}` (slug, else numeric id; a taken Tenant refused, exit 1, unless `--force`, which unlinks the holder in the same transaction and names it; a soft-deleted business still holds its Tenant, can be unlinked, not linked), `CdpClient::tenantFor(Business)` reads the column; `CDP_TENANTS` / `cdp.tenants` removed (config, `.env.example`, tests). genie-backoffice `docs/changelog/0019-business-tenant-link.md`. Left for later: no portal screen for the link; the local `apps/api/.env` still has a `CDP_TENANTS` line (ignored now); moving a Tenant leaves events already queued for it under their recorded Tenant.
- 2026-12-01: slice B built. `mp-cdp-deployment.md` and `mp-user-flows.md` updated to match. The staging check in "Done when" waits on a deploy.
