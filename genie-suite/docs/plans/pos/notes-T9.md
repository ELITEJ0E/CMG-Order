# Notes: T9 (tables and dine-in)

*One file for the slice, a section per part. After a compaction, read your part's section and its map before any code.*

## T9a: the table commands in `pos_rules`

### Progress

- [x] `commands.dart`: the six `deferredTo => 'T9'` gone, with the doc line "applies it with the tables (T9)"
- [x] `order_reducer.dart`: `apply`, `_change`, `_changeTicket` routing; `merge`, `_seat`, `_move`, `_voidLine`,
  `_setTakeaway`, `_atTable`, `_earlier`
- [x] `records.dart` (`recordsOf` for a merge), `sync_reducers.dart` (`apply` refuses a merge, `applyMerge`)
- [x] `order_document.dart`: `OrderLine.voided(reason)`, `OrderDocument.copyWith(type:)`
- [x] Shared cases: `tables`, `rounds`, `merge` run; `table_commands_test.dart`; `schemas_test.dart` merge pairs
- [x] Final runs (below)

### Places and signatures

All under `apps/pos-terminal/packages/pos_rules/`.

- `lib/src/sync/order_reducer.dart`:
  - `static (OrderDocument, OrderDocument) OrderReducer.merge(OrderDocument? into, OrderDocument? from,
    CommandEnvelope envelope, OrdersMerged command, ReducerContext context)`: answers (target, source). Right after
    `apply`.
  - `apply`: the `deferredTo` refusal stays (T10, T11, T15); after the staff checks an `OrdersMerged` throws
    `StateError('OrdersMerged changes two orders: OrderReducer.merge.')` (PHP's `LogicException`, same place).
  - `_change`: `OrderSeated`, `LineVoided`, `LinesTakeawaySet`, `BillPrinted`, `OrderMoved` join `RoundSent`'s arm to
    `_changeTicket(_assertOpen(order), …, staff)`; `OrdersMerged` joins the `StateError` arm.
  - `_changeTicket` gained `SyncStaffMember staff` (for `_voidLine`). Before `_assertNoPayment`: `RoundSent`,
    `BillPrinted` (`_atTable(order).copyWith(billPrintedAt/By)`), `OrderMoved` (`_move`). After it, in the switch with
    `command.bill`: `LineVoided` → `_voidLine`, `LinesTakeawaySet` → `_setTakeaway`, `OrderSeated` → `_seat`; then
    `_billed(changed.copyWith(split: null), …)` as the others.
  - New privates beside `_table`: `_seat`, `_move`, `_voidLine`, `_setTakeaway`, `_atTable`, `_earlier`.
    `_sendRound`, `_unsentLine`, `_table`, `_tableFlags`, `_assertMode` checked against PHP: the same.
- `lib/src/sync/sync_reducers.dart`: `SyncReducers.apply` throws `ArgumentError` for an `OrdersMerged`;
  `static (OrderDocument, OrderDocument) SyncReducers.applyMerge(OrderDocument? into, OrderDocument? from,
  CommandEnvelope envelope, ReducerContext context, {bool stored = false})` parses the envelope as `apply` does,
  calls `OrderReducer.merge`, maps a `RuleViolation` to `CommandRejected.violation`; an `ArgumentError` for any other
  command. Exported with the class (barrel `show SyncReducers`, unchanged).
- `lib/src/sync/records.dart`: `recordsOf` of an `OrdersMerged` → `[RecordRef(order, orderId),
  RecordRef(order, sourceOrderId)]` (target first), before the generic `OrderCommand` arm.
- `lib/src/sync/documents/order_document.dart`: `OrderLine.voided(String reason)` (status `transitionTo(voided)`, so
  an `IllegalTransition` for a voided line; `discountId` null, `voidReason` set; PHP's `OrderLine::voided`);
  `OrderDocument.copyWith` gained `OrderType? type` (`OrderSeated` makes the order dine-in).
- Tests: `test/sync/cases/{tables,rounds,merge}_test.dart`; `test/sync/table_commands_test.dart` (12);
  `test/sync/support/sync_cases.dart`: `runFiles` + `tables`, `rounds`, `merge`; `deferredFiles` and
  `deferredCommands` lose them; `checkCase` sends a merge case to `_checkMergeCase` (asserts one command, an
  `OrdersMerged`; `applyMerge`; compares `{into, from}`; each expected side reads back); public helper
  `mergeSide(Json? pair, String key)` → `OrderDocument?`. `test/sync/schemas_test.dart` "what the Dart code writes"
  applies a merge case through `applyMerge` and checks both sides against `order.schema.json`.

### Decisions and departures from the map

- **Merge refusal order is PHP's, not the map's.** PHP (`OrderReducer.php` 1212–1302): staff checks,
  `merge_same_order`, `order_not_found` (target, then source), **then `assertMode` on both** (`training_mode`), then
  per side (target first) `order_closed`, `order_not_open`, `order_not_dine_in`, `order_has_payment`, then
  `tax_invoice_exists`, `line_exists`, `discount_applied_twice`, `one_bill_discount_per_order`. The map put the
  training check after the per-side checks; ported as PHP.
- **The source keeps nothing but its table.** The map said "its lines and discounts as they were"; PHP empties them:
  `lines`, `discounts`, `rounds` `[]`, `split` and `member` null, `bill` and `server_bill` zero, `bill_printed_*` null,
  `merged_into` the target, `closed_at/by` set, `closed_business_date` untouched, its own flags untouched, revision
  + 1. The target also joins both notes with `\n` (blank ones left out), which the map did not list.
- **Stable round order.** PHP's `usort` is stable; Dart's `List.sort` is not, so the sort is over indexes with the
  index as the tie-break (target's rounds first at the same `sent_at`). No `package:collection` dependency added.
- **`SyncCommand.parse` never threw for the six** (the classes already parsed; the `UnsupportedCommand` came from
  `recordsOf` and `OrderReducer.apply` through `deferredTo`). The map's third test is written as: the six have
  `deferredTo == null` and `recordsOf` names their order; `SplitSet` still has `deferredTo == 'T10'` and `recordsOf`
  throws `UnsupportedCommand`.
- `schemas_test.dart` was not in the map: its "what the Dart code writes" group runs every case of `runFiles` through
  `SyncReducers.apply`, and failed on merge.json's pairs (`order.id is missing`) until it learned `applyMerge`.
- No new rejection or flag codes: every code PHP uses was already in `rejection.dart` / `flags.dart`.
- PHP behaviour worth knowing: `BillPrinted` and `OrderMoved` work on a part-paid table (before `_assertNoPayment`);
  `OrderMoved` to its own table changes nothing but revision and `changed_at`; `LinesTakeawaySet` refuses
  `order_not_dine_in` (a takeaway's lines are takeaway already); `LineVoided` checks no table (any order with a sent
  line), and drops the item discount pinned to the voided line.

### Tests and final runs

- Case files newly run: `tables.json` 25, `rounds.json` 26, `merge.json` 20 (71, nothing skipped);
  `split.json (applied here already)` now 23 (its `OrderSeated` / `BillPrinted` cases run there).
- pos_rules: `fvm dart analyze` no issues; `fvm dart test` **2703 pass, 0 skipped** (was 2603).
- App: `fvm flutter analyze` no issues; `fvm flutter test` **650 pass** (unchanged).
- `grep -rn "'T9'" lib test` in pos_rules: nothing.

### For T9b (what the app's domain will call)

- **Outbox** (`features/sync/domain/sync_outbox.dart:89`): today it takes `recordsOf(...).first` and
  `SyncReducers.apply`; for an `OrdersMerged` `apply` now throws `ArgumentError`. Branch on the command: read both
  refs (`recordsOf` gives `[target, source]`), `SyncReducers.applyMerge(target, source, envelope, context)`, store
  both, answer the target, record both refs for the envelope.
- **Fold** (`features/sync/data/record_store.dart:143`): a merge envelope is now skipped there (`on ArgumentError`),
  so a pending merge does not fold onto either order until T9b folds it with `applyMerge` (both records together).
  `core/database/outbox_refs.dart` already stores whatever `recordsOf` names: both orders.
- Commands to build: `OrderSeated(orderId, tableId, guests, bill)`, `RoundSent(orderId, roundId, lineIds)`,
  `LineVoided(orderId, lineId, reason, bill)` (approval `void_sent_line`, else flagged),
  `LinesTakeawaySet(orderId, lineIds, takeaway, bill)`, `BillPrinted(orderId)`, `OrderMoved(orderId, tableId)`,
  `OrdersMerged(orderId: target, sourceOrderId, bill)`; the bills from `OrderDocument.billAt(charges)` on the changed
  lines (for a merge: the joined lines and discounts, as `merge` builds them).
- Refusals the UI will meet: `order_at_table` (seat an order already at a table), `order_not_dine_in`,
  `table_not_found`, `line_not_sent` (void an unsent line: remove it), `line_voided`, `round_exists`,
  `line_already_sent`, `merge_same_order`, `order_has_payment` (seat, void, takeaway, merge; not print or move),
  `tax_invoice_exists` (a source with a request), `discount_applied_twice`, `one_bill_discount_per_order`,
  `training_mode`. Flags: `table_occupied`, `table_inactive` (seat, move, open), `sent_lines_cancelled` (cancel).
- The reducer context needs `tables` (`FloorTable`) and each order's table for `tableTaken` (already in
  `ReducerContext`, B9's port in T4).

## T9b: the app's data and domain for tables

### Progress

- [x] Catalogue `reducerTables`, `areas`, `floorVersion`; reducer context's tables and orders' `tableId` / `status`
- [x] Outbox and fold take a merge (`applyMerge`, the group fold)
- [x] Fake sync server: merge, context tables, `PUT /floor`
- [x] `billAfter(catalog, type, …)`; `Ticket` rounds, `tableId`, `anySent`, voided left out
- [x] `TicketSource` family; table actions; `seatAt`; call sites moved
- [x] Tables domain: `FloorView`, `MoveMerge`, `TableActions`, `FloorDraftSave`, table display; `FloorRepository`
- [x] Test helpers (`Till.seatTable`, `table`, `sendRound`; `test/helpers/floor_fixtures.dart`); tests (70 new)
- [x] Final runs: `fvm flutter analyze` clean; `fvm flutter test` 720 passed (baseline 650). pos_rules unchanged, not run.

### Places and signatures (all under apps/pos-terminal)

- `lib/features/catalog/domain/catalog.dart`: `areas`, `floorVersion`, `table(id)` → `({area, table})?`, `reducerTables()`.
- `lib/features/sync/domain/local_context.dart`: context `tables`; each `OutletOrder` carries `tableId` (document JSON) and `status` (column; an unknown status reads as `cancelled`, so not open).
- `lib/features/sync/domain/sync_outbox.dart`: `OrdersMerged` goes through `applyMerge`; its answer is the target's document.
- `lib/features/sync/data/record_store.dart`: `_foldOnto` → `_foldGroup` when any pending command is a merge: folds every order a merge links (transitively) together, commands in sequence.
- `lib/features/order/domain/ticket_source.dart`: `sealed TicketSource`, `TicketSource.of(order)`, `TakeawayTicket()`, `TableTicket(tableId)`.
- `lib/features/order/domain/ticket_controller.dart`: family `ticketControllerProvider(source)`; `send()` → units sent (0: no command), `setTakeaway(lineIds, takeaway:)`, `setAllTakeaway(takeaway:)`, `voidLine(lineId, ReasonChoice, Approval)`, `printBill()`, `voidOrder(ReasonChoice, Approval)`, `seatAt(tableId)` → `OrderDocument?` (takeaway only), `TicketController.clearedBeforeSending`.
- `lib/features/order/domain/ticket.dart`: `Ticket.rounds`, `tableId`, `anySent`; `OrderTicket.lines` leaves voided lines out; `DraftTicket.tableId`.
- `lib/features/order/domain/order_bill.dart`: `billAfter(catalog, type, lines, discounts)`.
- `lib/features/tables/domain/table_orders.dart`: `isAtTable`, `tableOrderOf` (earliest seated), `seatedBefore`.
- `lib/features/tables/domain/floor.dart`: `TableState`, `DiningBand.of` / `ringPercent`, `FloorTableView`, `FloorArea`, `FloorView.of(catalog, open)`, `floorViewProvider` (null without catalogue), `diningClockProvider`.
- `lib/features/tables/domain/move_merge.dart`: `MoveMergeMode`, `MoveMergeStep`, `MoveMerge(mode, {from, to})`, `MoveMerge.picked(mode, tableId)`, `canPick`, `pick`, `unpickFirst`, `unpickSecond`, `stillValid`.
- `lib/features/tables/domain/table_actions.dart`: `tableActionsProvider.notifier` → `move(orderId:, tableId:)`, `merge(sourceOrderId:, targetOrderId:)`, each answering the target's `OrderDocument`, refusals as `CommandRejected`.
- `lib/features/tables/domain/floor_draft_save.dart`: `FloorDraftSave{staffId, approverId?, floorVersion, areas}`, `FloorDraftArea{id?, name, tables}`, `FloorDraftTable{id?, name, seats, shape, x, y, rotation}`.
- `lib/features/tables/data/floor_repository.dart`: `floorRepositoryProvider.save(draft)` → `FloorSaved{floorVersion, catalogVersion}` or a `FloorSaveFailure`: `FloorOffline`, `FloorChanged`, `FloorTablesInUse(names)`, `FloorTraining`, `FloorNotAllowed`, `FloorInvalid(errors)`, `FloorFailed(failure)`; a save refreshes the catalogue.
- `lib/core/settings/device_settings.dart`: `TableDisplay{amount, diningTime, guests}`, `TableDisplayChoice` (`standard`, `of`, `shows`, `toggle`), `DeviceSettings.tableDisplay`; store key `device.tableDisplay`; `DeviceSettingsController.setTableDisplay`. `lib/features/tables/domain/table_display.dart`: `tableDisplayProvider` (`toggle(display)`), re-exporting both types.
- Tests: `test/features/order/table_ticket_test.dart`, `test/features/tables/{floor,move_merge,table_actions,floor_repository}_test.dart`; helpers `test/helpers/floor_fixtures.dart` (`tableIdOf`, `seatsOf`, `tableLine`, `roundJson`, `openTableOrderJson`, `openTableOrder`), `Till.table(name)`, `seatTable(name, {codes})`, `sendRound(orderId)`. A table test needs `FakeSyncServer()..catalog = hungryHouseCatalogJson()` (the test catalogue has no areas). Through `Till`, use items with no required modifier groups (`BUR-00x`, `SID-00x`), or the server flags `options_invalid`.

### Decisions and departures from the map

- `MoveMerge.from` (constructor) is `MoveMerge.picked`: a constructor named `from` clashes with the field `from`. Added `unpickFirst()` / `unpickSecond()` for the bar's chips.
- `seatAt` answers `OrderDocument?`: null (and no command) when the takeaway ticket has no order yet.
- `removeLine` answers null (no Undo) when removing the last line of a table that sent nothing cancels the order ("Cleared before sending", decision 4 (a)), the same submit as the removal.
- `setTakeaway` sends only lines whose flag differs (and none voided); nothing to change sends no command.
- The takeaway ticket shows only open takeaway orders (`_belongs`): a table's order never reaches it.
- `TableActions.merge` works the bill out on the joined lines and discounts; a bill that breaks a rule (two bill discounts) throws `CommandRejected.violation(...)` with `one_bill_discount_per_order` before anything is sent.
- A pending merge refolded after another device changed the source is accepted by the server with a `bill_differs` flag (the tablet's bill lacks the other device's line): the test asserts that, rather than no flags.
- The table display lives in core settings beside `NavLayout` (a device setting, kept with the others), with `tableDisplayProvider` in tables/domain. `TableDisplayChoice.of` keeps each once and the newest two; none reads as the default.
- `diningClockProvider` reads the wall clock (`wallClock` value, else `clock()`).
- The fake server's `PUT /floor` makes a new `floor_version` and catalogue `version` with `newId()`.
- `build_runner` also rewrote hashes in `order_history.g.dart` and `device_repository.g.dart` (generated churn, kept).
- Extra `source` parameters (default `TakeawayTicket()`) on `tapMenuItem`, `openItemSheet`, `removeTicketLine`, `editTicketLine`, `runTicketAction`, `showCancelOrderDialog`, `showClearNewItemsDialog`, `showOrderMenu`.
- `test/features/catalog/catalog_photos_test.dart` ("a new catalogue version fills again…") failed once in a full run and passed alone three times and in the next full run: a timing flake, not from this part.

### For the screens (T9c–T9h)

- T9c (floor): `ref.watch(floorViewProvider)` (null: no catalogue), `diningClockProvider` for the dining time and `FloorTableView.band(now)` / `DiningBand.ringPercent`, `tableDisplayProvider` and `.notifier.toggle(display)`; per area `occupied`. A tile tap opens `TableTicket(table.id)`.
- T9d (table ticket): `ticketControllerProvider(TableTicket(id))`; reuse `order_actions.dart` / `order_menu.dart` helpers with `source:`; `send()`, `setTakeaway`, `setAllTakeaway`, `voidLine` (approval `voidSentLine`), `printBill()`, `voidOrder` (approval `voidUnpaidOrder`), `cancel(reason)` when `!ticket.anySent`, `clearNew()`; `Ticket.rounds`, `anySent`; `hold()` throws `order_at_table`.
- T9e (floor edit): `FloorDraftSave` from the editor's draft (`approverId` from an `editFloorPlan` approval), `floorRepositoryProvider.save`; each `FloorSaveFailure` to its message; `FloorChanged` drops the draft (decision 3 (a)); offline (`FloorOffline`) blocks the edit (decision 2 (a)).
- T9f (move/merge): `MoveMerge` state over `floorViewProvider`; `canPick` fades, `stillValid` before Confirm; `tableActionsProvider.notifier.move` / `merge`; on a `CommandRejected` show its code's message.
- T9g (takeaway to table): `ticketControllerProvider(const TakeawayTicket()).notifier.seatAt(tableId)`; the next takeaway number follows.
- T9h (checkout from a table): checkout already reads `TicketSource.of(order)`; paying a table's order frees the table (`pay` sends unsent lines as a round).

## T9c: the floor board

**Done (built, analyzed, tested):**
- `lib/features/tables/domain/floor_board.dart` (+ `.g.dart`): `FloorBoard`, `FloorCamera`, `FloorCameraMath` (safe, content, clamp, fit, step, zoomTo, dotPitch, jsRound), `floorAreaProvider` (`select`), `floorCamerasProvider` (`put`, `drop`, `reset`), `serviceViewKey`. All of the map's §1 checks pass in `test/features/tables/floor_board_test.dart` (18 tests).
- `lib/features/tables/ui/`: `tables_page.dart` (replaces the placeholder), `floor_viewport.dart` (`FloorViewport`, `FloorViewportController`, `FloorZoomPill`, `FloorFloat`), `floor_tile.dart`, `floor_area_switch.dart`, `floor_key.dart`, `table_display_menu.dart`, `floor_header.dart`, `floor_toast.dart`, `tables_words.dart`, `table_ticket_page.dart` (stub that T9d replaces). Route `table/:tableId` (name `table`) is in `lib/app/router.dart`. The lock KPI reads "{occupied} / {total}" (`lock_page.dart`). 38 `tables…` strings are in the en/ms/zh ARBs (ms/zh marked `x-review`), and gen-l10n has been regenerated.
- C4 hooks: `_header()`, `_startMode(MoveMergeMode)` (T9f) and `_editFloorPlan()` (T9g) in `tables_page.dart`. Both only close popovers for now.
- Tests: `test/features/tables/tables_page_test.dart` (every screen case in the map, 16 tests) passes, and so do the lock tests, extended with "7 / 18" and "–" in `test/features/lock/lock_page_test.dart`. Fixture additions in `test/helpers/floor_fixtures.dart`: `prototypeT9`, `banquetHallId`, `addBanquetHall`, `floorCatalog({banquet})`, `b01FloorOrders`/`b01FloorOrderJson`, `seedB01Floor`, `storeServerOrders(db, jsons)`, and `openTableOrderJson`'s `defaultOptions`/`catalog`. New `test/helpers/floor_screen.dart`: `floorDatabase`, `pumpFloor`.
- Goldens: the 10 new ones in `test/goldens/t9c_golden_test.dart` are rendered. Measured against the references: b01 worst text gap 1 px (the zoom pill's 1px edge was fixed); b28 is byte-equal to b01; b36 has 0 px gap; b23 matches except the expected missing "2 QR" item (C5); b21 and b24 tiles, pill and area switch are within 1 px; t9c_lock_occupied's "7 / 18" is within 1 px of a01's figure. The header title's top edge is 1 px higher than the reference (anti-aliasing). Measurement tools: `/private/tmp/claude-502/s/647048544139/scratchpad/t9c/` (measure.py, pair.py, spec_b01/b23/b36/b21/b24.py).

**Departures from the map (with why):**
- `FloorZoomPill` takes the controller, not a viewKey. `FloorViewportController` was added, with `farZoom`, as T9g asked. `floorCamerasProvider.drop` was added.
- A drag follows the finger from touch-down: a `Listener` records the down point, and `_onScaleStart` replays the slop. Otherwise Flutter's scale recogniser drops about 18 px of every drag, which is visibly wrong next to the prototype.
- No spinner while the catalogue loads, only the bare floor fill. An endlessly animating spinner hung `drawer_flows_test`'s cold-start case (catalogue never loads, so pumpAndSettle times out), and the local read takes a moment. With no catalogue stored, the floor shows "No tables set up yet." (C9).
- The fixture's lines stay `sent` in collected rounds. The Key panel is a labelled semantics container, not a dialog role.

**Finished 2026-12-16:** the ten goldens that the Tables page draws behind (eight in `shell_golden_test.dart`, t3's g17, t4's blocked outbox banner) regenerated with the user's approval; only the page behind changed, the chrome and cards are pixel-equal. `fvm flutter test`: 767 passed; analyze clean. Measurements: [notes-T9c-measurements.md](./notes-T9c-measurements.md).

## T9d: the table's ticket

Built 2026-12-16 from [slice-T9d.md](./slice-T9d.md). Measurements: [notes-T9d-measurements.md](./notes-T9d-measurements.md). `fvm flutter analyze` is clean; `fvm flutter test`: 802 pass.

### For T9e

- `OrderScreen(source:)` (`order/ui/order_screen.dart`) is both tickets' screen. Its `onSentLine` and `onPrintBill` are `showNotYet`: put the sent-line dialog and `printBill()` there.
- `TicketPanel(source:, ticket:, catalog:, onSentLine:, onPrintBill:)`; its lines are in `ticket_lines.dart` (`TicketLines`, one pinned band per section), its footer in `ticket_footer.dart` (`TicketFooter`; a table's buttons are `_TableButtons`).
- `TablePage(tableId:)` (`tables/ui/table_page.dart`), routes `table` and, nested, `table-checkout` (`orderId`). `CheckoutPage._back` pops to the ticket; with nothing to pop it goes to `takeaway`, which T9e changes for a table.
- `showOrderMenu(anchor, ref, source:)`: at a table it is titled "Table T3" with the order number under it and has no Held orders row. T9e replaces it with b37's menu.
- `showTableDiningMenu(anchor, ref, TableTicket)`, `showPickTableDialog(context, items:)` → table ID, `sendTableTicket(context, ref, TableTicket)`.
- `PosSegmented<T>(segments: [PosSegment(value:, label:, icon:, accented:)], value:, onChanged:)`.
- `l10n.tableTitle(floor, tableId)` → "Table T3", or "Table" when the floor doesn't know it. `floorToastPlacement(context)` is T9c's.
- Domain: `Ticket.allTakeaway`, `Ticket.sentRounds` → `SentRound(round, lines, isServed(line), served)`.
- Tests: `t3OrderJson(catalog, unsent:, wedgesTakeaway:, sent:)`, `t3LineId(n)`, `withCardPayment(order)`, `storeTraining(db)`, `everyTableSeated(catalog)` in `floor_fixtures.dart`; `pumpTable`, `pumpFloorOrders`, `pumpStore`, `openTable` in `floor_screen.dart`. `tableLine` takes `options` (by name, with quantities) and `note`. `openTableOrderJson`'s outlet is not `testDevice`'s, so a command on such an order is refused; `t3OrderJson` uses this till's.

### Bugs found

- **A seated table opened as an empty ticket** (T9b, `ticket_controller.dart`): `build()` called `_changed()`, which set the order when the floor had already read it, then returned `NoTicket()` over it. `build` now returns `_orderNow()`'s order. T9b's tests missed it because they never open a ticket with the orders loaded. Test: "a seated table's tile opens its order".
- **A new line stopped 38 px short of view** once the list had sections: `Scrollable.ensureVisible` counts a pinned band twice inside `SliverMainAxisGroup`. `TicketLine._reveal` measures it instead. c07 caught it and is unchanged.

### Departures from the map

- `source` is required on every action, with no default, so a call site can't fall back to the takeaway ticket.
- `PosSegmented` has no size: both uses are 40 tall with 16 text.
- "End training first." is T8's key, renamed `trainingEndFirst` (was `refundTraining`) and shared (call 14).
- Pick a table's areas are 32 apart, as b29 measures (the map says 16). Pick tiles reuse `tablesSeats`.
- The item sheet's trash icon is 28 and, when editing, the commit's side padding is 16 (b32). At 24 "Update item, RM 25.80" was cut to "RM 25.…".
- "Sent to kitchen for {table}" and the menu's subtitle take the whole "Table T3", so a table without a name still reads.
- In the goldens the combos are seeded without "Mild", which the references' tickets don't show; b32's has it, since its sheet does.

### Open

- `t5_item_edit` remade with the user's approval (2026-12-16): the trash is left of the commit and bigger (call 4, b32).
- The item sheet's Quantity stepper is 5 px narrower than R in c03–c06 and b32 (T5's); fixing it changes four approved goldens, so it is left.
- `ms` and `zh` strings need a native speaker's review, as marked.

## T9e: sent lines, the table's menu and its checkout

Built 2026-12-16 from [slice-T9e.md](./slice-T9e.md). Measurements: [notes-T9e-measurements.md](./notes-T9e-measurements.md).

### Places and signatures (under apps/pos-terminal/lib/features)

- `tables/ui/sent_line_dialog.dart`: `showSentLineDialog(context, ref, source: TableTicket, lineId:)`. It follows the ticket, closes when its line is gone, and is off once the order holds a payment. It pops with the line to void.
- `order/ui/void_flows.dart`: `voidSentLine(context, ref, line, source:)`, `voidTableOrder(context, ref, source:)`. Both approve through `_approveVoid` (reasons `ReasonKind.void2`).
- `order/ui/serving_option.dart`: `ServingOption(takeaway:, onChanged:)`, the item sheet's and the dialog's. `PosSegmented.onChanged` may be null: off, at half opacity.
- `order/ui/order_actions.dart`: `printTableBill(context, ref, TableTicket)`, `ticketRefused(l10n, code)`.
- `order/ui/order_menu.dart`: the table's rows (b37). `order/ui/ticket_line.dart`: `TakeawayTag(iconSize:)`, public.
- `checkout/ui/checkout_page.dart`: `CheckoutScope.back(context, order)`; a table's finish, and an order gone elsewhere, go to `tables` with the toast at the floor's placement.
- Tests: `test/features/tables/table_order_actions_test.dart`, `test/features/checkout/table_checkout_test.dart`, `test/goldens/t9e_golden_test.dart`. `t3OrderJson` takes `burgerTakeaway`, `number` and `note`.

### For T9f

- `startMoveFromTicket(context, ref, tableId)` (`tables/ui/move_merge_flow.dart`) has its three checks and stops there: **until T9f adds the last step, Move table on a movable order closes the menu and does nothing**. Add the floor in Move mode with this table picked (b07), and its test.
- Its strings `moveTableNewItems` and `moveTableNoOrder` exist. The second takes the bare name ("T3"), not "Table T3".
- After leaving the ticket, a toast needs `floorToastPlacement`, read before the navigation, as `void_flows.dart` does.

### Bugs found

- **Checkout's order note looked wrong** (T6, `checkout_bill.dart` `_Note`): 16 px text on white. e21 has 14 px bold, #92400E with its icon, on #FFFCF2. Fixed. It shows on takeaway orders too; no earlier golden has a note at Checkout.

### Departures from the map

- ⋯ stays on a table whose order has every line voided, with Move table and Cancel order. The map shows ⋯ only with lines, which would leave such a table seated with no way to free it.
- Strings take the whole "Table T3" (`tableTitle`), as T9d's do, in place of a second string for a table with no name.
- A void refused in training says "End training first." (call 21), not the general refusal.
- With no void reasons set up, Void says "No reasons set up in Back Office." and opens nothing.
- T9d's test "a sent line's tap is not built yet, nor Print bill" is removed: both are built, and tested in `table_order_actions_test.dart`.

### Open

- `ms` and `zh` strings need a native speaker's review, as marked.
- The Paid card's row labels are #334155 where e15 and e35 have #4B5565 (T6's). Fixing it changes the approved e15, so it is left.

## T9f: move and merge on the floor

Built 2026-12-16 from [slice-T9f.md](./slice-T9f.md). Measurements: [notes-T9f-measurements.md](./notes-T9f-measurements.md). `fvm flutter analyze` is clean; `fvm flutter test`: 888 pass (836 before), no existing golden changed.

### Places and signatures (under apps/pos-terminal/lib)

- `features/tables/domain/move_merge_session.dart`: `TilePick` (moved here from `floor_tile.dart`), `MoveMergeState(picks, busy:)` with `pickOf(table, floor)`, `moveMergeSessionProvider` (null out of the mode) with `start(mode, from:)`, `tap(id)`, `unpickFirst()`, `unpickSecond()`, `end()`, `confirm()` → `MoveMergeDone(mode, from, to)`, `MoveMergeChanged()` or `MoveMergeRefused(code, from, to)` (table names), or null when there was nothing to confirm.
- `features/tables/ui/move_merge_bar.dart`: `MoveMergeBar(session:)`, in `TablesPage._header`'s slot. `move_merge_words.dart`: the title, step, Confirm and toasts. `move_merge_flow.dart`: `confirmMoveMerge(context, ref)`, `startMoveFromTicket(context, ref, tableId)`.
- `features/tables/ui/floor_tile.dart`: `pick` draws the rings (`_PickRing`) and the fade; a faded tile is in an `IgnorePointer`.
- `app/router.dart` `onSelect`: any tab but Tables ends the mode. Signing out ends it too (the session listens to `signedInStaffProvider`).
- The toasts use T9c's `floorToastPlacement`.
- Strings: `tablesMove…`, `tablesMerge…`, `tablesMoveMergeChanged`, `tablesUndoPick`; reused: `tablesMoveTable`, `actionCancel`, `trainingEndFirst`, `moveTableNewItems`, `moveTableNoOrder`.
- Tests: `test/features/tables/move_merge_session_test.dart` (24), `move_merge_screen_test.dart` (18), `test/goldens/t9f_golden_test.dart` (10). `discountBills(tester, container)` in `floor_screen.dart` puts a bill discount on T3 and on T8. b01's orders are now at `testDevice`'s outlet, so a command applies to them; their counter and device stay another's, or this till's next number would be T1-0408 and b29 would change.

### How T4 and T9 draw

T9c's fixture keeps both seated with no QR badge. So they can be picked in step 1 and in Merge's step 2 (b03, b08, b09, b10: a ring where R fades them), and are faded in Move's step 2, as R.

### Departures from the map

- The rings are boxes under the tile, not `BoxShadow`s: Flutter's shadow spread keeps the corner radius, CSS's grows it.
- The fade's `Opacity` is there only on a faded tile. Even at 1 it is a layer of its own, which changed b24's edges.
- `unpick(…)` is two methods, as `MoveMerge` has. `startMoveFromTicket` is not async, as nothing in it waits.
- A confirm that fails with anything but a refusal still ends the mode (`finally`), so it can't stay busy.
- A small primary button's label is 700, not 800 (`pos_button.dart`): b03's and b05's Confirm measure 700. The one other small primary is the clock dialog's "Clock in", which no golden shows.

### For T9g

- **Opening the floor editor must end the mode**: call `ref.read(moveMergeSessionProvider.notifier).end()` in `_editFloorPlan()` (`tables_page.dart`). ⋯ is not on screen in the mode, so today nothing opens the editor from it, but the session would outlive the page.
- The editor's tiles, if it reuses `FloorTile`, leave `pick` at `none`.

### Open

- `ms` and `zh` strings need a native speaker's review, as marked.
- Move table from the floor's header doesn't check for new items, as the ticket's does: they stay on the order, not sent, and move or merge with it (tested, `move_merge_screen_test.dart`). The map asks for the check only from the ticket.

## T9g: the floor plan editor, entering it and its tools

Built as the map says; 12 new goldens, and two bugs of T9c's viewport fixed (below). Measurements: [notes-T9g-measurements.md](./notes-T9g-measurements.md) (worst gap 2 px, the bar's Undo and Discard texts; all else at most 1).

### Places and signatures

- `domain/floor_geometry.dart`: `FloorGeometry` (`snap`, `onGrid`, `fits`, `nearestClear`, `alignment`, `landing`, `guides`, `seatsFor`), `FloorGuide`.
- `domain/floor_draft.dart`: `DraftArea`, `DraftTable`, `FloorPick` (`NoPick`, `OnePick`, `GroupPick`), `DraftOutcome`, `DraftResult`, `FloorDraft`.
- `domain/floor_editor.dart`: `FloorEditorStart {approverId, areaId}`, `EditorTool`, `FloorEditorState`, `floorEditorProvider(start)`: `edit(FloorDraft -> DraftResult) -> DraftOutcome?`, `change(FloorDraft -> FloorDraft)`, `setTool`, `setSaving(saving:)`, `keepApprover`; `floorEditBlockProvider`.
- `ui/floor_editor_entry.dart`: `openFloorEditor(context, ref, {required areaId})`.
- `ui/floor_editor_page.dart` (`FloorEditorPage(start:)`), `floor_edit_bar.dart`, `floor_studio_panel.dart`, `editor_table_tile.dart` (`EditorTableTile`, `StampGhost`), `editor_gestures.dart`, `floor_editor_words.dart` (`draftOutcome`, `shapeName`, `pickedNames`, `floorEditBlock`).
- Route `floor-editor` at `/tables/edit`; its `redirect` sends a visit without a `FloorEditorStart` to the floor.
- `floorCamerasProvider.notifier.dropEditor()`, `editorViewKey(areaKey)` in `floor_board.dart`.
- Tests: `test/helpers/floor_editor_screen.dart` (`pumpFloorEditor`, `openEditor`, `editorStart`, `draftOf`, `tileFinder`, `stampFinder`, `onScreen`, `dragTo`, `seatedOrderJson`).

### Shared widgets changed (defaults the same, no existing golden moved)

- `PosStepper(style: PosStepperStyle.panel)`.
- `PosButton(iconSize:, disabledOpacity:)`.
- `TileRing` in `floor_tile.dart`, public (was `_PickRing`).

### Bugs of T9c found and fixed in `floor_viewport.dart`

Both from one cause: the first view of an area is worked out during layout, and what reads it was built before that.
- The zoom pill kept the last percentage (or "100%") after opening a floor or changing area, until the next zoom or rebuild. **The committed golden `b21_banquet_hall.png` shows it: "100%" over a 70% floor; the reference says "70%".** Remade with the user's approval (2026-12-16). Only the number differs.
- A floor whose Fit is below 60% (tables from corner to corner) threw "setState() called during build" on opening.
The controller now tells its listeners after the frame. Covered by "the bar's tabs switch area" and "a floor whose Fit is the far view" in `floor_editor_screen_test.dart`, which fail without it.

### Departures from the map

- `FloorGeometry` uses T9c's `FloorBoard` for the board's and tables' sizes instead of declaring them again.
- The controller has `edit` and `change` taking a function, not one method per edit: the draft already has them all.
- The stamp's ghost is drawn last in the page's unclipped stack, not in an `Overlay`.
- The bar's ghost buttons have a 1.5 px border, not 1: b12's edges and widths measure so.
- `openFloorEditor` takes the area: the page knows which one it shows.
- `floorEditorCatalog()` wasn't needed: T9c's `floorCatalog()` already has T9 as a Circle (4 seats, not 2; T9 is locked, so no seats show).
- Deleting a table is refused while another saved table has taken its saved name in this draft (rename T1 to X1, T5 to T1, delete X1): the server would refuse that save. A toast, `SavedNameReused`, with a string the map doesn't have.
- The ⋯ menu says why under the row in training too, not only offline.
- `controller.reveal` keeps T9c's 16 px and 200 ms (the map says 24 and 240).

### For T9h

- `FloorEditBar`: `onAddArea` and `onSave` do nothing, `onDiscard` is `_leave` in `floor_editor_page.dart`, which `PopScope` also calls.
- Saving: `setSaving(saving: true)` stops every edit and turns the bar's other buttons off (Save itself stays on: T9h draws its busy state); `keepApprover(id)`; `FloorEditorState.approverId`, `.floorVersion`.
- Draft: `addArea(name)`, `selectArea(key)`, `hasAreaNamed(name)` through `change`, `changed`, `toSave(staffId:, approverId:, floorVersion:)`.
- The floor's area on leaving: `floorAreaProvider.notifier.select`; T9g leaves it as it was.

### Open

- The Malay and Chinese strings need a native speaker's review (`x-review`).
- A table switched off by an earlier save keeps its name on the server, and the app doesn't know it: renaming a table to it passes here and the save answers 422 (T9h's `FloorInvalid`).
- Not tried on a device: the keyboard over the name field, and two-finger pinch by hand.

## T9h: the floor editor's areas, the banquet floor, and saving

Built as the map says; 7 new goldens (the map's 6 and `t9h_save_name_refused`), no existing one changed. Measurements: [notes-T9h-measurements.md](./notes-T9h-measurements.md) (worst gap 3 px, b16's placeholder, the shared text field's; b17 and b22 at most 2, the bar's texts as in b12).

### Places and signatures

- `ui/add_area_dialog.dart`: `showAddAreaDialog(context, {required taken}) → Future<String?>`, `AddAreaDialog`.
- `ui/floor_editor_save.dart`: `addFloorArea`, `saveFloor`, `discardFloor`, each `(context, ref, FloorEditorStart start)`: the editor's provider is a family by its start.
- `ui/floor_save_words.dart`: `floorSaveFailure(failure, sent)`, `tableNames(names)`.
- `domain/floor_editor.dart`: `FloorEditor.save() → Future<FloorSaveAttempt?>` (`({result, sent})`; null while another save runs), `areaAfter(FloorSaved)`, `keepApprover(id)`; `FloorEditorState.sendApprover`.
- `data/floor_repository.dart`: `FloorInvalid.refusedTableNames(sent)`.
- `ui/floor_toast.dart`: `floorEditorToastPlacement(context)`, the editor's toasts (T9g's, shared now). `FloorStudioPanel.room` (was `FloorEditorPage.panelRoom`).
- Tests: `test/features/tables/floor_editor_areas_save_test.dart`, `test/goldens/t9h_golden_test.dart`; helper `FakeFloorServer` (`saves`, `failures`, `hold`, `backOffice`, `refreshes`, `overrides`) and `storeCatalog` in `test/helpers/floor_editor_screen.dart`.

