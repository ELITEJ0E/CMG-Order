# Notes T16a: practice orders have their own store

*The builder's memory for [slice-T16a.md](./slice-T16a.md). Read the map, then this file, then code. Written 17 December 2026 from reading only, at 4b42b5cb (T15b in). Symbols, not line numbers: another worker is changing the app.*

**State:** built 17 December 2026, not committed. `pos_rules` 2,896 pass, `test/drift` 16, the app 1,457 without goldens, analyze clean. What came out otherwise than below is in section 7.

## 1. What the map has wrong or leaves open, and how it is settled

1. **The book and the mode follow the session row's ID, not its document.** `watchOpenTrainingSession` gives null for an open session whose document can't be read, and null means "real". `loadReducerContext` reads the row. So: one query, `openTrainingSession(db, deviceId)` in `local_context.dart`, used by both contexts and by a new `RecordStore.watchOpenTrainingSessionId`. The provider is `trainingSessionIdProvider` (`Stream<String?>`), and the mode and the book both come from it. The map's `trainingSessionProvider` (the document) has no reader in T16a: T16b adds it when it needs `startedAt`.
2. **"Not read yet" includes the device.** `pairedDeviceIdProvider` is null both while loading and when unpaired. Going by it would give the real book for a moment at start-up (guard 5). `trainingSessionIdProvider` waits for `deviceSessionProvider`'s first value. No device: null, so the outlet's book, whose door throws "not paired".
3. **The book must not be rebuilt by every write to `training_sessions`**, or a feed page would reset the ticket. `orderBook` selects `(id,)` from the stream, and null while it loads, reloads or has an error.
4. **Guard 4 needs more than the doors.** An add queued behind another action (`_run`'s tail) reads its till when it starts, not when it was tapped. After a switch it would put the item on the other mode's ticket, and that door would accept it. So `_run` takes the book at the tap and refuses with `training_mode` if it is another when the action starts. No book at the tap is allowed: `_till()` then decides. `_settle` is not checked; it always wants the book of now.
5. **An action that finishes after a switch must not write to the new ticket** (the server can refuse `TrainingStarted` at any moment). `build` resets `_orderId`, `_draftNote`, `_draftMember`, `_draftId`, `_restored` and the state. After an await, `_orderId`, the drafts and `state` are written only while the till's book is still the one now. `_belongs` also asks that the order's `trainingSessionId` is the book's. No `OrderGone` toast for an order left behind by a switch.
6. **Checkout's order has call 12's fault too.** `checkoutOrderProvider` is a stream that keeps its last value on a rebuild. Same cure: a plain provider choosing between a family by session and order ID. Nothing reads `.future` of it, of `openOrders` or of `kitchenOrders`.
7. **`refunds.dart` still needs the store** for "take the server's order". That step moves into `OutletOrders.hold(orderId, serverJson)`, reached with `if (book is OutletOrders)`. On the practice book the order is `order_not_found`. So the file names neither door nor `loadReducerContext`.
8. **Actions read the book with `ref.read`.** Riverpod 3 pauses what nobody listens to. `PosApp` listens to `orderBookProvider` for the whole run, and `Till.pair()` does in tests.
9. **`foldContext(context, ref)` clashes with a local of the same name** in `_foldOnto` and `_foldGroup`. The locals become `folding`.
10. **Real `OrderOpened` through the practice door.** PHP only compares the two sessions, so null and null would pass. With `practice: true` the terminal must have a session and the order must name it; `_assertMode` likewise refuses an order without one.
11. **Order of checks:** `members_not_offered` and `tax_invoices_not_offered` still come before `training_mode`, as now. The cases that expect `training_mode` have both on.
12. **The practice cases' order documents have the key shapes of today's shared cases** (compared by script; 4820c063 brought them up). Still to run through `fromJson` and the schemas. `TaxInvoiceRequested` still carries its buyer in this version, so that case stands.
13. **Calls the map didn't list:** `availability_screen_test.dart` also calls `start()` with no arguments. `queue_screen_test.dart` overrides `kitchenOrdersProvider` with a stream: it must override `outletKitchenOrdersProvider`.
14. **Older tests in four files store a session and then expect a real order's action to be refused** (`move_merge_screen_test`, `table_order_actions_test` twice, `table_ticket_screen_test` twice, `split_refund_test`'s group). With the book, that order is no longer on screen. They keep their assertions by overriding `orderBookProvider` with the outlet's: the screen that still has real orders when the mode has changed, which is guard 4 on screen. Beside them, new tests that practice on the same tables works and that the real tables show free. The "free table, first item refused" test turns round: the item lands on a practice order.

## 2. The five guards, and the test of each

| Guard | Where | Test |
|---|---|---|
| 1 One choice | `orderBookProvider` | `order_book_test`: every order command in training leaves the outbox, `orders` and the server as they were; outside, `practice_orders`. `order_doors_test` |
| 2 Real door | `SyncOutbox.submit` (context read in its transaction), `OrderReducer` with `practice` false, `RecordStore.saveLocal`'s `StateError` | `pos_rules` units; `training-mode.json`; a `saveLocal` test |
| 3 Practice door | `PracticeStore.submit`, `loadPracticeContext`, the not-null column | `practice_store_test`: no session, an ended one, another's, a real order's ID, half-way refusal |
| 4 The book it began with | `_run`, the till, both doors | `training_switch_test`: real to practice and back, a queued add, an add that finishes after the switch, an old Undo toast |
| 5 No book until read | `trainingSessionIdProvider`, `orderBook`, `_tillOrNull` | `order_book_test`: at a restart in training, no book and no sale before the read, and never an `OutletOrders` on the way |

