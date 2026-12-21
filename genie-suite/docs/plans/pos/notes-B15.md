# Notes: slice B15 (training mode)

*The worker's notes. After a compaction, read these and slice-B15.md before any code.*

## State

- **Done, handed back.** Nothing staged or committed. Migration 000015 not run on the dev database `genie_pos`.
- `composer test` in apps/pos: 1600 tests, 1599 passed, 1 skipped (baseline before B15: 1516 tests, 1515 passed, 1 skipped). `vendor/bin/pint --test` clean.
- Scramble exports run: terminal and admin changed, pipeline unchanged. ContractTest passes on them. The export warns that `training_sessions` / `training_orders` are missing from the dev database (not migrated, on purpose); the output does not depend on them (ContractTest generates on the migrated test database and matches).
- Commit message for the coordinator: `feat(pos): B15, training mode`.

## Decisions (where the map and the code differ, or the map left it open)

- Built the defaults: `TrainingOrder::KEEP_DAYS = 30`; no kitchen printing (nothing changes in the backend).
- **`approved_by`** is the approver only when the approval is for `start_training_mode` (`approval?->permission === StartTrainingMode`). The map says `approval?->staffId`. An approval for another permission approves nothing: the start is flagged `approval_missing` and `approved_by` stays null.
- **Training document times** go through `App\Domain\Sync\Time::format/nullable/parse`, not `OrderDocument::time()`. The output is the same; `Time` is what the clock and drawer documents use.
- **`CaseContext::tableTaken` and `receiptTokenTaken`** skip context orders whose `training_session_id` is set. This matches the server, whose `DatabaseContext` reads `orders` only. `orderNumbered($training)` checks only orders of the same mode (`training_session_id` null or not).
- **`OrderReducer::tableFlags`** keeps its signature. The callers in `open()`, `seat()` and `move()` skip it for a training order, and `open()` still looks the table up (`table_not_found`).
- **`OrderReducer::refund()`** takes `Order $order` as its new first parameter, so it can skip the drawer and the day for a training order. A private `dayClosed(Order, …)` wraps `StaffChecks::dayClosed` and answers `[]` for a training order. It replaces the direct calls in cancel, void, takePayment, complete and refund.
- **`OrderReducer::assertMode(Order, OrderContext)`** runs in `apply()` right after the not-found check, and on both orders in `merge()`. Another device's training order is `order_not_found`; an order whose `trainingSessionId` is not the terminal's is `training_mode`. Then member commands and email or QR `ReceiptRequested` on a training order are `training_mode`. `members_not_offered` still comes first (it is checked before the order).
- **The pipeline cursor** keeps its B13a behaviour: an empty page keeps the cursor. "The cursor walks past their change numbers" means the next served order's change takes the cursor past every training change. `PipelineReadTest` checks that, and that the page answered between holds nothing.
- **Admin read:** the queries live in `App\Training\TrainingSessions`, beside `App\Orders\OrderHistory`, and the controller stays thin. Each list item is the session document plus `device` {id, name, revoked}, `counter` {id, number, name}, `started_by_name` / `approved_by_name` / `ended_by_name` (the full name), `orders`, `sold` {count, total} (completed, partially refunded or refunded) and `open_orders` (open or held). The show answers `{training_session, orders}` with documents in opening order. Invalid cursor: 422 `invalid_cursor`.
- **Migration down** deletes the feed's training changes (`visible_to_device_id` not null) before dropping the column. This leaves gaps in `changes`, so a device whose cursor is behind them takes a snapshot again. That is acceptable for a rollback.
- **`RefuseInTraining`** is route middleware after the `device` group, so it answers 409 before any validation. On the member routes, `RequireCdp` (group) answers first.

## Signatures and places

