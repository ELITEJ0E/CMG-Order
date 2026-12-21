# Slice T5: the Order screen (takeaway)

*The map for T5's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T5 row and "Where to pick up". Read first:*
- *`notes-T4.md`: "For later slices" (T5), "Catch-up to B9 and B10", and the tables of `pos_rules`' sync domain (commands, `OrderDocument`, `RejectionCode`);*
- *`notes-B5.md`: "OrderOpened carries no lines", "Lines carry what was sold", "LineChanged is a full replacement", numbering. Also `apps/pos/resources/contracts/sync/README.md`, and the eight command schemas beside it (`OrderOpened`, `LinesAdded`, `LineChanged`, `LinesRemoved`, `OrderNoteSet`, `OrderHeld`, `OrderResumed`, `OrderCancelled`);*
- *`notes-B4.md`, "The catalogue document": `required` and `defaults` are already the effective ones, `takeaway_only`, `availability.pos` and `daypart`;*
- *`notes-T2.md`, "The public API": `ModifierGroup`, `ModifierSelection`, `BillCalculator`, `LineMergeKey`. `notes-T3.md`, "For later slices": dialogs, toasts, `PosButton`, approval parts;*
- *`prototype-inventory.md` §2 row 3 (`order`), §3 rows `item`, `p08-type`, `p08-held`, `ordermenu4`, `p50-clrnew`, `cancel`, `avail86`, and §4.3, §4.4, §4.12, §4.16;*
- *the screens in `reference/screens/`: `c01`–`c12`, `e13`, `h02`, `j01` (file names under "Goldens").*

*Builders work from the inventory, the screenshots and this map, which quotes the prototype's copy and rules. Don't open the prototype's HTML: the coordinator and the verifier read it.*

*Keep notes in `notes-T5.md`. After a compaction, read them and this map before any code.*

## Goal

The Takeaway tab becomes the Order screen. On the left is the category rail, in the middle the menu grid with Search, and on the right the ticket. A cashier can:
- add items, quick-add or through the item options sheet with its modifier rules;
- change quantities, edit a line's options and note, and remove lines (with Undo);
- set the order note;
- hold the order and resume a held one;
- clear the new items, or cancel the order with a reason.

Every change is a command through T4's `SyncOutbox`, applied to the local record at once, so the screen works the same offline.

T5 covers takeaway only. Later slices own the rest:
- dine-in and tables: T9;
- checkout, payment and discounts: T6;
- splits: T10;
- members: T11;
- the Orders hub and the 86 dialog: T15;
- training orders kept apart: B15. Until then a training order is an ordinary one.

T5 also removes T4's debug Test sale.

## Calls this map makes (record any you change, with why)

1. **The ticket shows the record's shown document**, never a copy kept in widgets. The ticket is `OrderDocument` from `openOrdersProvider` (T4's `RecordStore.watchOpenOrders()`), found by the current order's ID. Each action builds commands and calls `SyncOutbox.submit`, which applies them locally in one transaction and writes the record. The stream then redraws the screen. The screen keeps only what has no record yet: the current order's ID, a draft's note, the search text, the selected category and the sheet's state.

2. **One command per tap, no debounce, and actions run one at a time.** Each stepper tap is one `LineChanged` carrying the whole new quantity. Why:
   - The local apply is a single SQLite transaction, so the screen keeps up.
   - The server is idempotent on `command_id`.
   - The outbox already batches up to its page size per push.
   - Debouncing would lose taps if the app died before the delay ended.
   - Merging pending commands is impossible: sequences are per device and gap-checked (`sequence_gap`), so a stored command can't be withdrawn.

   So that fast taps don't build on a stale document, `TicketController` runs actions through one `Future` chain. Each builds its command from the document the last `submit` returned (else the stream's). Three quick taps from 1 give 2, 3, 4.

3. **Merging is the reducer's.** The screen sends `LinesAdded` with a new `line_id`. While `mergesLines`, the reducer folds it into the first like unsent line. "Like" is `LineMergeKey`: item, options, the note lowered and trimmed, takeaway and discount. The document then shows one line, so the screen never decides a merge itself. To know whether an add merged (for Undo, call 7), compare the line quantities before and after. `LineChanged` never merges (B5), so an edit that matches another line leaves two lines.

4. **The bill on each command** is `BillCalculator(catalog.charges).calculate(OrderType.takeaway, lines)` over the order's lines after the change, as `test_sale.dart` does. Each percentage is rounded once on the bill's figures, never per line (`bill.dart:119`). So the bill doesn't depend on whether lines merged: existing lines plus the new ones give the same totals. A test asserts that the local document never carries `bill_differs`.