`order_doors_test` also fails on `loadReducerContext`, `storedOrders` or `practiceOrders` outside `features/sync` and `core/database`. Allowed to name a door: `drawer.dart`, `lock/domain/business_day.dart`, `staff/domain/clock.dart`, `training_mode.dart`, `order_history.dart`.

## 3. Build order

Each step ends green before the next.

0. Re-read what the fixer changed: `app_database.dart` (its `secure_delete` goes in `beforeOpen`; if it took schema 8, mine is 9), Checkout's header, the sign-up step. `git log -3`, `git status`.
1. `pos_rules`: `ReducerContext.practice` and `copyWith`; `OrderReducer` (apply, merge, open, cancel, void, payment, completion, both refunds, seat, move; `_dayClosed`, `_practice(order)`, `practiceNumber`); the runner's `folder` and `practice`; the 30 cases; units; README. Run the package's suite.
2. Database: the table, the version, `make-migrations`, `build_runner`, the migration test with real orders and an outbox in place; `clearAll` (call 10) with `device_repository_test`.
3. `local_context.dart` (shared query, `copyWith`, `loadPracticeContext`, `foldContext`), the folds in `record_store.dart`, `saveLocal`'s guard. Tests of call 9 first: they must fail on today's code.
4. `practice_store.dart` and its tests; `prune` in the engine.
5. `training_mode.dart`, `order_book.dart`, the provider split; `PosApp`; the debug row and the banner.
6. The callers: ticket controller, then tables, Checkout, receipts and cards, Queue, refunds, Move and Merge. `order_doors_test` is written first and goes green last.
7. `order_book_test`, `training_switch_test`, the older tests of 1.13 and 1.14, the h02 golden's set-up (image left).
8. `fvm flutter analyze`, the package's suite, `test/drift`, the app with `--exclude-tags golden`, then `banner_training*` compared without updating. Output to `/private/tmp/claude-502/s/960804821398/scratchpad/t16a-final.txt`. No `flutter_tester` of mine left running.

## 4. Test helpers to use

- `helpers/till.dart` `Till` (real store, engine, outbox; `goOffline`, `payOrder`, `openOrder`, `sync`); `FakeSyncServer` (`records`, `batches`, `applyFromOtherDevice`, `edit`, `refuseNextBatch`, `pageSize`; its context already reads the device's open session).
- `ApiHarness.restart()`: a new container on the same store, for a restart. It needs its own listeners (device, day, book).
- `storeTraining(db)`: from `floor_fixtures.dart` to `helpers/training.dart`, with `endTraining(db)` and `outletBook` (the override of 1.14).
- `floorDatabase`, `storeServerOrders`, `t3OrderJson`, `pumpStore`, `openTable` (tables); `pumpOrderScreen`, `fillDemoTicket`, `pumpUntil` (Order screen); `queue_orders.dart`.
- Migrations: `test/drift/app_database/migration_test.dart`, the v6 to v7 test as the pattern.

## 5. Risks

- **A wide change to the ticket controller.** Every `_currentOrder`, `_openOrder` and `_stored` takes the till, so that one action can't read two books. `grep` for a `ref.read` of either door at the end.
- **One more async step before a ticket works.** Container tests that act straight after pairing may find no book. Fix in `Till.pair()`, not by guessing a book.
- **A practice refusal reads "End training first."** The code `training_mode` has one wording. It is wrong in the rare case where training has just ended. T16b's words.
- **Later migrations that rewrite stored order documents** (as `PaymentNames` did) must do `practice_orders` too. To be said at the table and in the code index.
- **If the server refuses `TrainingEnded`**, it still has the device in training and refuses the real sales sent after it. By the Dart reducer, a staff member the server doesn't know would do it. B15's contract, not this slice's; for the coordinator and T16b.

## 6. For the user

Nothing. The map's section 7 holds.

## 7. As built

**Other than the map or section 1**
- The ticket controller listens to `orderBookProvider` and starts afresh in place (`_followBook`); it does not watch it. A watched change makes a new Notifier, and the actions still running on the old one would fail on its dead `ref` instead of being refused.
- `_changed` now always settles from the store. `openOrdersProvider` is a step behind the store now that it chooses between two streams, and redrawing from its value put an order just changed back to how it was for a moment. Four test files' `settled` helpers wait for the streams first.
- Checkout's order is `bookOrderProvider` in `order_book.dart`; `checkoutOrderProvider` is gone. The receipt cards take the book at the tap, not when they open: their commands name the order, so the other book has none by that ID.
- `TicketController.setMember` and `removeMember` refuse in practice at once, so a draft can't take a member its first item would then be refused for.
- `practiceOpenOrders` and `practiceKitchenOrders` are kept alive, one per session.

**Checked by breaking it:** the tap guard, the late write, guessing the outlet's book at start-up, `saveLocal`'s guard, the practice context's flag, a caller round the book, the unpairing and the merge fold each fail a test when taken out. `PracticeStore.submit`'s own session check does not: the reducers and the store's `_save` refuse the same cases.

**Goldens out of date:** `h02_training_offline` (its ticket is `TR-T1-0001` now), with the 14 already listed. `banner_training` and `banner_training_offline` match.

**For T16b and T12**
- No provider gives the session's document: add one when the banner needs `startedAt`.
- A refusal from the practice door reads "End training first." even when training has just ended.
- The banner's End training does nothing on the lock.
- `practice/cases/receipts.json` is not run: `pos_rules` has no receipt document yet (T12).
- A migration that rewrites stored order documents must do `practice_orders` too.
