# Slice T9b: the app's data and domain for tables

*The map for T9b's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T9 row. Read first, and only these:*
- *[slice-T9.md](./slice-T9.md) "Calls" and "Decisions for the user" (the build takes each default);*
- *[code-index.md](./code-index.md) §2 and §3; `notes-T4.md` "For later slices" (`SyncOutbox.submit`, the stores); `notes-T8.md` "Part 2" (the shape of a domain part: data, domain, fakes, no copy);*
- *T9a's notes in `notes-T9.md` (the `pos_rules` signatures it added: `SyncReducers.applyMerge`, `recordsOf` for a merge). T9b starts once T9a is committed.*

*Keep notes in `notes-T9.md`, section "T9b". After a compaction, read them and this map before any code.*

## Goal

No screens. Everything the six screen parts (T9c–T9h) call, with unit and controller tests:
- the reducer context knows the outlet's tables and which order sits at which table, so the local reducers seat, move and flag as the server does;
- a merge (one command, two orders) goes through the outbox, the local fold and the fake sync server;
- the floor's view of each table (free, seated, billed; amount, guests, dining time) from the catalogue and the store;
- the ticket controller serves a table as well as the takeaway ticket, with the table's actions (send, takeaway, void line, print bill, void order) and seating a takeaway order;
- move and merge, and the floor save (`PUT /floor`) behind a repository.

## Build

### 1. The reducer context (`lib/features/sync/domain/local_context.dart`)

