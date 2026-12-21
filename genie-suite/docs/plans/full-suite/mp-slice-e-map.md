# Slice E map: where the code is

The builder of [`mp-slice-e-voids-refunds.md`](./mp-slice-e-voids-refunds.md) starts here, not from exploring.

- genie-backoffice worktree: `/Users/bx.chiew/dev/work/genie-backoffice-mp-cdp` (paths below are relative to it unless marked **suite**).
- genie-suite worktree: `/Users/bx.chiew/dev/work/genie-suite-mp-cdp`; the CDP is `apps/cdp`.
- **Line numbers:**
  - genie-backoffice: the working copy on 2026-12-02, which is D2's commit `db08293` plus D3 uncommitted. D3 adds `App\Cdp\Backoff`, `App\Cdp\PointsReleases` and `ReleasePoints` (`cdp:release-points`), and replaces `EventDelivery::nextAttemptAt()` and its `BACKOFF` with `Backoff::after()` (used in `EventDelivery`, `OrderEvents`, `OrderPoints` and `PointsReleases`).
  - **suite:** at `e0af64df`.
  
  Re-check with `grep -n` before editing anything marked **D2/D3**.

## Recheck after D lands (D2/D3 change these)

| Where | What D did or is doing | What E needs from it |
|---|---|---|
| `apps/api/app/Orders/MarkOrderPaid.php` (D2, 50 lines) | `handle(Order $order, ?CarbonImmutable $paidAt = null): void`. Returns at 36-38 when `paid_at` is set; status paid 40; `tenantFor` 42; `OrderPoints::spend` 47; `OrderEvents::completed` 48 | E2: after 36-38, throw `OrderNotPayable` when `status !== OrderStatus::Placed` |
| `apps/api/app/Orders/OrderPoints.php` (D2) | `release(Order $order, string $reason): void` 190 (`held` → `releasing`, one try after the commit through `releaseAfterCommit()` 257; spent left alone), `spend()` 209, `reservationIds()` 222 | E2: called by the cancelled-orders step |
| `apps/api/app/Cdp/PointsReleases.php` (D3, in progress) | `due(): array` 35, `sweep(): int` 59, `release(PointsHold): PointsHoldStatus` 79 | E2: add `cancelled(): int`: for each order with `status = cancelled` and `held` holds, `OrderPoints::release($order, 'cancelled')`; the command calls it first |
| `apps/api/app/Console/Commands/ReleasePoints.php` (D3, in progress) | `cdp:release-points`; scheduled at `routes/console.php:18` | E2: call `cancelled()` before the sweep and the deliver, and print `n released for cancelled orders` |
| `apps/api/app/Cdp/OrderEvents.php` (D2) | `EVENT_NAMESPACE` 29; `completed()` 46-72 (`next_attempt_at` 57: D3 makes it `Backoff::after`); `completedSent()` 75-78; `completedEvent()` 89-138, `event_id` 107, `order_version` 1 at 115, `reservations` 104/136 | E2: 107 → `PosEvents::completedId($order->uuid)`; drop 29 |
| `apps/api/app/Cdp/EventDelivery.php` | With D3's change (uncommitted): `due(bool $rejected = false): array` 42-60; `send(Collection): array` 69-95; `results()` 102; `sent()` 118; `rejected()` 133; `later()` 153 (`Backoff::after` 163) | E2: `due()` in two passes, plus `waiting` |
| `apps/api/app/Models/Order.php` (D2) | fillable 21-24 (adds `points_used`, `points_discount`), casts 29-44, `pointsHolds()` 87 | E2/E3: fillable or `forceFill` for `cancelled_at`, `voided_at`, `closed_by`, `close_reason`, `refunded`. The portal writes those; the API only reads `status` |
| `apps/api/database/migrations/2026_12_02_100000_add_points_to_orders_table.php`, `2026_12_02_110000_create_points_holds_table.php` (D2) | `orders.points_used`, `points_discount`; `points_holds` (docblock lists `release_reason` `cancelled`) | E's migrations are dated after them: `2026_12_03_*` |
| `apps/api/tests/Feature/OrderPointsTest.php` (D2, 448 lines), `PointsReleaseTest.php` (D3) | Hold fakes; holds made as rows | E2 extends them (cancelled order; `OrderNotPayable`) |
| `docs/CHANGELOG.md`, `docs/changelog/` | 0023 (D2) taken; D3 = 0024, D4 = 0025 | E: **0026** (E1), **0027** (E2), **0028** (E3) |