5. **Order numbers.**
   - The display is the reducer's `{prefix}{counter}-{number:04}`, `T1-0421` (B5, `OrderReducer.displayNumber`), not the prototype's `T-0420`.
   - An empty ticket with no record is a **draft**. It shows `nextOrderNumber(db, businessDate)` without reserving it, and sends nothing (B5: "an empty ticket sends nothing and keeps its number").
   - The first item sends `[OrderOpened, LinesAdded]` in one `submit`, with the number read again at that moment (`order_numbers.dart`). A draft note goes in the same batch as an `OrderNoteSet`.
   - The prefix comes from `catalog.settings.orderNumberPrefix`, and the counter from the device row's `counterNumber` (`tables.dart:22`).

6. **An order emptied after opening stays open, and is the next ticket.** Undoing the first add, removing the last line and Clear new items can each leave an open order with no lines.
   - It stays on the ticket with its number, and the next item goes into it.
   - When the ticket moves on (hold, cancel, a resume swap), the next ticket is this device's open takeaway order with no lines, if there is one. Otherwise it is a draft.
   - So at most one empty order exists per device, and no number is wasted.
   - Cancelling it instead would need a made-up cancel reason. T7's end of day must know that an empty open order can exist (written in "What later slices need").

7. **Undo**, from the toast (5 s), sends the reverse command for that order:
   - **An add that made a new line:** `LinesRemoved([thatLine])`.
   - **An add that merged:** `LineChanged` back to the earlier quantity, with the line's options, note and takeaway.
   - **A remove:** `LinesAdded` of the removed line with a **new** `line_id`. It goes at the end, not back at its index as in the prototype, because `LinesAdded` appends (or merges). Reusing a removed line's ID is not something the contract promises. This is listed as a deviation.
   - A refused undo (the order moved on elsewhere) shows the refusal toast (call 15).

8. **Quick add versus the sheet** follows the prototype's rule (`quick50` and the base code):
   - A tile whose item has **no group needing a choice** (each group has `minimum == 0`, `ModifierGroup.minimum` counting `isRequired`) adds 1 at once with the link's `defaults`. It toasts "{item} added ({unit price})" with Undo.
   - Any other tile opens the item options sheet.
   - To give a quick-added item options or a note, tap its line on the ticket (edit).

9. **The item options sheet follows the catalogue, checked by `pos_rules`:**
   - **Groups:** from `Catalog.modifierGroups(item)`, in the order: required first (`minimum > 0`), then by the group's `slot`, then by the item's own order (`ordered50`).
   - **Takeaway-only groups:** a `takeaway_only` group (MOD-015 Packaging) shows, since every T5 order is takeaway. T9 hides it on dine-in.
   - **Defaults:** the link's `defaults` (option and quantity) are picked when the sheet opens for a new line. When editing, the line's own options are picked.
   - **`max == 1`:** single choice. A tap picks that option and replaces the other. Tapping the picked option again clears it **only when the group is optional** (`minimum == 0`).
   - **`max > 1`:**
     - An option with `takes_quantity` gets a stepper from 0 up to what the group has left.
     - An option without it is a toggle (0 or 1).
     - When the group's count reaches `max`, the unpicked tiles disable. Their steppers' plus disables too.
     - A progress bar shows when `minimum > 1` (MOD-021, "4 drinks included").
   - **Each group's pill:** "{n} of {n} complete" once it has at least its minimum (a check replaces the step number). Otherwise "Required, {have} of {min}", or "Optional, {have} of {max}".
   - **Option price:** "+RM x" on a priced option, times its count once picked.
   - **Validity and price:** `ModifierSelection.validate(groups)` gives the violations. "Add to order" is disabled while any group is short. The unit price is `ModifierSelection.unitPrice(Money.sen(item.price), groups)`. The commit reads "Add to order, {unit × quantity}".
   - **The right pane:**
     - the item's name, its description (or `combo_contents` joined), its price and a × close;
     - "Item note" (100 characters, placeholder "e.g. sauce on the side"). The prototype caps it at 100; the contract allows 200.
     - "Selected options": each picked option with "Included" or "+RM x", and "2× {name}" for a count over 1;
     - the warnings in amber, one per short group;
     - the Quantity stepper (min 1, max 999).
   - **The amber warnings in English** follow the prototype's `why50`: "Choose 1 doneness", "Choose 2 more drinks". It lowercases the group's `name`, strips a leading number and a trailing " included", and adds "s" for a plural. In MS and ZH, a neutral pattern ("{group}: pilih {count} lagi") avoids English plural rules.
   - **Adding:** `LinesAdded` with the options as sold (`SoldOption`: group, option, name, price, quantity) and the note trimmed. It toasts "{item} added ({line total})" with Undo.
   - **Editing:** the commit reads "Update item, {line total}" and there is a trash beside it. Update sends `LineChanged` (the full replacement: quantity, options, note, takeaway) and toasts "Item updated" (success tone). The trash is the ticket's remove (with Undo).

