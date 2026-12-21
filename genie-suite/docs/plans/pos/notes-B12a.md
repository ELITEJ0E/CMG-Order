# Notes: B12a, the Queue, kitchen rounds and 86

Slice map: `docs/plans/pos/slice-B12.md`, Part A. Everything is under `apps/pos`.

## State at handoff

- Built and green, not staged or committed.
- `composer test`: 1459 tests, 1458 passed, 1 skipped, 94234 assertions. The baseline before B12a was 1428 tests, 1427 passed.
- `vendor/bin/pint --test` passes.
- `php artisan scramble:export` updated `resources/contracts/terminal/openapi.json`. It now has the PUT, the snapshot description and the end-of-day checks.
- `php artisan scramble:export --api=admin` left the admin document unchanged.
- **Migration 000013 has not been run on the dev `genie_pos`.** The coordinator runs it after telling the user.
- **ADR-050 still needs its line.** I did not touch the ADR. Add this under "Kitchen rounds only append" (around line 81): "a round's kitchen status moves forward only, a stale move is accepted unchanged, the one way back is `RoundUncollected` (B12a)."
- Commit message from the map: `feat(pos): B12a, the Queue, kitchen rounds and 86`.

## Decisions (where I departed from the map or filled a gap)

1. **The case "a served line is voided too" (rounds.json) now has its round at `ready`, not `new`.** The round is set to `status_at` 10:55Z, in the state and in the expected. Its lines are `served`, and under B12a only Ready or Collected serves lines. Widening that round to `new` would describe a state the rules can't produce. Every other widened round is `new` with `status_at` = `sent_at`, as the map says.
2. **The `changes` feed's stored order documents are widened too**, not only `orders.document`. A device reading an old feed page would otherwise get rounds without `status`. Both widenings are limited to `document->'rounds' IS NOT NULL`, which means B9 and later documents.
   - `?` can't be used in `DB::statement`: PDO treats it as a placeholder.
3. **`item_availability.changed_by` has a foreign key** `(tenant_id, changed_by)` → `staff(tenant_id, id)`.
   - `ItemAvailability::set()` writes `changed_by` on every row it changes.
   - The admin API's PATCH calls `set()` with no staff, so a Back Office write resets the column to null. The column always says who made the current value; null means the Back Office.
4. **`staff_not_found` is an `ApiProblem(422, 'staff_not_found')`**, which is the code the map names.
   - B11's `MembersController::store` runs the same check (active, at the device's outlet), but it throws a `ValidationException` on `staff_id`, which gives `validation_failed`.
   - I kept the map's own code so the app can tell this case apart from a bad body. The two endpoints now differ; align them later if wanted.
5. **At least one channel:** each channel's rule is `['required_without_all:<the other three>', 'boolean:strict']`.
   - I first wrote `sometimes|boolean:strict|required_without_all`, but `sometimes` skips the rule when the key is absent, so an empty body passed.
   - `boolean:strict` refuses `"no"`, `0` and `1`. Only JSON `true` and `false` are accepted.