- `App\Domain\Training\TrainingSession` (readonly; `isOpen()`, `with()`), `TrainingDocument::toArray/fromArray`, `Commands\TrainingCommand` (`trainingSessionId()`), `Commands\TrainingStarted`, `Commands\TrainingEnded`. `TrainingReducer::apply(?TrainingSession, CommandEnvelope, TrainingCommand, OutletContext): TrainingSession`.
- `Terminal::$trainingSessionId` (last ctor arg, default null). `RejectionCode::{TrainingSessionExists, TrainingInProgress, TrainingSessionNotFound, TrainingMode}`.
- `Order::$trainingSessionId` (after `member`), `Order::isTraining()`. `OrderDocument` writes and reads `training_session_id` after `member`. `OrderOpened::$trainingSessionId` (last ctor arg). `OrderNumber::training($prefix, $counterNumber, $number)`. `OrderContext::orderNumbered(…, bool $training = false)`.
- `DrawerReducer::apply` and `BusinessDayReducer::open` refuse `training_mode` right after `StaffChecks::actor`.
- `ReceiptDocument::of`: `'training'` after `'status'`; `url` null for a training order. `PosEvents::order()` throws `LogicException` for a training order. `CdpOutbox::record` returns at once for one.
- `App\Sync\TrainingStore::lockForUpdate(string)`, `::save(TrainingSession, int $tenantId)`, which sets or clears `devices.training_session_id` by a query.
- `OrderStore::lockForUpdate` falls back to `training_orders`. `OrderStore::save` sends a training order to the private `saveTraining()`.
- `CommandProcessor::training()` (new); `order()` and `merged()` skip enterDay, openedDay and markIfClosed for training and append with `visibleTo()`.
- `ChangeFeed::TRAINING_SESSION`, `append(…, ?string $visibleTo = null)`, `after(Cursor, int, string $deviceId)`, `snapshot(Outlet, Device)`.
- `App\Http\Terminal\RefuseInTraining`. Admin: `App\Http\Admin\TrainingSessionController::index/show`, `App\Training\TrainingSessions::page/find/detail`. Routes `admin.training-sessions.index` / `.show`.
- Models `TrainingSession`, `TrainingOrder` (`Prunable`, `KEEP_DAYS = 30`, `pruning()` deletes `commands` by `order_id` or `source_order_id`). The `PruneCommand` list in `routes/console.php`.
- Migration `2026_12_10_000015_create_training.php`.
- Pest helpers: `trainingStarted(int $sequence, ?string $sessionId = null, ?array $approval = null)`, `trainingEnded(int $sequence, string $sessionId)`, and `openWith` / `dineInWith` with the named argument `trainingSessionId:`.
- Tests: `tests/Feature/Terminal/TrainingTest.php` (13), `tests/Feature/Admin/TrainingSessionsTest.php` (6), plus additions to `PosEventsTest`, `CdpOutboxTest`, `PipelineReadTest`, `SchemaTest` and `ContractTest` (the two admin paths).

## Contract changes (cases, schemas)

Shared files the Dart package reads in place:

- **New schemas:** `sync/commands/TrainingStarted.schema.json`, `sync/commands/TrainingEnded.schema.json` (payload `training_session_id`, uuid7), and `sync/training-session.schema.json` (keys: `id`, `outlet_id`, `counter_id`, `device_id`, `started_at`, `started_by`, `approved_by`, `ended_at`, `ended_by`, `flags`, `changed_at`, `revision`).
- **`sync/commands/OrderOpened.schema.json`:** optional `training_session_id` (null or uuid7).
- **`sync/order.schema.json`:** required `training_session_id` (null or uuid7) after `member`. The `display_number` pattern is widened to `^(TR-)?[A-Z]{1,4}\d{1,3}-\d{4,}$`.
- **`receipts/receipt.schema.json`:** required `training` (boolean) after `status`. The `url` description says it is null for a training order.
- **Every order document widened** with `"training_session_id": null` after `"member"`. Layout kept (the files round-trip byte for byte through `json.dumps(indent=4)`). Counts: complete 30, discounts 38, envelope 1, flags 21, kitchen 26, lines 31, members 27, merge 43, open 8, payments 39, refunds 54, rounds 40, split 93, status 31, tables 33; `receipts/cases/receipts.json` 11; `tests/Unit/Domain/Cdp/cases.json` 13; `tests/Unit/Domain/Pipeline/cases.json` 1. Context `orders[]` entries are not widened (absent means null).
- **`receipts/cases/receipts.json`:** every `expected` gains `"training": false` after `status`. New case "a training order's receipt (B15)…" (`training: true`, `url` null, `TR-T1-0001`).
- **New `sync/cases/training.json`** (`record: training_session`, 11 cases) and **`sync/cases/training-orders.json`** (`record: order`, 33 cases; context = members.json's plus tables.json's tables, `cdp: true`, terminal in session `0193b000-0000-7000-8000-0000000f0001`). The expected documents were generated with the PHP reducer and then reviewed: display number, session, flags and drawer IDs.
- **Additions:** `merge.json` (3: two of the session merged; training into real, real into training → `training_mode`), `drawer.json` (2: `DrawerOpened`, `CashPickedUp` → `training_mode`), `day.json` (1: `BusinessDayOpened` → `training_mode`), `clock.json` (1: a clock-in in training, accepted). Each overrides `context.terminal` with `training_session_id`.
- **Context keys:** `terminal.training_session_id` and `orders[].training_session_id` (each null when absent).
- **`sync/README.md`:** reducer list and record types; UUIDv7 list; schema table row; `OrderOpened` row; `TrainingStarted` / `TrainingEnded` rows; a new "Training" section; the four codes in the refused table; `order_not_found` and `approval_missing` wording; record kinds; context keys; the case file table (two new rows, four widened). **`receipts/README.md`:** a paragraph on `training` and `url`.
- `SyncCases::FILES` gains `training` and `training-orders`; `SCHEMAS` gains `training_session`.