## The CDP's answers (the truth where the contract differs)

### `POST /api/v1/consumer/events`

**suite** `apps/cdp/app/Customer/Consumer/Http/EventsController.php` → `app/Customer/Pos/AcceptPosEvents.php` (intake).

- **Headers and auth:** the API's `CdpClient::post($tenant, 'events', ['events' => [...]])`: service token, `Genie-Tenant-Id`, `Idempotency-Key`.
- **Batch:** 1-100 events.
- **Answer:** `202 { results: [{ index, event_id, status, code?, errors? }] }`.

| `status` | When | Our row |
|---|---|---|
| `accepted` | stored with its job (`ProcessPosEvent`) | `sent` |
| `duplicate` | its `event_id` stored before, or earlier in the batch | `sent` |
| `rejected` + `schema_invalid` (+ `errors` by JSON pointer) | the envelope or `data` fails its schema; for the mini program also `/data/pos_order_id` not a UUID (`Producer::dataErrors`) | `rejected` |
| `rejected` + `producer_mismatch` | `producer` is not `genie-mini-program` | `rejected` |
| `rejected` + `tenant_mismatch` | `tenant_id` is not the header's | `rejected` |
| `rejected` + `unsupported_event` | type or version not in `PosEventSchemas::SUPPORTED` (`OrderCompleted`, `OrderVoided`, `OrderRefunded`, all v1) | `rejected` |

**Processing, after `202`** (`app/Customer/Pos/ProcessPosEvent.php`, `ApplyPosEvent.php`). We never see this, as the CDP calls nothing back:

- `ProcessPosEvent`: `$tries = 5`, `backoff()` `[10, 60, 300, 900]` s, "about 20 minutes in all, for a void that arrives before its order".
  - A retryable `PosEventFailed` is tried again.
  - Any other, or the last try, marks the event `failed` with its code (`markFailed`), logged `A POS event failed.`.
  - The CDP's `pos-events:retry [--failure=order_not_found] [--tenant=]` queues failed events again.
- `ApplyPosEvent::orderVoided()` 124-138:
  - no order → `order_not_found` (retryable);
  - `order_version` ≤ the stored order's → superseded (no change, no error);
  - else `voided_at` = the event's `occurred_at`, then `settle()` and the rhythms.
- `ApplyPosEvent::orderRefunded()` 143-174:
  - no order → `order_not_found` (retryable);
  - `refunded = min(collected, refunded + refund_total)`;
  - a `PosOrderRefund` with `counted` = what fitted, and its lines;
  - the version is left alone (a refund never goes stale); then `settle()`.
- `lockOrder()` 377-386: an order of the other producer → `order_not_for_producer` (not retryable).
- `settle()` 179-187:
  - `PointsLedger::settleOrder` (`app/Customer/Loyalty/PointsLedger.php` 51+): a voided order has no earner; otherwise earns on `earnable` (`collected − refunded`) at the first rate;
  - `PointsLedger::settleSpends` 143-169: confirmed points reservations of the order give back `spent` on a void, `intdiv(spent × refunded, collected)` while `collected` > 0, else 0;
  - `settleVouchers`, `settleReferral`.
- CDP tests to read: `tests/Feature/Consumer/OrderEventsTest.php` (mini program voids and refunds, 25, 61, 69), `tests/Feature/Loyalty/GiveBackTest.php`, `tests/Feature/Pos/SupersededEventsTest.php` (47: "a void at the order's own version is superseded, and leaves the order completed").