10. **Availability.**
    - **Sold out:** `availability.pos == false`. The tile is greyed, with the reason line "Sold out". A tap toasts "{item} is sold out. Try {other} instead.", where {other} is the first item in the same category that can be sold now. With none, the toast is "{item} is sold out."
    - **Daypart:** the item has a `daypart` and the time now is outside `[starts, ends)`. The tile is greyed, with "{daypart name}, {hours}". A tap toasts "{item} is served during {name} ({hours})", with hours as "7–11 am" in English.
    - **The time** is `wallClockProvider` (it ticks each minute), read as the outlet's local time, as the business day does (`business_day.dart:82`). The app assumes the tablet's zone is the outlet's.
    - **Neither adds a line.** The 86 pencil beside Search (f14) belongs to T15. It shows, and a tap toasts "Not available yet".

11. **Search** is the prototype's: a case-insensitive substring of the item's name, across all items. While it has text:
    - the rail deselects, and the heading reads "Search results" with an "{n} found" chip;
    - with no matches: "No items match “{q}”", "Try another name, or clear the search." and a Clear search button (c08).

    It searches names only, not codes, as the prototype does.

12. **Rail and colours.**
    - The rail lists the catalogue's categories in its order, under their `group` heading ("Core menu", "Drinks & extras"; a category with no group goes last with no heading). Each row has a dot and the count of its items.
    - There is no Popular row (no data: "For the user") and no merged "Add-ons & Merch": the catalogue's own categories show. The screen opens on the first category.
    - The colour bar and the dot take the prototype's palette by **rail position**, not by a tenant's category codes. The colours in order: #E11D48, #D97706, #EA580C, #059669, #CA8A04, #64748B, #7C3AED, #0284C7, #DB2777, #475569, #475569, repeating. For Hungry House's eleven categories this gives the prototype's colours exactly. Add-ons and Merchandise are both slate.
    - **Tiles:** a placeholder photo slot (an icon, since the API has no images: "For the user"), the name, the price, and a count badge of this item's unsent quantity on the ticket.

13. **Hold, held orders, resume.** These are walk-in orders only.
    - **Hold:**
      - enabled when the ticket has lines and holds no payment;
      - sends `OrderHeld`;
      - moves the ticket on (call 6);
      - toasts "Order {number} held. Find it under Held orders on the ⋯ menu".
    - **"Held orders ({n})"** is the first row of the ⋯ menu when the outlet has any held takeaway orders. It counts all of them, from the feed too: any device may resume, B5.
    - **The Held orders dialog** (560 wide, × only, no footer):
      - subtitle "{n} orders on hold";
      - rows "Order {number}, {items} items, {total} · Held {time}", oldest hold first;
      - {items} is the sum of quantities, {total} is `bill.total`, and {time} is `heldAt`.
    - **Resume** submits, in one batch, `OrderHeld(current)` when the ticket has lines and then `OrderResumed(target)`. It toasts "Order {number} back on the ticket". A draft or an empty open order is left as it is: the draft sends nothing, and the empty order stays the device's spare (call 6).
    - Two tills resuming the same order offline: the second is refused `illegal_transition` when it syncs, and T4's refold shows the server's state. This is accepted. T7's Devices lists the refusal.

14. **Cancel and Clear.**
    - **Clear new items** (danger), shown when the ticket has unsent lines, asks "Clear {n} new items?" with Keep / Clear (440 wide). Clear sends one `LinesRemoved` of every unsent line, with no toast (the prototype has none).
    - **Cancel order** (danger) is shown when the ticket has lines and is disabled once the order holds a payment. It opens e13 (560 wide):
      - title "Cancel this order?", and "Order {number} hasn't been paid and will be recorded as cancelled.";
      - "Reason" with a "Required" pill: the catalogue's `cancel` reasons (`catalog.reasons(ReasonKind.cancel)`) as radios, none picked at first;
      - footer: the hint "Pick a reason to continue" while none is picked, then Keep order and Cancel order (danger, disabled until a reason is picked).
    - **There is no PIN and no approval** (B5, inventory §3 `cancel`).
    - **Cancelling** sends `OrderCancelled(orderId, reason: the reason's text, businessDate: the open day)`. It toasts "Order cancelled and saved to history" and moves the ticket on. **It stays on Takeaway**: the prototype's `nav("home")` predates the tabbed shell, and the next walk-in is the likely next task.

15. **Errors.**
    - A local refusal (`CommandRejected` from `submit`) stores nothing. It shows a failure toast, "That change wasn't made ({code})", and the screen keeps the record as it was.
    - **When the current order leaves `open` another way** (cancelled or completed on another device, or a server refusal refolded it), the ticket moves on (call 6) and toasts "Order {number} is no longer on this ticket".
    - **No catalogue yet** (`catalogProvider` null): the middle and the rail show "The menu hasn't loaded yet. It loads once the tablet is online.", and the ticket still shows.

