# Slice T15a: the Orders hub's Queue

*The map for T15a's worker. Work in `apps/pos-terminal`, branch `feature/pos-plan`, after T11 is committed. Read also [notes-B12a.md](./notes-B12a.md) ("For later slices"), "The kitchen" in the sync contract's README, and the prototype pages [orders-queue.md](./prototype/v0.8/orders-queue.md) and [orders-incoming.md](./prototype/v0.8/orders-incoming.md) (page frame, switch, badges only). Don't open the prototype's HTML. Line numbers: the working tree of 17 December with T11 half built, so go by the symbol. Notes: `notes-T15a.md`.*

## 0. The split

| Part | What | When |
|---|---|---|
| **T15a** (this map) | The Queue, its counts, the lock's kitchen figure, End of day's kitchen check | First: until it is built, no day closes without a reason |
| **T15b** ([slice-T15b.md](./slice-T15b.md)) | The item availability (86) dialog | Next; needs nothing from T15a |
| **T15c**, no map yet | Incoming, Find delivery order, the online order's detail and reject (f01, f02, f09, f10, f15), online cards on the Queue, the Orders tab's badge | After B12b, which waits on genie-backoffice agreeing the channel contract and on the user's two decisions ([slice-B12.md](./slice-B12.md) "Decisions for the user") |

Two parts because they are two screen groups, about 2,000 and 1,200 changed lines. No endpoint or record gives an online order today, and delivery platforms (f02) aren't in B12b either, so T15c isn't planned here.

## 1. Goal

- Every order sent to the kitchen, from any till, is a card on the Queue: New, Preparing, Ready.
- Staff press Start, Ready and Collected, and can undo the last Collected.
- Ready marks the lines Served on the table's ticket (the ticket already draws it from the round).
- End of day counts orders, not rounds, and its View orders opens the Queue, where they can be cleared.

**Left out:** online orders (T15c), kitchen printing (T12), practice orders (T16 builds training; call 13).

## 2. Calls

1. **A card is one round of one order** (B12a): a paid takeaway's, and each round of a table. The prototype adds no card for a table's round, but the server counts those at close, so they must be clearable.
2. **What our record can and can't follow:**

   | Prototype | Here |
   |---|---|
   | Age | Minutes since `sentAt` in New and Preparing, since `statusAt` in Ready. Start doesn't reset it. Never below 0 |
   | Ages never grow | They tick each minute, on `wallClockProvider` |
   | Late at 10 min, amber at 5 | Same, as constants |
   | Due time, "Pickup 2:45 pm", "Pickup ready" | Not drawn: no order of ours has a due time. Ready reads "Ready {n} min" |
   | Late, then no due time, then due | Without due times this is oldest first. Ready: by `statusAt` |
   | Undo keeps the age | Restarts at "Ready 0 min": `RoundUncollected` stamps `status_at` |
   | "customer notified" | Dropped: nothing notifies anyone. "Order {number} ready" |
   | Source is the channel | "POS" for a takeaway; "Dine-in, T7" for a table |

3. **A table's later rounds** add their place to the source: "Dine-in, T7, round 2" (its index in `order.rounds` + 1). Only when the order has several rounds. The source shortens with `…` first.
4. **The table is the order's table now**, so a moved order's card follows. A merged order's cards go to the target with their status (the reducer's work). A table no longer on the floor plan: "Dine-in".
5. **Which orders:** open, held, completed, partly refunded and refunded, with a round not collected. Cancelled, voided and merged ones leave at once.
   - *Refunded in whole:* stays until collected, since the server still counts it, with the line "Refunded" in danger text under the head.
   - *A voided line:* stays, struck through, so the kitchen sees it. If every line of the round is voided, the card's one button is "Clear" (`collected` directly).
6. **A closed day's leftovers leave the board** (question 2). A sold order shows only if its business date (`closedBusinessDate`, else `businessDate`) is not before `businessDayProvider`'s date: the open day's, the previous day still open, or after a close, `next`. Open and held orders always show.
7. **Lines:** quantity × name; the options as the ticket words them (`soldOptionText`), one per line; "Takeaway" as the first of them for a line packed from a table's order; the note with the pencil. The order's note is a last line "Order note", on each of its cards.
8. **Moves** are `RoundStatusSet` and `RoundUncollected` through `SyncOutbox.submit`. No PIN, no confirmation.
   - *Offline:* they work and wait in the outbox, also for another till's order. They are safe to send late: forward only, no money.
   - *Several tills:* a press on a round another till moved further is accepted and changes nothing. The board follows the store.
   - *The order was voided meanwhile* (`order_closed`, `round_not_found`): toast `queueGone`.
   - *Restart:* everything is in the store; only the Undo is lost.