## For later slices

> **Superseded by [slice-B15r.md](./slice-B15r.md)** (the user, 2026-12-14: practice orders stay on the tablet). Brief later slices from B15r's "For later slices", not from this section.


**The Dart side (`pos_rules` and the app)** must follow, in the catch-up after T5 or the app's training slice:
- `TrainingStarted`, `TrainingEnded` and their reducer (the checks in order: actor, flags, then exists → `training_session_exists`, the terminal's open session → `training_in_progress`, flags + `approvalMissing(start_training_mode)`, `approved_by` only for a `start_training_mode` approval; on end, none or another device's → `training_session_not_found`, ended → unchanged, else `ended_at`, `ended_by`, flags, `changed_at`, revision + 1).
- The record type `training_session` and its document. `OrderOpened.training_session_id`. `training_session_id` on every order document (re-read every case file).
- `terminal.training_session_id` and `orders[].training_session_id` in the context: the duplicate number check stays within the mode, and table and receipt token checks ignore training orders.
- `OrderReducer` display number for training (`TR-` + the real form).
- The four codes: `training_session_exists`, `training_in_progress`, `training_session_not_found`, `training_mode`.
- The reducer rules:
  - `OrderOpened` with a session not the terminal's → `training_mode`.
  - `assertMode` after not-found (another device's training order → `order_not_found`; mode mismatch → `training_mode`).
  - Member commands and email or QR receipts on a training order → `training_mode`.
  - No `after_day_close` anywhere for a training order.
  - No drawer and no `cash_without_drawer` on payment and refund.
  - No table flags on open, seat or move.
  - `merge` asserts mode on both orders.
  - `DrawerReducer` and `BusinessDayReducer` refuse in training.
- `ReceiptDocument.training` and `url`. `training.json` and `training-orders.json` in the case runner.
- `nextOrderNumber` (`lib/features/sync/domain/order_numbers.dart`) counts only the mode's own orders (today it takes the max of every stored order of the counter and day). A training number has no server value (`GET /device`'s `last_order_number` is real only).
- The record store keeps training orders as any other, and a training session. On `TrainingEnded` it drops the session's open training orders.
- In training the app:
  - shows training orders only (Orders, floor, Queue);
  - hides members, email and QR receipts, the drawer actions, opening and closing the day, the floor editor and 86;
  - does no drawer kick;
  - prints receipts with a TRAINING header and no QR;
  - shows the Paid screen's "Training mode (nothing charged)" and the customer screen's "Training mode (nothing is charged)";
  - never sends card or QR to the acquirer (T14).
- The online calls answer 409 `training_mode` if the app sends them anyway: close, `PUT /floor`, `PUT /availability/{item}`, `PUT /tables/{table}/lease`, `GET /members/lookup`, `POST /members`.
- The feed: a page may hold fewer changes than `limit`, even none, with `has_more` true. Keep reading while `has_more`. The snapshot holds the device's own open session (type `training_session`) and its live training orders.
- Replace T1's stub `trainingModeProvider` and T3's debug row with the real start: Counter & modes `g14` and the Order screen's button, `requestApproval(startTrainingMode)`, then `TrainingStarted`. The banner's End training sends `TrainingEnded`. Take the mode from the stored open session, so a restart keeps it.
- **T12 / T15 (printing, the kitchen display):** with decision 2's default, a training round prints no kitchen ticket. It shows on the training tablet's own Queue only, marked Training. Other devices never receive it (feed visibility), so the KDS (T15) needs no filter. T12 prints the customer receipt with the TRAINING header and no QR when `receipt.training` is true.

**The coordinator:** the plan has no app slice for this. Add **T16: training mode in the app** (needs B15, after T6 and T7: Counter & modes is T7's; screens h01, h02, g14), or fold it into T7.

**ADR lines** (for the coordinator, ADR-050):
- Under Decision 7: `training_session` among the record types, and "a training change is on its device's feed only".
- A Conflicts line: "**Training is a device's own session** (B15): opened by `TrainingStarted` with a manager's `start_training_mode`, ended by `TrainingEnded`. While it is open the device's orders are training orders, kept in their own ledger with their own numbers (`TR-T1-0001`), filed under no business day, drawer, CDP event or pipeline read, and seen by no other device; the device touches no real order, drawer or business day."
- Under Consequences: "the server keeps every command it took" gains "but a training order's, deleted with it after 30 days".

## Left open

- The user has not answered the map's two decisions; the defaults are built.
- Migration 000015 has to reach the dev stack through the coordinator, after telling the user.
