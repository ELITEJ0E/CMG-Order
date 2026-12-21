# Slice E: voids, refunds and cancels from a portal order screen

**Status:** done 2026-12-02 (E1 `a0c865c`, E2 `3e0a823`, E3 `4bc3bc4`); the local and staging checks in "Done when" not run. Slice E of [`mp-user-flows.md`](./mp-user-flows.md#order-of-work) (flow 13). Built in genie-backoffice, worktree `/Users/bx.chiew/dev/work/genie-backoffice-mp-cdp`, branch `feature/mp-cdp-integration`, **after slice D** (D2's `points_holds` and `MarkOrderPaid`, D3's `OrderPoints::release()` and `cdp:release-points`). The builder starts from the slice map, [`mp-slice-e-map.md`](./mp-slice-e-map.md).

**The order of work changed (the user, 2026-12-02):** slice C (the payment gateway, staff completing orders) is skipped for now. So until C:

- an order is `paid` only when there is nothing to pay, or online with `ORDERS_DUMMY_PAYMENT` (staging);
- an order paid at the counter is never `paid`;
- no money moves through Genie, so there is no gateway refund.

E is built so that C plugs in without reworking it (see "How C plugs in").

## Why

Genie stores its mini program orders (slice B) and reports a paid one to the CDP as `OrderCompleted`, which earns the Member points and spends any points held on it (slice D). Nothing can undo an order:

- A customer who walks out of an unpaid counter order leaves it `placed` for ever. If C later lets it hold points, they stay held until the hold lapses.
- A paid order that was a mistake, or that staff refund, still earns its Member points, and the points it spent are never given back.

The contract has the events for it (§3.4, the POS contract's §4.3): `OrderVoided` takes back everything the order earned and gives back every point it spent; `OrderRefunded` takes back the points earned on the refunded amount and gives back the points spent in the same share of `collected`. Each refund is reported once and counts once.

The portal has no order screen. E adds the smallest one that serves these actions: a list, an order's page, and three actions on it.

## Decisions

- **Three actions, chosen by the order's state:**
  - **Cancel** a `placed` (unpaid) order. The CDP never heard of it, so no event is sent. Its points hold, if any, is released.
  - **Void** a `paid` order with nothing refunded yet. It should not count: a mistake, a duplicate, not served. `OrderVoided` goes to the CDP. The order stops counting as a visit there, earns nothing, and gives back every point it spent.
  - **Refund** a `paid` order, in full or in part, by lines or by an amount. `OrderRefunded` goes to the CDP, one event per refund. The order still counts as a visit; it earns only on what is left.
  - A refund after a void, and a void after a refund, are not offered. To give back the rest of a part-refunded order, refund the rest. So a void always sees the order exactly as it was completed.
- **Recording a refund is not moving money.** No gateway exists, so staff give the money back themselves (cash, bank transfer, or the payment provider's own dashboard) and confirm it on the form ("I have given RM 14.50 back to the customer"). The refund is recorded as `manual`. C adds `gateway` refunds that move the money first and are recorded once the gateway confirms them (see "How C plugs in").
- **An order with nothing collected (`total` 0, points paid it all) can only be voided.** The CDP gives spent points back in the share of `collected` refunded (`PointsLedger::settleSpends`: `collected` 0 gives back 0), so a refund would give the Member nothing. A void gives back all of them.
- **A refund by lines is worth the lines' share of what was collected,** charges and points discount included:
  - a line's share for `q` of its units = `round(unit_price × q × total / subtotal)` sen (PHP `round`, as `OrderPricer` rounds charges);
  - a refund that leaves every unit of every line refunded takes exactly what is left (`total − refunded`), so the order's refunds add up to its `total`;
  - a refund is never more than what is left.
  
  Example (2 × Nasi Lemak 12.50, Teh Tarik 4.20; subtotal 2920, service 292, SST 175, total 3387): one Nasi Lemak is 1450; then the rest is 1937. With 2,400 points off the same cart (total 603), one Nasi Lemak is 258.
- **A refund by amount** is any amount from RM0.01 to what is left, with no lines (`lines: []` on the event; the schema allows it). It is for goodwill or a charge refunded on its own.
- **States, kept minimal** (`Genie\Shared\Enums\OrderStatus`): `cancelled`, `voided` and `refunded` join `placed` and `paid`. A part-refunded order stays `paid`, with `orders.refunded` (sen) above 0; the portal shows it as "Part refunded". `refunded` means all of `total` was refunded. All three new states are final. No `completed` state: C decides whether it needs one.
- **The portal does it in the database, not through the API.** The portal never calls the API, so an API outage doesn't take it down (`apps/portal/routes/web.php`'s header). The portal also reads and writes API-owned tables already (Settings → Payment Gateway). So an action is one portal transaction:
  1. it locks the order row and checks its state again;
  2. it writes the order's new state, and the refund's rows;
  3. it writes the event's `cdp_events` row, `pending` and due now.
  
  The API's `cdp:deliver` sends the row within a minute, as it sends any pending event. The portal never calls the CDP.
- **What both apps need lives in `packages/genie-shared`** (CONVENTIONS, golden rule 2):
  - `OrderStatus`;
  - the events' status, `CdpEventStatus`, moved from the API's `App\Cdp\EventStatus`;
  - the event IDs and the two follow-up events' payloads, `Genie\Shared\Cdp\PosEvents`.
  
  The API's `OrderEvents` takes its `OrderCompleted` ID from there too, unchanged, so a completion recorded before E keeps its ID.
- **Deterministic event IDs**, uuid5 in `OrderEvents`' namespace (`7d1c2f0a-3a4e-5b7c-9d2e-0f6a8b1c3e5d`), as `OrderCompleted`'s:
  - `OrderCompleted`: `{order uuid}|completed` (as today);
  - `OrderVoided`: `{order uuid}|voided`;
  - `OrderRefunded`: `{order uuid}|refunded|{refund uuid}`. The refund UUID is made when the refund form is drawn, sent with it, and unique in `order_refunds`. So a form posted twice records one refund and one event.
- **`order_version`:** the completion is 1, as today. A refund is `1 + n` (its number among the order's refunds), and a void is 2, since it needs no refunds. The CDP ignores a void whose version is not above the order's: it is silently "superseded" (`ApplyPosEvent::orderVoided`; CDP test "a void at the order's own version is superseded"). A refund's version is stored by the CDP but never compared.
- **A void or refund is sent only after its order's `OrderCompleted` is `sent`.** The CDP fails a void or refund for an order it doesn't have yet (`order_not_found`), retries it for about 20 minutes (`ProcessPosEvent`: 5 tries, 10 s, 60 s, 5 min, 15 min), then marks it `failed` until someone runs `pos-events:retry` on the CDP. A completion that waits in our queue (the CDP was down; backoff up to an hour) would lose the race. So:
  - `EventDelivery::due()` makes two passes. First the due completions. Then the due voids and refunds whose order's `OrderCompleted` row is now `sent`; any other stays `pending`, untouched, and is counted as `waiting`.
  - While the completion is `pending`, the void or refund waits for it, and goes in the first `cdp:deliver` run after it is sent.
  - While the completion is `rejected` (a bug), the void or refund waits until `cdp:deliver --all` sends the completion after a fix. The order's page shows it.
  - We never drop a pending completion instead of voiding it: its answer may have been lost after the CDP stored it.
- **A void or refund goes to the Tenant its completion went to** (the `OrderCompleted` row's `tenant_id`), whatever the business is linked to now. An order with no `OrderCompleted` row was never reported (its business was not on the CDP when it was paid), so its void or refund records no event. A guest's order has a completion (`member: null`), so it gets its void and refunds too.
- **Cancelling releases the points hold through the API.** The portal can't call `OrderPoints::release()`, so D3's `php artisan cdp:release-points` gains a first step: `held` holds of a `cancelled` order → `OrderPoints::release($order, 'cancelled')`, within a minute. This differs from D's "How C and E plug in", which had E call `release()` itself. Until C no unpaid order holds points (D pays every points order in the request that holds them), so in E this path is only exercised by tests.
- **A paid order's spent points come back through the event, never a release** (as D decided). The CDP gives them back as `given_back`. `points_holds` rows stay `spent`.
- **Who:** the portal has no roles. A user owns businesses (`businesses.owner_id`), and every screen works on the current business from the header switcher (`ShareCurrentBusiness`). So the owner of the current business can cancel, void and refund its orders. Another business's order is a 404. Each action records who did it (`users.id`) and the reason they gave (required). Open question 2.
- **No time limit** on a void or a refund until the user sets one (open question 1).

## States

`orders.status`:

| From | To | When | CDP event |
|---|---|---|---|
| — | `placed` | the API stores an unpaid order (pay at the counter; online without the dummy payment) | none |
| — or `placed` | `paid` | the API: nothing to pay, or online with `ORDERS_DUMMY_PAYMENT` (C: the gateway's callback, staff at the counter), through `MarkOrderPaid` | `OrderCompleted`, when on the CDP |
| `placed` | `cancelled` | the portal: Cancel | none; `cdp:release-points` releases its `held` points |
| `paid`, `refunded` = 0 | `voided` | the portal: Void | `OrderVoided`, version 2 |
| `paid` | `paid` | the portal: a refund that leaves something (`refunded` < `total`) | `OrderRefunded`, version 1 + n |
| `paid` | `refunded` | the portal: a refund that takes what is left (`refunded` = `total`) | `OrderRefunded`, version 1 + n |

`cancelled`, `voided` and `refunded` are final. `MarkOrderPaid` makes only a `placed` order paid (E2 adds the guard), so a cancelled order is never paid and reported later (C).

What the order's page offers:

| The order | Actions |
|---|---|
| `placed` | Cancel |
| `paid`, nothing refunded, `total` > 0 | Refund, Void |
| `paid`, nothing refunded, `total` 0 | Void |
| `paid`, part refunded | Refund (up to what is left) |
| `cancelled`, `voided`, `refunded` | none |

## Rules for every sub-slice

- **The mini program's design will change (the user, 2026-12-01):** E doesn't touch `apps/mini`. The work is in `apps/portal`, with small changes in `apps/api` and `packages/genie-shared`.
- `apps/api` owns every migration (genie-backoffice `docs/changelog/0005-single-migration-owner.md`). E adds three. The portal gets models over the tables, as its `Business` and `Store`.
- **Follow `docs/CONVENTIONS.md`:**
  - read `docs/CHANGELOG.md` first;
  - add an entry and a `docs/changelog/NNNN-slug.md` detail file;
  - match the existing style (Pint flags rules this code doesn't follow; don't reformat untouched code);
  - what both apps use goes in `packages/genie-shared`;
  - every portal page has a proper design: reuse `layouts.app` and a self-contained `_styles` partial, as `settings/payment-gateway` does (no CSS build needed).
- **The portal never calls the API or the CDP.** It writes rows; the API's scheduler (`api-scheduler`: `cdp:deliver`, `cdp:release-points`) sends them.
- **Every portal action** runs in one `DB::transaction`. It locks the order (`lockForUpdate`) and checks its state again. If someone else changed it in between, nothing is written and the page says so ("This order is now voided."). It redirects to the order's page with a `status` flash message.
- **Tests:**
  - API: in `apps/api/tests/Feature` (and `tests/Unit` for the shared builders). Fake the CDP with `Http::fake`, as `CdpEventDeliveryTest` does.
  - Portal: in `apps/portal/tests/Feature`, on the API's schema. A new `Tests\Concerns\UsesApiSchema` runs `apps/api/database/migrations` into the in-memory SQLite (`RefreshDatabase` with `--path`/`--realpath`) and calls `withoutVite()`.
  - Run `php artisan test` in `apps/api` and `apps/portal`. The portal's `ExampleTest` (`GET /` expects 200, but `/` redirects): if it fails before E, leave it, as the mini's.
- Contract:
  - genie-suite `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md` §3.4;
  - the POS contract's §4.1 and §4.3;
  - the schemas `apps/cdp/resources/contracts/genie-pos-cdp/events/OrderVoided.v1.schema.json` and `OrderRefunded.v1.schema.json`.
  
  The CDP's code is the truth where they differ: `apps/cdp/app/Customer/Pos/ApplyPosEvent.php`, `ProcessPosEvent.php`.
- **After D lands, recheck** the places the map marks **D2/D3**, before any code.
- Don't commit: the coordinator reviews the diff and commits. No AI attribution anywhere.

## E1. The portal lists a business's orders and shows one

Read-only. No action yet.

### Behaviour

- **Nav:** "Orders" in the sidebar, after "Stores" (`portal.orders.*` active).
- **List** (`GET orders`), the current business's orders, newest first (`placed_at` desc, then `id` desc), 25 a page (`simplePaginate`, filters kept in the links):
  - **Filters**, a GET form above the table:
    - `from` and `to`: dates in Malaysia time (`Asia/Kuala_Lumpur`, as `OrderEvents`' `business_date`); default the last 7 days to today. Both are inclusive; `placed_at` is compared in UTC.
    - `status`: All, Placed, Paid, Part refunded, Refunded, Voided, Cancelled. "Paid" means `paid` with nothing refunded; "Part refunded" means `paid` with `refunded` > 0.
    - `store`: the business's stores, deleted ones too (orders keep their store), by name.
    - `number`: the order number. When given, the dates are ignored: it finds the one order.
    - A malformed filter is ignored, and the default used instead (it is a GET).
  - **Columns:**
    - `#number`;
    - Placed (`2 Dec, 14:05`, Malaysia time);
    - Store;
    - Service (the `ServiceType` label, plus "Table 12" for dine-in);
    - Customer ("Member" or "Guest");
    - Payment (the `PaymentChannel` label, or "Nothing to pay" when `total` is 0);
    - Total (`RM 33.87`);
    - Status badge: Placed amber, Paid green, Part refunded blue, Refunded / Cancelled grey, Voided red.
    
    Each row links to the order.
  - Empty: "No orders in these dates." with the filters still shown.
- **The order** (`GET orders/{number}`, the business's own `number`; another business's number, or none, is a 404):
  - Header: `Order #12`, its status badge, placed and paid times.
  - **Details** card:
    - store (and its code);
    - service type and table;
    - payment channel;
    - Member (the `member_id`, shortened, with a copy button) or "Guest";
    - the order ID (`uuid`, small, for support).
  - **Items** card: each line's title, options, qty, unit price and net.
  - **Totals:**
    - subtotal;
    - "Points discount" with the points used (`points_used` points, −`points_discount`), shown only when the order used points;
    - service charge;
    - SST;
    - total.
  - **CDP** card: the order's `cdp_events` rows, oldest first, each with its type and where it stands:

    | Row | Shown |
    |---|---|
    | none, the order `placed` | "Reported to the CDP once paid." |
    | none, the order paid | "Not reported: this business was not on the CDP when it was paid." |
    | `pending` | "Waiting to reach the CDP (tried N times, next at 14:20)." For a void or refund whose completion is not sent: "Waits for the order's completion to reach the CDP." |
    | `sent` | "The CDP has it (14:05)." |
    | `rejected` | "The CDP refused it: `schema_invalid`. Genie support must fix it." (from `last_error.code`) |

  - A "← Orders" link back to the list with its filters.
- Money is shown as `RM 12.50` (`number_format(sen / 100, 2)`, the business's currency symbol as `settings/rewards` maps it).

### Routes (portal, in the `auth` + `ShareCurrentBusiness` group)

```
GET  orders           OrderController@index   portal.orders.index
GET  orders/{number}  OrderController@show    portal.orders.show     whereNumber('number')
```

### Code

- **Portal `App\Http\Controllers\OrderController`:** `index()` and `show()`. The current business comes from `current(Request)`, as `PaymentGatewayController`; the filters live in a private `filters(Request): array`.
- **Portal models:**
  - `App\Models\Order`: the API's columns (D2's `points_used`, `points_discount` included); `SoftDeletes`; `status` cast to `OrderStatus`; `TIMEZONE = 'Asia/Kuala_Lumpur'`; relations `store()` (`withTrashed`), `lines()` (`orderBy('id')`, the order `OrderCompleted`'s `line_id`s follow), `cdpEvents()` (`orderBy('id')`).
  - `App\Models\OrderLine`.
  - `App\Models\CdpEvent`: `payload` and `last_error` arrays, `status` cast to `CdpEventStatus`.
  - `Business::orders()`.
- **Views:** `orders/index.blade.php`, `orders/show.blade.php`, `orders/_styles.blade.php` (`.od-*`, on `settings/payment-gateway/_styles`' card, badge and table look), `orders/_status.blade.php` (the badge).
- **Shared:**
  - `OrderStatus::label()`.
  - `App\Cdp\EventStatus` moves to `Genie\Shared\Enums\CdpEventStatus` (same cases and docblocks). The API's `CdpEvent` cast, `EventDelivery`, `OrderEvents` and the tests import it from there. The API's enum is deleted, not kept as an alias.
- `layouts/app.blade.php`: the nav item.

### Migration

`2026_12_03_100000_add_placed_at_index_to_orders_table.php`: index `(business_id, placed_at)` on `orders`, for the list.

### Tests

Portal, new `tests/Concerns/UsesApiSchema.php`, `tests/Concerns/MakesOrders.php`, and `tests/Feature/OrdersPageTest.php`:

- `MakesOrders` builds a business (owner, `tenant_id` 3), stores, a menu with Nasi Lemak 12.50 and Teh Tarik 4.20, and orders with lines. It also makes `cdp_events` rows as the API would: `completion(Order, status)`.
- The list shows only the current business's orders, newest first, with number, store, service, customer, payment, total and status.
- Each filter on its own: dates (an order at 23:30 Malaysia time on 1 Dec is in "1 Dec"), status (Paid vs Part refunded vs the others once E2/E3 add them; set the rows directly), store, number (ignores dates).
- The default is the last 7 days, and a malformed date falls back to it.
- 26 orders give two pages, and the filters stay in the "Next" link.
- The order's page shows its lines, totals (the points row only with points) and the CDP card for each row state above.
- Another owner's order number → 404; a guest is redirected to login.

API: the existing tests pass with `CdpEventStatus` (an import change only).

### Changelog

`docs/changelog/0026-portal-orders.md`; CHANGELOG entry "The portal lists a business's mini program orders": the Orders page and filters, the order's page with its CDP state, the index (**run `php artisan migrate`**), `CdpEventStatus` moved to genie-shared, `OrderStatus::label()`, portal tests on the API's schema.

## E2. Staff cancel an unpaid order, or void a paid one

### Behaviour

- **Cancel** (`placed` only), a card on the order's page:
  - "The customer didn't pay, and the order won't be made. Nothing was reported to the CDP." It also says "Points held on it go back to the Member." when the order used points.
  - A reason (required, 3–255 characters) and "Cancel order".
  - In one transaction: `status` → `cancelled`, `cancelled_at`, `closed_by` (the user), `close_reason`.
  - No event. Within a minute, `cdp:release-points` releases its `held` points holds (API, below).
- **Void** (`paid`, `refunded` 0), a card:
  - "The order shouldn't count. Your customer's Member loses the points it earned and gets back the points it used." It also says "Give the customer their RM 33.87 back yourself: Genie doesn't move the money." when `total` > 0.
  - A reason (required), a checkbox (required, `accepted`):
    - `total` > 0: "I have given RM 33.87 back to the customer";
    - `total` 0: "I understand the Member gets back the 500 points it used and the order no longer counts".
  - "Void order" (red).
  - In one transaction:
    1. `status` → `voided`, `voided_at`, `closed_by`, `close_reason`.
    2. When the order has an `OrderCompleted` row, an `OrderVoided` row in `cdp_events`: `event_id` `PosEvents::voidedId($uuid)`, `tenant_id` the completion's, `event_type` `OrderVoided`, the payload from `PosEvents::voided()`, `status` `pending`, `attempts` 0, `next_attempt_at` now.
- **After either:** the page shows "Cancelled by Aisyah, 2 Dec 14:05: customer left" (or "Voided by …"), and the CDP card shows the void's row.
- **Refused:**
  - a missing reason, or the box not ticked → back to the form with the error;
  - the order no longer `placed` (Cancel) or no longer `paid` with nothing refunded (Void) → back to the order with "This order is now {status}." and nothing written;
  - a `cdp_events` row with that `event_id` already there (a void can't happen twice, but the unique index is the backstop) → treated as "is now voided".

### API changes

- **`EventDelivery::due(bool $rejected = false)`** makes two passes, each in batches as now:
  1. due `OrderCompleted` rows;
  2. due rows of any other type whose order has an `OrderCompleted` row that is `sent` now.
  
  Other due rows are left as they are (no attempt counted). The answer gains `waiting` (their number), and `cdp:deliver` prints it when it is not 0. `--all` resends rejected rows under the same rule.
- **`cdp:release-points` (D3's command over `App\Cdp\PointsReleases`)**, a new step before its sweep (`PointsReleases::cancelled(): int`): each `cancelled` order with `held` holds → `OrderPoints::release($order, 'cancelled')`. The `DELETE` is then tried in the same run's deliver step. `release_reason` `cancelled` is in the `points_holds` docblock already.
- **`MarkOrderPaid::handle(Order $order, ?CarbonImmutable $paidAt = null)`** (D2, `db08293`) keeps its "paid already: leave it" return. It now also refuses an unpaid order that is not `placed` (`cancelled`), with a new `App\Orders\OrderNotPayable` thrown before anything changes. D never hits it; C's callback catches it.
- **`OrderEvents::completedEvent()`** takes its `event_id` from `PosEvents::completedId($order->uuid)`. The private `EVENT_NAMESPACE` goes.

### Shared

- `OrderStatus`: `Cancelled = 'cancelled'`, `Voided = 'voided'`, with labels and the docblock updated.
- **`Genie\Shared\Cdp\PosEvents`** (pure, no Laravel):
  - `NAMESPACE`, `PRODUCER = 'genie-mini-program'`;
  - `completedId(string $orderUuid): string`, `voidedId(string $orderUuid): string`, `refundedId(string $orderUuid, string $refundUuid): string` (E3);
  - `voided(string $tenant, string $orderUuid, int $version, DateTimeInterface $at): array`, the whole event.
  - `ramsey/uuid` (`^4.7`) joins genie-shared's `require`. Run `composer update genie/shared` in `apps/api`, `apps/portal` and `apps/mini`, so their locks list it. Every app has it already through Laravel.

### CDP event: `OrderVoided` v1

```json
{
  "event_id": "<uuid5(7d1c2f0a-…, '<order uuid>|voided')>",
  "event_type": "OrderVoided",
  "event_version": 1,
  "tenant_id": "3",
  "occurred_at": "2026-12-02T06:05:00+00:00",
  "producer": "genie-mini-program",
  "data": { "pos_order_id": "<order uuid, lowercase>", "order_version": 2 }
}
```

- `occurred_at` is `voided_at` in ISO 8601 (`DATE_ATOM`, as `toIso8601String()`). The CDP keeps it as the order's `voided_at`.
- The CDP answers `202` with `accepted`, or `duplicate` for an `event_id` it has → `sent`. `rejected` (`schema_invalid`, `producer_mismatch`, `tenant_mismatch`, `unsupported_event`) → `rejected`, logged, as any event.
- What it does once processed:
  - all points the order earned are taken back (`settleOrder`: no earner once voided);
  - all its spent points come back as `given_back` (`settleSpends`);
  - the Member's rhythm is followed again (the visit no longer counts).
  
  A void at version ≤ the order's is `superseded` and changes nothing. One for an order it doesn't have fails `order_not_found` after about 20 minutes of retries (hence the ordering rule).

### Migration

`2026_12_03_110000_add_cancel_and_void_to_orders_table.php`, on `orders`:

- `cancelled_at` and `voided_at`: timestamps, nullable, after `paid_at`;
- `closed_by`: FK `users`, nullable, `nullOnDelete`;
- `close_reason`: string 255, nullable.

The `status` docblock in `create_orders_table` stays; this file's docblock lists the new states.

### Portal code

- **Routes:**

  ```
  POST orders/{number}/cancel  OrderController@cancel  portal.orders.cancel
  POST orders/{number}/void    OrderController@void    portal.orders.void
  ```

- **`App\Orders\CancelOrder::handle(Order $order, User $by, string $reason): Order`** and **`App\Orders\VoidOrder::handle(Order $order, User $by, string $reason): Order`**: the transactions above. They throw `App\Orders\OrderChanged` (with the order's status now) when the state check fails.
- **`App\Orders\FollowUpEvents::record(Order $order, array $payload): ?CdpEvent`**: finds the order's `OrderCompleted` row and writes the follow-up row to its Tenant. It returns null, writing nothing, when there is no completion. E3 reuses it.
- **`Order` (portal):** `canCancel()`, `canVoid()`, `canRefund()` (`paid` and `total − refunded` > 0, used from E3); `closedBy()` (`User`).
- **The controller** validates `reason` (`required|string|min:3|max:255`, trimmed) and, for a void, `confirm` (`accepted`). It calls the action and redirects to `portal.orders.show` with "Order #12 cancelled." / "Order #12 voided." It turns `OrderChanged` into an error on the page.
- **`orders/show.blade.php`:** the Cancel and Void cards (forms with `@csrf`), the "Cancelled/Voided by" line, and the list's badges for the two states.

### Tests

- **Portal, `tests/Feature/OrderCancelVoidTest.php`:**
  - cancel a `placed` order → `cancelled`, `cancelled_at`, `closed_by`, `close_reason`, no `cdp_events` row;
  - cancel a `paid` order → "This order is now paid.", nothing changed;
  - void a paid order with a `sent` completion → `voided`, and one `pending` row with the exact payload above (`order_version` 2, `event_id` = `PosEvents::voidedId`, `tenant_id` the completion's even after the business is linked to Tenant 7), `next_attempt_at` now;
  - void with no completion row → `voided`, no row;
  - void with no reason or without the box → errors, nothing changed;
  - void twice → the second answers "is now voided", one row;
  - a `total` 0 order shows Void only, with the points text; a `placed` order shows Cancel only;
  - another owner's order → 404 for both routes.
- **API, new `tests/Feature/CdpFollowUpDeliveryTest.php`** (the setUp of `CdpEventDeliveryTest`):
  - a void row written as the portal writes it (`PosEvents::voided`), with its completion `sent` → `cdp:deliver` sends it, and the CDP fake gets exactly that payload;
  - the completion `pending` (the CDP was down; due in 30 minutes) → the void is not sent and counted as `waiting`. Once the completion is due and sent, the same run sends the void after it, in a second POST;
  - the completion `rejected` → the void waits; with `--all` the completion goes first, then the void;
  - a completion and its void both due in one run → two POSTs, the completion first.
- **API, `tests/Unit/PosEventsTest.php`:**
  - `completedId()` gives the ID `OrderEvents` gave before E, for a fixed order UUID (pin the value, computed with the old code);
  - `voided()` passes the CDP's `OrderVoided.v1` and envelope schemas' required fields and types (assert keys and types; no schema validator in genie-backoffice).
- **API, extend D3's `tests/Feature/PointsReleaseTest.php`:**
  - a `held` hold on a `cancelled` order → `releasing` with `release_reason` `cancelled`, its `DELETE` sent in the same run;
  - one on a `placed` order not yet due → untouched.
- **API, extend D2's `tests/Feature/OrderPointsTest.php`** (or `PointsReleaseTest`): `MarkOrderPaid` on a `cancelled` order throws `OrderNotPayable`; no event, holds unchanged.

### Changelog

`docs/changelog/0027-order-cancel-void.md`; CHANGELOG entry "Staff cancel an unpaid order, or void a paid one, in the portal":

- Cancel and Void, who and why;
- `OrderVoided` through `cdp_events`, after the completion;
- `cdp:deliver`'s `waiting`;
- `cdp:release-points` releases a cancelled order's points;
- `MarkOrderPaid` only pays a placed order;
- `Genie\Shared\Cdp\PosEvents`, and `ramsey/uuid` in genie-shared;
- the migration (**run `php artisan migrate`**).

## E3. Staff record a refund, in full or in part

### Behaviour

- **The Refund card** (`canRefund()`: `paid`, something left, `total` > 0) shows "Left to refund: RM 19.37" and a form:
  - **"Refund items"** (the default) or **"Refund an amount"**, a choice between two panels.
  - **Items:** a row per line: title and options, ordered qty, already refunded, and a qty input (0 to what is left of the line). Its share shows beside it, and "Refund everything left" fills every input.
    - A few lines of inline script work out each share and the sum with the server's formula (`data-` attributes carry `unit_price`, `total`, `subtotal`, what is left). The sum goes into a hidden `amount` (sen) and into the confirmation's text.
  - **Amount:** an RM input (`12.50`).
  - **Reason** (required, 3–255 characters).
  - The checkbox (required): "I have given RM 14.50 back to the customer myself. Genie doesn't move the money."
  - A hidden **`refund_id`**: a new UUID each time the page is drawn.
  - "Record refund".
- **The server works the amount out** (portal `App\Orders\RefundShares`):
  - **Items:**
    - each line's share = `round(unit_price × q × total / subtotal)`;
    - the amount = the sum, or what is left exactly when every unit of every line is then refunded;
    - at most what is left.
    
    When the posted `amount` differs from it, or is missing (no script), nothing is recorded. The form comes back with "This refund comes to RM 14.50. Check it, and confirm again." and the server's figure filled in, so staff always confirm the amount recorded.
  - **Amount:** the RM value in sen, at least 1 and at most what is left; no lines.
- **In one transaction** (`App\Orders\RefundOrder::handle(Order $order, User $by, string $refundId, array $lines, ?int $amount, string $reason): OrderRefund`):
  1. lock the order and check it is still refundable;
  2. check the posted quantities against what is left of each line, with the order locked;
  3. an `order_refunds` row: `uuid` = `refund_id`, `amount`, `reason`, `method` `manual`, `refunded_by`, `refunded_at`;
  4. its `order_refund_lines` (`order_line_id`, `qty`, `amount` = that line's share);
  5. `orders.refunded` += `amount`; `status` → `refunded` when `refunded` = `total`;
  6. when the order has an `OrderCompleted` row, an `OrderRefunded` row through `FollowUpEvents::record()`:
     - `event_id` `PosEvents::refundedId($uuid, $refundId)`;
     - `order_version` 1 + the refund's number (1st refund → 2);
     - `lines`: `line_id` = the line's position in the order (1-based, by `order_lines.id`, as `OrderCompleted` numbers them), `qty`, `amount`;
     - `refund_total` = `amount`.
     
     After a refund by amount, the lines' shares can add up to more than `refund_total`, which is capped at what is left. The CDP counts only `refund_total`; it keeps the lines for the record.
- **The same `refund_id` again** (the form posted twice) → no new refund, back to the order with "This refund was recorded already." The same `refund_id` on another order → 422.
- **The order's page:**
  - a **Refunds** card: time, amount, the items (or "Amount only"), reason, by whom;
  - the totals gain "Refunded −RM 14.50" and "Kept RM 19.37";
  - the Items card's "Refunded" column;
  - the list's "Part refunded" and "Refunded" badges come from these rows.
- **Refused:** nothing to refund, a qty above what is left, an amount of 0 or above what is left, no lines in "items", a malformed amount, no reason, the box not ticked → back to the form with errors. The order changed meanwhile → "This order is now voided."

### CDP event: `OrderRefunded` v1

```json
{
  "event_id": "<uuid5(7d1c2f0a-…, '<order uuid>|refunded|<refund uuid>')>",
  "event_type": "OrderRefunded",
  "event_version": 1,
  "tenant_id": "3",
  "occurred_at": "2026-12-02T06:10:00+00:00",
  "producer": "genie-mini-program",
  "data": {
    "pos_order_id": "<order uuid>",
    "order_version": 2,
    "lines": [{ "line_id": "1", "qty": 1, "amount": 1450 }],
    "refund_total": 1450
  }
}
```

- By amount: `"lines": []`.
- The schema requires `pos_order_id`, `order_version` (≥ 1), `lines` (each `line_id` a string, `qty` ≥ 1, `amount` ≥ 0) and `refund_total` (≥ 0). Our `refund_total` is always ≥ 1.
- The answers are as for the void.
- What the CDP does once processed:
  - it keeps the refund and its lines;
  - `refunded` = min(`collected`, earlier refunds + `refund_total`) (`counted` is what fitted);
  - the Member keeps only the points `collected − refunded` earns, at the rate the order first earned at;
  - spent points come back in the share `refunded / collected`, rounded down: 2,400 spent, 258 of 603 refunded → 1,026 back.
  
  Never discarded as stale, whatever its version; it does not move the order's version. An unknown order fails `order_not_found` after about 20 minutes (hence the ordering rule).

### Migration

`2026_12_03_120000_create_order_refunds_tables.php`:

- `orders.refunded`: unsigned bigint, default 0, after `total` (sen, the sum of its refunds).
- `order_refunds`:
  - `order_id` (FK `orders`, no cascade);
  - `uuid` (unique: the refund's ID, the event's key);
  - `amount` (unsigned bigint, sen);
  - `reason` (string 255);
  - `method` (string 20: `manual`; C adds `gateway`);
  - `refunded_by` (FK `users`, nullable, `nullOnDelete`);
  - `refunded_at` (timestamp);
  - timestamps, soft deletes (a domain table, CONVENTIONS);
  - index `order_id`.
- `order_refund_lines`:
  - `order_refund_id` (FK, `cascadeOnDelete`, as `order_lines`);
  - `order_line_id` (FK `order_lines`);
  - `qty` (unsigned smallint);
  - `amount` (unsigned bigint);
  - timestamps, soft deletes.

### Portal code

- **Route:** `POST orders/{number}/refunds  OrderController@refund  portal.orders.refunds.store`.
- **`App\Orders\RefundShares`:**
  - `share(OrderLine $line, int $qty, Order $order): int`;
  - `left(Order $order): array<int, int>`, units left per line ID;
  - `amountFor(Order $order, array $qtyByLineId): int`.
  
  Pure, for the controller, the action and the view's `data-` attributes.
- **`App\Orders\RefundOrder`**: the transaction above. It throws `OrderChanged`, and `RefundRecorded` (the same `refund_id` again).
- **Models:** `App\Models\OrderRefund` (`lines()`, `refundedBy()`), `App\Models\OrderRefundLine`; `Order::refunds()`, `Order::refunded` cast int; `OrderLine::refundedQty()` (the sum of its refund lines).
- **Validation:**
  - `refund_id`: `required|uuid`;
  - `mode`: `in:items,amount`;
  - `lines.*`: `integer|min:0`, keyed by `order_line_id`, only the order's lines;
  - `amount`: `required` and RM `regex:/^\d{1,7}(\.\d{1,2})?$/` in amount mode; sen, `integer` in items mode;
  - `reason`, and `confirm` (`accepted`).
- **Shared:** `OrderStatus::Refunded`; `PosEvents::refundedId()` and `refunded(string $tenant, string $orderUuid, string $refundUuid, int $version, array $lines, int $total, DateTimeInterface $at): array`.

### Tests

- **Portal, `tests/Feature/OrderRefundTest.php`.** The cart is 2 × Nasi Lemak + Teh Tarik, total 3387, with a `sent` completion:
  - one Nasi Lemak by items → refund 1450, `refunded` 1450, still `paid` (shown "Part refunded"). Its event: `order_version` 2, `lines` `[{ line_id: "1", qty: 1, amount: 1450 }]`, `refund_total` 1450, `event_id` = `refundedId(uuid, refund_id)`;
  - then "everything left" → 1937, `refunded` 3387, `refunded` status, `order_version` 3, lines `[{ "1", 1, 1450 }, { "2", 1, 487 }]`;
  - by amount RM5.00 → 500, `lines: []`;
  - then items for everything → what is left exactly (2887), not the sum of shares;
  - points order (2,400 points, total 603): one Nasi Lemak → 258;
  - the posted `amount` not matching (or missing) → nothing recorded, and the form shows "comes to RM 14.50";
  - qty above what is left, an amount above what is left, 0, `abc`, no reason, no box → errors, nothing recorded;
  - the same `refund_id` posted twice → one refund, one event; on another order → 422;
  - a `total` 0 order offers no Refund (the route refuses: "This order can't be refunded."); a voided, cancelled or `refunded` order the same;
  - no completion row → the refund is recorded, no event;
  - the Refunds card lists each refund, and the list filters "Part refunded" and "Refunded" find them.
- **API:**
  - `tests/Unit/PosEventsTest.php`: `refunded()`'s shape, and `refundedId()` differs per refund;
  - `CdpFollowUpDeliveryTest`: two refunds and their completion all due → the completion first, then both refunds, each `sent`.

### Changelog

`docs/changelog/0028-order-refunds.md`; CHANGELOG entry "Staff record refunds in the portal": by items or by an amount, recorded as given back by hand, `OrderRefunded` per refund after the completion, the tables and `orders.refunded` (**run `php artisan migrate`**).

## How C plugs in

- **Gateway refunds:**
  - C adds `gateway` to `order_refunds.method`, a `status` (`pending`, `refunded`, `failed`) and the gateway's reference.
  - For an order paid through a gateway, the portal writes the refund `pending`, an outbox row as the events are.
  - The API's scheduler asks the gateway, whose callback marks it `refunded`. Only then does it add to `orders.refunded` and record `OrderRefunded`, through the same `PosEvents::refunded()` and ID rule.
  - Until then, a `pending` refund counts against what is left, so nothing is refunded twice.
  - `manual` stays for cash at the counter.
- **Voiding a gateway-paid order** also refunds it in full through the gateway. C decides whether `OrderVoided` waits for the gateway's answer.
- **Cancelling an online order whose payment may still settle:** C hides Cancel while the gateway may still pay it (until its `held_until`), or cancels the payment at the gateway first.
- **A payment for a cancelled order:** `MarkOrderPaid` refuses it (`OrderNotPayable`, E2). C's callback then refunds the payment through the gateway, or flags it for staff. It never reports the order.
- **Staff at the counter** (C's "mark paid") make `placed` → `paid` through `MarkOrderPaid`. Void and refund then work on those orders as on any paid order, with `manual` refunds (cash back).
- **The order screen** is where C's "mark paid" goes: a card for a `placed` counter order, beside Cancel.

## Done when (the slice)

- E1 to E3 done; `php artisan test` passes in `apps/api` and `apps/portal` (but either app's `ExampleTest` that failed before E).
- Locally, with the CDP running and `ORDERS_DUMMY_PAYMENT=true`, a Member with points:
  - an order paid online earns. Voiding it in the portal takes the points back on the CDP's Member page within a minute or two, and the POS Order shows voided;
  - a points order (2,400 points, RM6.03 paid). Refunding one Nasi Lemak (RM2.58) gives back 1,026 points and leaves the earning on RM3.45. Refunding the rest gives back the other 1,374;
  - a RM0.00 Kopi paid with 500 points shows only Void, and voiding it gives the 500 back;
  - with the CDP stopped, a void waits as `pending` ("Waiting to reach the CDP"), and is taken once it is back. With an order's completion still `pending`, its refund waits behind it;
  - a pay-at-counter order can be cancelled, and sends nothing to the CDP.
- [`mp-user-flows.md`](./mp-user-flows.md): row 13 and the Order of work (E ✓, waits on D). [`mp-cdp-deployment.md`](./mp-cdp-deployment.md): step 4 (the migrations), a check for each action, "What the customer gets until a payment gateway exists" (refunds are recorded by hand; in production only orders with nothing to pay are paid, so only Cancel and Void show there), "Not built yet".
- On staging, after a deploy: a void and a partial refund reach the CDP (`cdp_events` `sent`), and the Member's points follow.

## Questions answered (the user, 2026-12-02)

1. **No time limit** on voids or refunds. Each records who and why.
2. **The business owner only**, until staff accounts exist; no second approval.
3. **Both void and refund:** a void only before any refund; a refund, full or part, for everything else.

## Log

- 2026-12-02: planned. D1 is `67b5bf1`; D2 in progress.
- 2026-12-02: the user answered the open questions (above), as the plan proposed.
- 2026-12-02: E1 committed as `a0c865c`: the portal's Orders list (`GET orders`: Malaysia dates defaulting to the last 7 days, status, store with removed ones, number ignoring the dates; 25 a page with the filters in the links) and the order's page (`GET orders/{number}`: details, lines, totals with the points used and their discount, the CDP card for each row state, "← Orders" with the list's filters). Portal models `Order`, `OrderLine`, `CdpEvent`, `Business::orders()`, `App\Support\Sen::format()`; views `orders/{index,show,_status,_styles}`; the nav item. `CdpEventStatus` moved to genie-shared (the API's `EventStatus` deleted), `OrderStatus::label()`, the API migration `2026_12_03_100000_add_placed_at_index_to_orders_table`. Portal tests on the API's schema (`UsesApiSchema`, `MakesOrders`, `OrdersPageTest`, 17 tests); API 182 pass, portal 18 of 19 (`ExampleTest` as before). Differences from the plan: the status filter lists only the states that exist (All, Placed, Paid); E2 and E3's states appear through `Order::states()` when they add them, so "Paid vs Part refunded" is E3's to test. A `from` after `to` is swapped. The CDP card already says a void or refund "Waits for the order's completion" (tested with a hand-made row). The list's filters reach the order's page through its query string, so E2/E3's redirects lose them unless they carry it. `MakesOrders::business()` defaults to Tenant 3, and `businesses.tenant_id` is unique: a second business needs its own. Notes: [`mp-slice-e-notes.md`](./mp-slice-e-notes.md).
- 2026-12-02: E2 committed as `3e0a823`: Cancel (placed) and Void (paid) on the portal's order page (`POST orders/{number}/cancel|void`, `App\Orders\CancelOrder`, `VoidOrder`, `FollowUpEvents`, `OrderChanged`), each one transaction locking the order, with who/when/why (`closed_by`, `cancelled_at`/`voided_at`, `close_reason`) and "This order is now …" when it changed or was posted twice (the unique `event_id` as backstop). A reported order's void writes its `OrderVoided` row (version 2, the completion's Tenant, pending, due now). Shared `OrderStatus::Voided`, `Cancelled`, `Genie\Shared\Cdp\PosEvents` (`completedId()` pinned to the old ID), `ramsey/uuid` in genie-shared. API: `EventDelivery::due()` in two passes with `waiting`, `cdp:deliver` prints it; `PointsReleases::cancelled()` first in `cdp:release-points`; `MarkOrderPaid` throws `OrderNotPayable` for a non-placed order; migration `2026_12_03_110000_add_cancel_and_void_to_orders_table`. Changelog 0027. API 195 pass; portal 34 of 35 (`ExampleTest`). Different from the plan: (1) `PointsReleases::cancelled()` marks the holds `releasing` itself (one update, due now; `due()` sends the DELETE in the same run) instead of calling `OrderPoints::release()`, because `OrderPoints` injects `PointsReleases` (a circular dependency); (2) `FollowUpEvents::record()` takes a closure building the event for the completion's Tenant, not a finished payload; (3) `composer update genie/shared` also ran in `apps/landing`, which depends on genie-shared too (portal/mini/landing locks also moved `plugin-api-version` 2.6.0 → 2.9.0, the local Composer's); (4) `PosEvents` uses the order UUID as stored (no lowercasing), so IDs and `pos_order_id` match what `OrderCompleted` sent; (5) `canRefund()` is left to E3 (`orders.refunded` doesn't exist yet), and `canVoid()` is `paid` until E3 adds "nothing refunded"; (6) the CDP card says "Goes to the CDP within a minute." for a pending row not tried yet, and "Not reported: it was cancelled unpaid." for a cancelled order; (7) the Void card has guest wording ("It was a guest's, so no Member's points change.") and, for a total-0 order without points, "I understand the order no longer counts"; (8) action redirects keep the list's filters. Left for later: the genie-suite docs (`mp-user-flows.md`, `mp-cdp-deployment.md`) are the coordinator's at the slice's end. Notes: [`mp-slice-e-notes.md`](./mp-slice-e-notes.md).
- 2026-12-02: E3 committed as `4bc3bc4`: refunds by items or by an amount (`POST orders/{number}/refunds`, `App\Orders\RefundShares`, `RefundOrder`, `RefundRecorded`, `RefundNotConfirmed`; models `OrderRefund`, `OrderRefundLine`), `orders.refunded`, "Part refunded" and Refunded states, `canVoid()` needs nothing refunded; shared `OrderStatus::Refunded`, `PosEvents::refundedId()`/`refunded()`; migration `2026_12_03_120000_create_order_refunds_tables`; changelog 0028. API 199 pass; portal 49 of 50 (`ExampleTest`), 15 in `OrderRefundTest`. Different from the plan: the items form posts its sum as `items_amount` (`amount` is the RM input; one name for both would loop the confirmation without the script); the two panels switch with CSS only; `RefundNotConfirmed` carries the server's figure back to the form; any order not `canRefund()` is refused before validation ("This order can't be refunded." for a paid total-0 order, else "This order is now …" through the new `OrderChanged::now()`, which names "part refunded"); E2's Void card no longer fills from the Refund form's old input; the CDP card shows a refund's amount. Left for later: "nothing to refund" (only zero-price items chosen) is handled but not tested (`MakesOrders` has no zero-price item).
- 2026-12-02: slice E built. `mp-user-flows.md` (row 13, E ✓) and `mp-cdp-deployment.md` (step 4's migrations and the portal deploy, check 12, the customer section, what can go wrong) updated. The local and staging checks in "Done when" wait on a run with the CDP and a deploy.