6. **A stale or unchanged kitchen move still bumps `revision` and `changed_at`.** This is how `apply()` treats every accepted command (B9's same-table `OrderMoved` does the same). The round itself is unchanged, and the cases expect exactly that.
7. **Kitchen moves on a held order are allowed.** Held is not closed: `kitchen()` refuses only Cancelled, Voided and Merged.
8. **`KitchenStatus` has `isServed()`** (rank ≥ Ready) alongside `rank()` and `isAfter()`. The reducer and `RoundUncollected` use it.
9. **`RoundUncollected` on a round at `new` or `preparing`** throws `IllegalTransition::between($round->status, KitchenStatus::Ready)`, which gives the existing `illegal_transition` code.
10. **`KitchenStatus` is not added to `rules/transitions.json`.** The kitchen's rule is "forward by rank". It is not a transition table, and the cases cover it.
11. **Kitchen moves on a completed order queue nothing for the CDP.** `PosEvents` keys on charged and refund state only. KitchenTest covers this: the outbox row count is unchanged.
12. **`TableTest` "a table is seated … leaves the floor" changed.** After payment, the order now stays in the snapshot because its round is `new`. The test now collects the round and then checks the order has left the snapshot.

## Signatures

- `App\Domain\Kitchen\KitchenStatus` (string enum: `new`, `preparing`, `ready`, `collected`): `rank(): int`, `isAfter(self): bool`, `isServed(): bool`.
- `App\Domain\Order\Round::__construct(string $id, DateTimeImmutable $sentAt, string $sentBy, string $deviceId, KitchenStatus $status, DateTimeImmutable $statusAt)` and `with(KitchenStatus, DateTimeImmutable): self` (Round.php:18, :28).
- `OrderLine::served(): self` (OrderLine.php:96).
- `Order::inKitchen(): bool` (Order.php:131): false when the order is cancelled, voided or merged; otherwise true when any round is not collected.
- Commands:
  - `App\Domain\Order\Commands\RoundStatusSet(orderId, roundId, KitchenStatus $status)`, with `STATUSES = ['preparing','ready','collected']`.
  - `RoundUncollected(orderId, roundId)`.
  - Both are in `CommandTypes` after `MemberUnlinked`.
- `RejectionCode::RoundNotFound = 'round_not_found'` (RejectionCode.php:89, message at :139).
- `OrderReducer`:
  - the `apply()` match arm (:139);
  - `kitchen()` (:570);
  - `replaceRound()` (:605);
  - `sendRound()` (:1227), with no `atTable()` and the round built `New` at `occurredAt`;
  - `atTable()` (:1314) is kept for the other table commands.
- `EndOfDay::checks(array $openOrders, array $inKitchen, array $openDrawers, array $clockedIn, array $pickups)` (EndOfDay.php:43).
  - `KITCHEN_CLEARED` is the second check.
  - Its items are `{order_id, display_number, round_id, status}` and its `total` is null.
  - `EndOfDayChecks` builds `$inKitchen` at :41.
- `ItemAvailability::set(Outlet, Item, array $channels, ?string $staffId = null)` (ItemAvailability.php:53).
- `App\Http\Terminal\AvailabilityController::update(Request, CurrentDevice, Item, CatalogRevision, TerminalCatalog)`:
  - writes `DB::transaction` → `CatalogRevision::batch` → `ItemAvailability::set`;
  - answers `{item_id, pos, kiosk, mini_program, mobile_app, catalog_version}`.
- Route: `PUT /api/terminal/v1/availability/{item}`, named `terminal.availability.update` (routes/terminal.php:58).
- `OrderStore` writes `in_kitchen` (:72). `ChangeFeed::snapshot()` takes orders that are open or held, or have `in_kitchen` (:105).
- Pest helpers in `tests/Pest.php`: `roundSent(int $sequence, string $orderId, array $lineIds, ?string $roundId = null)` and `roundStatusSet(int $sequence, string $orderId, string $roundId, string $status)`.

## Migration 2026_12_10_000013_create_kitchen_status

- **`orders.in_kitchen`:** boolean, default false, with a partial index `orders_in_kitchen_index ON orders (outlet_id) WHERE in_kitchen`.
- **`item_availability.changed_by`:** uuid, nullable, with the foreign key to staff.
- **Stored documents** (`orders.document`, and `changes.document` for orders):
  - every round gains `status: "collected"` and `status_at` = its `sent_at`;
  - every line still `sent` becomes `served`;
  - `order_lines` rows still `sent` become `served`.
- **`down()`:**
  - removes both round keys from both tables;
  - drops the foreign key, `changed_by`, the index and `in_kitchen`;
  - leaves served lines served.
- SchemaTest covers down and up.

## Every contract, case and schema change (the Dart package reads these in place)

- New `resources/contracts/sync/commands/RoundStatusSet.schema.json`:
  - `order_id` and `round_id` (uuid7);
  - `status`, an enum of `preparing`, `ready`, `collected`.
- New `RoundUncollected.schema.json`: `order_id` and `round_id`.
- `RoundSent.schema.json`: description only (a takeaway may send a round).
- `order.schema.json`:
  - the round item requires `status` (an enum of `new`, `preparing`, `ready`, `collected`) and `status_at` (utc);
  - the descriptions of `rounds` and of the line's `status` changed.
- `reports/z-report.schema.json`: the checks' `code` enum gains `kitchen_cleared`. `reports/README.md` has its row.
- `sync/README.md`:
  - the `RoundSent` row is rewritten, and `RoundStatusSet` and `RoundUncollected` have new rows;
  - a new section, "The kitchen";
  - `order_closed`'s exceptions now include kitchen moves on a sold order;
  - `illegal_transition` now mentions `RoundUncollected`;
  - `order_not_dine_in` no longer lists `RoundSent`;
  - new rows for `round_not_found` and for `cases/kitchen.json`.
- New `sync/cases/kitchen.json` holds the map's 15 cases, and is added to `SyncCases::FILES` after `split`.
- **Widened rounds** gain `status: "new"` and `status_at` = `sent_at`, inserted after `device_id`:

  | File | Rounds widened |
  |---|---|
  | merge.json | 41 |
  | rounds.json | 57 |
  | split.json | 167 |
  | tables.json | 20 |
  | `receipts/cases/receipts.json` | 10 |
  | `tests/Unit/Domain/Cdp/cases.json` | 2 |

  - `tests/Unit/Domain/Cdp/cases.json` is PHP-side only.
  - The formatting stayed byte-identical: `json.dumps(indent=4, ensure_ascii=False)` plus a trailing newline. The scripts are in the scratchpad (b12a/widen.py, rounds_edit.py, kitchen.py).
- **rounds.json changes:**
  - The description starts with "Kitchen rounds, a table's and a takeaway's".
  - "a takeaway order sends no round" is renamed "a takeaway's round: its lines sent, the round new on the Queue (B12a)". It is now accepted: lines sent with round e001, round `new` at 10:35Z, revision 3.
  - In "a served line is voided too", the round is now `ready` (Decision 1).

## For later slices

- **Dart `pos_rules` (after B12a):**
  - `Round` gains `status` and `statusAt`, read and written in the order document.
  - Apply `RoundStatusSet`: forward by rank, a stale move is unchanged, reaching Ready or Collected from new or preparing serves the round's `sent` lines.
  - Apply `RoundUncollected`: collected → ready; ready is unchanged; new or preparing gives `illegal_transition`.
  - Kitchen moves are allowed on open, held and sold orders, and refused with `order_closed` on cancelled, voided and merged orders.
  - An unknown round is `round_not_found`.
  - The order's revision is bumped even when the move is unchanged.
  - `RoundSent` is allowed on a takeaway (drop the dine-in check).
  - `OrderLine.served()`.
  - Add the rejection code `round_not_found`.
  - Add `cases/kitchen.json` to the Dart case runner.
  - Re-read every widened case file (merge, rounds, split, tables, receipts).
  - rounds.json's renamed takeaway case and the served-line round now at `ready`.
  - The z-report schema's `kitchen_cleared`.
- **T4:** the snapshot also holds completed or held orders with `in_kitchen` rounds. Keep them locally until the round is collected.
- **T6:** a takeaway's Pay sends `PaymentTaken`, `RoundSent` (all lines) and `OrderCompleted` in one batch. KitchenTest's `paidTakeaway()` is the reference sequence.
- **T7:** the end-of-day screen shows `kitchen_cleared` as the second check. It blocks; a manager can close with a reason. Its items are `{order_id, display_number, round_id, status}`.
- **T12:** print each round by its items' catalogue `station`. The server keeps no station table.
- **T15:**
  - Build the Queue from local orders' rounds that are not collected.
  - Start, Ready and Collected are `RoundStatusSet`; the Undo is `RoundUncollected`.
  - The a01 KPI is the count of rounds not collected.
  - The 86 screen (f14) calls `PUT /availability/{item}` with `staff_id` and the changed channels (Mark sold out sends all four as false). It is disabled offline. Re-read the catalogue on `feed.advanced`.
- **B15:** training orders' rounds stay off the real outlet's Queue.
- **B12b:** `KitchenStatus` lives in `App\Domain\Kitchen` for channel orders and QR rounds (b18 "Preparing" / "Served").
