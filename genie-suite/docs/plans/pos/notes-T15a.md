# Notes: T15a, the Orders hub's Queue

*The builder's notes. Map: [slice-T15a.md](./slice-T15a.md). Planned and built 17 December 2026, on T11 (167b39a3). The plan below is as built, unless "Deviations" says otherwise.*

## State

- [x] Read and planned
- [x] Built, tests and goldens written, checks run; not committed

## What the map has wrong, or leaves open

1. **`sync_domain_test.dart`† "a command type later slices apply is unsupported, not refused"** uses `RoundUncollected` as its example, so it breaks when `deferredTo` goes. No command is deferred any more: keep its second half (`TableOpened` is `unknown_command_type`), rename it, and drop the first. The helper `testAppliedCasesOfDeferredFiles` in `sync_cases.dart`† goes with the deleted test file. `packages/pos_rules/README.md` names the deferral too.
2. **End of day's count.** "Distinct `order_id`s of the items" gives 0 for a failing check with no items (the singular-lines test sends `count: 1, items: []`). Use `check.count` less the repeats: `count - (ids.length - ids.toSet().length)`, over the items that have an ID. Without an ID, or without items, the count stands.
3. **The 300 ms guard** starts at the tap in the map. The next card slides under the finger only when the store answers, so the guard holds from the tap until the move is stored, then 300 ms more.
4. **Training.** `KitchenQueue.of(trainingSessionId: null)` means "outside training", so it can't also mean "training on, no session". `kitchenQueue(ref)` passes no orders while `trainingModeProvider` is on; T16 passes the session's ID.
5. **Order history when chosen.** `orderHistoryProvider` is autoDispose and loads in `build`. If the body alone watched it, going to the Queue and back would drop the filters and rows. The page holds a `listenManual` on it from the first time History shows: first time, `build` loads; later, `refresh()` (rows and filters stay), as the tab does. Never both, or the first show reads twice.
6. **Options carry their charge.** Call 7's `soldOptionText` gives "Truffle Mayo (+5.80)"; the prototype's card shows names only. Agreed: names only, `optionNameText` beside it; the ticket is unchanged.
7. **An all-voided late card** has a tonal "Clear", so it can't be the filled one: `mainRoundId` skips it and fills the next longest late.
8. `pumpOrders` takes `overrides` already. g03 (the report over the lock) isn't in the goldens table; it stores no catalogue, so "–" stays.

Checked and right: the server's kitchen check is by the order's `business_date`, so it never counts an order the board hides for the open day; `kitchen.json` has 15 cases; `prune` keeps uncollected rounds.

## Build order

**1. `pos_rules`**
- `documents/order_document.dart`: `Round.moved(RoundStatus status, DateTime at)`; `RoundStatus.isAfter(RoundStatus)`, `isServed` (by `index`, in the order declared). Fix `Round`'s doc: a takeaway has rounds too.
- `order_reducer.dart`†: in `apply`'s switch, after `MemberCommand`: `RoundStatusSet() || RoundUncollected() => _kitchen(order, command, envelope)`. `_assertMode` has run. In `_changeTicket`'s switch both join the `StateError` arm.
  - `_kitchen`, as PHP's `OrderReducer::kitchen` (594): cancelled, voided, merged: `order_closed`; `order.kitchenRound(id)` null: `round_not_found`. Uncollected: not served: `IllegalTransition(round.status, RoundStatus.ready)`; at ready: unchanged; else ready at `occurredAt`. Set: not after: unchanged; reaching ready or collected from before it: the round's `sent` lines `.served()`; then the round moved.
  - Unchanged still bumps `revision` and `changedAt` (`apply` does it).
- `commands.dart`†: drop the two `deferredTo` overrides and the "comes with T15" comments. The getter and its two checks stay.
- `sync_cases.dart`†: `kitchen` in `runFiles`; `deferredFiles`, `deferredCommands` empty. New `test/sync/cases/kitchen_test.dart` (`testCases('kitchen')`). Delete `applied_in_deferred_files_test.dart`†. Point 1.
- `fvm dart test`, `fvm dart analyze` in the package.

**2. The store** (`record_store.dart`)
- `Stream<List<OrderDocument>> watchKitchenOrders()`: status in open, held, completed, partiallyRefunded, refunded, and the map's `EXISTS (… json_each …)` as `CustomExpression<bool>`; by `openedAt`, `id`; `_readOrders`. Check the SQL table name against `storedOrders.actualTableName`.
- `kitchenOrdersProvider` (`keepAlive`), beside `openOrders`.