9. **A move ignores further taps on the board for 300 ms.** The next card slides under the finger, and a double tap on Collected would clear it too.
10. **Undo** is the shared toast's (5 s), for the last collected only. It stays if the cashier leaves the page: our toasts are the app's, not a page's.
11. **The hub opens on the Queue**, then on the part last seen (memory only). Order history reloads when chosen, as it does when the tab is shown.
12. **Incoming and Find delivery order stay disabled**, as T8b draws them (question 1). **The Orders tab's badge** stays 0: it counts only orders waiting to be accepted, not Queue cards. `ordersBadgeCountProvider` is untouched.
13. **Training:** the board shows only orders whose `trainingSessionId` is the device's open session's, or null outside training. With `trainingModeProvider` on it is therefore empty until T16.
14. **The Queue button is disabled until the store's first read**, then shows its count (New, Preparing and Ready; hidden at 0).
15. **The lock's "In kitchen queue"** counts New and Preparing cards; "–" while no catalogue is stored, as the tables' figure. "Pending online" stays "–".
16. **End of day.**
    - The kitchen check's count becomes its distinct `order_id`s, so "{count} orders still waiting for pickup" is true: no new words. An item without an ID counts as one.
    - View orders opens the Queue from the kitchen check, and Order history from the unpaid one.
    - The section stays mounted behind the other tabs, so it loads again when shown again. `load()` already syncs first, so the server has the moves.

## 3. Files

**`packages/pos_rules`**
- `order_reducer.dart`: beside the payment and member branches of `apply`, before the open-order check (the main switch at 384 then throws the `StateError` for both), a `_kitchen(order, command, envelope)` copying PHP's `OrderReducer::kitchen` (594) and `replaceRound` (629). `_assertMode` runs first, as there. `OrderLine.served()` exists; `Round` needs `moved(RoundStatus, DateTime)`, and `RoundStatus` `isAfter` and `isServed`.
- `commands.dart`: drop the two `deferredTo` overrides (1315, 1351). The getter and its two checks (`apply`, 78; `recordsOf` in `records.dart`, 66) stay for T15c's commands.
- `test/sync/support/sync_cases.dart`: `deferredFiles` and `deferredCommands` empty; `test/sync/cases/kitchen_test.dart` runs all 15 cases. `applied_in_deferred_files_test.dart` has nothing left: delete it.

**New, `lib/features/orders/`**
- `domain/kitchen_queue.dart`
  ```dart
  KitchenQueue? kitchenQueue(Ref ref);          // null: no catalogue, or store not read yet
  final class KitchenQueue {
    factory KitchenQueue.of(Catalog, List<OrderDocument>, {required DateTime from, String? trainingSessionId});
    List<QueueCard> newCards, preparing, ready; // sorted
    int get count; int get inKitchen;           // New + Preparing
    String? mainRoundId(DateTime now);          // the longest late over New and Preparing: its button is filled
  }
  final class QueueCard { orderId, roundId, number, isDineIn, tableName, roundNumber, refunded, lines, orderNote, status, since; int minutes(DateTime now); bool allVoided; }
  ```
- `domain/queue_actions.dart`: `QueueActions.move(QueueCard, RoundStatus)`, `undoCollected(QueueCard)`; throws `CommandRejected`, as `TableActions`.
- `domain/orders_part.dart`: `OrdersPart` (moved from the hub), `ordersPartProvider` with `show(part)`.
- `ui/queue_board.dart`, `ui/queue_card.dart`, `ui/queue_words.dart`.

**Changed**
- `record_store.dart`, beside `watchOpenOrders` (477): `watchKitchenOrders()` and `kitchenOrdersProvider`. Status in call 5's five, and
  `EXISTS (SELECT 1 FROM json_each(orders.document, '$.rounds') r WHERE json_extract(r.value, '$.status') <> 'collected')`
  as a `CustomExpression<bool>`, so a day's sold orders aren't parsed at every change. No schema change (T11 holds v7). `prune` already keeps these orders.
