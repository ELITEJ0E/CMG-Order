# Slice T16a: practice orders have their own store

*The map for T16a's worker. Work in `apps/pos-terminal`, branch `feature/pos-plan`, after T15b is committed. Read also "T16, training mode in the app" in [notes-B15r.md](./notes-B15r.md), "Training" in the sync contract's README, and [notes-T15a.md](./notes-T15a.md) ("For later slices"). No prototype page: this part draws nothing. Line numbers: the working tree of 17 December, with T15b still being built, so go by the symbol. Notes: `notes-T16a.md`.*

## 0. The split

| Part | What | Why in this order |
|---|---|---|
| **T16a** (this map) | The practice rules in `pos_rules`, the practice store, one "order book" every screen reads and writes through, the mode read from the stored session | A release build still has no way to start training, so nothing changes for staff. The guards are in and tested before anyone can use them |
| **T16b** ([slice-T16b.md](./slice-T16b.md)) | Starting and ending, what is blocked, the practice marks, practice history, clearing | Opens the door last, when both stores are proven apart |

The other order would let someone practise on the real store. About 2,800 and 2,400 changed lines, tests included, generated files not.

## 1. Goal

- The till is in training when its own stored session is open: after a restart, offline, and after a sync.
- In training every order screen (ticket, held orders, tables, Checkout, Queue) works on practice orders only. Real orders stay in their store, untouched, and come back when training ends.
- A practice order can never enter the outbox, and a real one can never enter the practice store.
- Syncing real work while in training loses nothing on screen (call 9, a fault in today's code).

**Left out:** the switch, the words, the blocked buttons, history, clearing (T16b); printing (T12); the practice case of a receipt (call 11).

## 2. What keeps the two apart

The mistake that must be impossible is a real sale kept as practice, or practice sent as a sale. Five guards, each with a test (section 5):

1. **One choice, in one place.** `orderBookProvider` gives the outlet's orders or this session's practice orders, by the stored open session only. No screen decides.
2. **The real door refuses practice.** `SyncOutbox.submit` reads the mode from the database inside its transaction. The reducers then refuse every order command in training (built), and any order or `OrderOpened` with a `training_session_id` (call 2). `RecordStore.saveLocal` throws a `StateError` for such an order, as PHP's `OrderStore::save` does.
3. **The practice door refuses real orders.** `PracticeStore.submit` reads the open session inside its transaction too. No open session, another session's, or an order without one: `training_mode`. Its table's `training_session_id` can't be null. The class is given no outbox, no engine and no API.
4. **An action keeps the book it began with.** If the mode changes half-way, the door it knocks on refuses. It never goes through the other.
5. **Until the session has been read, there is no book** (null), and nothing sells. Guessing "real" for a moment at start-up would be the mistake itself.

## 3. Calls

1. **A `practice` flag on `ReducerContext`**, false by default, set only by the practice store. B15r says "`OrderOpened` accepts a session equal to the terminal's", but the real path runs with that same terminal and must refuse it (README, "Training"). Without the flag the two can't be told apart.
2. **`OrderReducer` with `practice` false:** as now, and `_assertMode` also refuses any order that has a `trainingSessionId`, its own session's too.
3. **With `practice` true:** `OrderOpened` must name the terminal's open session. The rest is PHP's at 1cd1cdff (`git show 1cd1cdff -- apps/pos/app/Domain/Order/OrderReducer.php`): no day, drawer or table flags, no `drawer_session_id`, no member, email, QR or tax invoice (`training_mode`). Leave out "another device's training order is not found".
4. **Numbers:** `TR-T1-0001`, from 1 for each counter and business date, one more than the highest kept. Clearing starts them again at 1. Two tablets on one counter can both have a `TR-T1-0001`: they never meet.
5. **The business date** is the open day's, as for a real order. With the day closed nothing is practised (T16b, question 3).
6. **A table, not a second database:** `practice_orders`, schema version 8. Both doors must read the session in the same transaction as they write, which two files can't do.
7. **Practice commands are applied and not kept.** They take no device sequence, so the outbox has no gap. The envelope needs a sequence: use 1.
8. **Open and held practice orders show for their own session only.** When it ends they leave the ticket, the floor and the Queue, but stay in the table until cleared or 30 days old. B15r deleted them at the end of training. Kept, because an order rung in training for a real customer and never paid would otherwise leave no trace.
9. **Folding real commands while in training.** Today `RecordStore._foldOnto` applies pending commands with the device's mode of now. In training each real one is refused and skipped. So a payment taken offline just before training disappears from the order when a feed page brings it, and after training the cashier could charge again. An order the server has never seen is deleted from the tablet's store until the next pull. Every command in the outbox was made outside training (guard 2), so folds always run with `terminal.inSession(null)`. This also lets a stored `TrainingStarted` fold again without `training_in_progress`.
10. **Unpairing** deletes the practice orders always. With `keepUnsent`, it also drops pending `TrainingStarted` and `TrainingEnded` and the sessions: they were the old pairing's. Sent by the next one, they would put it in training unasked. `pair` renumbers what is left (`renumberFrom`).
11. **`practice/cases/receipts.json` stays unrun.** `pos_rules` has no receipt document yet; T12 writes it and runs the case. Say so in the package README.
12. **A switch must not show the other mode for a frame.** A stream provider that rebuilds keeps its previous `.value`, so `openOrdersProvider` watching the book would hand practice the real orders until the first read. Keep one provider per book and choose between them (section 4).
13. **The ticket starts fresh on a switch:** no order, no draft note, no draft member, `_restored` false. It then takes back its newest open order of the day from the book it now has, as after a restart. A real order on the ticket is therefore back when training ends. Only an unsent draft's note or member is lost.

## 4. Files

**`packages/pos_rules`**
- `context.dart`: `ReducerContext.practice`, and a `copyWith`. `contextWith` and `contextWithout` in the app copy every field by hand and would drop the new one: use `copyWith` in both.
- `order_reducer.dart`: calls 2 and 3 in `apply` (80), `_open` (684), `_tableFlags`' two other callers (1934, 1958), the two `openDrawer` places (1098, 1569), `StaffChecks.dayClosed`'s callers, and the block at 481. One private `_dayClosed(order, …)`, as PHP. `static String practiceNumber(String prefix, int counter, int number)` beside `displayNumber` (760).
- `test/sync/support/sync_cases.dart`: `testCases(file, {Directory? folder, bool practice = false})`. `orders[].training_session_id` in a practice case decides which orders are in the practice series, so the case "a real order's same number is no duplicate" drops the real one from the context, as the store does.
- `test/practice/practice_cases_test.dart`: `orders.json` (29 cases) and `merge.json` (1). Bring their documents up to B16: the reader's errors name what is missing.
- `README.md`: a "Practice orders" paragraph: rules of the tablet alone, their cases here, and why.

**Database**
- `sync_tables.dart`: `PracticeOrders` (`practice_orders`), `@DataClassName('PracticeOrder')`: `id` (key), `training_session_id`, `counter_id`, `business_date`, `number`, `display_number`, `type`, `status`, `opened_at`, `closed_at` (null), `changed_at`, `document`. Index on `training_session_id, status`.
- `app_database.dart`: version 8, `from7To8` creates the table and its index. `clearAll` (117): call 10. `feedShape` stays: the feed knows nothing of this.

**New**
- `features/sync/data/practice_store.dart`
  ```dart
  class PracticeStore {                                   // AppDatabase, now, newCommandId; nothing else
    Future<List<OrderDocument>> submit(String sessionId, List<OrderCommand> commands, {required String staffId, CommandApproval? approval});
    Stream<List<OrderDocument>> watchOpenOrders(String sessionId);      // open and held
    Stream<List<OrderDocument>> watchKitchenOrders(String sessionId);
    Stream<OrderDocument?> watchOrder(String id);
    Future<OrderDocument?> read(String id);
    Future<int> nextNumber(String businessDate);
    Future<int> prune(DateTime now);                      // opened over 30 days ago, the open session's kept
  }
  ```
  `submit` is all or none in one transaction, with the merge branch of `SyncOutbox.submit`.
- `features/sync/domain/local_context.dart`: `loadPracticeContext(AppDatabase)` beside `loadReducerContext`: the same device, catalogue and staff, `practice: true`, practice orders only, no business days, drawers or clock entries. Share what the two have in common.
- `features/sync/domain/order_book.dart`
  ```dart
  abstract interface class OrderBook {
    String? get trainingSessionId;                        // null: the outlet's orders
    Future<List<OrderDocument>> openOrders();
    Future<OrderDocument?> read(String id);
    Stream<OrderDocument?> watchOrder(String id);
    Future<int> nextNumber(String businessDate);
    String displayNumber(String prefix, int counterNumber, int number);
    Future<ReducerContext?> context();
    Future<List<RecordDocument>> submit(List<OrderCommand> commands, {required String staffId, CommandApproval? approval});
  }
  final class OutletOrders implements OrderBook;          // RecordStore, SyncOutbox, nextOrderNumber
  final class PracticeOrderBook implements OrderBook;     // PracticeStore and one session
  OrderBook? orderBook(Ref ref);                          // kept alive; null until the session is read
  ```

**The mode** (`features/shell/domain/training_mode.dart`)
- `trainingSessionProvider`: `Stream<TrainingSessionDocument?>` from `RecordStore.watchOpenTrainingSession` (564) for the paired device's ID; null while unpaired.
- `TrainingMode` stays a `Notifier<bool>`, so its nine readers and the tests' `overrideWithBuild` still work: `build` is "a session is open". `Future<void> start(Approval approval)` submits `TrainingStarted(newId())` by the signed-in staff with the approval. `Future<void> end({required String staffId})` submits `TrainingEnded` of the open session, and does nothing without one. Both through `syncOutboxProvider`.
- `_startTraining` in `counter_modes_section.dart` (261) stays debug only and calls `start(approval)`. The banner's button (`mode_banner.dart`, 104) calls `end` with the signed-in staff; on the lock it does nothing until T16b.

**Through the book instead of the store or the outbox**

| Place | Change |
|---|---|
| `record_store.dart` `openOrders` (775), `kitchenOrders` (781) | Become `outletOpenOrders`, `outletKitchenOrders`. New `openOrdersProvider` and `kitchenOrdersProvider` are plain providers of an `AsyncValue` in `order_book.dart`: the outlet's, the session's (a family by session ID), or loading with no book (call 12). Readers don't change |
| `ticket_controller.dart` `build` (83), `_Till` (1218), `_tillOrNull` (1183) | `build` watches the book and resets (call 13); `_Till` carries the book; no book, no till |
| same file: `_submit` (962), `_showDraft` (1104), `_showTable` (1120), `_ownOpenOrders` (1137), `_currentOrder` (1148), `_stored` (1175), `OrderOpened` in `_add` (773) | The till's book; `OrderOpened` takes its `trainingSessionId`; the draft's number and its wording come from it |
| `table_actions.dart` `_order` (72), `_submit` (79) | The book |
| `checkout_controller.dart` `checkoutOrder` (24), `_stored` (571) | The book |
| `checkout/domain/receipts.dart`; `paid_card.dart` (48, 105), `part_paid_card.dart` (44) | `requestReceipt` and `requestCopies` take an `OrderBook`. Each card takes it when it opens |
| `queue_actions.dart` (37) | The book |
| `kitchen_queue.dart` `kitchenQueue` (181) | Passes `trainingSessionId: book.trainingSessionId`; the empty list for training goes |
| `refunds.dart` `plan` (116), `refundWhole` (133), `refundPayment` (181), `_now` (235) | The book's `read`, `context`, `submit`. The "not held, take the server's" step is the outlet's only |
| `move_merge_session.dart` `build` (80) | Ends when the book changes |

`drawer.dart`, `business_day.dart` and `clock.dart` keep `syncOutboxProvider`: they are always real. `order_history.dart` stays as it is until T16b (real, read only).

**Folding** (call 9): `contextWithout` (89) becomes `foldContext(context, ref)`: no drawer of its own, and no session. `_foldOnto` (116) uses it; `_foldGroup` (211) starts from it.

**Sync engine:** `PracticeStore.prune` beside `_records.prune` (587).

## 5. Tests

**`pos_rules`:** the 30 practice cases. Unit: with `practice` false, an `OrderOpened` naming the terminal's own session, and a hold of an order of that session, are `training_mode`. The shared `training-mode.json` runs unchanged.

**App, new files**
- `test/features/sync/practice_store_test.dart`: guard 3 (no session, an ended one, another's, a real order's ID); a batch refused half-way stores nothing; numbers per day and after a delete; `prune` at 29 and 31 days; the version 8 migration with real orders in place (`test/drift`).
- `test/features/sync/order_book_test.dart` (`Till`, `FakeSyncServer`): for each kind of order command, in training: the outbox has no new row, `orders` is byte for byte as before, the server has seen nothing. Outside training: `practice_orders` is unchanged. No book before the session is read. The first frame after a switch shows no order of the other mode (call 12).
- `test/features/sync/training_switch_test.dart`:
  - start and end with a real order on the ticket, one held, a table seated with a sent round, an open drawer and unsent commands: all as before after the end, and all reach the server;
  - the same offline, synced only after the end: the server takes every command in order;
  - a restart in training: the practice order is back on the ticket;
  - an action begun just before a switch is refused and lands in neither store;
  - a payment offline, then training, then a feed page with that order: the payment still shows (call 9); the same for an order the server has never seen, for a merge and for a drawer's float;
  - the server refuses `TrainingStarted`: the mode is off, its practice order is not on the ticket, the real ones are;
  - unpaired in training with an unsent sale, then paired again: the sale is sent, no practice order is left, the till isn't in training.
- `test/features/sync/order_doors_test.dart`: reads the sources under `lib/`. Outside `features/sync`, only the files listed in it name `recordStoreProvider` or `syncOutboxProvider` (the drawer, the day, the clock, the mode, order history). A new screen that goes round the book fails here.

**Changed tests**
- `trainingModeProvider.notifier.start()` with no arguments goes (`app_shell_test`, `find_member_test`, `queue_flow_test`, `shell_golden_test`, `t4_golden_test`): use `storeTraining(db)` from `floor_fixtures.dart`, moved to `test/helpers/training.dart`.
- `queue_flow_test` "in training the board is empty, not the real one": add a practice round, which shows.

**Goldens:** none new. `h02_training_offline` goes out of date: its ticket was filled before training began and is now a practice order, `TR-T1-…`. Fix the test's set-up (session first, then the ticket), leave the image, and list it for the pass after T17. `banner_training` and `banner_training_offline` must still match.

**Checks:** as slice-T10.md, and `fvm flutter test test/drift`. On the emulator, in a debug build: a real order on the ticket, start from the Training mode row, sell one takeaway and one table, restart, end: the real order is back, and the server has the session and no new order.

## 6. Expected differences

None on screen but the practice number on a ticket.

## 7. Questions for the user

None here: they are in [slice-T16b.md](./slice-T16b.md), and no answer changes this part.