**3. The domain** (`lib/features/orders/domain/`)
- `kitchen_queue.dart`: `KitchenQueue`, `QueueCard`, `kitchenQueueProvider` (keepAlive; null while `catalogProvider.value` or `kitchenOrdersProvider.value` is null). `from`: `BusinessDayOpen.date`, `PreviousDayOpen.date`, `BusinessDayClosed.next`; compared as `businessDateOf(from)` strings. `lateAfter = 10`, `amberAfter = 5`. Table name: `catalog.table(id)?.table.name`. Sort: `since`, then order's `openedAt`, then round ID, so equal times don't jump.
- `queue_actions.dart`: `QueueActions` (keepAlive Notifier, as `TableActions`), `move(card, status)`, `undoCollected(card)`.
- `orders_part.dart`: `OrdersPart`, `ShownOrdersPart` as `shownOrdersPartProvider` (keepAlive, `queue` first), `show(part)`.
- codegen: `fvm dart run build_runner build --delete-conflicting-outputs`; then check `git status` for `.g.dart` files that aren't mine.

**4. The board** (`ui/`)
- `queue_words.dart`: source, age text, toasts (display text only; the domain has none).
- `queue_card.dart`, `queue_board.dart`: three `Expanded` columns, 16 apart, each its own `SingleChildScrollView` with the head inside. Sizes and colours from orders-queue.md. Late card: border 2 and `#FFFBFB`. The clock: `wallClockProvider.value ?? clockProvider()`.
  - Queue null: an empty body, not "No orders".
  - Toasts as `_TicketRunner` does: `l10n` and the `ProviderContainer` taken before the await. Ready: success tone. Collected and Cleared: `ToastAction` with `l10n.toastUndo`. `order_closed`, `round_not_found`: `queueGone`; other codes: `ticketRefused`. Undo with no one signed in does nothing.
- `orders_hub.dart`: `_PartSwitch` a consumer; Queue enabled with `kitchenQueueProvider != null`, its count from `.count`, taps call `show`. Incoming and Find delivery order as they are. `CountBadge` gains an optional ink (default white, so no golden moves): 22, `#E5EAF3`, ink.
- `orders_page.dart`: body by part; point 5; the `TickerMode` refresh only while History shows.
- Strings in the three ARB files†, ms and zh with `x-review`. Reuse `orderTakeaway`, `noteTitle`, `historyRefunded`, `historyChannelPos`, `orderDineIn` where the meaning is the same.

**5. The lock and End of day**
- `_Kpis`: `kitchenQueueProvider.select((q) => q?.inKitchen)`; fix its doc comment.
- `EndOfDayRow.of`: point 2, for `kitchenCleared` only.
- `startEndOfDayAction`, `viewOrders`: `shownOrdersPartProvider.show(queue)` when `row.known == kitchenCleared`, else `history`; then `go`.
- `_OpenDayState.didChangeDependencies`: `TickerMode` false then true: `load()` in a microtask. It keeps the view while loading, and joins a load already running.

**6. Tests** as the map's section 6, then **7. goldens** last (`t15a_golden_test.dart`, `@Tags(['golden'])`, `--update-goldens` on that file alone), one look beside f03.

## Test helpers to use

- `Till(...)` on one `FakeSyncServer` (two tills: see `split_tills_test.dart`): `pairAndSync`, `payOrder()` (payment, round, completed), `seatTable('T7', codes:)`, `sendRound(id)`, `sync`, `goOffline`, `goOnline`, `orderDocument(id)`, `pending()`.
- `pumpPosApp(tester, catalog:, database:, businessDay:, ordersBadge: 0, language:, overrides:)`, `testNow` 2:31 pm on 10 December, `closeStreamsSynchronously`.
- `openTableOrderJson(id:, tableName:, seatedAt:, lines:, rounds:)`, `roundJson(id, sentAt)` (always `new`: spread `status`, `status_at` over it), `storeServerOrders(db, …)`, `floorDatabase`.
- `pumpOrders(…)`: after `go`, `shownOrdersPartProvider.notifier.show(OrdersPart.history)`. No override for an unread Queue: it was dropped, and the goldens it moves are listed below.
- New `test/helpers/queue_orders.dart`: `queueOrderJson(...)` (a takeaway or table order with rounds at given statuses and ages) and `pumpQueue(tester, orders:, …)`.
- `checkJson(EndOfDayCheckCode.kitchenCleared, passed:, count:, items:)`, `FakeEndOfDayRepository.reads`.

## Risks

- **End of day reloading:** a section covered by another `/cash-setup` page also loses its `TickerMode`, so it reads again on coming back. Wanted, but a test that counts `reads` may see one more.
- **Two presses of a slow tablet:** covered by point 3.
- **SQLite's JSON functions** on the tablet's bundled SQLite: the emulator check should show a card.

## For later slices