- `orders_hub.dart` (`_PartSwitch`: enabled, count, tap), `orders_page.dart` (the part's body).
- `lock_page.dart` `_Kpis` (283).
- `cash_setup`: `EndOfDayRow.of` in `end_of_day.dart` (77); `startEndOfDayAction` in `end_of_day_flows.dart` (94); `_OpenDayState` in `end_of_day_section.dart` (50), with `OrdersPage`'s `TickerMode` way.
- Test helper `orders_screen.dart` `pumpOrders` (386): shows `OrdersPart.history` after `go`, and takes `overrides`. Only the golden tests in section 6 pass the one that leaves the Queue unread (`kitchenOrdersProvider` on a stream that never emits); every other test runs with the real store.

## 4. Screens

| Screen | Page | Notes |
|---|---|---|
| Switch and Queue's count | [orders-incoming.md](./prototype/v0.8/orders-incoming.md) "Page frame", "Badge counts" | Reuse `CountBadge` if its size fits |
| The board | [orders-queue.md](./prototype/v0.8/orders-queue.md) "Board", "Card", "Age tag", "Buttons" | Three `Expanded` columns, each its own scroll view, the head inside it |
| Empty column | same page, "Other states" | The icon circle of T8b's `_EmptyState` |

Buttons: `PosButton` sm (40 tall), tonal, or primary when filled. "Clear" is tonal.

**Expected differences:** numbers are `T1-…`; no A-0429 or K-1242 source names (all POS or Dine-in); "Ready 0 min" for every order; no "customer notified"; Incoming disabled with no count; the side rail layout uses the same widgets in its narrower panel.

## 5. Strings (keys `queue…`; ms and zh marked `x-review`)

- **Columns:** New · Preparing · Ready · No orders
- **Source:** POS · Dine-in · Dine-in, {table} · {source}, round {number}
- **Age:** {minutes} min · {minutes} min late · Ready {minutes} min
- **Card:** Takeaway · Order note · Refunded (reuse an existing key with the same meaning, if there is one)
- **Buttons:** Start · Ready · Collected · Clear
- **Toasts:** Order {number} ready · Order {number} collected · Order {number} cleared · Order {number} is no longer in the kitchen

## 6. Tests

**`pos_rules`:** `kitchen_test.dart`, 15 cases, none skipped. `member_commands_test.dart` stays.

**App** (`test/features/orders/`):
- `kitchen_queue_test`: age at 0, 4, 5, 9, 10 and a clock behind; order; which card is filled; each order status; a closed day's leftover, a previous day still open, a table past midnight; voided lines, some and all; a moved and a merged order; a training order.
- `queue_flow_test` (`Till`, `FakeSyncServer`): a takeaway paid, then Start, Ready, Collected, Undo, each on the server; a table with two rounds, its ticket reading Served for one; two tills pressing Ready; a move offline, then sent; an order voided by another till; a restart with cards on each column; the store's query with collected, uncollected and no rounds.
- `queue_screen_test`: the count and the first part shown; ages growing as the clock moves; a double tap on Collected takes one card; a long item name, a 100-letter note and each language at 1280×800; 30 cards in a column.
- `end_of_day_test`, `end_of_day_screen_test`: 8 rounds of 7 orders read "7 orders still waiting for pickup"; each View orders lands on its part; shown again, it loads again.
- `lock_page_test`: the kitchen figure, and "–" with no catalogue.

**New goldens** (`t15a_golden_test.dart`): `f03_queue` (the page's sample data as POS and dine-in orders, one late), `t15a_queue_empty`, `t15a_queue_rounds` (a table's second round, a takeaway line, a voided line, an all-voided round, a refunded order).

**Existing goldens this would change, and how they are kept:**

| Golden | Would change | Kept by |
|---|---|---|
| f04, f05, f11, f12, f13, t8_detail_refunded, t8_refund_cash, t8_refund_approval, t8_history_offline, t8_history_empty | The Queue button's ink, once enabled | the unread store, passed by these golden tests to `pumpOrders` (call 14) |
| t9c_lock_occupied | The kitchen figure: its tables have rounds preparing | The same override, through `pumpFloor(overrides:)` |
| a01, a05, a06, t7_clock_who | Nothing | a01, a06 and t7_clock_who store no catalogue: "–" stays. a05 is over the Order screen |
| g01 | Nothing | Its four rounds are four orders |

None may be regenerated. The T17 pass decides whether the first two rows should show the loaded Queue.

**Checks:** as slice-T10.md.

## 7. Questions for the user

**1. The Incoming tab until online orders exist.**
(a) greyed out, as now, with Find delivery order; (b) both hidden; (c) open, saying online orders aren't connected yet. Recommended: (a): staff see it is coming, and nothing promises orders that can't arrive. **Default: (a).**

**2. Cards left when a manager closes the day with a reason.**
(a) the board clears with the day; (b) they stay, late, until someone presses Collected. Recommended: (a): the manager has answered for them, and nobody is waiting the next morning. **Default: (a).** The server still sends them to every tablet, so a later backend slice should clear them at close.
