# Notes: slice B15r (practice orders stay on the tablet)

*The worker's notes. After a compaction, read these and slice-B15r.md before any code.*

## State

- Done, handed back 2026-12-14. Nothing staged or committed; the dev database not migrated.
- Migration: `2026_12_10_000017_keep_practice_orders_on_the_tablet.php`.
- Checks: `composer test` 1675 passed, 1 skipped (B14a: 1717; the drop is the practice cases moved to pos_rules and the
  B15 training tests removed); `vendor/bin/pint --test` passed; Scramble exports refreshed (terminal: the sync
  descriptions; admin: the show route gone; pipeline unchanged); ContractTest passes.

## Decisions (where the map and the code differ, or the map left it open)

- B14a added two more training guards the map did not list: `EinvoiceDocument::of` (a LogicException) and
  `TaxInvoices::follow` (an early return), plus the docblock line in TaxInvoices. Removed both (call 8: no guards; the
  tripwire in `OrderStore::save` runs before `taxInvoices->follow`).
- `TrainingSession::orders()` (a HasMany to `TrainingOrder`) removed with the model.
- `assertMode`'s message is one text for both copies' cases ("The counter is in training mode, or order X is a practice
  order: …"), so no `isTraining()` stays in the reducer.
- Snapshot: open training sessions go after the clock entries, before the orders (the map); B15 had them last.
- Migration 000016 (B14a, committed) still updates `training_orders` in up and down; left as is: it runs before 000017
  drops the table, and 000017's down recreates it empty, so 000016's down still works. It is the one hit of the map's
  `git grep` check outside 000015 and 000017 (with SchemaTest's migration tests).
- SchemaTest: the 000015 and 000016 tests roll 000017 back first and re-run it after (000015's down drops what 000017's
  down brings back; 000016 writes to `training_orders`). The 000015 test no longer rings a practice order (the server
  refuses it). A new 000017 test seeds a B15 practice order by hand (ledger row, an OrderOpened and a merge naming it
  as source, its device-only change) and checks up and down.
- The tripwire test is in TrainingTest ("the store keeps no order with a training session").
- Case 29 ("another device's training order is not found") dropped, not moved (the map: T16 leaves it out).
- `training.json`'s description pointed at training-orders.json; now at training-mode.json.
- Pest helpers `openWith` and `dineInWith` keep `$trainingSessionId` (the refusal tests use it); docblocks say B15r.

## Signatures and places

- `OrderContext::orderNumbered(string $counterId, string $businessDate, int $number, string $exceptOrderId): ?string`
  (no `$training`). `OrderNumber::training()` gone.
- `OrderReducer::refund()` lost its leading `Order $order`. Private `dayClosed()` gone (StaffChecks::dayClosed direct).
- `ChangeFeed::append(int, string, string, string, array, ?string): int`; `snapshot(Outlet)`; `after(Cursor, int)`.
- `OrderStore::save` throws `LogicException` for `isTraining()`.
- Admin: `TrainingSessionController::index` only; `TrainingSessions::page` only (no `find`, `detail`, counts).

## For later slices (copied from slice-B15r.md)

**The Dart catch-up to B15 (pos_rules, after T6), as B15r leaves it.** This replaces notes-B15.md "For later slices" and slice-B15.md's list of the same name.
- **Must:**
  - `training_session_id` on every order document (null) and on `OrderOpened`.
  - `TrainingStarted`, `TrainingEnded` and `TrainingReducer` (checks in notes-B15.md's order), the `training_session` record and document, and the three session codes plus `training_mode`.
  - `terminal.training_session_id` in the context.
  - The mode refusals exactly as PHP has them after B15r: `OrderOpened` with any session is `training_mode` (T16 later accepts the terminal's own); a real `OrderOpened` from a device in training is `training_mode`; `assertMode` runs in `apply` and in `merge`; `BusinessDayReducer`, and the drawer reducer once it is ported, refuse in training.
  - `training` (false) on the receipt document, wherever the Dart side builds one.
  - Run `training.json` and `training-mode.json`. Add the training cases of each file already run (`day.json`; `clock.json`, `drawer.json` and `merge.json` whenever their files are run).
  - The app's record store gains `RecordType.trainingSession` with its stored table, so its `switch`es stay exhaustive. Raise `feedShape`, so every device re-reads a snapshot holding the outlet's open sessions. The device's mode is the stored open session whose `device_id` is its own.
- **No longer:**
  - TR- numbers and the practice rules (no drawer, day or table flags; member, email/QR receipt and tax invoice refused on a practice order; another device's practice order). These are T16's and device-only.
  - `training-orders.json`: it no longer exists.
  - `orders[].training_session_id` in the shared context.
  - "A feed page may be short or empty with `has_more`": pages are full again. Reading on while `has_more` stays right.
  - The record store keeping practice orders.
  - `nextOrderNumber` counting by mode: real numbers read only `storedOrders`, which never holds a practice order.

**T16, training mode in the app** (needs B15r, T6, T7; screens h01, h02, g14):
1. **The practice rules in `pos_rules`**, device-only. Port them from B15's PHP at 1cd1cdff (`OrderReducer`'s training branches, `OrderNumber::training`, `ReceiptDocument`'s `url`, `CaseContext::orderNumbered`'s mode), leaving out "another device's training order is not found". `OrderOpened` accepts a session equal to the terminal's. Run `test/practice/cases/{orders,merge,receipts}.json` with the sync case runner pointed at that folder: bring their documents to the shape of the day, validate them against the shared schemas, and use `orders[].training_session_id` as their context's mode. Add a "Practice orders" paragraph to the pos_rules README: device-only rules, their cases here, and why.
2. **A practice store** apart from the outlet's records: a drift table `practice_orders` (id, `training_session_id`, `counter_id`, `business_date`, `number`, `status`, `opened_at`, document). Practice commands are applied by the reducer with the usual envelope (`command_id`, staff, approval, `occurred_at`) but no device sequence, and never enter the outbox, so they leave no gap. Context: the terminal with its open session, and practice orders for the number series (per counter and business date: the device's open day, else the outlet's today). `replaceSnapshot`, `RecordStore.prune` and `refold` never touch the table.
3. **Start and end.** Counter & modes (g14) and the Order screen's Training mode button use `requestApproval(startTrainingMode)`, then send `TrainingStarted` through the outbox. The banner's End training needs no PIN and sends `TrainingEnded`, then drops the session's open and held practice orders. A refused `TrainingStarted` refolds the session away, so the mode goes off with a toast. Replace T1's stub `trainingModeProvider` and T3's debug row.
4. **In training:**
   - Orders, the floor and the Queue show practice orders only: every one kept on the tablet, newest first; an ended session's are read-only, since the reducer refuses them `training_mode`.
   - Hidden: members, email and QR receipts, the tax invoice, the drawer actions, opening and closing the day, the floor editor, 86 and table leases.
   - No drawer kick and no kitchen ticket (the user's answer). A practice round shows on the tablet's own Queue, marked Training.
   - The receipt prints a TRAINING header and no QR.
   - The Paid card says "Training mode (nothing charged)" and the customer screen "Training mode (nothing is charged)".
   - Card and QR never go to the acquirer (T14).
   - h02's "n orders waiting to sync" counts only the outbox (real commands), never practice orders.
5. **Clearing**, per decision 1: Counter & modes shows "Clear practice orders (n)" when any are kept and no session is open, and it deletes every practice order on the tablet. Automatic: practice orders opened over 30 days ago are deleted at start-up and after each pull. Unpairing or revoking the device wipes the table with the rest of its data.

**T12, T15:** a practice order prints no kitchen ticket and never reaches another device or the kitchen display, since it never leaves the tablet. T12 prints the customer receipt with TRAINING and no QR when `receipt.training` is true.

**For the coordinator:**
- **Order with B4b.** Build B15r before B4b. Then B4b's map drops "A training order is checked the same way, and its flags stay in its document" (slice-B4b.md line 28), the `training_orders.document` backfill (line 51) and the case "a training order with an unknown code" (line 94). If B4b goes first, its training case moves with the rest into `pos_rules/test/practice/cases/orders.json`, and B15r's migration drops `training_orders` whatever B4b wrote to it.
- **notes-B15.md**: add a line at the top of its "For later slices": "Superseded by slice-B15r.md (For later slices): practice orders stay on the tablet." Brief the Dart catch-up worker from slice-B15r.md, not notes-B15.md.
- **ADR-050 lines:**
  - Decision 3, after "hold the PHP and the Android app's Dart copy (`pos_rules`) to the same answers.": add "The tablet's copy also applies practice orders in training mode, which the server never sees (B15r); their rules and cases are the tablet's alone (`pos_rules/test/practice`)."
  - Decision 7: "and from B15 `training_session` (a training change is on its device's feed only)" becomes "and from B15 `training_session` (a device's training session: who trained, when, on whose approval)". In the snapshot's list, after "open drawer sessions and clock entries", add "and training sessions".
  - The Conflicts line "**Training is a device's own session** (B15): …" becomes: "**Training is a device's own session** (B15, B15r): opened by `TrainingStarted` with a manager's `start_training_mode` (applied and flagged without it), ended by `TrainingEnded`, and kept by the server as the record of who trained when. Practice orders never leave the tablet: it applies their commands with its own copy of the reducer, sends none, keeps them apart from the outlet's records and clears them (after 30 days, or by hand). The server refuses an `OrderOpened` naming a training session (`training_mode`). While a session is open the device touches no real order, drawer or business day."
  - Consequences: delete "A training order's commands are deleted with it after 30 days (B15)." Add "A sale rung in training mode never reaches the server: the session (who, when, approved by whom) is all it records of practice (B15r)."
  - Considered options, a new item: "**Practice orders on the server, in their own ledger** (B15, reversed by B15r): an audit of what was rung in training, but the user decided practice stays on the tablet and can be cleared."
- **Plan lines:**
  - The B15 row: "**Training mode.** A device's training session (a manager's approval to start, anyone to end), recorded by the server as who trained when; the device touches nothing real while it lasts. Practice orders stay on the tablet (B15r) | h01".
  - A new row after it: "**B15r** | **Practice orders stay on the tablet** (the user, 2026-12-14): the server keeps training sessions only, refuses any training order, drops `training_orders` and the per-device feed; practice cases move to `pos_rules` | [slice-B15r.md](./slice-B15r.md)".
  - The T16 row: "**Training mode** on the tablet: start (a manager's approval) and end a session, the banner, practice orders applied by `pos_rules` and kept on the tablet only (their own store and number series `TR-T1-0001`, never sent), nothing printed to the kitchen, emailed or sent; cleared by hand and after 30 days | B15r, T6, T7 | h01, h02, g14".
  - "Where to pick up": the Dart catch-up's items as in the list above; the "Open from B11" clause "B15 must keep training orders out of `CdpOutbox::record`" goes; the dev-stack line gains B15r's migration.
  - The Log on commit.

**Added by the worker for the Dart catch-up:** the Dart `sync_case_files_test` lists the backend's case files.
`training-orders.json` is gone and `training-mode.json` is new; the list (contracts pinned at 15646705) has neither
`training`, `training-mode` nor `tax-invoices` yet, so the catch-up adds them to `caseFileNames` and runs or defers them.