### How a save runs

- `save()` marks the editor as saving, sends the draft with the opening `floor_version`, then waits until the app reads the catalogue stored after it (`_redrawn`), so the floor never opens on the old plan for a frame. It stays "saving" when the editor is to close, so the bar doesn't flash back.
- A new area is found after the save by its place in the list, only when the catalogue read is the saved one (`floor_version`); when its fetch failed, the floor shows the area the editor opened on.
- After `FloorNotAllowed`, the next saves name the approver even when this tablet thinks the person signed in holds the permission (`sendApprover`): the server just said otherwise.

### Bug of T9c found and fixed in `floor_viewport.dart`

The floor page stays alive under the editor, not laid out. Dropping its views (`floorCamerasProvider.reset()`, which only T9h calls) fitted it at once to the tables it had, the old ones, and kept that. A dropped view now opens at its Fit at the next layout. Covered by "the floor opens at the Fit of what was saved", which fails without it.

### Departures from the map

- The save itself is in the editor's controller, not in the UI flow, with `setSaving` gone: it waits on the server and the store, and must hold when the page goes meanwhile. T9g's test "while saving nothing can be changed" is now T9h's "while it runs, nothing else does", on a real held save.
- A 422 that names a table says which: "The floor plan wasn't saved: the table name X9 can't be used. Rename it and save again." (`floorEditorSaveNamesRefused`, not in the map). The server's error fields name the table's place in what was sent. Any other 422 has the map's words.
- `floorEditorSaveTraining` isn't there: `trainingEndFirst` says the same, as at the editor's entry.
- A failed save's toast stays 5 s (the toasts' time with an action), not 2.6: these are one or two sentences to read.
- The "already an area name" toast sits above the keyboard, which is open while a name is typed.
- The dialog's Add area is a keycap only while it is on: b16 draws it flat while off. (e16's Send keeps its lip while off; the shared button was left as it is.) Cancel is padded 25.5, not 24, as b16 measures.
- The `t9h_save_offline` toast is centred over the floor left of the panel, as the editor's other toasts.
- b16's placeholder sits 2 px right of the reference, through the shared text field, left as it is.