- **T15c (online orders):** Incoming, its count, the Orders tab's badge and Find delivery order stay off. A card's source is "POS" or the table; `queueSource` in `queue_words.dart` takes the channel then. The prototype's "Pickup ready" is an online card's word: ours says "Ready 3 min".
- **T16 (training):** `kitchenQueue(ref)` gives no orders while training is on. Pass the session's ID to `KitchenQueue.of(trainingSessionId:)` instead.
- **T17 (pixel pass):** the goldens below, and the gaps under "Visible differences".
- **Backend, not urgent:** closing a day with open checks leaves its rounds uncollected for good. The board hides them by date, but `prune` keeps the orders on the tablet. Closing could collect them.
- **Backend:** the kitchen check's `count` is of rounds; the app turns it into orders. A count of orders from the server would also be right past the end of its list.

## Deviations from the map

1. `sync_domain_test`: the "unsupported" example is gone, as no command is deferred any more; the test that stays is "a command type the contracts do not have is refused".
2. End of day's kitchen count is the server's count less the repeats of an order (point 2).
3. The tap guard runs from the tap until the move is stored, then 300 ms (point 3).
4. In training the provider passes no orders (point 4).
5. Order history keeps its filters and rows over a visit to the Queue, and is read again when chosen (point 5).
6. Options without their charge (point 6). An all-voided late card is never the filled one (point 7).
7. No override keeps the Queue unread in old golden tests, as the coordinator asked.
8. The provider is `shownOrdersPartProvider`.
9. Not in the map: Undo after the till is locked does nothing. Ready, Collected and Cleared toasts have the success dot. `OrderStatus.hasKitchenRounds` (pos_rules) is the one rule for which orders the store query and the board take.
10. `test/helpers/pump_app.dart`: a test may now override `wallClockProvider`, to move the minute.

## Goldens out of date, for the pass after T17

Not remade. Each differs for one of two real changes:

- The Queue button is on now, so its label is the darker ink: `f04_order_history`, `f05`, `f11`, `f12`, `f13`, `t8_detail_refunded`, `t8_refund_cash`, `t8_refund_approval`, `t8_history_offline`, `t8_history_empty`.
- The lock's "In kitchen queue" counts now instead of "–": `t9c_lock_occupied`.

Not T15a's: `t10c_six_guests_paying`, `t10d_four_checks` and `t10d_share_dialog` fail too, by the same pixel counts on a copy of the committed tree without this slice. Look at what T11 changed at Checkout before remaking them.

## Visible differences left

Compared once, by eye, with `f03-pickup-control.png`.

- No badge on Orders or Incoming, and Find delivery order is off (T15c).
- Card numbers, sources and the Ready card's words are ours ("T1-0417", "POS", "Ready 0 min"), as there are no kiosk or app orders.
- A card's item names sit about 3 px higher, so a card is 2 to 4 px shorter.

## Code index, new places

- The kitchen's Queue, what is on it and its order: `features/orders/domain/kitchen_queue.dart`; its moves: `queue_actions.dart`; which part of Orders shows: `orders_part.dart`.
- The board, a card, its words: `features/orders/ui/queue_board.dart`, `queue_card.dart`, `queue_words.dart`.
- Orders with a round not collected: `RecordStore.watchKitchenOrders`, `kitchenOrdersProvider`.
- Round moves in the rules: `OrderReducer._kitchen`, `Round.moved`, `RoundStatus.isAfter` and `isServed`.
- An option without its charge: `optionNameText` in `features/order/ui/ticket_line.dart`.
- Tests: `test/helpers/queue_orders.dart` (`queueOrderJson`, `f03Orders`, `pumpQueue`).

## What an emulator check should try

1. Pay a takeaway: its card is in New. A card showing at all proves the tablet's SQLite has `json_each`.
2. Start, Ready, Collected, then Undo from the toast; Undo again from the Tables tab.
3. Double tap Collected with two cards in Ready: one goes.
4. A table with two rounds: two cards, "round 1" and "round 2"; Ready on one marks its items Served on the ticket. Void every item of a round: the card says Clear.
5. Offline: move a card, go online, see it sent. Restart the app with cards in each column.
6. Leave a card for 5 and 10 minutes: amber, then red and "late".
7. End of day: View orders on the kitchen's row opens the Queue, on the unpaid row Order history; after collecting, going back shows the new count.
8. Lock: "In kitchen queue" is New and Preparing together.

## The verifier's findings, left for later (17 December 2026)

It passed with nothing to fix before the commit.
- `watchKitchenOrders` stops with an error if a stored order's `rounds` isn't a list. Documents are validated when they sync, so it takes a damaged store; `json_type(…) = 'array'` would close it.
- End of day: a check already running is joined, so cards cleared while it runs show in the next one (read in the code, not reproduced).
- No test that the Orders tab's badge ignores the Queue (`pumpQueue` overrides it). The provider is untouched.
- Words for the native speaker: zh `queueMinutesLate` says "waited N min" and drops "late".