### The two schemas (exact)

**suite** `apps/cdp/resources/contracts/genie-pos-cdp/events/`. Fields not listed are ignored.

- **Envelope** (`envelope.schema.json`): required `event_id` (uuid), `event_type` (1-50), `event_version` (int ≥ 1), `tenant_id` (string `^[1-9][0-9]{0,17}$`), `occurred_at` (date-time), `producer` (`genie-pos` | `genie-mini-program`), `data` (object).
- **`OrderVoided.v1.schema.json`**: `data` requires `pos_order_id` (string 1-100) and `order_version` (int ≥ 1).
- **`OrderRefunded.v1.schema.json`**: `data` requires
  - `pos_order_id`;
  - `order_version` (int ≥ 1; "the order's version after the refund");
  - `lines`: an array, which may be empty, of `{ line_id: string 1-100, qty: int ≥ 1, amount: int ≥ 0 }`;
  - `refund_total`: int ≥ 0, "this refund's amount, in sen".

### What E sends

```json
{ "event_id": "<uuid5(NS, '<uuid>|voided')>", "event_type": "OrderVoided", "event_version": 1,
  "tenant_id": "3", "occurred_at": "2026-12-02T06:05:00+00:00", "producer": "genie-mini-program",
  "data": { "pos_order_id": "<uuid>", "order_version": 2 } }

{ "event_id": "<uuid5(NS, '<uuid>|refunded|<refund uuid>')>", "event_type": "OrderRefunded", "event_version": 1,
  "tenant_id": "3", "occurred_at": "2026-12-02T06:10:00+00:00", "producer": "genie-mini-program",
  "data": { "pos_order_id": "<uuid>", "order_version": 2,
            "lines": [{ "line_id": "1", "qty": 1, "amount": 1450 }], "refund_total": 1450 } }
```

