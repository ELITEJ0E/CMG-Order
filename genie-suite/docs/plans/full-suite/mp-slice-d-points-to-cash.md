# Slice D: points as money off (points-to-cash)

**Status:** done 2026-12-02 (D0 genie-suite `e0af64df`; D1 `67b5bf1`, D2 `db08293`, D3 `147c220`, D4 `fdc5cf7`); staging check (runbook 11) not run. Was: planned 2026-12-02. Slice D of [`mp-user-flows.md`](./mp-user-flows.md#order-of-work) (flows 8 and 9). D0 is built in genie-suite (`apps/cdp`, worktree `/Users/bx.chiew/dev/work/genie-suite-mp-cdp`); D1 to D4 in genie-backoffice, worktree `/Users/bx.chiew/dev/work/genie-backoffice-mp-cdp`, branch `feature/mp-cdp-integration` (after F2, `bd02205`). The builder starts from the slice map, [`mp-slice-d-map.md`](./mp-slice-d-map.md).

**The order of work changed (the user, 2026-12-02):** slice C (the payment gateway, staff completing orders) is skipped for now, so D comes before it. D is built so that C plugs in without reworking it (see "How C and E plug in").

## Why

A signed-in customer sees their points at checkout (slice A) but cannot spend them. The checkout has a points switch, hidden (`customers.redeem: false`), whose sum is the browser's own: 1 point = 1 sen, taken off the total after tax, any number of points. The CDP's rule is different (contract §3.2): whole units of the programme's rate (Hungry House: 100 points = RM1.00), at least its minimum, taken off the bill **before tax**, at most the share of it the Tenant lets points pay, and only while the Tenant lets points be spent on mini program orders. The API takes no discount today (slice A).

The contract's way: the Mini Program Backend holds the points on its order (`POST /points/reservations`), takes the CDP's `discount` off its bill, and lists the `reservation_id` on the order's `OrderCompleted`, which spends them. A failed or abandoned payment releases the hold (`DELETE`). Only paid orders are reported.

**One gap blocks it:** the consumer API has no read of the points-to-cash terms. `standing` gives `points_available` but no rate and no cash value; the rate is in the contract only as prose. Without it, the API can't offer "1,200 points for RM12.00 off" before it holds anything, nor work out the most points an order takes. D0 adds that read to the CDP (open question 1).

## Decisions

- **The server decides every figure.** The browser sends only the customer's choice, the number of points the API offered (`points`). The API asks the CDP to hold that many and takes the CDP's `discount`. The browser's `discount` and totals are never read.
- **The API quotes before anything is held.** `POST …/orders/quote` prices the cart from the menu (as placing does) and answers the bill, and for a signed-in Member the most points the order takes and the bill with them. Checkout shows the quote's figures. No hold is made until the order is placed, so a cart left at checkout holds nothing.
- **The points are held as the order is placed**, in the same `POST …/orders`, before it is stored. The discount comes off the subtotal; service charge and SST are worked out on what is left (the contract: "before tax"; the store's charges are each a % of the subtotal, so both follow the discount). `amount_due` is the subtotal.
- **A points order is only taken when something will see it paid.** In D that is:
  - **Points cover it all** (total 0): paid at once, a real production path. Checkout sends `payment: "none"`.
  - **Online with `ORDERS_DUMMY_PAYMENT=true`** (staging): paid at once.
  - **Online without the dummy** (production today): only when the points cover it all. Nothing records an online payment until C, so a part-paid order would hold the points and never be reported. The quote offers points then only when they pay the whole order (`whole_order_only`).
  - **Pay at the counter: refused** (`points_not_at_counter`) until staff can complete orders (C). Nothing records that the customer paid, so the order is never reported: the hold would lapse and the points return to a Member who paid the discounted bill, or the CDP would be told of an unpaid order. Once C adds the staff action, the counter takes points with a hold of up to 72 h (a Pickup).
  
  So in D every points order is paid in the request that holds its points. The hold, release and sweep are still built in full, for the failures below and for C.
- **A refused hold refuses the order.** The customer agreed to a total. The API never places the order without the points instead; it answers why, and the mini program goes back to checkout with the message.
- **The hold row is its own outbox, not `cdp_events`.** A `points_holds` row mirrors each CDP reservation (its ID, points, discount, `held_until`, state). A release is a `DELETE` on it, retried by `php artisan cdp:release-points` every minute, with the same backoff as events, until the CDP answers or `held_until` passes (the CDP has freed the points by then). Why not `cdp_events`: that table is the `POST /events` outbox (POS envelopes, `event_id` idempotency, batches per Tenant, accepted/duplicate/rejected); a release is a `DELETE` on a resource with other answers (200, 404, `409 reservation_spent`) and a natural end (`held_until`). The hold's state is needed anyway (to list it once paid, to release it), so a second outbox row for the same fact would only duplicate it.
- **Abandoned holds:** `held_until` is the deadline. The API sends `hold_until` = now + `ORDERS_POINTS_HOLD_MINUTES` (30 by default; the CDP's own default is 2 h). The sweep marks a `held` hold of an unpaid order past `held_until` as `expired`, with no call: the CDP freed the points at that moment. Earlier releases come from signals (a failure here; C's gateway failing; E's cancel), never from time alone, so a slow settlement still finds its points held (contract §3.2, "Paying through a gateway").
- **A payment after a release still spends the points.** The CDP confirms a released or expired reservation that a completion lists, "late" (contract §3.2; the CDP's `ApplyPosEvent::confirm()`). So marking an order paid always lists its hold, whatever its state.
- **The order ID is lowercased** before the hold, the order and the event. The CDP lowercases the hold's `order_id` but compares the event's `pos_order_id` as sent: an upper-case UUID would fail the event with `reservation_not_for_order`.
- **`customers.redeem`** in the Business payload is true when the Business is on the CDP and the Tenant's programme lets points be spent on mini program orders (D0's `points_to_cash`, cached per Tenant). It turns on in D4, with the mini program's switch.

## Rules for every sub-slice

- **The mini program's design will change (the user, 2026-12-01):** put the work in `apps/api`. Change `apps/mini` only where the UI must, reusing its patterns, and say so. D's mini changes are all in D4: checkout shows the API's quote instead of its own sum, the order sends `points` and keeps its ID across retries, a points refusal returns to checkout, and the payment page turns off "Pay at counter" for a points order.
- `apps/api` owns every migration (genie-backoffice `docs/changelog/0005-single-migration-owner.md`). D2 adds two.
- **Follow `docs/CONVENTIONS.md`:**
  - read `docs/CHANGELOG.md` first;
  - add an entry and a `docs/changelog/NNNN-slug.md` detail file;
  - match the existing style (Pint flags rules this code doesn't follow; don't reformat untouched code).
- **Cross-app calls are timeout-bounded and fail soft** (CONVENTIONS, fault isolation). The CDP down never breaks checkout or an order without points: no switch is the fallback. Only an order that asked for points waits on the CDP, and it is refused, not placed differently.
- Tests in `apps/api/tests/Feature` and `apps/mini/tests/Feature`. Fake the CDP with `Http::fake`; `tests/Feature/Concerns/SignsMemberTokens.php` signs Member Tokens, `SeedsMenus` seeds the menu. Run `php artisan test` in `apps/api` and `apps/mini`. `apps/mini`'s `ExampleTest` fails on `main` too; leave it.
- **D0 is genie-suite:** follow its `AGENTS.md` (stage by path, never `git add -A`; tell the user before running the whole test suite or migrating). The CDP's code is the truth where it and the contract differ.
- Contract: genie-suite `docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md` §3.2 and §3.4, the POS contract's §4.2 for `OrderCompleted`.
- Don't commit: the coordinator reviews the diff and commits. No AI attribution anywhere.

## States

**The order** (`orders.status`): unchanged, `placed` then `paid` (B). D adds no order state. C adds payment failure, E adds cancelled, voided, refunded.

**A points hold** (`points_holds.status`, `App\Cdp\PointsHoldStatus`):

| From | To | When |
|---|---|---|
| (CDP `201`) | `held` | the order is stored unpaid (C: waiting for the gateway; none in D) |
| (CDP `201`) | `spent` | the order is stored paid (D: always) |
| (CDP `201`) | `releasing` | the order is not stored: refused after the hold, lost a race, or the transaction failed. `order_id` is null |
| `held` | `spent` | the order is marked paid (`MarkOrderPaid`), in that transaction; its `OrderCompleted` lists the reservation |
| `held` | `releasing` | `OrderPoints::release($order)`: C's gateway failure, E's cancel |
| `held` | `expired` | the sweep: the order is unpaid and `held_until` has passed. No call |
| `releasing` | `released` | the CDP's `DELETE` answers 200 (released, or expired already) or 404 |
| `releasing` | `expired` | a `DELETE` still failing once `held_until` has passed. No more tries |
| `releasing` | `spent` | the order is marked paid first (a late payment), or the CDP answers `409 reservation_spent` (logged as an error) |
| `released`, `expired` | `spent` | the order is marked paid late (C): listed all the same, the CDP confirms it late |

`spent` is final. Our `spent` means "listed on the order's `OrderCompleted`"; the CDP confirms it when it processes the event (`cdp_events` tracks that).

## D0. The CDP answers its points-to-cash terms (genie-suite)

### Behaviour

- **`GET /api/v1/consumer/loyalty/programme`**, for both consumer clients (service token, `Genie-Tenant-Id`, no Member). Contract **v0.23**, an endpoint added.
- It answers what POS's `GET /loyalty/programme` answers (POS contract §3.8: `status`, `version`, `earn`, `tiers`, `tier_counting`, `points_name`, `expiry`), plus:

  ```json
  "points_to_cash": { "points_per_unit": 100, "unit_value": 100, "min_units": 1, "max_share": 100 }
  ```

  - `points_per_unit` (`redemption_points`), `unit_value` in sen (`redemption_unit`), `min_units` (`minimum_units`), `max_share` in percent (`spend_max_share`): the same `ProgrammeVersion` that `ReservePoints` checks a hold against.
  - `null` when the programme is `inactive`, points-to-cash is off, or the caller's orders are not where points are spent (`ProgrammeVersion::spendsIn(LoyaltyChannel::ofClient(...))`), the same three checks as `PointsToCash::ensureOffered()`.
- `ETag` and `Cache-Control: private` as POS's route has them (`cache.headers:private;etag`).
- It also gives the Mini Program the earning rate (flow 7, HITL 3): not used by D.

### Contract

In `genie-mini-program-cdp.md`: a v0.23 line in the version list; §2's "What each client calls" (both); §3's flow (the read before the hold); §3.2, a paragraph: "**The terms**: `GET /loyalty/programme` answers `points_to_cash`… Offer the Member the most whole units that fit: `points_available`, `amount_due`, and `max_share` of it." The OpenAPI file regenerated.

### Tests

`tests/Feature/Consumer/PointsToCashTest.php` (or a new `ProgrammeTest.php` beside it), with `enableLoyalty([...])`:

- the mini program reads `points_to_cash` with Hungry House's values; `spend_max_share` 50 → `max_share: 50`;
- `points_to_cash` false, `enabled` false, `spend_channels: ['app']` → `points_to_cash: null` for the mini program (and `['mini_program']` → null for the app);
- the rest of the body equals POS's for the same Tenant;
- `ContractTest`'s path list gains `/loyalty/programme`; the exported spec is current.

### Done when

The CDP's tests pass (tell the user before running the whole suite); the contract says v0.23; the OpenAPI file is regenerated.

## D1. The API quotes points as money off (no hold yet)

### Behaviour

- **`App\Cdp\PointsTerms::for(Business): ?PointsToCashTerms`**: reads D0's `GET loyalty/programme` (`CdpClient::get($tenant, 'loyalty/programme', 2)`), and keeps `points_to_cash` per Tenant (`cdp:points-terms:{tenant}`, wrapped so a "none" is a hit) for **5 minutes**; a failure (no answer, non-200, malformed, a 404 from a CDP without D0) is "none", cached **60 s**, logged once (`CDP points terms unavailable`). Not on the CDP → null, no call.
- **`App\Orders\PaymentRules`** (the rules C will change, in one place):
  - `paidOnPlacement(?PaymentChannel, int $total): bool`: total 0, or online with `orders.dummy_payment`. Moves from `OrderController::paid()`, unchanged.
  - `settlesOnline(): bool`: `orders.dummy_payment` (C: the business has a gateway).
  - `settlesAtCounter(): bool`: false (C: staff complete orders).
  - `takesPoints(?PaymentChannel, int $totalAfterPoints): bool`: total 0; or online and `settlesOnline()`; or the counter and `settlesAtCounter()`.
  - `holdUntil(?PaymentChannel): CarbonImmutable`: now + `orders.points_hold_minutes` (C: per channel; at most 72 h).
- **`OrderPricer::bill(Store $store, int $subtotal, int $discount = 0): array`**: the charges on `subtotal − discount`, each rounded to the sen, as `price()` works them out now; answers `subtotal`, `points_discount`, `service_charge`, `tax`, `total`, `charges: [{ label, rate, amount }]`. `price()` uses it with no discount, so its answer is unchanged.
- **`App\Orders\OrderPoints::offer(PointsToCashTerms $terms, int $available, Store $store, int $subtotal): array`**, the most points the order takes:
  1. `cap` = min(`subtotal`, ⌊`subtotal` × `max_share` / 100⌋); `units` = min(⌊`available` / `points_per_unit`⌋, ⌊`cap` / `unit_value`⌋).
  2. Fewer than `min_units`: no offer, reason `nothing_to_pay` (subtotal 0), `not_enough_points` (the Member's points are short), else `order_too_small`.
  3. With `discount` = `units` × `unit_value`, the bill's total must be 0, or at least `orders.min_online_payment` (100 sen, the gateway's minimum, as checkout's `MIN_ONLINE_PAYMENT`) while `PaymentRules::settlesOnline()`. Else take one unit off and try again, down to `min_units`.
  4. While nothing settles online or at the counter, only a total of 0 counts: otherwise no offer, reason `whole_order_only`.
  5. The offer: `{ points, discount, counter, totals, charges }`, `counter` = `PaymentRules::takesPoints(PayAtCounter, total)`.

### API: `POST /v1/businesses/{business}/orders/quote`

In the public, rate-limited group beside `orders`, in `OrderController`. The Member Token as the Bearer is optional.

```
{ store?, service_type?, lines: [{ item_id, qty, options?, title?, price? }] }        title and price are ignored

200 { "data": {
        "totals":  { "subtotal": 2920, "points_discount": 0, "service_charge": 292, "tax": 175, "total": 3387 },
        "charges": [{ "label": "SST", "rate": 6, "amount": 175 }, { "label": "Service Charge", "rate": 10, "amount": 292 }],
        "points": null | {
            "available": 2400,
            "unit": { "points": 100, "value": 100, "min_units": 1 },
            "offer": null | {
                "points": 2400, "discount": 2400, "counter": false,
                "totals":  { "subtotal": 2920, "points_discount": 2400, "service_charge": 52, "tax": 31, "total": 603 },
                "charges": [{ "label": "SST", "rate": 6, "amount": 31 }, { "label": "Service Charge", "rate": 10, "amount": 52 }] },
            "reason": null | "not_enough_points" | "order_too_small" | "whole_order_only" | "nothing_to_pay"
        } } }
422 a line the store doesn't sell, an unknown option, no store taking orders (as placing)
404 the business doesn't exist
```

- `points: null` when the Business is not on the CDP, there is no valid Member Token for its Tenant, `PointsTerms` is null (off, not here, or unreadable), or the Member's standing can't be read (`GET members/{id}/standing`: anything but 200). Never an error: the quote's totals stand alone.
- `available` is the standing's `points_available`, read on each quote (not cached: it changes with every order).
- Nothing is held and nothing stored. Amounts in sen.

### Business payload

`customers.redeem` stays `false` in D1 (the mini's switch still has the browser's own sum until D4).

### Tests

API, new `tests/Feature/PointsQuoteTest.php` (`RefreshDatabase`, `SeedsMenus`, `SignsMemberTokens`; the setUp of `OrderReportTest` plus fakes for `…/consumer/loyalty/programme` and `…/consumer/members/*/standing`, each from a property a test changes). Terms 100/100/1/100 unless said:

- a guest gets the server's totals and charges (2 × Nasi Lemak + Teh Tarik: 2920, 292, 175, 3387), `points: null`, and no CDP call;
- a Member with 2,400 points: offer 2,400 points, RM24.00 off, totals 2920 / 2400 / 52 / 31 / 603;
- 5,000 points on the same cart: 29 units would leave RM0.23, so 2,800 points (total 139);
- Kopi alone (500) with 600 points: offer 500, total 0, `counter: true`;
- `max_share` 50: 1,400 points; `min_units` 5 and 300 points: `offer: null`, `not_enough_points`; Air Kosong alone: `nothing_to_pay`;
- `orders.dummy_payment` off: the Nasi Lemak cart → `whole_order_only`; Kopi with 600 → the full-cover offer;
- `points_to_cash: null`, the programme read failing (500, connection, 404), the standing 404 or 500, an expired or other Tenant's token, a Business not linked → `points: null`, totals still answered;
- the terms are read once in 5 minutes (`travel(301)->seconds()` reads again); a failure once a minute;
- no `POST …/points/reservations` is ever sent;
- an unknown option → 422 on its line.

Existing tests: unchanged (`price()` answers as before; the placement still has no `points`).

### Changelog

`docs/changelog/0022-points-quote.md`; CHANGELOG entry "The API quotes points as money off on a cart": the quote route, `PointsTerms` (5 min / 60 s cache, 2 s), `PaymentRules`, `OrderPricer::bill()`, new config `orders.min_online_payment` (`ORDERS_MIN_ONLINE_PAYMENT`, 100) and `orders.points_hold_minutes` (`ORDERS_POINTS_HOLD_MINUTES`, 30). No migration.

## D2. Points are held as the order is placed, and spent once it is paid

### Behaviour

`POST /v1/businesses/{business}/orders` takes `points` (optional, integer ≥ 1): the customer's choice, the quote's `offer.points`.

1. `order_id` is lowercased. A stored order with that ID is the answer, as now: nothing is held again.
2. The lines are priced (`OrderPricer::price`).
3. **With `points`:**
   - no Tenant → `409 points_off`; no valid Member Token for it → `401 signed_out`;
   - the counter while `! settlesAtCounter()` → `409 points_not_at_counter`, before any call;
   - the CDP holds them: `POST points/reservations` `{ member_id, order_id, outlet_id, amount_due: subtotal, points, hold_until: PaymentRules::holdUntil(channel) }` (`CdpClient::post`, a fresh `Idempotency-Key`: a retry is a new hold, and the CDP replaces what the order held). A refusal answers as the table below, and nothing is stored.
   - The bill is `OrderPricer::bill($store, $subtotal, $reservation['discount'])`. The CDP's `discount` is taken as it is (it checks it against `amount_due`).
   - `! PaymentRules::takesPoints(channel, total)` → the hold is released (`OrderPoints::abandon`) and the order refused: `409 points_whole_order_only` (online, nothing settles online), or `409 points_changed` (`payment: "none"` but something is left to pay).
4. **The transaction** (as B's, the business row locked):
   - the order is stored `placed`, with `points_used` and `points_discount`; with a hold, its `points_holds` row (`held`);
   - when `paidOnPlacement(channel, total)`: **`MarkOrderPaid::handle($order)`**: `status` paid, `paid_at`, `OrderPoints::spend($order)` (its holds → `spent`), then `OrderEvents::completed($order, $tenant)`, which lists them as `reservations`.
   - Another request stored the same `order_id` first (a race): its order is the answer, and this request's hold is released, unless it is the one that order kept.
5. **Anything thrown after the CDP held the points** (the transaction failing) → `OrderPoints::abandon($held, 'not_stored')` writes a `releasing` row with no order and tries the `DELETE` once; then the error is thrown as before. A process killed in between leaves the hold to lapse at `held_until` (30 minutes).
6. **The release's one try** (D2): `DELETE points/reservations/{id}` straight away (after the commit, when in a transaction). 200 or 404 → `released`; `409 reservation_spent` → `spent`, logged as an error; anything else stays `releasing` with `attempts`, `last_error`, `next_attempt_at` (D3 retries it).

**`OrderCompleted`** (`OrderEvents::completedEvent`): `reservations` lists the order's `spent` holds' IDs, and is left out when there are none (as now). `totals.gross` stays the subtotal, `collected` the total after the points (what the Member earns on), `payments[0].amount` the total; no payment when it is 0. The schema has no points-discount total: `gross` − `collected` (with the charges) carries it.

**The answer** adds `points` and `totals.points_discount`:

```
201 { "data": { "order_id", "number", "status": "paid", "member": true, "paid": true, "reported": true,
                "totals": { "subtotal": 2920, "points_discount": 2400, "service_charge": 52, "tax": 31, "total": 603 },
                "points": { "used": 2400, "discount": 2400 } | null } }
```

**Refusals** (`{ problem, message, …extra }`, as `CustomerController::refuse`); the order is not stored:

| CDP's answer to the hold | API | `message` (shown to the customer) |
|---|---|---|
| — (no token, or not this Tenant's) / `404 member_not_found` | `401 signed_out` | "Please sign in again to use your points." |
| — (not on the CDP) / `409 loyalty_not_enabled`, `points_to_cash_off`, `points_to_cash_not_here` | `409 points_off` | "Points can't be used for money off here right now." |
| `409 insufficient_points` (+ `points_available`) | `409 points_changed` + `points_available` | "You have fewer points now. Check your order and try again." |
| `422 discount_exceeds_share` (+ `max_points`), `discount_exceeds_amount_due`, `points_below_minimum`, `points_not_whole_units` | `409 points_changed` (+ `max_points` when given) | "Your order changed. Check the points and try again." |
| — (counter) | `409 points_not_at_counter` | "Points can't be used when paying at the counter yet." |
| — (online, nothing settles online, total > 0) | `409 points_whole_order_only` | "Points can only pay for a whole order for now." |
| — (`payment: none`, total > 0) | `409 points_changed` | as above |
| `409 points_already_reserved`, `request_in_progress`, `order_completed`; `400 invalid_request`; 429; 5xx; no answer | `503 points_unavailable` (logged with the CDP's code) | "We couldn't use your points just now. Try again, or pay without points." |

An order without `points` is placed exactly as before.

### Migrations

- `orders`: `points_used` (unsigned int, default 0) and `points_discount` (unsigned bigint, default 0, sen) after `subtotal`. `total` = `subtotal − points_discount + service_charge + tax`.
- `points_holds`, one row per CDP reservation:
  - `business_id` (FK), `order_id` (FK `orders`, nullable: a hold whose order was never stored), `order_uuid` (the order's ID as held);
  - `tenant_id` (string 32), `member_id` (string 64), `reservation_id` (uuid, unique);
  - `points`, `discount`, `amount_due` (unsigned, sen), `held_until` (timestamp);
  - `status` (`App\Cdp\PointsHoldStatus`), `attempts` (default 0), `last_error` (json, null), `next_attempt_at`, `released_at` (null), timestamps;
  - indexes `(status, next_attempt_at)`, `(order_id)`. No soft deletes, no cascade (as `cdp_events`).

### Tests

API, new `tests/Feature/OrderPointsTest.php` (the setUp of `OrderReportTest`; fakes for the hold, returning a reservation from the request's `points` and `discount = points` at 100/100, and for the release, with properties to change the status):

- online with the dummy, 2,400 points: the hold is sent `{ member_id, order_id, outlet_id: OUT-12, amount_due: 2920, points: 2400, hold_until: +30 min }` with the service token, `Genie-Tenant-Id: 3` and an `Idempotency-Key`; the order is paid (`points_used` 2400, `points_discount` 2400, total 603); the hold row is `spent`; the event's `reservations` is `[id]`, `totals` `{ gross 2920, service_charge 52, tax 31, collected 603 }`, `payments[0].amount` 603;
- Kopi with 500 points and `payment: none`: paid, `collected` 0, `payments` `[]`, `reservations` `[id]`;
- the counter with points: `409 points_not_at_counter`, no hold sent, nothing stored;
- dummy off, online, part paid: the hold, then its `DELETE`, `409 points_whole_order_only`, nothing stored, the hold row `released` with no order;
- `payment: none` with a total left: `409 points_changed`, released;
- each CDP refusal in the table (a data provider) → its API answer, nothing stored, no `DELETE` (nothing was held);
- `points` with no token → 401; a Business not linked → `409 points_off`;
- the same `order_id` again → the stored order, one hold only;
- an upper-case `order_id`: stored, held and reported lower-case;
- the transaction failing after the hold (`OrderEvents` mocked to throw) → a `releasing`/`released` row with no order, its `DELETE` sent, the error 500 as before;
- the release's `DELETE` failing (500, no answer) → `releasing`, `attempts` 1, `next_attempt_at` +1 min;
- an order without `points` sends no hold and stores `points_used` 0.

Existing tests: `OrderReportTest::test_a_signed_in_customers_order_is_reported_completed_for_their_member` asserts the exact answer: add `points_discount: 0` and `points: null`.

### Changelog

`docs/changelog/0023-points-held-on-orders.md`; CHANGELOG entry "A signed-in customer's points come off their order": `points` on placing, the hold, the refusals, `points_holds` and the two `orders` columns (**run `php artisan migrate`**), `MarkOrderPaid`, `reservations` on `OrderCompleted`, lowercased order IDs, `CdpClient::delete()`.

## D3. Releases are retried, and lapsed holds swept

### Behaviour

- **`php artisan cdp:release-points`**, scheduled every minute beside `cdp:deliver` (`withoutOverlapping(10)`; `api-scheduler` runs it, no deploy change):
  1. **Sweep:** `held` holds whose order is not paid (or which have no order) and whose `held_until` has passed → `expired`. No CDP call: the CDP freed them at that moment.
  2. **Deliver:** `releasing` holds due (`next_attempt_at` ≤ now) → `DELETE`, answered as in D2 step 6, backoff `EventDelivery::nextAttemptAt()` (1, 2, 5, 15, 30, 60 min, then hourly). A hold past `held_until` is not tried again: `expired`.
  - Prints `n released, n expired, n still releasing` when it did anything.
- **The hooks for C and E**, public on `App\Orders\OrderPoints`:
  - `release(Order $order, string $reason): void`: the order's `held` holds → `releasing`, one try after the commit. `spent` holds are left alone, so it is safe on any order: a paid order gives its points back through E's `OrderVoided`/`OrderRefunded` (the CDP's `given_back`), never a release.
  - `spend(Order $order)` (from D2) takes `held`, `releasing`, `released` and `expired` holds, so a late payment lists them.
- Nothing alerts on a hold stuck `releasing`; it ends at `held_until` (at most 72 h).

### Tests

API, new `tests/Feature/PointsReleaseTest.php` (holds made directly as rows on a `placed` order, as no D path leaves one unpaid):

- a due `releasing` hold, the CDP answering 200 → `released`, `released_at`; 404 → `released`; `409 reservation_spent` → `spent` and an error logged;
- the CDP down: tried again after 1, 2, 5 minutes (`travel`), and once `held_until` has passed → `expired` with no call;
- the sweep: a `held` hold on an unpaid order past `held_until` → `expired`, no call; one on a paid order, or not yet due, untouched;
- `OrderPoints::release()` on an unpaid order: `releasing`, `DELETE` sent; on a paid order: nothing;
- `MarkOrderPaid` after a release: the hold → `spent`, listed on the event;
- `cdp:release-points` is scheduled every minute (as `CdpEventDeliveryTest::test_cdp_deliver_runs_every_minute`).

### Changelog

`docs/changelog/0024-points-release.md`; CHANGELOG entry "Points held on an order are released until the CDP takes it": the command, its schedule, the hooks.

## D4. Checkout offers the points, and the order sends the choice

### Behaviour

- **API:** `customers.redeem` = `tenantFor()` not null and `PointsTerms::for()` not null. A Business payload read costs one CDP read per Tenant per 5 minutes at most (2 s, failures cached 60 s), as the pop-up does.
- **Mini routes:** `POST {business}/{v}/checkout/quote` (`mini.checkout.quote`, mini `OrderController::quote`): passes `store`, `service_type`, `lines` to the API's quote with the session's Member Token (never the browser's), and answers the API's answer; the API down → `503 { message }`. `POST orders` also passes `points`.
- **Checkout** (`checkout.blade.php`), only while `REDEEM` and signed in; nothing changes for a guest or with `redeem` false:
  - on load, after sign-in on the page, and after an edit, it asks for the quote (`data-quote-url`), with the cart's lines, the store and the service type;
  - the switch row shows the quote: `offer` → "Use 2,400 Bees" / "RM24.00 off", switch on as last time (`genie_checkout_rewards`); `offer: null` → switch off and disabled, a note by `reason`: `not_enough_points` "Every 100 Bees take RM1.00 off. You have 40." (from `unit`), `order_too_small` "This order is too small to use Bees.", `whole_order_only` "Bees can only pay for a whole order for now."; `points: null` or the quote failing → no switch, the balance as today;
  - with the switch on, the summary shows the offer's charges, the "Bees discount" row and total; off, the quote's `totals`; until the quote answers, its own sum as today;
  - the hand-off's `summary` takes the quote's figures: `points_used`, `discount` (ringgit), `charges`, `total`, and `points_counter` (`offer.counter`);
  - a message left by a refused order (`genie_points_problem`) shows in the points note on load, once.
  - `redeemPlan()`, `POINTS_PER_UNIT` and the RM1.00 hold-back sum go: the API decides.
- **Payment page:** with `summary.points_used > 0` and `points_counter === false`, "Pay at counter" is off (`is-off`), with "Points can't be used when paying at the counter yet." in `pm-min`.
- **Placing** (`place-order-script`):
  - the order's ID is made when checkout hands the order over (`genie_checkout_order.order_id`), not at each try, so a retry is the same order;
  - `points: summary.points_used || null` is sent;
  - a points order waits for the API's answer (15 s): on `401 signed_out` and `409`/`503` with a `points_*` problem, nothing is confirmed: the `message` is kept in `genie_points_problem` and the customer goes back to checkout (the switch off for `points_off`). No answer at all: one retry with the same ID, then back to checkout with "We couldn't place your order. Please try again." An order without points is confirmed whatever the API says, as now.
- The confirm (nothing to pay) and order-confirmed pages are unchanged: they read the hand-off, which now holds the quote's figures.

### Tests

- API: `CustomerStandingTest::test_the_business_payload_says_whether_customers_are_on_the_cdp` fakes the programme: `redeem` true with `points_to_cash`, false with `null` or the CDP failing. `LinkBusinessTenantTest` (lines 41, 118) reads a linked Business's payload: fake the programme read there.
- Mini, new `tests/Feature/PointsAtCheckoutTest.php` (`fakeApi` as `CustomerSignInTest`):
  - the quote route forwards `store`, `service_type`, `lines` with `Bearer member-jwt`, nothing else (no `points`, no `token`); a guest's has no `Authorization`; the API down → 503;
  - `POST orders` forwards `points` and still never `discount` or `token`;
  - `customers.redeem: true` renders `data-redeem="1"` and `data-quote-url`; `false` neither changes today's page (`CustomerSignInTest` still passes).
- Manual (the JS; Done when): the cases in "Done when" below, at 390 px wide.

### Changelog

`docs/changelog/0025-points-at-checkout.md`; CHANGELOG entry "A signed-in mini program customer spends points as money off": `customers.redeem` from the Tenant's programme, the quote route and checkout's switch from it, `points` on the order, the counter turned off for a points order, the order ID kept across retries.

## How C and E plug in

- **C, a gateway:** `PaymentRules::paidOnPlacement()` answers false for online (the gateway pays later), `settlesOnline()` true where the business has a gateway, `holdUntil()` the gateway's settling time. Its callback calls `MarkOrderPaid::handle($order)` (lists the hold, records `OrderCompleted`), or on failure `OrderPoints::release($order, 'payment_failed')`. A retried payment on the same order keeps the hold; one past `held_until` needs a new hold for the same `order_id` (the CDP replaces it).
- **C, staff at the counter:** `settlesAtCounter()` true, `holdUntil(PayAtCounter)` up to 72 h; the staff action calls `MarkOrderPaid`. Checkout's counter rule then lifts by itself (`offer.counter`).
- **E:** cancelling an unpaid order calls `OrderPoints::release($order, 'cancelled')`; voiding or refunding a paid one sends `OrderVoided`/`OrderRefunded`, which gives the points back on the CDP. E never releases a `spent` hold (`release()` ignores them).

## Done when (the slice)

- D0 to D4 done; `php artisan test` passes in `apps/api` and `apps/mini` (but the mini's `ExampleTest`); the CDP's tests pass.
- Locally, the CDP running with Hungry House's points-to-cash on for the mini program, a Member with 2,400 points:
  - checkout offers "Use 2,400 points / RM24.00 off" on RM29.20 of food; on, the total is RM6.03; paying online on the dummy places it, and the CDP shows the order with 2,400 points spent and the earning on RM6.03;
  - a RM5.00 Kopi with points goes to "Review & confirm", is paid at RM0.00, and spends 500 points;
  - with points on, the payment page's "Pay at counter" is off;
  - with the CDP stopped, checkout shows the balance and no switch, and an order without points places.
- [`mp-user-flows.md`](./mp-user-flows.md) rows 8, 9 and 10 and the Order of work (D before C), and [`mp-cdp-deployment.md`](./mp-cdp-deployment.md): step 2 (the CDP with v0.23), step 3 (points-to-cash on for the mini program), step 4 (the migrations, `ORDERS_POINTS_HOLD_MINUTES`), "What the customer gets until a payment gateway exists" (production: points only when they pay the whole order), a check per path.
- On staging, after a deploy: the three paths above; a `points_holds` row `spent` and its order's `cdp_events` row `sent` with the reservation listed.

## Questions answered (the user, 2026-12-02)

1. **D0 approved:** the CDP answers its points-to-cash terms to the Mini Program (contract v0.23). No copy of the rate in genie-backoffice.
2. **Online only, until C:** pay at the counter takes no points (`points_not_at_counter`). In production without the dummy payment, points only when they pay the whole order (`points_whole_order_only`); on staging (`ORDERS_DUMMY_PAYMENT=true`) any online order.
3. **Where a discount sits on the bill (the user's rule, as ADR-041):** a discount voucher comes off **before tax**; a cash voucher pays **after tax**. Points as money off are a discount here (contract §3.2: "takes the `discount` off its bill before tax"), so service charge and SST are both worked out on the subtotal less the points. The mini program takes no vouchers (they are the app's), so no cash-voucher path is built; should one come, it pays after tax.

## Log

- 2026-12-02: planned. F1 is `00b22f3`.
- 2026-12-02: the user answered the open questions (above). D0 next.
- 2026-12-02: D0 committed as `e0af64df`: `GET /api/v1/consumer/loyalty/programme` for both consumer clients (`cache.headers:private;etag`, in the Points-to-cash group of the docs), answering POS's body plus top-level `points_to_cash` (`ProgrammeController`, `ProgrammeResource` spreading `LoyaltyProgrammeResource`); its null rule is a new `ProgrammeVersion::offersPointsToCashIn(LoyaltyChannel)` (`enabled && spendsIn`), while `PointsToCash::ensureOffered()` keeps its own checks for the error codes. Tests: new `tests/Feature/Consumer/ProgrammeTest.php` (8), `ContractTest`'s path list; the consumer OpenAPI file regenerated. Contract v0.23: the version line, §2's table, §3's flow, §3.2's "The terms". As planned, but the tests are in a new `ProgrammeTest.php` (PointsToCashTest's setUp earns and holds points the read doesn't need), and the fake mini program client (`infra/fake-pos/fake_mini_program.py`) was not changed (optional).
- 2026-12-02: D1 committed as `67b5bf1`: `POST /v1/businesses/{business}/orders/quote` (`OrderController::quote`, cart rules shared with `store()` as `CART_RULES`); `App\Cdp\PointsTerms` + `PointsToCashTerms` (top-level `points_to_cash`, 2 s, 300 s / 60 s cache, `CDP points terms unavailable`); `App\Orders\PaymentRules`; `OrderPricer::bill()` (`price()` unchanged); `App\Orders\OrderPoints::offer()`; config `orders.min_online_payment`, `orders.points_hold_minutes` (+ `.env.example`). `OrderController::paid()` moved to `PaymentRules::paidOnPlacement()` now. Tests: new `tests/Feature/PointsQuoteTest.php` (33 with data sets); `apps/api` 131 pass. Changelog entry + `docs/changelog/0022-points-quote.md`. Differs from the plan: `PaymentRules` has two methods more, `minOnlinePayment()` and `settles(int $total)` (the offer's "what may be left to pay" rule, so C changes only `PaymentRules`); when no unit count leaves a settleable total while something settles, the reason is `order_too_small` (the plan names a reason only for the whole-order-only case); `holdUntil()` caps at 72 h; the quote reads the standing with 2 s (`PointsTerms::TIMEOUT`), not `CDP_TIMEOUT`, and logs a non-404 failure. `apps/mini` untouched (D4).
- 2026-12-02: D2 committed as `db08293`: `POST …/orders` takes `points`; the CDP holds them before the order is stored (`OrderPoints::hold()` → `App\Orders\HeldPoints`, refusals as `App\Orders\PointsRefused` rendering `{ problem, message, …extra }` per the plan's table, the 503 logged with the CDP's code); the discount off the subtotal (`OrderPricer::bill()`); `PaymentRules::takesPoints()` refusals release the hold; `MarkOrderPaid::handle(Order, ?paidAt)` (spends the holds, records `OrderCompleted` listing `reservations`, in the placing transaction); lowercased order IDs; `abandon()` on a refusal, a failed transaction or a lost race (one `DELETE` try, `tryRelease()` public for D3); `release(Order, reason)` built for C/E (D3 tests it); `CdpClient::delete()`, `App\Cdp\PointsReservations`, `PointsHoldStatus`, `PointsHold`; migrations `2026_12_02_100000_add_points_to_orders_table`, `2026_12_02_110000_create_points_holds_table` (**run `php artisan migrate`**). Tests: new `tests/Feature/OrderPointsTest.php` (35 with data sets); `OrderReportTest` and `OrderPlacementTest` updated to the new answer (`points_discount`, `points`) and the client-total warning's `points_discount`; `apps/api` 166 pass. Changelog entry + `docs/changelog/0023-points-held-on-orders.md`. Differs from the plan: `points_holds.release_reason` (string 30, nullable: `refused`, `not_stored`, `lost_race`, later `payment_failed`, `cancelled`), so why a hold was given back is kept, not only logged; `hold()` answers a `HeldPoints` value object instead of an array, and `keep()`/`abandon()` take it; `MarkOrderPaid::handle()` finds the Tenant itself (`CdpClient::tenantFor`) rather than taking it, and spends and reports only on a business on the CDP; the transaction-failure test throws from an `Order::created` listener (`OrderEvents` is final, so not mockable); a `201` the API can't read answers `503` and is logged as an error (the hold lapses at `held_until`); the client-total warning compares with `total + points_discount`. Left for D3: `tryRelease()` does not yet expire a hold past `held_until`, and nothing retries `releasing` holds (`cdp:release-points`). `apps/mini` untouched (D4).
- 2026-12-02: D3 committed as `147c220`: `php artisan cdp:release-points` (`App\Console\Commands\ReleasePoints`), scheduled every minute beside `cdp:deliver` with `withoutOverlapping(10)` (no deploy change), runs the new `App\Cdp\PointsReleases::due()`: the sweep (`held` holds past `held_until` whose order is unpaid or missing → `expired`, no call), then each due `releasing` hold tried once (`release()`: past `held_until` → `expired` with no call; 200/404 → `released`; `409 reservation_spent` → `spent`, logged; else `releasing` with the backoff). The backoff is one shared helper, `App\Cdp\Backoff::after()`, replacing `EventDelivery::nextAttemptAt()` (`EventDelivery`, `OrderEvents`, `OrderPoints` call it). Tests: new `tests/Feature/PointsReleaseTest.php` (13 with data sets, every case the plan lists); `apps/api` 179 pass. Changelog entry + `docs/changelog/0024-points-release.md`. No migration, no env. Differs from the plan: D2's `OrderPoints::tryRelease()` moved to `PointsReleases::release()` (the one try sits with the loop that retries it, as `EventDelivery` has `send` and `due`; `OrderPoints` calls it for its first try after the commit); `release()` makes no call for a hold no longer `releasing` (a first try that runs after the order was paid); the command prints a fourth count, `n spent already` (a `409 reservation_spent`), as it is neither released nor expired. Left for later: nothing alerts on a hold stuck `releasing` (as planned; it ends at `held_until`). `apps/mini` untouched (D4).
- 2026-12-02: D4 committed as `fdc5cf7`: API `customers.redeem` = `PointsTerms::for()` not null (`BusinessController`); `CustomerStandingTest` fakes the programme (true with terms, false with `null`, the CDP failing, off the CDP; one read for two payloads), `LinkBusinessTenantTest` fakes it. Mini: `POST checkout/quote` (`mini.checkout.quote`, `OrderController::quote`, `GenieApi::quoteOrder()`; only `store`, `service_type`, `lines`, the session's token; API down → 503); `POST orders` passes `points`. Checkout asks the quote (on load, after sign-in on the page; edits reload), shows the offer ("Use 2,400 Bees" / "RM24.00 off", switch as last time) or the switch off with the `reason` note, no switch when `points: null` or the quote fails, the summary from the quote (offer's bill when on); the hand-off carries the quote's figures, `points_counter` and `order_id`; a refused order's message shows once. `redeemPlan()`/`POINTS_PER_UNIT` gone. Payment page turns off the non-online channels for a points order with `points_counter === false`. `place-order-script`: the hand-off's ID, `points`, a points order waits 15 s, refusals and no answer (after one retry, same ID) go back to checkout. The client-total check needed no change (the mini sends the quote's charges after points, so `client_total` = `total + points_discount`). Tests: new mini `PointsAtCheckoutTest.php`; `apps/api` 182 pass, `apps/mini` 40 pass (41 after the change below) + the known `ExampleTest` failure. JS checked with playwright-cli on rendered extracts at 390 px. Changelog entry + `docs/changelog/0025-points-at-checkout.md`. Differs from the plan: any other non-2xx answer to a points order also goes back to checkout (generic message) rather than confirming an order the API refused; "no answer" also counts the mini's own 503 without `problem` and 502/504; the `not_enough_points` note adds "from N" when `min_units` > 1; the OTP title is always "Verify your number" (the old "Claim your RMx discount" came from the browser's sum and never fired); the customer's switch choice is kept while there is no offer (it applies when one comes back). Left for later: the slice's docs (`mp-user-flows.md` rows 8-10, `mp-cdp-deployment.md`) and the manual run against a local CDP ("Done when"). After review (the coordinator): a points order with no answer twice is kept as pending (sessionStorage `genie_pending_order`, its ID and a signature of store, service type, points and lines, and its payment); checkout's next hand-off reuses its ID while the cart is unchanged, and placing keeps it while the payment is too, so an order the API stored after all is answered, not placed again; a new ID when anything changed; cleared once an order is confirmed or refused with a points problem. Mini `PointsAtCheckoutTest` 8; `apps/mini` 41 pass + `ExampleTest`.
- 2026-12-02: slice D built. `mp-user-flows.md` (rows 7 to 10, order of work) and `mp-cdp-deployment.md` (migrations, scheduler, check 11, what can go wrong) updated. Also `27b3348`: the test helper's JWKs pad coordinates to 32 bytes (a flaky test, 1 in 64).