### For the emulator check

- Against the real server: add an area, save, and see it on the floor and in Back Office; save again with a table added to it.
- Delete a table, save, then rename another to its name and save: the toast names it, and after another name the save goes through. Swap two tables' names in one save.
- Change the floor in Back Office while the editor is open, then Save: the toast, and the floor as Back Office left it.
- Airplane mode, Save ("Saving…", up to 5 s to connect), then back online and Save again.
- The keyboard over the Add area dialog (it lifts), Done on the keyboard, and the toast for a name already taken.
- Android's back in the dialog, in the editor, and while "Saving…" shows.
- The tab row dragged sideways by hand with six or more areas.

### Open

- **An answer that never arrives** (fixed since: "T9 fixes", B). If the server saves but its answer is lost, the app says it needs a connection; a second Save then gets `floor_changed` and says the changes were not saved, though they were (the floor that opens has them). Telling the two apart needs the fetched floor compared with the draft, or a key on the request.
- A table's name refused at the very moment Save layout is tapped (typed, not entered, and another table's) goes back to the old one and the save goes on; "Floor plan saved" replaces the toast that said so.
- The Malay and Chinese strings need a native speaker's review (`x-review`).
- T9g's commit (5bdf8fb1) took in four test leftovers, `test/goldens/failures/b21_banquet_hall_*.png`. Deleted in T9h's commit, and the folder is ignored.