16. **The current ticket survives a restart.** `TicketController` keeps the current order's ID in memory. When it has none (at start, or after sign-in), it takes this device's newest `open` takeaway order of the business day (`deviceId` is this device's), else a draft. If the app restarts, an order this device resumed from another device's hold stays open but off every ticket. T15's Orders hub will reach it, and this is noted.

17. **Pay, Add member, Dine-in: shown, not built.**
    - **Pay** reads "Pay {total}", enabled when the ticket has lines (c02 shows it enabled), and toasts "Not available yet". T6 replaces that one callback with checkout. Why not disabled: the goldens and the emulator run match the prototype, and no throwaway route is added. Why not a placeholder page: T6 would delete it.
    - **The Add member row** (T11) shows as in c01, and a tap toasts "Not available yet".
    - **The dining option pill** opens p08-type (440 wide): "Dining option", "Dine-in seats this order at a table.", then Dine-in and Takeaway, with Takeaway on. Dine-in toasts "Not available yet" (T9).

18. **Offline**: nothing special beyond T4.
    - The ticket, hold, resume and cancel all work locally. Numbers keep counting from the local highest.
    - The banner ("… and N orders are waiting to sync") and "Offline (N)" already exist.
    - Held orders lists what this device knows.

19. **Money on screen**: a new `formatRinggit(Money)` → "RM 26.80" and `formatPercent(Rate)` → "6%" (650 bp → "6.5%"), with integer arithmetic only (`~/`, `%`, `padLeft`). The no-float scan covers `pos_rules/lib` only, so a unit test pins the formatter.

## Build

### Part 1: the catalogue fixture (tests only)

The goldens must look like c01–c12, which show Hungry House's menu. Add a fixture of the **real** catalogue document:
- **The fixture:** `apps/pos-terminal/test/fixtures/hungry_house_catalog.json`, written by a backend test that builds it with `App\Catalog\TerminalCatalog::document($outlet)` after `importCatalog(hungryHouse(), …)` (helpers in `apps/pos/tests/Pest.php`, notes-B4 "Seeds").
- **The writer:** put it in `apps/pos/tests/Feature/Terminal/CatalogFixtureTest.php`. It also checks the document against the terminal OpenAPI's `CatalogResource`, as the B4 tests do. It writes the file only when `POS_WRITE_FIXTURES=1`, and is skipped otherwise.
- **To run it:** `POS_WRITE_FIXTURES=1 php artisan test --filter=CatalogFixture` in `apps/pos`. This worktree runs on its own test databases, so it is safe.
- **Its scope:** this is the only `apps/pos/**` file T5 adds. Touch nothing else there.
- **Loading it:** `test/helpers/catalog_fixtures.dart` gains `hungryHouseCatalog()`, which reads the file synchronously into a `Catalog`, and `hungryHouseCatalogJson()` for the fake server. It also gains `itemByCode(catalog, code)` and `groupByCode(catalog, code)`, since the UUIDs change when the fixture is rewritten.
- **The existing helpers:** `catalogJson()`/`testCatalog()` stay as they are for T4's tests.

### Part 2: the domain (`lib/features/order/domain/`, no Flutter imports)

| File | What |
|---|---|
| `menu.dart` | `class Menu` built from a `Catalog`:<br>- `rail` → `List<MenuSection>{group?, categories: [MenuCategory{id, name, colour index, count}]}`;<br>- `itemsIn(categoryId)`;<br>- `search(query)` (call 11);<br>- `availability(item, DateTime now)` → `sealed ItemAvailability`: `Available`, `SoldOut`, `OutsideDaypart{name, starts, ends}`. `starts` is inclusive and `ends` exclusive, compared as minutes of the day;<br>- `alternativeTo(item, now)` (call 10);<br>- `quickAdds(item)` (call 8). |
| `item_options.dart` | `class ItemOptionsDraft` (immutable):<br>- `forNew(catalog, item)` picks the defaults; `forLine(catalog, OrderLine)` picks the line's options;<br>- `groups` ordered (call 9), each a view: `{group, resource, picked count, minimum, max, complete, shortBy}`;<br>- `pick`, `step(+1/−1)`, `toggle`, following call 9's rules, returning a new draft;<br>- `quantity`, `note`;<br>- `violations` (from `ModifierSelection.validate`), `canCommit`, `unitPrice`, `lineTotal`;<br>- `soldOptions()` → `List<SoldOption>` (names and prices from the catalogue resource). |
| `order_bill.dart` | `BillTotals billAfter(Catalog, List<OrderLine> lines)`: `BillTotals.of(BillCalculator(catalog.charges).calculate(OrderType.takeaway, [for (l in lines) l.toLine()]))`. `OrderLine.toLine()` is at `order_document.dart:454`; `NewLine.toOrderLine()` exists. |
| `ticket.dart` | `sealed class Ticket`:<br>- `DraftTicket{number, displayNumber, note}`;<br>- `OrderTicket{OrderDocument order}`.<br>Plus `TicketLine` helpers for the screen: `unsentQuantityOf(itemId)`, `itemCount`. |
| `ticket_controller.dart` | `@Riverpod(keepAlive: true) class TicketController` (state `Ticket`), from `openOrdersProvider`, `catalogProvider`, `businessDayProvider`, `signedInStaffProvider`, `syncOutboxProvider` and `appDatabaseProvider`. Its methods, each queued (call 2), return what Undo needs:<br>- `addLine(item, ItemOptionsDraft)` → `UndoAdd`;<br>- `quickAdd(item)` → `UndoAdd`;<br>- `setQuantity(lineId, q)`;<br>- `replaceLine(lineId, ItemOptionsDraft)`;<br>- `removeLine(lineId)` → `UndoRemove`;<br>- `clearNew()`;<br>- `setNote(text)`, which trims; `""` removes, and on a draft it is kept for the first batch;<br>- `hold()` → the held number;<br>- `resume(orderId)`;<br>- `cancel(reasonText)`;<br>- `undo(Undo)`.<br>"Moves on" is call 6, the restart rule call 16, and the outside change call 15 (exposed as a stream of one-off events the page turns into toasts). |
| `held_orders.dart` | `@riverpod List<OrderDocument> heldTakeawayOrders(Ref)`: `openOrdersProvider` filtered to `status == held && type == takeaway`, sorted by `heldAt`. |

The staff ID comes from `signedInStaffProvider`. The business date is `businessDateOf(day.date)` of `BusinessDayOpen`; `BusinessDayGate` keeps the page away otherwise (`router.dart:131`). `OrderOpened` for takeaway names no `tableId` or `guests`. Each `NewLine` has `takeaway: false`, since the order is takeaway as a whole; the per-line flag is dine-in's.

### Part 3: shared widgets (`lib/core/`)

- `lib/core/format/money_format.dart`: `formatRinggit(Money)`, `formatPercent(Rate)` (call 19).
- **The reason radio list:** move `_ReasonList` from `lib/features/staff/ui/manager_approval.dart:397` to `lib/core/widgets/reason_list.dart` as a public `ReasonList` (with `ApprovalReason` or a plain `{id, label}`). The cancel dialog uses the same `.k08-rad` list (`reasons08`). Keep the approval dialog's goldens unchanged (g16, g17).
- **The anchored menu:** move `_BesideAnchor` and `_MenuRow` from `lib/features/staff/ui/staff_menu.dart` (l.38–70, l.141–196) to `lib/core/widgets/pos_menu.dart` (`showAnchoredMenu`, `PosMenuRow` with `danger` and `enabled`). The ⋯ menu (`ordermenu4`), anchored under ⋯ with right edges lined up, uses them. g15 must still match.
- `lib/core/widgets/pos_stepper.dart`: the one stepper (`k50-qs`: minus, count and plus in indigo, 40 tall). The ticket, the sheet's Quantity and the multi-group options all use it. Its minus is disabled at its minimum.

### Part 4: the screen (`lib/features/order/ui/`)

These are the sizes at 1280×800 from the prototype's CSS. The screenshots rule anything not given here.

| File | What |
|---|---|
| `takeaway_page.dart` (replace the placeholder, 13 lines) | The `Row`: rail 232 wide, the middle flexible, the ticket 416 wide; 16 apart, padded 16/16/12, on `colors.background` (`PosColors.pool`, `pos_tokens.dart:130`). The class name stays `TakeawayPage` (`app_shell_test.dart:36` finds it). |
| `category_rail.dart` | The group headings and rows (dot, name, count) of call 12. The selected row is highlighted; while searching, none is. |
| `menu_grid.dart`, `menu_tile.dart` | The Search field at the top (with the 86 pencil beside it), the heading (the category, or "Search results" with "{n} found"), and the tiles (min height 92) as in c01. The tile states are available, sold out and daypart (c09). The empty search is c08. |
| `ticket_panel.dart` | **Header:** "Order {number}", the "Takeaway" pill (opens `dining_option_dialog.dart`) and ⋯. ⋯ is hidden when its menu would have no rows.<br>**Then:** the Add member row, and the order note row ("Add order note", or the note; a tap opens `order_note_dialog.dart`).<br>**Then:** the band "New, not sent · {n} items", and the lines.<br>**Empty:** a receipt icon, "Ticket is empty", "Tap an item to add it."<br>**Footer:** "{n} items"; the "+SST 6%" toggle opening Subtotal and "SST 6%" (and "Service charge 10%" when the outlet charges it on takeaway); the total; then Hold and Pay. Both are disabled when empty, and Pay then reads just "Pay". |
| `ticket_line.dart` | Option D (`titem4`, c02):<br>- the name, the option lines (`2× Truffle Mayo`), the note in amber with a pencil, and the line total;<br>- below them, the stepper (minus disabled at 1) and a trash at the far right;<br>- tapping the name or the note opens the item options sheet to edit.<br>The compact "1×" rows in c11, c12 and j01 are older captures: follow c02. |
| `item_options_sheet.dart` | `showPosSheet` (1040 × min(736, h − 24), `pos_dialog.dart:271`):<br>- **the left pane**, which scrolls: a step badge and heading per group (`StepHeading`/`StepBadge`/`StepPill` from `approval_parts.dart`), option tiles two across, the progress bar;<br>- **the right pane**: the item, the note, Selected options, the warnings, Quantity, and the commit (56 tall), which never scrolls away.<br>c03 (combo), c04 (drink), c05 (required missing), c06 (pizza). |
| `order_menu.dart` | The ⋯ menu: title "Takeaway", subtitle "Order {number}". Its rows: "Held orders ({n})" when any; "Clear new items" (danger) when unsent lines; "Cancel order" (danger) when lines, disabled once paid. |
| `held_orders_dialog.dart`, `cancel_order_dialog.dart`, `clear_new_items_dialog.dart`, `order_note_dialog.dart`, `dining_option_dialog.dart` | Calls 13, 14 and 17. **The order note dialog:** `PosDialog` "Order note", subtitle "Printed on the kitchen ticket for the whole order", placeholder "e.g. pack sauces separately, allergy note", 500 characters (the contract's; the prototype sets none). Actions: Remove note (when there is one) / Cancel / Save note. It toasts "Order note saved" (success) or "Order note removed". |

The toasts use `toastsProvider.show`, with `ToastAction.undo(context, …)` where call 7 says.

### Part 5: removals and wiring

- **Delete** `lib/features/sync/domain/test_sale.dart`.
- **In `lib/features/cash_setup/ui/cash_setup_page.dart`:**
  - the import at l.28;
  - the Test sale row and its comment at l.97–107;
  - `_testSale` at l.185–222.
  - Then the imports the analyzer marks unused (likely `order_numbers.dart`, `sync_outbox.dart`, `app_database.dart`, and `pos_rules` unless `Permission` still needs it).
- **Remove the strings** `settingsTestSaleDebug`, `settingsTestSaleRun`, `testSaleDone`, `testSaleFailed` from `app_en.arb` (l.321–328), `app_ms.arb` and `app_zh.arb` (l.247–254).
- **New strings:** add the copy quoted in the calls to all three ARB files, under an `order…` / `item…` / `held…` / `cancel…` prefix. Each English string gets a `description`; MS and ZH get `"x-review": "needs a native speaker's review"`, as before. Counts use ICU plurals.
- **`routesWithoutNav`** (`router.dart:57`) gains nothing: the Order screen keeps the navigation.

## Tests

**`pumpPosApp`** (`test/helpers/pump_app.dart:60`) doesn't override `appDatabaseProvider`, which throws (`app_database.dart:137`). The Order screen reads the store, so:
- give it `AppDatabase? database`, defaulting to an in-memory one, seeded to match `testDevice()`: the device row, the `sync_state` row, and the stored catalogue row when `catalog:` is given, so `SyncOutbox` can load its context;
- add `appDatabaseProvider.overrideWithValue(db)`;
- close the database in a tear-down.

Drift's stream queries in `testWidgets` can leave a zero-delay timer behind. Dispose the container and close the database inside the test, then `pump(Duration.zero)`. If that still fails, do the database writes in `tester.runAsync`. Record what worked in the notes. The h03 goldens, which open Takeaway, must still pass, with their pictures remade (the page under them changed).

**The domain** (`test/features/order/`, plain `test`):
- **`menu_test.dart`:**
  - the rail's sections and order, counts, and colours by position;
  - search: case, substring, none, empty query;
  - sold out, with and without an alternative;
  - daypart: inside, at `starts`, at `ends`, all day;
  - the quick-add rule: no groups; only optional groups; one required by the link with `min` 0.
- **`item_options_test.dart`**, against the Hungry House fixture:
  - order: required, slot, item order (COM-002, PIT-001);
  - defaults with quantities;
  - single-select: replace; clear only when optional;
  - a multi group's cap at `max`: toggles, and steppers only on `takes_quantity`;
  - MOD-021's four drinks;
  - the warnings' English text ("Choose 1 doneness", "Choose 2 more drinks");
  - `unitPrice` with priced options times their count;
  - `forLine` → `soldOptions()` round trip;
  - MOD-015 shown on takeaway.
- **`money_format_test.dart`:** RM 0.00, 0.05, 26.80, 1,234.50 (if the prototype groups thousands; check e-screens), and 6%, 6.5%.

**The controller on a till** (`test/features/order/ticket_controller_test.dart`, `Till` with `FakeSyncServer`, Hungry House catalogue). The fake server runs the Dart reducers, so every order command works.
- **The first add:** one submit of `[OrderOpened(number: nextOrderNumber), LinesAdded]`. The draft's number before it equals the order's after. A draft note goes in the same batch.
- **Merging:** a quick add twice gives one line of 2. An add with a note beside one without gives two lines. An edit that matches another line gives two lines.
- **The stepper:** three queued `setQuantity` calls give one `LineChanged` each, ending at 4 (call 2).
- **Undo of an add:** of a new line (removed), of a merged add (quantity back), and of the first add (the order stays open and empty, and the next add goes into it, with no second `OrderOpened`).
- **Undo of a remove:** re-added at the end with a new ID.
- **The note:** trimmed, `""` removes.
- **Hold:** `OrderHeld`, then a draft with number + 1.
- **Resume:** with lines, `[OrderHeld(current), OrderResumed(target)]` in one submit. With a draft, only `OrderResumed`.
- **Cancel:** `OrderCancelled` with the reason's text and the business date, then the ticket moves on.
- **Clear:** one `LinesRemoved` of all lines. The emptied order is the next ticket after a hold elsewhere.
- **The bill:** every line command's `bill` equals `billAfter`, and no local document carries `bill_differs`. After `sync()`, the server's documents equal the local ones.
- **Offline:** everything works, and `pendingSyncCount` counts the orders.
- **A restart** (a new container over the same database) takes this device's open order back.
- **The other device** (`server.applyFromOtherDevice`, `fake_sync_server.dart:338`) cancels the current order, and the ticket moves on with the event.
- **A local refusal** (a line changed on a held order: `order_not_open`) stores nothing.

**The screen** (`test/features/order/order_screen_test.dart`, `pumpPosApp` with the fixture):
- a quick-add tile adds a line and toasts with Undo, and Undo removes it;
- a combo tile opens the sheet: Add is disabled until the required groups are met, and its label shows the price;
- the sold-out and daypart toasts' text;
- search: results with their chip, none, then clear;
- the ⋯ menu's rows in each state;
- the Held orders dialog, and resuming from it;
- cancel: the button disabled until a reason is picked; no PIN;
- the order note dialog: save and remove;
- the empty ticket: Hold and Pay disabled, and Pay reads "Pay";
- Pay with lines toasts "Not available yet";
- no catalogue: the empty state;
- MS and ZH at 1280×800 with c02's ticket: no overflow;
- `app_shell_test.dart` still passes.

**Goldens at 1280×800** in `test/goldens/t5_golden_test.dart`, with the clock at `testNow` (Thu 10 Dec 2026, 2:31 pm, so breakfast is out). Each is compared with its screen and measured as T3's were:

| Golden | Reference | State |
|---|---|---|
| `c01_order_empty` | `c01-order-empty.png` | A draft ticket, the first category selected (the prototype opens on Popular). |
| `c02_order_with_items` | `c02-order-with-items.png` | The prototype's demo ticket:<br>- COM-002 with "Upgrade to Large Fries", 2× Truffle Mayo and the note "Sauce on the side, extra napkins";<br>- 2× BUR-001 with "Add Cheese Slice";<br>- 1× DES-003;<br>- DRK-002 Large. |
| `c03_item_options_combo` | `c03-item-options-combo.png` | The sheet for COM-002, defaults, over c02. |
| `c04_item_options_drink` | `c04-item-options-drink.png` | DRK-002, defaults, on Coffee & Hot. |
| `c05_item_options_required_missing` | `c05-item-options-required-choice-missing.png` | STK-002 with MOD-012 (doneness) cleared: Add disabled, "Choose 1 doneness". |
| `c06_item_options_pizza` | `c06-item-options-pizza.png` | PIT-001, defaults, on Pizza & Pasta. |
| `c07_item_added_undo` | `c07-item-added-undo.png` | c02, with the toast "Spicy Chicken Combo added (RM 26.80)" and Undo (the toast's entrance, as the h03 toast golden does). |
| `c08_search_no_results` | `c08-search-no-results.png` | Search "sushi". |
| `c09_sold_out_and_breakfast` | `c09-sold-out-and-breakfast-items.png` | Breakfast selected at 2:31 pm. Mark one breakfast item `availability.pos: false` in the test's copy, so both states show. |
| `c10_held_orders` | `c10-takeaway-an-order-on-hold.png` | One held order (COM-001 and DRK-002) and BUR-001 on the ticket, with the Held orders dialog open. |
| `c11_order_menu` | `c11-takeaway-order-menu.png` | The ⋯ menu over c02 with one held order. Compare the menu only: its ticket rows are older. |
| `c12_dining_option` | `c12-takeaway-dining-option-menu.png` | The pill's dialog. Compare the dialog only. |
| `e13_cancel_order` | `e13-cancel-order.png` | The cancel dialog over c02, no reason picked. Compare the dialog only. |
| `h02_training_offline` (remade) | `h02-offline.png` | Now over Takeaway with c02's ticket, training on, offline, 3 waiting. It replaces T4's version over Cash & Setup. |
| `j01_side_rail_order` | `j01-layout-side-rail-order.png` | `layout: NavLayout.sideRail`, c02's ticket. Compare the layout: its rows are older. |
| `t5_item_edit`, `t5_order_note`, `t5_clear_new_items`, `t5_no_menu` | ours | Editing a line (Update item and the trash), the note dialog, the Clear dialog, and the empty menu. |

Expected differences, to list in the notes and not to chase:
- placeholder icons where the prototype has photos;
- no Popular row;
- `T1-0421`, not `T-0420`;
- the line-merge and Undo-position deviations (calls 3 and 7).

The existing goldens change only where the page under them is Takeaway (h03 ×2). Say so in the notes.

## On the emulator, against the real backend

The coordinator arranges this: it needs the shared Postgres and Keycloak, which is the user's call.
- **The server:**
  - as notes-T4's "What the emulator check needs", with a database `genie_pos_t5` (or `genie_pos_t4` if it is still there): `migrate:fresh --force` and `pos:demo`;
  - PHP's built-in server on :8799 from `apps/pos`;
  - the APK with `{"FLAVOR": "dev", "API_BASE_URL": "http://10.0.2.2:8799"}`, on `pos_tablet`.
- **Online.** Pair (`pos:pairing-code MVM 1`), sign in as Faizal (098098), open the day, then on Takeaway:
  - quick-add Classic Beef Burger twice (one line of 2);
  - open Spicy Chicken Combo, change the side and add 2× Truffle Mayo with a note, then add it;
  - step a line up three times quickly, edit a line, remove one and Undo;
  - set the order note;
  - Hold, then start a second order, then resume the first (the second is held in its place);
  - cancel one with "Duplicate order".
  - On the server (psql in the container): the orders, their numbers T1-0001…, statuses, lines and notes, and **no** `bill_differs`, `price_differs` or `options_invalid` flags.
- **Offline.** Stop the server and make three takeaway orders (one held): "3 orders are waiting to sync". Start it again: the back-online toast, and the server matches.
- **Screenshots** in `docs/plans/pos/screens-T5/` (1280×800): `c01.png`, `c02.png`, `c03.png`, `c05.png`, `c09.png` (if run before 7 am or after 11 am), `c10.png`, `e13.png`, `h02.png` (offline with a ticket).
- **Clean up:** stop what you started, by PID, and drop the database if it is T5's.

## For the user (the build's default meanwhile)

- **Popular.** The prototype opens on a "Popular" category. The catalogue has no such list. Default: no Popular row, opening on the first category.
- **Item photos.** The tiles have a photo slot, and the API has no images. Default: an icon placeholder in the slot (bag, plus or bowl, as the prototype's own fallback).

Both go to the user in chat (the coordinator words them). The build doesn't wait on either.

## Checks before handing back

- `fvm flutter analyze` clean; `fvm flutter test` passes (the app); `fvm dart test` in `pos_rules` if it was touched (it shouldn't need to be). The dev debug APK builds.
- `grep -rn "testSale\|test_sale\|TestSale" apps/pos-terminal/lib apps/pos-terminal/test` finds nothing.
- Each golden has been opened next to its screen, and the differences are listed in the notes.
- `git status` lists only:
  - `apps/pos-terminal/**`;
  - `apps/pos/tests/Feature/Terminal/CatalogFixtureTest.php`;
  - `docs/plans/pos/notes-T5.md`;
  - `docs/plans/pos/screens-T5/` (if the emulator ran).
- Don't edit `docs/plans/pos/plan.md`, the contracts, or the prototype. If B11 lands contract changes meanwhile, note them and don't chase them.

## What later slices need from T5 (write them in the notes' "For later slices")

- **T6:**
  - `TicketController`'s Pay callback (the `orderNotYet` toast) becomes checkout;
  - discounts add to `billAfter` (`BillCalculator`'s `discounts:`);
  - Cancel order's "disabled once paid" is wired to `holdsPayment`;
  - `routesWithoutNav` gains checkout.
- **T7:** end of day must expect an **empty open order** per device (call 6): close past it, or cancel it with a reason the user picks.
- **T9:**
  - Dine-in in the pill (Pick a table), `OrderOpened` with `tableId` and `guests`, and lines with `takeaway`;
  - hide `takeaway_only` groups on dine-in, and add the sheet's serving option (`p08-mtk`);
  - "Clear and start new" (`p50-clear`), and Send (rounds).
- **T11:** the Add member row.
- **T15:**
  - the 86 pencil (f14) and the Orders hub;
  - open orders off every ticket (call 16);
  - the Orders tab's badge.
- **B15:** training orders.
- **Shared widgets** for everyone: `formatRinggit`, `formatPercent`, `PosStepper`, `ReasonList`, `showAnchoredMenu`/`PosMenuRow`, and the Hungry House fixture with `itemByCode`.
