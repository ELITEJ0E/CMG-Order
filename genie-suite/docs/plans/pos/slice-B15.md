# Slice B15: training mode

*The map for B15's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos` only. Plan: [plan.md](./plan.md), the B15 row ("Practice orders kept apart from sales, never opening the drawer, never reaching the CDP or the pipeline", h01), C1 (each device sells on its own offline), C6 (card and QR recorded, not integrated). Read first:*
- *ADR-050 (whole: commands, one reducer two copies, refuse only what cannot be applied, the feed, numbers, the business day, Security), `apps/pos/resources/contracts/sync/README.md` (record types, codes, shared cases and their `context`), `resources/contracts/receipts/README.md`;*
- *`notes-B3b.md` (Permissions: `start_training_mode`, "Ending it needs no one"), `notes-B7.md` (business day, drawers, Z-reports), `notes-B9.md` (tables derived, leases), `notes-B11.md` "For later slices" (the guard at the top of `CdpOutbox::record`), `notes-B12a.md` (rounds; "training rounds off the real Queue"), `notes-B13a.md` (`PipelineReads::servedOrders()`), `slice-B13.md` (this map's format);*
- *the prototype: inventory §1 (row "Mode banners"), §4.11 (Training mode needs a PIN), §4.17, Q15; `reference/screens/h01-training-on.png`, `h02-offline.png`.*

*Keep notes in `notes-B15.md`. After a compaction, read your notes and this map before any code.*

## Goal

A manager turns a counter into training mode, offline or online, and a trainee rings practice orders through the same screens: takeaway and dine-in, discounts, payments by any tender, refunds, voids, kitchen rounds. Nothing they do counts: no sale, payment or refund in any report, Z-report or end-of-day check, no cash in a drawer, no business day opened, no event to the CDP, no row to the pipeline, no e-receipt, nothing another device sees. The server still keeps what was done, apart, so a manager can see who trained, when, who approved it and what was rung: training is the classic way to hide a real sale.

## What the prototype fixes

- **Starting** needs a manager's PIN: "Turn on training mode" / "Approve training mode" (`mgr` → `needApproval`), from Counter & modes (`g14`, "Training mode: No sales recorded") or the Order screen's Training mode button (hidden while on). **Ending** is the banner's End training, with no PIN (`training-off`).
- **It is the counter's state, not the person's:** Lock and the next sign-in keep it (`S=Object.assign(fresh(),{training:S.training,…})`).
- **It works offline:** h02 is training and offline at once ("Training mode, offline since 2:28 pm. 3 orders waiting to sync.").
- **Cash in training never reaches the drawer** (`if(!S.training&&isCash) S.drawer.cash += …`, in payment and in part refund). The Paid screen says "Training mode (nothing charged)"; the customer screen "Training mode (nothing is charged)".
- The prototype leaves open how the data is kept apart (inventory Q15: "separate ledger, excluded from reports, no drawer kick"). It numbers training orders on as real ones (h01's T-0422): a mock with one counter, not a rule (see the numbering call).

## Calls already made (with why)

1. **Training is a device state, held as its own record, a training session**, opened by a command `TrainingStarted` and closed by `TrainingEnded`. A command because training starts offline (h02) and ADR-050 makes every change on a device a command; a record because the start carries a manager's approval and the Back Office must see who trained, when and on whose say. The session is the device's: Lock, sign-ins and restarts keep it; only `TrainingEnded` ends it (the prototype), never a day's close. No auto-end: a cash sale that does not open the drawer, the banner on every screen and a receipt printed TRAINING make a till left in training obvious within one sale.
2. **Who may.** `TrainingStarted` needs `start_training_mode` (both manager roles, `Role::can`): a manager alone, or anyone with a manager's `approval`. Without it the session is applied and flagged `approval_missing`, as drawer commands are (ADR-050: the till already did it). `TrainingEnded` needs no one.
3. **The server knows the device's mode at every command.** Commands are applied in device sequence order, so the server's view of "is this device in training" at command *n* is exactly the device's. The open session is kept on the device row (`devices.training_session_id`) and given to every reducer through `Terminal::$trainingSessionId`. So the shared reducers can enforce the mode on both copies alike, and the app never sends what the server would refuse.
4. **Practice orders live in their own ledger, `training_orders`, not in `orders` with a flag.** Every reader of sales (`orders`, `payments`, `refunds`, `order_lines`, `order_discounts`, `order_flags`: today's end-of-day checks, `DayRecords`, Z-reports, order history, the pipeline, the floor check, `Counter::lastOrderNumber`, the e-receipt page, and every later slice's, B13c, B14's tax invoices, the Back Office) stays right **by construction**: there is no filter to forget. A flag in `orders` would need about fifteen filters now, and one in every slice after. A training order keeps its document and a few columns, and writes no projection rows (lines, discounts, payments, refunds, flags stay in its document). Considered and not taken: keeping practice orders on the device only (the server records sessions alone): simpler, but a blind spot in ADR-050's audit log exactly where a hidden sale would sit, and the app would need a second command stream outside its sequence.
5. **An order is marked by `training_session_id`**: on `OrderOpened`'s payload (optional, null for a real order) and on the order document (required, null for a real order). It must equal the device's open session (`training_mode` otherwise). A training order never becomes real, nor a real one training.
6. **Own number series, shown `TR-T1-0001`.** Training orders are numbered per counter per business day on their own (the duplicate check reads only training orders), and their display number is the real form with a `TR-` lead (`OrderNumber::training()`). Why: real numbers stay unbroken by practice (the Z-report's order list, `number_duplicate`, `last_order_number` for a tablet paired anew), and no kitchen ticket, Queue card or receipt of practice can be read as a real order's: a real number never holds two hyphens (prefix `[A-Z]{1,4}`).
7. **A training order is changed only by its own device, within its own session.** Another device's command on it is `order_not_found` (it does not exist for that device: ADR-050 Security answers another outlet's order alike). Its own device after `TrainingEnded`, or in a later session, gets `training_mode`. `TrainingEnded` leaves the session's open or held training orders as they are on the server; the app drops them, and retention deletes them.
8. **A device in training touches nothing real.** Refused `training_mode` on both copies: any command on a real order (lines, payments, refunds, kitchen moves, everything), drawer commands, `BusinessDayOpened`, and a merge across modes. Clock in and out are allowed: a trainee's shift is real time. Online calls with a real effect are refused 409 `training_mode` when the server knows the device is in training (a backstop: the app hides them first): closing the business day, `PUT /floor`, `PUT /availability/{item}`, taking a table's lease, member lookup and sign-up. Reads (reports, end of day, history, the catalogue, the loyalty programme) and Change PIN stay allowed.
9. **Seen by no other device.** A training session's and a training order's changes go on the outlet's feed for their own device only (`changes.visible_to_device_id`); other devices skip them, and the snapshot holds only the reading device's own open session and live training orders. The training device keeps the echo T4's record store expects. No Reverb nudge for a training change (nobody else needs to read).
10. **No business day, no drawer.** A training order carries a `business_date` (numbering, retention) but opens no day, takes no share lock on one, is never flagged `after_day_close` or `day_opened_by_record`, and marks no Z-report due. Its cash payments and refunds are filed to no drawer session (`drawer_session_id` null) and never flagged `cash_without_drawer`.
11. **Tables.** A training dine-in order sits at a table of the real floor (`table_not_found` still refuses an unknown one), but never occupies it: it is never flagged `table_occupied` or `table_inactive`, real orders are never flagged for it, and it never blocks taking a table off the floor (`FloorLayout::checkLeftOut` reads `orders`). Moves and merges within the session work as for real orders.
12. **Refunds and voids** of training orders work as for real ones (approvals asked and flagged alike), within the session; no drawer, no refund rows, no CDP.
13. **Receipts say TRAINING and have no e-receipt.** The receipt document gains `training` (true for a training order) and its `url` is null. `ReceiptRequested` of kind `print` is allowed; `email` and `qr` are refused `training_mode` (no mail goes to a real person for practice, and the e-receipt page reads `orders`, so a training token answers 404).
14. **Members never.** Member commands on a training order are `training_mode`, so no capture is ever made; `CdpOutbox::record` returns at once for a training order (B11's guard); `PosEvents::order()` throws a `LogicException` for one (a tripwire: neither the CDP nor the pipeline mapping may ever see it).
15. **The kitchen.** A training order sends rounds and moves them (`RoundSent`, `RoundStatusSet`, `RoundUncollected`) on its own device. Its rounds are on no other device's Queue (9) and never in `kitchen_cleared` (it reads `orders`). Printing is the app's (T12): see the decision.
16. **Flags stay in the training document**: the reducer checks a training order as any other (prices, options, bill, approvals, rounding, split), but they are written to no `order_flags` row and reach no review list but the session's.
17. **The Back Office can read training**: an admin list of an outlet's sessions with their counts, and a session with its orders' documents. The audit that is the point of keeping them.
18. **Retention: training orders and their commands are deleted after 30 days; sessions are kept.** The default of the decision below.

## Domain (pure PHP, `App\Domain`)

**`App\Domain\Training\`** (new), on the clock entry's pattern (`App\Domain\Clock\*`, `App\Sync\ClockStore`):
- `TrainingSession` (readonly): `id`, `outletId`, `counterId`, `deviceId`, `startedAt`, `startedBy`, `approvedBy` (the envelope's approval's staff, or null), `endedAt`, `endedBy`, `flags`, `changedAt`, `revision`; `isOpen()`, `with()`.
- `TrainingDocument`: `toArray` / `fromArray`, keys in the order above, snake_case (`started_at`…), times through `OrderDocument::time()`.
- `Commands\TrainingCommand` (interface, `trainingSessionId()`), `Commands\TrainingStarted` and `Commands\TrainingEnded`, payload `training_session_id` (uuid7) each, no business date (not `DatedCommand`). Both in `CommandTypes::COMMANDS`.
- `TrainingReducer::apply(?TrainingSession, CommandEnvelope, TrainingCommand, OutletContext): TrainingSession`. Order of checks, as the other reducers: `StaffChecks::actor` (`staff_not_found`), `StaffChecks::flags`; then
  - `TrainingStarted`: a session with the ID exists → `training_session_exists`; the terminal has an open session → `training_in_progress`; else a new session, flagged with `StaffChecks::approvalMissing($staff, $envelope, Permission::StartTrainingMode)`.
  - `TrainingEnded`: none, or not this device's → `training_session_not_found`; already ended → unchanged (as a second clock-out); else `endedAt`, `endedBy`, revision + 1.

**`App\Domain\Sync\Terminal`** (11–19) gains `public ?string $trainingSessionId = null` (last, so other constructions stand). `RejectionCode` gains `TrainingSessionExists`, `TrainingInProgress`, `TrainingSessionNotFound`, `TrainingMode` (`training_mode`: "The counter is in training mode, or this order is a training order of a session not open: …").

**`App\Domain\Order\`**:
- `Order` gains `?string $trainingSessionId` after `member`, and `isTraining()`; `OrderDocument` (toArray after `'member'`, 137; fromArray 170–) reads and writes `training_session_id`.
- `OrderOpened` reads optional nullable `training_session_id` (uuid7).
- `OrderNumber::training(string $prefix, int $counter, int $number): string` = `'TR-'.self::format(…)`.
- `OrderContext::orderNumbered(…, bool $training = false)`: the duplicate check within the order's own mode.
- **`OrderReducer`** (rules; the worker places them, the cases hold them):
  - `apply()` (103–151): after `OrderOpened`'s `order_exists`, refuse `training_mode` when the payload's `training_session_id` is not the terminal's (both null is a real order). After `members_not_offered` and the not-found check (126–128), a training order of another device is `order_not_found`; then an order whose `trainingSessionId` is not the terminal's is `training_mode`; then, for a training order, member commands and `ReceiptRequested` of kind `email` or `qr` are `training_mode`.
  - `open()` (290–343): `trainingSessionId` from the payload; `displayNumber` by `OrderNumber::training()` for a training order; `orderNumbered(…, training: true)`; no `dayClosed` flags (298) and no `tableFlags` (300) for a training order (the table is still looked up: `table_not_found`).
  - `takePayment()` (724–804): for a training order no drawer (749–752: `drawer` null, no `cash_without_drawer`) and no `dayClosed` (754). `complete()` (837), `cancel()` (190), `void()` (222), `refund()` (1009 drawer, 1013 `dayClosed`): likewise.
  - `seat()` (1218) and `move()` (1266): no `tableFlags` for a training order.
  - `merge()` (1127–): after the not-found loop (1136–1140), another device's training order is `order_not_found`, and either order not of the terminal's mode `training_mode` (so training into real, or real into training, is refused; two of the session merge). The merged pair keep the session.
- **`DrawerReducer::apply`** (45) and **`BusinessDayReducer::open`** (33): right after `StaffChecks::actor`, `training_mode` while the terminal has an open session. `ClockReducer` unchanged. `cashTaken` / `cashRefunded` are never reached for a training order (no drawer on its payment).
- **`ReceiptDocument::of`**: `training` (bool) after `status`; `url` (139) null for a training order.
- **`PosEvents::order()`** (69): `LogicException` for a training order.

## Storage

Migration **`2026_12_10_000015_create_training.php`** (the next free number when built; B12b takes the one after whatever is committed):
- **`training_sessions`**: `id` uuid pk, `tenant_id`, `outlet_id`, `counter_id`, `device_id`, `started_by`, `approved_by` nullable, `started_at` tz(3), `ended_at` nullable, `ended_by` nullable, `flagged`, `changed_at`, `revision`, `document` jsonb, timestamps; unique (`tenant_id`, `id`); index (`outlet_id`, `started_at`); keys to outlets, counters, devices, staff, as `clock_entries`.
- **`devices.training_session_id`** uuid nullable, key (`tenant_id`, `training_session_id`) → `training_sessions` (a cycle with `training_sessions.device_id`: drop this key first in `down`).
- **`training_orders`**: `id` uuid pk, `tenant_id`, `outlet_id`, `counter_id`, `device_id`, `training_session_id`, `type`, `number`, `display_number`, `business_date` date, `status`, `in_kitchen`, `total`, `opened_at`, `closed_at` nullable, `changed_at`, `revision`, `last_change`, `document` jsonb, timestamps; unique (`tenant_id`, `id`); index (`device_id`, `status`), (`training_session_id`), (`counter_id`, `business_date`, `number`), (`opened_at`); keys to outlets, counters, devices, `training_sessions`.
- **`changes.visible_to_device_id`** uuid nullable (key to devices): null for a change every device of the outlet reads.
- Backfill `"training_session_id": null` into every `orders.document` and every `changes.document` of `record_type = 'order'` (as 000012 did `member`, 77); `down` removes it.

Models `App\Models\TrainingSession`, `App\Models\TrainingOrder` (`BelongsToTenant`; `TrainingOrder` is `Prunable`, see Retention); `Device` casts and documents `training_session_id`; `Change` documents `visible_to_device_id`.

## The sync path

- **`App\Sync\TrainingStore`** (new, as `ClockStore`): `lockForUpdate(string $id): ?TrainingSession` (across Tenants, IDs are device-made); `save(TrainingSession, int $tenantId)`: the row, and the device's `training_session_id` set (open) or cleared (ended) **by a query** (`Device::query()->whereKey()->update()`), since `CommandProcessor::record()` (367–403) saves the in-memory `$device` afterwards and must write only its dirty `last_sequence`.
- **`OrderStore`**: `lockForUpdate()` (35–40) reads `orders`, then `training_orders`, so `order_exists` and every lookup see both (a cross-table race on one device-made UUIDv7 is not worth a lock). `save()` (48–138) writes a training order to `training_orders` (its columns and document, `last_change`) and nothing else: no lines, discounts, payments, refunds or flags rows.
- **`CommandProcessor`**: `take()`'s match (162–169) gains `TrainingCommand => $this->training(...)` (lock, reduce, then append `ChangeFeed::TRAINING_SESSION` visible to the device and save, as `clock()` 316–327). In `order()` (196–231): for a training order (`OrderOpened`'s payload, else `$before`) skip `enterDay` (199), `openedDay` (216) and `markIfClosed` (227); append with `visibleTo: $after->deviceId`. `merged()` (242–265) likewise. `CdpOutbox::record` and `MemberCaptures::follow` are still called; the guard and the refusals keep them empty. `ReceiptRequested` with an email never reaches `receiptEmails->queue` (refused).
- **`DatabaseContext`**: `terminal()` (54–57) passes `$this->device->training_session_id`; `orderNumbered()` (140–149) reads `training_orders` when `$training`; `tableTaken()` (173–180), `receiptTokenTaken()` (151–164) unchanged (they read real orders only, which is the rule).
- **`ChangeFeed`**: const `TRAINING_SESSION = 'training_session'`; `append(…, ?string $visibleTo = null)` (47–68) writes the column and skips `notifier->mark` when set. `after(Cursor, int $limit, string $deviceId)` (131–152): read as now (limit + 1, the gap check on the unfiltered numbers), then drop the page's changes visible to another device; the cursor is the last number read, `has_more` from the unfiltered count, so a page may hold fewer changes than `limit`, even none, with `has_more` true. `snapshot(Outlet, Device)` (76–125): plus the device's open training session and its open, held or in-kitchen training orders. `SyncController::changes` (85–96) passes the device; `FeedPageResource` (30–36) adds `training_session` to `type`.

## What each consumer does with training

| Consumer | With a training order or session | Where |
|---|---|---|
| Order numbers | Own series per counter per business day, `TR-T1-0001`; real numbers and `last_order_number` untouched | `OrderNumber::training`, `orderNumbered(training)`; `Counter::lastOrderNumber` (60–63) reads `orders`: nothing to change |
| Drawer, cash movements | Never filed to a drawer; drawer commands refused while in training; no kick (app) | `OrderReducer` takePayment / refund; `DrawerReducer::apply` |
| Payments, tenders | Any tender, kept in the training document only; no `payments` rows; card and QR recorded as today (C6), never through the acquirer (T14) | `OrderStore::save` |
| Business day, end of day, Z-reports, summary | No day opened or locked, nothing flagged or marked due; not in `EndOfDayChecks` (open orders, `kitchen_cleared`), `DayRecords`, Z-reports or the summary by counter. Closing the day is refused from a device in training | by construction (`orders`, `payments`, `refunds`); `RefuseInTraining` on close |
| Receipts, e-receipts | `training: true`, `url` null; print only; email and QR refused; `/r/{token}` 404 | `ReceiptDocument`, `ShowReceipt` (23–31) reads `orders` |
| CDP outbox, members | Nothing queued (guard at the top of `CdpOutbox::record`, 30–33); member commands refused; lookup and sign-up 409 | `CdpOutbox`, `OrderReducer`, `RefuseInTraining` |
| Pipeline read API | Never served (not in `orders` or `refunds`); `servedOrders()` (56–59) unchanged, its docblock (27–33) says why | `PipelineReads` + a test |
| Queue, kitchen rounds | Rounds and kitchen moves on its own device only; not on other devices, not in `kitchen_cleared` | feed visibility; by construction |
| Outlet feed, other devices | Visible to the training device only; snapshot per device; no nudge | `ChangeFeed`, `changes.visible_to_device_id` |
| Tables (B9), leases, floor | At a real table, never occupying or flagged; leases and `PUT /floor` refused while in training; never blocks the floor's check | `OrderReducer` tableFlags skipped; `FloorLayout` reads `orders` |
| Merges | Within the session only; across modes `training_mode`; another device's `order_not_found` | `OrderReducer::merge` |
| Refunds, voids | As real, within the session; no drawer, no refund rows | `OrderReducer`, `OrderStore` |
| Order history (terminal, admin), ledger | Real orders only; the training device lists its own from its store (T8) | `OrderHistory` reads `orders` |
| 86, availability | Refused while in training (a real menu change) | `RefuseInTraining` |
| Reports for the Back Office | The training sessions read (below) | admin routes |
| Retention | Training orders and their commands deleted after 30 days; sessions kept | `TrainingOrder::prunable()` |

## Online guard

`App\Http\Terminal\RefuseInTraining` (middleware, beside `RequireCdp`): reads `CurrentDevice`'s `training_session_id`; set → 409 `training_mode` ("This counter is in training mode: end training first."). On `business-days/{date}/close`, `PUT floor`, `PUT availability/{item}`, `PUT tables/{table}/lease`, `GET members/lookup`, `POST members` (`routes/terminal.php`). Each route documents it (`#[RespondsWithProblem(409, 'training_mode', …)]`, as the other problems are).

## Admin read

In `routes/admin.php`, controller `App\Http\Admin\TrainingSessionController`, reading the Tenant at call time (plan's B4 convention):
- `GET outlets/{outlet}/training-sessions` (`from?`, `to?` dates in the outlet's zone, `cursor?`, `limit?` 1–100, default 50; keyset newest first on `started_at`, `id`, as `OrderHistory` 49–83): each session's document plus `device` (`id`, `name`, `revoked`), `counter` (`id`, `number`, `name`), `started_by` / `approved_by` / `ended_by` names, `orders` (count), `sold` (count and total of training orders completed or refunded), `open_orders`.
- `GET outlets/{outlet}/training-sessions/{session}`: the session and its training orders' documents, opened order.
- A revoked device's open session stays open on the record; the list says the device is revoked.

## Retention

`TrainingOrder` `Prunable`: `prunable()` = `opened_at` older than `TrainingOrder::KEEP_DAYS` (30), across Tenants (as `Change::prunable`, 46); `pruning()` deletes the `commands` rows whose `order_id` or `source_order_id` is the order. Added to `routes/console.php`'s `PruneCommand` list, with the comment's sentence. Sessions and their two commands are kept (small; the audit). The feed's training changes go with every change after 14 days.

## Contracts

`resources/contracts/sync/`:
- `commands/TrainingStarted.schema.json`, `commands/TrainingEnded.schema.json`; `commands/OrderOpened.schema.json` gains optional `training_session_id` (uuid7 or null).
- `training-session.schema.json` (new); `order.schema.json` gains required `training_session_id` (null or uuid7) after `member`.
- **Every order document in the fixtures widened with `"training_session_id": null`** after `"member"`: all of `sync/cases/*.json`, `receipts/cases/receipts.json`, `tests/Unit/Domain/Cdp/cases.json`, `tests/Unit/Domain/Pipeline/cases.json` (a one-off script in the scratchpad that keeps the files' layout; B11 did the same for `member`).
- **`cases/training.json`** (new, `record: training_session`): started by a manager; by a cashier with a manager's approval; by a cashier without one (`approval_missing`); by an approver whose role lacks it (`approval_not_permitted`); the same ID twice (`training_session_exists`); a second while one is open (`training_in_progress`); ended by anyone; ended twice (unchanged); another device's or an unknown one (`training_session_not_found`); an unknown staff member.
- **`cases/training-orders.json`** (new, `record: order`, the terminal in a session): a training takeaway opened (`TR-T1-0001`, the session on it); the payload's session not the terminal's, a real order from a device in training, a training order from a device not in training (each `training_mode`); a duplicate number within training flagged and a real order's same number not; cash paid with the counter's drawer open (no `drawer_session_id`) and with none (no `cash_without_drawer`); a closed business day (no `after_day_close` on open, payment, completion, cancel, refund); dine-in at a table a real order is on, and at an inactive table (no flags); a line refund and a void with approvals; member commands, an email and a QR receipt (`training_mode`), a print receipt (accepted); a command on the training order from another device (`order_not_found`) and from its device after its session ended (`training_mode`); a kitchen move on the training order (accepted); a real order touched by a device in training (`training_mode`).
- Additions: `merge.json` (two of the session merged; training into real and real into training, `training_mode`), `drawer.json` (`DrawerOpened` and `CashPickedUp` in training, `training_mode`), `day.json` (`BusinessDayOpened` in training), `clock.json` (a clock-in in training, accepted), `receipts/cases/receipts.json` (a training order's receipt: `training: true`, `url` null).
- **Context keys** (README's list): `terminal.training_session_id` (null when absent); `orders[].training_session_id` (null when absent: the duplicate number check's mode). `CaseContext` (31–36, 116) reads both; `SyncCases` (42–48, 92–100, 121–131) gains the `training_session` record, its schema and `TrainingReducer`.
- `sync/README.md`: a "Training" section (calls 1–15 in a few lines each), the two command rows and `OrderOpened`'s field, the record type `training_session`, the four codes, the feed's per-device changes and short pages, the two new case files, the context keys. `receipts/README.md`: `training` and `url`.
- OpenAPI exports refreshed: terminal (409s, the feed's type) and admin (the two routes).

## Tests

- **Unit:** `ReducerCasesTest` and `SyncContractsTest` run the new and widened files unchanged in form; `ReceiptDocumentTest` the receipt case; `PosEventsTest`: `order()` throws for a training order, and passes unchanged otherwise; `PipelineDocumentsTest` unchanged.
- **`tests/Feature/Terminal/TrainingTest.php`** (`hungryHouse()`, `sendCommands`, `readChanges`, `openBusinessDay`, `openCashDrawer`, `paymentTaken`, `openWith`, `dineInWith`; new helpers in `tests/Pest.php`: `trainingStarted(int $sequence, ?string $sessionId = null, ?array $approval = null)`, `trainingEnded(int $sequence, string $sessionId)`, and `openWith`/`dineInWith` taking a `trainingSessionId`):
  - started by a cashier with a manager's approval: a session row, the device's `training_session_id`, the session on the device's feed and on no other device's; ended: cleared; started without approval: flagged;
  - a training takeaway paid in cash with the drawer open: a `training_orders` row, no `orders`, `payments` or `order_lines` row; the drawer's `expected` unchanged; the summary report, the end-of-day checks and the Z-report of the day unchanged; the day closes with the training order still open;
  - numbers: real `T1-0421`, training `TR-T1-0001`, real `T1-0422`; `GET /device`'s `last_order_number` 422;
  - another device: neither its snapshot nor its feed shows the session or the order (and its page cursor still passes them); its command on the training order is `order_not_found`;
  - the training device: its snapshot holds its open session and live training orders; a command on a real order, `DrawerOpened`, `BusinessDayOpened` are `training_mode`; a clock-in is accepted;
  - a `cdp` Tenant (`fakeCdp()`): no `cdp_outbox` row for a training sale; `MemberLinked` refused; lookup and sign-up 409 `training_mode`;
  - the e-receipt page answers 404 for a training order's token;
  - refund and void of a training order: accepted, no `refunds` row, the drawer unchanged; after `TrainingEnded`, a refund of it is `training_mode`;
  - dine-in: a training order at a table a real order is on: no flags either way; `PUT /floor` taking off a table only a training order is at passes from another device; from the training device `PUT /floor`, `PUT /availability/{item}`, the lease and the close are 409;
  - kitchen: a training round in the kitchen is not in `kitchen_cleared`;
  - two orders of the session merged; a training and a real order: `training_mode`;
  - retention: a training order opened 31 days ago is pruned with its commands; one of 29 days and its session stay.
- **`tests/Feature/Admin/TrainingSessionsTest.php`:** the list (counts, names, filters, paging, a revoked device) and a session's orders; another Tenant's outlet 404; Tenant isolation.
- **`PipelineReadTest`**: a training sale and refund are never served, and the cursor walks past their change numbers (the B13a note). **`CdpOutboxTest`**: `record()` with a training order queues nothing. **`SchemaTest`**: 000015 down and up; the document backfill. **`ContractTest`**: the refreshed exports.

## For later slices (put in `notes-B15.md`)

**The Dart side (`pos_rules` and the app)** must follow, in the catch-up after T5 or the app's training slice:
- `TrainingStarted`, `TrainingEnded` and their reducer; the record type `training_session` and its document; `OrderOpened.training_session_id`; `training_session_id` on every order document (every case file re-read); `terminal.training_session_id` and `orders[].training_session_id` in the context; `OrderReducer.displayNumber` for training; the four codes; the reducer rules of "Domain" (the drawer, the day, tables, members, receipts, merge, another device's order); `ReceiptDocument.training` and `url`; `training.json` and `training-orders.json` in the case runner.
- `nextOrderNumber` (`lib/features/sync/domain/order_numbers.dart`) counts only the mode's own orders (today it takes the max of every stored order of the counter and day); a training number has no server value.
- The record store keeps training orders as any other, and a training session; on `TrainingEnded` it drops the session's open training orders.
- In training the app shows training orders only (Orders, floor, Queue), hides members, email and QR receipts, the drawer actions, opening and closing the day, the floor editor and 86; no drawer kick; prints receipts with a TRAINING header and no QR; the Paid screen's "Training mode (nothing charged)" and the customer screen's "Training mode (nothing is charged)"; card and QR never go to the acquirer (T14).
- Replace T1's stub `trainingModeProvider` and T3's debug row with the real start (Counter & modes `g14` and the Order screen's button, `requestApproval(startTrainingMode)`, then `TrainingStarted`) and the banner's End training (`TrainingEnded`); the mode from the stored open session, so a restart keeps it.

**The coordinator:** the plan has no app slice for this. Add **T16: training mode in the app** (needs B15, after T6 and T7: Counter & modes is T7's; screens h01, h02, g14), or fold it into T7.

**ADR lines** (for the coordinator, ADR-050): under Decision 7, `training_session` among the record types and "a training change is on its device's feed only"; a Conflicts line: "**Training is a device's own session** (B15): opened by `TrainingStarted` with a manager's `start_training_mode`, ended by `TrainingEnded`. While it is open the device's orders are training orders, kept in their own ledger with their own numbers (`TR-T1-0001`), filed under no business day, drawer, CDP event or pipeline read, and seen by no other device; the device touches no real order, drawer or business day."; and under Consequences, "the server keeps every command it took" gains "but a training order's, deleted with it after 30 days".

## Not in B15

- **The app's screens** (h01, h02's banner exists from T1; the start, the end, the hidden actions): T16 / T7.
- **Kitchen printing** of practice rounds (T12; the decision below).
- **A Back Office screen** for sessions (genie-backoffice reads the admin routes).
- **Training without a paired counter**, a training catalogue or practice prices: training sells the outlet's real menu.
- **Auto-ending a session** (call 1).

## Decisions for the user

**1. How long are practice orders kept?**
- **Options:**
  - **(1)** 30 days: training orders and their commands are deleted; the sessions (who, when, approved by whom, counts) are kept.
  - **(2)** 90 days, likewise: a quarter's review.
  - **(3)** Kept for good, nothing deleted (ADR-050's "every command kept" holds without exception).
- **Recommendation:** (1). A manager reviews training within the month; after that practice orders have no use, and the sessions keep the audit trail.
- **If you don't answer:** (1), built as `TrainingOrder::KEEP_DAYS = 30`, one constant to change.

**2. Do practice orders print kitchen tickets?**
- **Options:**
  - **(1)** No. A training round shows on the training tablet's own Queue, marked Training; nothing reaches the kitchen.
  - **(2)** Yes, on the stations' printers, with a "TRAINING – DO NOT MAKE" header.
  - **(3)** Yes, on the training tablet's receipt printer only, as a practice ticket.
- **Recommendation:** (1). A kitchen in service should never get a ticket it has to ignore; the trainee sees the round sent on screen.
- **If you don't answer:** (1). B15 is built the same under every option (the server keeps no print jobs); it decides T12 and T15.

## Checks before handing back

- `composer test` passes in `apps/pos`; `vendor/bin/pint --test` is clean; `PosEventsTest`, `CdpOutboxTest`, `PipelineReadTest`, `ReducerCasesTest` pass with only the additions above.
- The OpenAPI exports are refreshed (`php artisan scramble:export` for terminal and admin; the pipeline's unchanged).
- `git status` lists only `apps/pos/**` and `docs/plans/pos/notes-B15.md`.
- Don't touch `apps/pos-terminal` (another worker is on T5 there), `docs/plans/pos/plan.md`, ADR-050 (the coordinator adds the lines), or the untracked `apps/pos/CONTEXT.md`. Stage nothing.
- **The test database may be shared.** If the coordinator says a T-slice worker is running the backend on the test database, message the coordinator before your **first** test run ("B15: ready to run tests") and wait for the go-ahead.
- **Migration 000015 reaches the dev stack only through the coordinator**, after telling the user.
- Commit message for the coordinator: `feat(pos): B15, training mode`.