## T9 fixes

What two independent checks found in T9, each fixed with a test that failed first. New goldens: `t9_fixes_long_names`, `t9_fixes_long_names_far`, `t9_fixes_long_names_editor` and `t9_fixes_floor_ms` (`test/goldens/t9_fixes_golden_test.dart`). No existing golden changed before K.

### What was done

- **A. A floor with no areas.** A stamp tapped or dropped is refused (`NoAreaYet`): "Add an area first, then its tables". Once an area is added, the save carries both.
- **B. A save whose answer was lost.** The editor keeps every floor it sent without a clear answer (`FloorOffline` or `FloorFailed`) since the last version it knew (`FloorEditorState.unanswered`). On `floor_changed` it fetches the catalogue and compares by value. Not one of those floors, or the fetch failed: as before. One of them, and the draft is that floor: saved. One of them, and the draft was edited since: sent once more with the fetched `floor_version`, never twice. Save also sends when the draft is back at its start but a sending is unanswered, as the server may hold that one.
- **C. Long names.** Scaled down to fit (`TableName`), from 28 to 12 px on the board and from 13 to 9 px on screen in the far view; what is still too long ends in an ellipsis. On the board, of the names tried, only a 20-character one on an upright long tile (as narrow as a square) got there. Two such names that differ only at the end still look alike; the screen reader says them whole.
- **D. The tile's label** says the values Table display shows, after the name and state; guests as "2 guests of 4 seats".
- **E. The seats line** is one line, scaled to fit (`OneLine`).
- **F. The area switch** scrolls, with the area shown brought into view. It keeps 260 px clear at each side of the floor, so it is never under the zoom pill or Key.
- **G. Android's back** ends Move or Merge and stays on the floor; while a confirm runs it does nothing.
- **H. Move and Merge** keep the picked table's order too (`PickedTable`); another order there at Confirm is `MoveMergeChanged`.
- **I. A 51st area** is refused before its name is asked: "A floor plan can have up to 50 areas" (`FloorDraft.maxAreas`, the server's rule).
- **J. Guards** for behaviour that worked untested. Each behaviour was broken for a moment and its test seen to fail, but for the ms and zh layout, whose test failed on the Malay seats line (E) and the area switch (F) before they were fixed. The old "a second finger takes it back" test passed without it (the drag ended over T11, which takes it back anyway), so it now drags to a clear spot.
- **K. The Bill and 1h+ badges** on square and long tiles are 1.5 px lower (`top: 1.5 - 13`), centred on the padding box. The edges of T6's badge, measured at x 341 (in the corner's curve), are 442.9 and 468.1 in the references b01, b23 and b36, and now in ours. Circles are as they were, having no reference.
- **L. The Bill badge's icon** is the receipt with lines (`LucideIcons.receiptText`), as in the prototype; it was the one with a "$". Found when the coordinator compared K's crops. It changes K's goldens inside the same area, and the new `t9_fixes_floor_ms` and `t9_fixes_long_names`.