- `NS` = `7d1c2f0a-3a4e-5b7c-9d2e-0f6a8b1c3e5d` (`OrderEvents::EVENT_NAMESPACE`).
- `line_id` = the line's 1-based position among the order's lines by `order_lines.id`, as `OrderEvents::completedEvent()` numbers them (`(string) ($i + 1)` over `$order->lines`, which `Order::lines()` orders by `id`).
- `occurred_at`: `DateTimeInterface::format(DATE_ATOM)` (= Carbon's `toIso8601String()`).

## genie-backoffice: packages/genie-shared

- `composer.json` (24 lines): `require` has only `php`. Add `"ramsey/uuid": "^4.7"`, then `composer update genie/shared` in `apps/api`, `apps/portal`, `apps/mini` (each has a path repository `../../packages/genie-shared`; `apps/portal/composer.json` 87-92).
- `src/Enums/OrderStatus.php` (16 lines): `Placed`, `Paid`.
  - E1: `label()` (Placed, Paid).
  - E2: `Cancelled`, `Voided`, and the docblock 7-11 (it says "Completed, cancelled and refunded come with …": rewrite it).
  - E3: `Refunded`.
- New `src/Enums/CdpEventStatus.php` (E1): moved from `apps/api/app/Cdp/EventStatus.php` (18 lines; cases `Pending`, `Sent`, `Rejected` with their docblocks).
- New `src/Cdp/PosEvents.php` (E2, E3): `NAMESPACE`, `PRODUCER`, `completedId()`, `voidedId()`, `refundedId()`, `voided()`, `refunded()`. Signatures are in the plan. Use `Ramsey\Uuid\Uuid::uuid5(self::NAMESPACE, …)->toString()`, as `OrderEvents` does.
- Patterns: `src/Enums/ServiceType.php` and `PaymentChannel.php` (`label()` at 30). `src/ValueObjects/Money.php` (`format()` gives `MYR 12.50`; the portal shows `RM`: format in the view).

## genie-backoffice: apps/api (E1, E2 only)

- **`EventStatus` → `CdpEventStatus` (E1):**
  - imports in `app/Cdp/EventDelivery.php`, `app/Cdp/OrderEvents.php`, `app/Models/CdpEvent.php` (7, cast 25);
  - `tests/Feature/CdpEventDeliveryTest.php` (7, and 126-240);
  - D3's `PointsReleases`, if it uses it;
  - `grep -rn EventStatus apps/api` (but `PointsHoldStatus`).
  
  Delete `app/Cdp/EventStatus.php`.
- **`app/Cdp/EventDelivery.php`, `due()` (E2):**
  - pass 1: `where('event_type', 'OrderCompleted')` plus the current pending/rejected condition;
  - pass 2: `where('event_type', '!=', 'OrderCompleted')` plus the same condition, plus `whereExists(fn ($q) => $q->from('cdp_events as c')->whereColumn('c.order_id', 'cdp_events.order_id')->where('c.event_type', 'OrderCompleted')->where('c.status', CdpEventStatus::Sent))`;
  - `waiting` = due rows of pass 2's condition without the `whereExists` minus those sent (or a `count()` with `whereNotExists`).
  
  Return `['sent', 'rejected', 'pending', 'waiting']`. The docblock 13-26 gains the rule.
- **`app/Console/Commands/DeliverCdpEvents.php`** (32 lines): `handle()` 22-31 prints `n sent, n rejected, n still pending` → add `, n waiting for their order's completion` when > 0.
- **`app/Orders/MarkOrderPaid.php`** (E2): see the D table. New `app/Orders/OrderNotPayable.php` (a `RuntimeException`, as `PointsRefused` is an exception class in `app/Orders`).
- **`app/Cdp/OrderEvents.php`** (E2): see the D table.
- **D3's `PointsReleases` / `ReleasePoints`** (E2): see the D table.
- **Migrations** (copy the docblock style of `database/migrations/2026_12_01_100000_create_orders_table.php`; the `orders` columns are at 24-45):
  - E1 `2026_12_03_100000_add_placed_at_index_to_orders_table.php`: `$table->index(['business_id', 'placed_at']);`
  - E2 `2026_12_03_110000_add_cancel_and_void_to_orders_table.php`: `timestamp('cancelled_at')->nullable()->after('paid_at')`, `timestamp('voided_at')->nullable()->after('cancelled_at')`, `foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete()`, `string('close_reason', 255)->nullable()`.
  - E3 `2026_12_03_120000_create_order_refunds_tables.php`: `orders.refunded` (`unsignedBigInteger()->default(0)->after('total')`), then `order_refunds` and `order_refund_lines` as in the plan. Copy `2026_12_01_100100_create_order_lines_table.php` (FK cascade, soft deletes).
  - All three must run on SQLite (the API's and the portal's tests): no MySQL-only column types.
- **Schedule:** `routes/console.php` 14 (`cdp:deliver`) and 18 (`cdp:release-points`, D3). No change.

### API tests

- `tests/Feature/CdpEventDeliveryTest.php` (≈270 lines), the setUp to copy for the new `CdpFollowUpDeliveryTest.php`:
  - setUp 50-75: Businesses `hungry-house` (Tenant 3) and `other-house` (7), store `OUT-1`, `menu()`, and `Http::fake` for the token, jwks and `…/consumer/events`;
  - `events(Request)` 77-99: `$this->cdp` `'up'`/`'down'`/`'broken'`/a status, and `$this->results[pos_order_id]` → `accepted`/`rejected`/`duplicate`;
  - `place()` 101-108, `row()` 110-114, `sentEventIds()` 116-119;
  - backoff test 165; rejected/`--all` 185; batches 214; schedule test 264.
  
  In the new test, place an order (its completion row), then write a void or refund row as the portal does: `CdpEvent::query()->create([... 'payload' => PosEvents::voided('3', $uuid, 2, now()), 'status' => CdpEventStatus::Pending, 'attempts' => 0, 'next_attempt_at' => now()])`.
- `tests/Unit/` has only `ExampleTest.php`. Add `PosEventsTest.php` (extends `PHPUnit\Framework\TestCase` or `Tests\TestCase`).
  - Pin `completedId('5f0e6a7b-8c9d-4e1f-a2b3-c4d5e6f7a8b9')` against the value `Uuid::uuid5('7d1c2f0a-3a4e-5b7c-9d2e-0f6a8b1c3e5d', '5f0e6a7b-…|completed')` gives. Compute it once, and write the literal.
- `tests/Feature/Concerns/SeedsMenus.php`:
  - `store()` 27-33: tier 1, SST 6, service 10;
  - `menu()` 44-72: Nasi Lemak 12.50, Teh Tarik 4.20, Air Kosong 0, Kopi 5.00 (options), Roti Bakar (tier 2).
- D2's `tests/Feature/OrderPointsTest.php` and D3's `PointsReleaseTest.php`: extend as in the plan, E2.

## genie-backoffice: apps/portal

### Structure (copy these)

- **Routes,** `routes/web.php` (138 lines):
  - imports 5-21 (add `OrderController`);
  - the header comment 26-33 says the portal never calls the API;
  - the authenticated group `Route::middleware(['auth', ShareCurrentBusiness::class])` 50-138;
  - stores 94-106 (literal paths before `{store}`; `whereNumber` used for settings stores at 69-72).
  
  Add the orders routes after the stores block (after 106):

  ```php
  // Orders (scoped to the current business): the list, an order, and staff's actions on it.
  Route::get('orders', [OrderController::class, 'index'])->name('portal.orders.index');
  Route::get('orders/{number}', [OrderController::class, 'show'])->whereNumber('number')->name('portal.orders.show');
  Route::post('orders/{number}/cancel', [OrderController::class, 'cancel'])->whereNumber('number')->name('portal.orders.cancel');      // E2
  Route::post('orders/{number}/void', [OrderController::class, 'void'])->whereNumber('number')->name('portal.orders.void');          // E2
  Route::post('orders/{number}/refunds', [OrderController::class, 'refund'])->whereNumber('number')->name('portal.orders.refunds.store'); // E3
  ```

- **The current business:**
  - `app/Http/Middleware/ShareCurrentBusiness.php` (whole file, 47 lines) sets `$request->attributes->get('current_business')` and shares `currentBusiness`, `ownerBusinesses` with views;
  - every controller has the same private helper: `PaymentGatewayController::current()` 31-38, `StoreController::business()` 25-32 (`abort_if($business === null, 404, 'No business selected. Create one first.')`);
  - an order is looked up as `$business->orders()->where('number', $number)->firstOrFail()` (another business's → 404).
- **Auth / roles:**
  - `app/Models/User.php` (43 lines): `businesses()` by `owner_id`, no roles;
  - `Auth::user()` is the actor (`closed_by`, `refunded_by`);
  - login `app/Http/Controllers/Auth/LoginController.php`.
- **Layout and nav:** `resources/views/layouts/app.blade.php` (180 lines).
  - The nav array is at 52-58. Add after the Stores line (54): `['label' => 'Orders', 'route' => 'portal.orders.index', 'active' => request()->routeIs('portal.orders.*'), 'icon' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2M9 12h6M9 16h4']`.
  - `@section('title')`, `@section('heading')`.
  - The `session('status')` flash is drawn at 168-172, so views must not draw it again (stores/index does: don't copy that part).
- **A list page to copy:** `resources/views/stores/index.blade.php` (116 lines): the header row 7-42, the error block 44-58, the table card 66-115 (`rounded-2xl border … bg-white shadow-sm`, `thead` `bg-slate-50 text-xs uppercase`, badges `rounded-full bg-green-50 … text-green-700`), and the empty state 100-111. Its Tailwind classes are already compiled (the layout and stores use them). **New Tailwind classes need `npm run build`**, so new looks go in `orders/_styles.blade.php`.
- **Cards and self-contained styles to copy:**
  - `resources/views/settings/payment-gateway/_styles.blade.php` (74 lines; `.pg`, `.pg-card`, `.pg-card-h`, `.pg-badge.ok/.warn/.muted`, `.pg-table`, `.pg-btn`, `.pg-link`, `.pg-alert.err`);
  - `index.blade.php` (97 lines): a card with a form, `@csrf`, `@method`, the errors block 23-25, a table in a card 52-92.
  
  Name ours `.od-*`, add `.od-badge.info` (blue) and `.od-badge.bad` (red), and a `.od-btn.danger`.
- **A controller with forms:** `app/Http/Controllers/PaymentGatewayController.php` (242 lines): `index()` 45-76 builds view data; `update()` 78-90 redirects with `->with('status', '…')`; validation through `$request->validate` (120). Keep ours thin: validate, call the action, redirect.
- **Money:** the business's currency symbol as `resources/views/settings/rewards.blade.php` 8 maps it (`['MYR' => 'RM', …]`), then `number_format($sen / 100, 2)`. A Blade `@php` helper in `orders/_styles` or a tiny `App\Support\Sen::format(int, string)`. Pick one, and use it everywhere.
- **Enums for labels:** `Genie\Shared\Enums\PaymentChannel::tryFrom($o->payment_channel)?->label()`, `ServiceType::tryFrom($o->service_type)?->label()`.

### Models (new, E1-E3)

Copy the style of `app/Models/Store.php` (88 lines: `#[Fillable]`, `SoftDeletes`, `casts()`, typed relations) and `Business.php` (111 lines; add `orders(): HasMany` after `menus()` 107-110).

| Model | Table | Notes |
|---|---|---|
| `Order` | `orders` | Columns: the API's `create_orders_table` (24-45), D2's `points_used`, `points_discount`, E2's `cancelled_at`, `voided_at`, `closed_by`, `close_reason`, E3's `refunded`. `status` → `OrderStatus`; money int; dates `immutable_datetime`. `store()` `withTrashed`, `lines()` `orderBy('id')`, `cdpEvents()` `orderBy('id')`, `closedBy()` (E2), `refunds()` (E3). `canCancel()`, `canVoid()`, `canRefund()`, `left(): int` (`total − refunded`). `TIMEZONE`. Not fillable from requests: the actions use `forceFill` |
| `OrderLine` | `order_lines` | `options` array; `qty`, `unit_price`, `net` int; `refundLines()` (E3) |
| `CdpEvent` | `cdp_events` | No soft deletes. `payload`, `last_error` arrays; `status` → `CdpEventStatus`; `next_attempt_at`, `sent_at` dates |
| `OrderRefund` (E3) | `order_refunds` | `lines()`, `refundedBy()` |
| `OrderRefundLine` (E3) | `order_refund_lines` | `orderLine()` |

### Actions (new, `app/Orders/`, E2-E3)

`CancelOrder`, `VoidOrder`, `RefundOrder`, `RefundShares`, `FollowUpEvents`, and the exceptions `OrderChanged` (carries the order's status now) and `RefundRecorded`.

- **The pattern:** `DB::transaction(function () { $order = Order::query()->whereKey($id)->lockForUpdate()->firstOrFail(); /* check state */ … })`.
- **`FollowUpEvents::record(Order $order, array $payload): ?CdpEvent`:**
  - finds `$order->cdpEvents()->where('event_type', 'OrderCompleted')->first()`; when there is none, writes nothing and returns null;
  - otherwise `CdpEvent::query()->create(['event_id' => $payload['event_id'], 'order_id' => $order->id, 'tenant_id' => $completion->tenant_id, 'event_type' => $payload['event_type'], 'payload' => $payload, 'status' => CdpEventStatus::Pending, 'attempts' => 0, 'next_attempt_at' => now()])`;
  - the payload's `tenant_id` is the completion's too: build the payload after reading it.

### Tests (none exist yet but `ExampleTest`)

- `phpunit.xml` 25-27: SQLite `:memory:`, `CACHE_STORE=array`, `SESSION_DRIVER=array`. `tests/TestCase.php` is empty. `database/factories/UserFactory.php` exists (`User::factory()`). There are no portal migrations (`database/migrations/README.md`).
- **New `tests/Concerns/UsesApiSchema.php`:**

  ```php
  trait UsesApiSchema
  {
      use RefreshDatabase;

      /** The API owns the schema (CONVENTIONS: one migration owner): run its migrations here. */
      protected function migrateFreshUsing(): array
      {
          return parent::migrateFreshUsing() + [
              '--path' => realpath(base_path('../api/database/migrations')),
              '--realpath' => true,
          ];
      }

      protected function setUpUsesApiSchema(): void   // or call it from setUp()
      {
          $this->withoutVite();
      }
  }
  ```

  `migrateFreshUsing()` comes from Laravel's `CanConfigureMigrationCommands`, used by `RefreshDatabase`. If the `parent::` call doesn't resolve in a trait, copy its three keys (`--drop-views`, `--drop-types`, `--seed`). Check that `php artisan test` in `apps/portal` builds the whole schema (the API's tests prove the migrations run on SQLite).
- **New `tests/Concerns/MakesOrders.php`:**
  - `owner(): User`;
  - `business(User $owner, array $attrs = []): Business` (`forceCreate`, `tenant_id` 3, `currency` MYR);
  - `store(Business, string $code)`;
  - `items(Business): array` (Menu → MenuCategory → MenuItem through the portal's own models `App\Models\Menu`, `MenuCategory`, `MenuItem`; the FKs need them);
  - `order(Business $b, Store $s, array $lines, array $attrs = []): Order` (computes subtotal, 10 % service and 6 % SST as `OrderPricer::bill` does, `status` paid, `paid_at`, `uuid` lowercase, `number` the next);
  - `completion(Order $o, CdpEventStatus $status = Sent): CdpEvent` (a row like the API's: `event_id` `PosEvents::completedId`, `tenant_id` '3', `event_type` `OrderCompleted`, a minimal payload).
  
  Sign in with `$this->actingAs($owner)`; the middleware picks the owner's first business.
- **Test files:** `tests/Feature/OrdersPageTest.php` (E1), `OrderCancelVoidTest.php` (E2), `OrderRefundTest.php` (E3).
- **Worked figures** (2 × Nasi Lemak 1250 + Teh Tarik 420, service 10 %, SST 6 %):

| Order | subtotal | points | service | SST | total | 1 Nasi Lemak | 2 Nasi Lemak | Teh Tarik |
|---|---|---|---|---|---|---|---|---|
| no points | 2920 | — | 292 | 175 | 3387 | 1450 | 2900 | 487 |
| 2,400 points (−2400) | 2920 | 2400 | 52 | 31 | 603 | 258 | 516 | 87 |

The shares add up to the total in both rows (2900 + 487 = 3387; 516 + 87 = 603). After RM5.00 by amount, "everything left" is 2887. The CDP gives back `intdiv(2400 × 258, 603)` = 1,026 points for one Nasi Lemak of the points order.

## Docs to update at the end (the coordinator)

- genie-backoffice `docs/CHANGELOG.md` (newest on top under `[Unreleased]`) and `docs/changelog/0026-portal-orders.md`, `0027-order-cancel-void.md`, `0028-order-refunds.md` (style: `0018-cdp-event-queue.md`, `0019-business-tenant-link.md`: Goal, Upgrading, Tables, …).
- genie-backoffice `packages/genie-shared/README.md`, if it lists the package's contents.
- genie-suite `docs/plans/full-suite/mp-user-flows.md`: row 13 and the Order of work (E waits on D).
- genie-suite `docs/plans/full-suite/mp-cdp-deployment.md`: step 4's migrations, checks, "What the customer gets", "Not built yet".