- `loadReducerContext` (lines 32–85): `tables: catalog?.reducerTables() ?? const []`; each `OutletOrder` (52–63) gains `tableId` (the document's `table_id`, read where `_receiptToken(order.document)` reads it) and `status` (`OrderStatus.values.byValue(order.status)`, the column).
- `contextWith` (≈115–185): the `OrderDocument` branch (≈140–154) sets `tableId: record.tableId`, `status: record.status`.
- `contextWithout`: unchanged (it concerns drawers).
- `lib/features/catalog/domain/catalog.dart`: `List<FloorTable> reducerTables()` beside `reducerItems()` (154): every table of every area as `FloorTable(id, name, seats, active: true)` (`GET catalog` lists active tables only); `List<api.CatalogAreaResource> get areas => resource.areas`; `String get floorVersion => resource.floorVersion`.

### 2. A merge through the outbox and the fold

`OrdersMerged` changes two orders in one command (B9). T9a gives `recordsOf(merge) → [target, source]` and `SyncReducers.applyMerge(into, from, envelope, context) → (OrderDocument, OrderDocument)` (`SyncReducers.apply` refuses a merge with an `ArgumentError`, as PHP's `apply` throws).
- **`SyncOutbox.submit`** (`lib/features/sync/domain/sync_outbox.dart:75-108`): for an `OrdersMerged` envelope, read both refs (`current`), `applyMerge`, put both in `changed` and the context (`contextWith` each), store the envelope with both refs; the answer is the target. Every other command as today.
- **`RecordStore`'s fold** (`lib/features/sync/data/record_store.dart:96-175`, `refold`, `applyServer`, `_foldOnto`): a record whose pending (or accepted, not yet fed) commands include an `OrdersMerged` is folded **with its partner**: start each of the two from its server document, apply the commands of both in outbox sequence order, the merge to the pair through `applyMerge`, every other command to its own order; then write both. A chain (A into B, then B into C) folds the whole group the merges join. A refused merge drops out of the fold like any refused command, so both orders read as they were. `OutboxStore.commandsFor(ref, withAccepted:)` already finds the merge under either ref (its `records` column holds both).
- **The sync engine**: a rejected merge refolds both refs (the row's `records`), which the group fold makes the same work twice: fine; no other change. Check that a `merged` order the feed brings is final and pruned 48 h later (`RecordStore.keepFinal`) like any final order.
- **`test/helpers/fake_sync_server.dart`**, `_apply` (≈517–545): an `OrdersMerged` reads both stored orders, `applyMerge`, stores both (two feed entries, target first, as `CommandProcessor::merged`). `_context` (≈555+) gains `tables` from its catalogue (`Catalog.reducerTables()`), and orders' `tableId` / `status`.

### 3. The floor save

- **`test/helpers/fake_sync_server.dart`**, `respond` (≈158–171): `('PUT', '/floor')` → `_floor(options)`: checks `floor_version` against its catalogue's (409 `floor_changed`), a table left out that has an open order (409 `table_in_use`, `tables: [names]`), the knob `floorProblem` (an `ApiProblem` to answer instead: 403 `manager_approval_required`, 409 `training_mode`, 422 with `errors`); otherwise replaces its catalogue's `areas` (new IDs for `id: null`, `newId()`), sets a new `floor_version` (sha-256 of the areas' JSON, or any new string) and bumps the catalogue's `version`; answers `{floor_version, catalog_version, areas}`. Records `floorSaves` (the bodies).
- **`lib/features/tables/data/floor_repository.dart`**: `FloorRepository` over `terminalApiProvider`'s floor client (`terminalFloorUpdate`, `packages/terminal_api/lib/src/generated/floor/floor_client.dart:29`), as T8's `OrderHistoryRepository`: `save(FloorDraftSave save) → Future<FloorSaveResult>` (sealed: `FloorSaved {floorVersion, catalogVersion}` or a `FloorSaveFailure`), then `catalogRepository.refresh()` (`features/catalog/data/catalog_repository.dart:50`) so the board redraws from the new catalogue. Failures as a sealed `FloorSaveFailure`: `FloorOffline` (unreachable), `FloorChanged` (409 `floor_changed`), `FloorTablesInUse(List<String> names)` (409 `table_in_use`), `FloorNotAllowed` (403 `manager_approval_required`), `FloorInvalid(Map<String, List<String>> errors)` (422), `FloorTraining` (409 `training_mode`, `FloorController.php:35`), `FloorFailed(ApiFailure)`. `save` returns a sealed result (`FloorSaved` or a `FloorSaveFailure`), never throws for an answer the server gives. A save the server accepted is done even when the catalogue refresh after it fails (the next poll brings the new floor). `FloorDraftSave` (in `lib/features/tables/domain/floor_draft_save.dart`, so T9g's `FloorDraft.toSave` needs nothing from `data/`) `{staffId, approverId?, floorVersion, areas: [{id?, name, tables: [{id?, name, seats, shape, x, y, rotation}]}]}`: the request body (`approval` = `{staff_id: approverId, permission: edit_floor_plan}` when `approverId` is set). The editor's draft model itself is T9g's; T9b only takes its output. A provider, overridable in tests.

### 4. The floor's view (`lib/features/tables/domain/floor.dart`)

- `enum TableState {free, seated, billed}`; `enum DiningBand {fresh, mid, over}` (`< 30`, `30–59`, `≥ 60` minutes) with `ringPercent(Duration)` = `max(18, round(min/75 × 100))`, 100 from an hour (the prototype's `tbar30`).
- `FloorTableView {id, name, seats, shape (api.TableShapeValue), x, y, rotation, areaId, state, OrderDocument? order, int guests (order's, else 0), DateTime? seatedAt, Money amount (order.bill.total, else zero)}` with `diningTime(DateTime now)` and `band(now)`.
- `FloorArea {id, name, List<FloorTableView> tables, int occupied}` (seated + billed); `FloorView {List<FloorArea> areas, FloorTableView? table(String id), int occupied}`; `FloorView.of(Catalog catalog, List<OrderDocument> open)` (slice-T9 call 3: open dine-in orders by `tableId`, the earliest `seatedAt` when two), areas and tables in the catalogue's order; `floorViewProvider` answers null (or a `FloorView.none`) while no catalogue is loaded, so T9c can draw its no-tables state.
- `floorViewProvider` (Riverpod: watches `catalogProvider` and `openOrdersProvider`); `diningClockProvider` (now, ticking each minute from `outletClock`, `core/time/outlet_clock.dart`).
- `enum TableDisplay {amount, diningTime, guests}`; `TableDisplayChoice` (a list of at most two, toggling one: on → added, the older dropped past two; off → removed unless it is the last) and its provider `tableDisplayProvider` with `toggle(TableDisplay)`, kept in the device settings (`lib/core/settings/`, shared preferences; default `[amount, diningTime]`).
- **Move and merge rules** (`lib/features/tables/domain/move_merge.dart`, slice-T9 call 15): `enum MoveMergeMode {move, merge}`; `MoveMerge {mode, String? from, String? to}` with `canPick(FloorTableView t, FloorView floor)` (step 1: seated or billed, no payment on its order; move step 2: free with `seats ≥` the first's guests; merge step 2: another seated or billed table with no payment), `pick(id)` (a picked one tapped again undoes it, the first undoing both: the prototype's `pick30`; with both picked, another candidate tapped replaces the second, as b05 and b10 show), `MoveMerge.from(mode, tableId)` (starts at step 2 with the first picked: the ticket's Move table, b07), `unpick(from|to)`, `ready`, `step` (`MoveMergeStep {pickFirst, pickSecond, ready}`; the copy is T9f's), `stillValid(FloorView)` (the prototype's "the tables changed" check).

### 5. The ticket for a table (`lib/features/order/domain/`)

- **`TicketSource`** (`ticket_source.dart`): `sealed class TicketSource` with `TakeawayTicket` (const) and `TableTicket(String tableId)`, value equality; `TicketSource.of(OrderDocument)` (`tableId != null` → `TableTicket`).
- **`TicketController`** (`ticket_controller.dart`) becomes a family: `ticketControllerProvider(TicketSource source)` (keepAlive, as now). `TakeawayTicket` keeps today's behaviour line for line (`_ownOpenOrders` 623 already ignores dine-in). `TableTicket`:
  - the ticket is the open order whose `tableId` is the source's (from `openOrdersProvider`, earliest `seatedAt` if two), else a `DraftTicket` (no number shown at a table, but keep it for `OrderOpened`);
  - `_add` (388–458, `orderType: OrderType.takeaway` at 411): opens `OrderType.dineIn` with `tableId` and `guests` = the table's seats (`Catalog.reducerTables()` / the area resource), slice-T9 call 6;
  - no hold (`order_at_table`), no "move on" to a next order: after the order closes (paid, voided, cancelled, merged away, moved off) the table's ticket is empty again;
  - `Ticket` gains `List<Round> rounds` (`OrderDocument.rounds`, empty on a draft) and `String? tableId`, so T9d draws the rounds.
  Every call site moves to the family (`lib/`: `takeaway_page.dart`, `order_actions.dart`, `order_menu.dart`, `cancel_order_dialog.dart`, `clear_new_items_dialog.dart`, `checkout_page.dart`, `checkout_controller.dart`, `discounts_sheet.dart`; `test/`: `ticket_controller_test.dart`, `order_screen_test.dart`, `checkout_flow_test.dart`, `checkout_screen_test.dart`, `t6_golden_test.dart`, `helpers/order_screen.dart`): the takeaway screens pass `const TakeawayTicket()`; the shared UI helpers `runTicketAction`, `showOrderMenu`, `showClearNewItemsDialog`, `showCancelOrderDialog` take a `TicketSource source` parameter defaulting to `const TakeawayTicket()` (T9e calls them with the table's); checkout takes the source from its order (`TicketSource.of`), so paying a table's bill runs on that table's controller. No behaviour change for takeaway: every T5/T6 test and golden passes unchanged.
- **`billAfter`** (`order_bill.dart`, which hardcodes `OrderType.takeaway`): takes the order type (`billAfter(catalog, type, lines, discounts)`), so a dine-in bill carries the service charge on its dine-in lines; every caller passes the order's type.
- **Table actions** on `TicketController`, each `_run`, each refused with a `StateError` on a takeaway source, each through `SyncOutbox.submit` with the signed-in staff (and `CommandApproval(approverId, permission)` where named):
  - `Future<int> send()`: `RoundSent(orderId, roundId: newId(), lineIds: unsent)`; answers how many units went (for "Send 2 new" and the toast); nothing to send → 0, no command;
  - `Future<void> setTakeaway(List<String> lineIds, bool takeaway)` and `setAllTakeaway(bool takeaway)`: `LinesTakeawaySet` with `billAfter`; voided lines left out;
  - `Future<void> voidLine(String lineId, ReasonChoice reason, Approval approval)`: `LineVoided(orderId, lineId, reason.label, bill)` (bill without the line and its pinned item discount), approval `voidSentLine`;
  - `Future<void> printBill()`: `BillPrinted(orderId)`;
  - `Future<void> voidOrder(ReasonChoice reason, Approval approval)`: `OrderVoided(orderId, reason.label, businessDate)` (the open day's date as T8's refunds), approval `voidUnpaidOrder`;
  - **An emptied table order** (slice-T9 decision 4, default (a)): on a table source, a `clearNew` or `remove` that leaves no live line, no round and no payment sends `LinesRemoved` and `OrderCancelled(orderId, reason: 'Cleared before sending', businessDate)` in one `submit`; the table is free and its ticket a draft again. The reason is a domain constant (command data, not UI copy).
  - Voided lines are left out of `Ticket.lines`, `unsent` and `itemCount` (slice-T9 call 7); `OrderGone` stays the takeaway ticket's (a table's ticket simply turns empty, as above).
  - A refused command throws `CommandRejected` from every action (`send`, `seatAt`, `setTakeaway`, `voidLine`, `printBill`, `voidOrder`); `send` answers 0 only when nothing was unsent.
  - `bool get anySent` on `Ticket` (a line `sent` or `served`): decides Void order against Cancel order (slice-T9 call 11).
  - On the takeaway source: `Future<void> seatAt(String tableId)`: `OrderSeated(orderId, tableId, guests: seats, bill: billAfter(…, dineIn, …))` for the ticket's order, then the takeaway ticket moves on (`_moveOn`, a new draft with the next number); with no order yet, nothing (the UI just opens the table). Refused once a payment is on it (`order_has_payment`).
- **Move and merge** (`lib/features/tables/domain/table_actions.dart`): `TableActions` (a keepAlive notifier, as T8's `RefundActions`): `move({required String orderId, required String tableId})` → `OrderMoved`; `merge({required String sourceOrderId, required String targetOrderId})` → `OrdersMerged(orderId: target, sourceOrderId, bill)`, the bill = `billAfter(catalog, dineIn, target.lines + source.lines (not voided), target.discounts + source.discounts)`. Both answer the target's document; a `CommandRejected` goes to the caller with its code.

### 6. Test helpers

- `test/helpers/till.dart`: `Till.seatTable(String tableName, {items})` (opens a dine-in order at the fixture's table, adds lines), `Till.sendRound(orderId)`; a table lookup by name from the fixture catalogue (`hungry_house_catalog.json` has Main Hall T1–T12, Outdoor O1–O4, Private Room P1–P2).
- `test/helpers/floor_fixtures.dart`: the fixture's table IDs by name, `openTableOrderJson(...)` for store seeding, taking lines (with statuses), rounds, `bill_printed_at`, guests and `seated_at`, the bill worked out with `billAfter` (T9c's `floorCatalog`, `b01FloorOrders`, `seedB01Floor`, `addBanquetHall` join this file in T9c).

## Tests

`test/features/tables/` and `test/features/order/`, on `Till` with `FakeSyncServer` (`test/helpers/till.dart`) where the server must agree:
- `floor_test.dart`: `FloorView.of` (free, seated, billed; two orders on one table take the earliest; occupied counts per area; a merged, paid, cancelled or voided order frees its table); `DiningBand` and `ringPercent` at 0, 17, 29, 30, 59, 60, 90 minutes; `TableDisplayChoice` toggling (third drops the older, the last stays).
- `move_merge_test.dart`: every `canPick` rule (seats vs guests, part-paid faded, merge's other seated table), `pick` undoing, `stillValid`.
- `table_ticket_test.dart`: a free table's first item opens a dine-in order at the table with the seats as guests and the service charge in its bill; send (one round, all unsent lines, `sent_at`); add after a send (a new unsent line, not merged into the sent one); takeaway flag on sent and unsent lines (the bill drops the service charge on them); void a sent line with approval (no `approval_missing` flag after `sync()`); print bill then add an item (billed → seated); void the order (the table is free; status `voided`, no flags after sync); cancel with nothing sent; clearing the last new item on a table that sent nothing cancels the order (status `cancelled`, reason "Cleared before sending", the table free); hold refused at a table; `seatAt` from the takeaway ticket (same order ID and number; the next takeaway takes the next number); the takeaway ticket never shows a table's order. Each synced to the fake server with no flags and the server's document equal to the tablet's.
- `table_actions_test.dart`: move (the order's `tableId`, the old table free); merge (target's lines, rounds in `sent_at` order, guests summed, earlier `seated_at`, source `merged`, both on the server after sync); merge refused for two bill discounts (`one_bill_discount_per_order`), both orders as they were; a merge refused by the server on sync refolds both orders back (the group fold); a pending merge folded again after the feed brings a change to the source.
- `floor_repository_test.dart` (`ApiHarness`, `FakeAdapter`): the request body (approval only when `approverId` is set), 409 `floor_changed`, 409 `table_in_use` with names, 403, 422, unreachable → each `FloorSaveFailure`; a save refreshes the catalogue.
- Every existing test and golden passes unchanged (the family and `billAfter` changes are mechanical for takeaway).

Runs: `fvm flutter analyze`; `fvm flutter test test/features/tables test/features/order test/features/checkout test/features/sync | tail -n 40`, then the whole `fvm flutter test | tail -n 40`.

## Checks before handing back

- The runs above pass; `fvm dart run build_runner build --delete-conflicting-outputs` run after the provider changes (generated files committed).
- No widgets added; the only `ui/` edits are the call-site moves to the family.
- Notes "T9b" in `notes-T9.md`: places and signatures for T9c–T9h (as notes-T8's "For T8b"), departures from this map with why.
- The report to the coordinator at most 15 lines, pointing to the notes.