### Goldens K and L change (not regenerated, so they fail until approved)

`b01_tables_floor`, `b03_move_pick_first`, `b04_move_pick_second`, `b05_move_ready`, `b06_move_done`, `b07_move_from_ticket`, `b08_merge_pick_first`, `b09_merge_pick_second`, `b10_merge_ready`, `b11_merge_done`, `b23_tables_key`, `b28_sign_in_tables`, `b36_tables_more`, `t9c_display_guests`, `t9c_more_offline`, `t9f_merge_discount_refused`, `t9g_edit_approval`.

A script compared each with its new rendering, pixel by pixel: 1,696 to 1,714 pixels differ in each, all inside the two badges' areas with their white rings (x 334–393 and 1049–1113, y 439–470; 24 lower under the offline banner), and none outside.

### Signatures changed (under apps/pos-terminal/lib/features/tables)

- `domain/floor_draft.dart`: outcome `NoAreaYet`; `FloorDraft.maxAreas`, `areasFull`; `addArea` asserts there is room; `problems()` names too many areas.
- `domain/floor_draft_save.dart`: `FloorDraftSave.drawnOn(floorVersion)`, `isFloor(areas)`.
- `domain/floor_editor.dart`: `FloorEditorState.unanswered`, `needsSave` (what Save asks, in place of `draft.changed`).
- `domain/move_merge.dart`: `typedef PickedTable = ({String id, String? orderId})`; `MoveMerge.from` and `to` are `PickedTable?`; `MoveMerge.picked(mode, table)`, `pick(table)`, `isPicked(id)`. `MoveMergeSession.start(mode, {FloorTableView? from})`.
- `ui/floor_tile.dart`: `TableName`, `OneLine` (was `_Value`). `ui/tables_words.dart`: `tileSemantics(table, display, now)`.
- Strings: new `floorEditorToastNoArea`, `floorEditorAreasFull`, `tablesTileValue`, `tablesTileGuests`; `tablesTileSeated` and `tablesTileBilled` are the name and the state only.
- Test helpers: `FakeFloorServer.lostAnswers`, `fetchFails`, `onRefresh`, and it checks the version sent; `renamedFloor(names)`; `pumpFloor(language:)`; `discountBills(discounts:)`.

### Left

- The same item discount on both orders gives the toast about a bill discount ("Remove the bill discount from T3 or T12 first."), as T9f mapped it. The words are wrong for an item discount.
- The new Malay and Chinese strings need a native speaker's review (`x-review`).

## T9: the emulator check's fixes

- Crash: `PosMotion.releaseCurve` overshoots 1, and PosButton's one `AnimatedContainer` ran its shadows (the primary keycap's glow) on it, so a blur radius went negative when the keycap went flat. Now the decoration, size and colours follow the curve clamped to 0..1; only the face's travel (and the flat press scale) keeps the spring. No other widget uses `releaseCurve`.
- Android's back closes the floor's open ⋯ menu or Key first (`canPop` also needs both closed); on the plain floor it is unchanged.
- Add area: Done on a refused name keeps the field focused and the keyboard open (`PosTextField.onEditingComplete`). The toast's placement was already clear of the field and buttons at keyboard 0, 350 and 400; the tests now hold that.
- Two tables with the same item discount: "T3 and T12 have the same discount. Remove it from one first." (`tablesMergeSameDiscount`); the bill discount's words are unchanged.
- Not done: the floor save's refused table name ("can't be used", no reason). The app checks length, pattern and duplicates (case-insensitively) itself, so the server's refusal can only be a renamed table taking the name of a table taken off the floor, but the new words ("P9 was a deleted table's name. Choose another") change the golden `t9h a name the server refused`; stopped, as no golden may change.
