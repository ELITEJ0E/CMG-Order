# Slice T9: tables and dine-in

*The whole-slice map for T9's workers. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T9 row and the paragraph above the app's table (one screen group per slice: T9's b01–b37 is split here). Each part has its own map (`slice-T9a.md` … `slice-T9h.md`); a worker reads its part's map, this file's "Calls" and "Decisions", and only what those name.*

*Scope set by the user (2026-12-15): the build targets **a single POS per outlet** first; live broadcasts (Reverb) wait for a setup with two or more devices, and devices catch up from `GET /sync/changes` (plan.md "Dev stack"). What B9 built only for several devices is named below under "Later, with two or more devices", with its single-device behaviour now.*

*Builders work from their part's map, the inventory and the screenshots (cropped); the maps quote the prototype's copy, rules and CSS (v0.8, latest layer). Don't open the prototype's HTML: the coordinator and the verifier read it.*

## Goal

The Tables tab becomes the prototype's floor and the table service around it. A cashier or waiter can:
- see the outlet's floor by area, each table free, seated (amount, dining time, guests) or Bill, with the dining-time ring and "1h+"; pan, zoom, fit, and pick what the tiles show (b01, b21, b23, b24, b28, b36);
- tap a free table to start its ticket, or a seated one to open it; add items, flip lines to takeaway, send new items to the kitchen in rounds; see each round with its time (b02, b29, b30, b32–b34);
- void a sent line with a manager's PIN; print the bill (the table shows Bill); void the table's whole unpaid order with a manager's PIN, or cancel it while nothing was sent; pay the table's bill at Checkout, which frees the table (b31, b35, b37, e21, e34, e35);
- move a table's order to a free table, or merge two tables onto one bill (b03–b11);
- with a manager's PIN, edit the floor plan (place, add, turn, reshape, re-seat, delete, rename tables; add areas) and save it to the server (b12–b17, b22, b25, b26).

`pos_rules` applies B9's six remaining table commands and the merge as the backend does, and runs `tables.json`, `rounds.json` and `merge.json` with nothing skipped (T9a).

Not in T9:
- QR pay-later tables (b18–b20): they need the Back Office feed contract (B12 / T15). No QR state on the floor (call 16);
- a member on a table (b27): T11;
- printing the bill and the kitchen tickets: T12 (Print bill records `BillPrinted` and toasts, call 12);
- the kitchen's Preparing → Served (rounds stay "Sent to kitchen" until T15's queue marks them, call 7);
- split bill at a table's checkout: T10 (the Split bill button stays as T6 left it);
- practice tables in training mode: T16 (call 21).

## Calls (shared by every part; a worker records any it changes, with why, in its notes)

1. **Parts, in build order** (the table below): T9a `pos_rules`, T9b the app's data and domain (no screens), then six screen parts T9c–T9h, each one screen group of 3–9 references, built on the parts before it. Each part is committed once green (`feat(pos-terminal): T9a, …`); the verifier checks each screen part against its references.

2. **One POS per outlet.** No table leases are taken, renewed, read or shown; no Reverb client. The floor and the tickets read this tablet's store, which the `SyncEngine` keeps in step with the server through its 15 s poll and `syncNow()` after each command (`features/sync/domain/sync_engine.dart:155`). A change made elsewhere (Back Office, a second device someday) shows within one poll. What each piece needs later: "Later, with two or more devices".

3. **A table's state is derived, never stored** (B9, ADR-050). From the catalogue's `areas` (tables, their seats, shape, place and turn) and the store's open orders (`openOrdersProvider`, `features/sync/data/record_store.dart:605`):
   - free: no open dine-in order on it;
   - billed ("Bill"): every open order on it has `bill_printed_at`;
   - seated: otherwise.
   An order is on a table while `status == open` and `table_id` is the table's. Paid, cancelled, voided and merged orders leave it free. Two open orders on one table (B9's `table_occupied`: only another device or Back Office can make it): the tile shows the earliest seated; its others are reached from Order history. Domain: `features/tables/domain/floor.dart` (T9b).

4. **The table's ticket is the Order screen inside the Tables branch.** A route `GoRoute(path: 'table/:tableId', name: 'table')` under `/tables` (`app/router.dart:100-140`, beside T6's `checkout` under `/takeaway`): the navigation stays, with Tables lit (b02's top bar); the ticket's back arrow ("Back to Tables") pops to the floor. Checkout for a table is `GoRoute(path: 'checkout/:orderId', name: 'table-checkout')` nested under `table/:tableId` (so Checkout's `pop()` lands on the table's ticket, not the floor), the same `CheckoutPage(orderId:)` (T6); `routesWithoutNav` (`router.dart:59`) gains `'table-checkout'`.

5. **One ticket controller, two sources.** `TicketController` (`features/order/domain/ticket_controller.dart`, takeaway only today) becomes a family over a `TicketSource`: `TakeawayTicket` (today's behaviour, unchanged) and `TableTicket(tableId)`. A table's ticket shows the open order on that table, or a draft before its first item; the first item sends `OrderOpened(type: dine_in, tableId, guests)` and `LinesAdded` in one batch, numbered from the counter's series like any order. Every existing action (add, quantity, change, remove, clear new, note, cancel, undo, discounts, pay) works on either source; the table adds send, takeaway flags, void line, print bill, void order, move, merge (T9b). The takeaway source keeps ignoring dine-in orders (`_ownOpenOrders`, line 623, already filters `OrderType.takeaway`).

6. **Guests are the table's seats** (B9; the prototype's `commit30` takes `t[5]`); no prompt. Checkout's header shows "4 guests" (e34). A merge sums them (the reducer). Editing guests is not in B9 or T9.

7. **The ticket's lines** (T9d): first "New, not sent" (the unsent lines, with T5's row controls plus the Takeaway toggle), then each round, newest first, headed by its kitchen state and its `sent_at` in outlet time: "Sent to kitchen" while the round is `new` or `preparing`, "Served" once `ready` or `collected` (B12a's `Round.status`; nothing on this tablet moves it until T15, so every round T9 sends reads "Sent to kitchen"). Each sent line shows "Preparing" or "Served" from its round. Voided lines are left out of the ticket (off the bill; the prototype removes them).

8. **Send n new** (`A.send`): `RoundSent(orderId, roundId: newId(), lineIds: every unsent line)`; toast (ok) "Sent to kitchen for Table T3"; back to the floor. Printing the kitchen ticket is T12's.

9. **Takeaway lines at a table** (`p80-tk`, `p80-alltk`, `p08-type` on a table): `LinesTakeawaySet(orderId, lineIds, takeaway, bill)`, the bill from `pos_rules` (service charge on dine-in lines only, SST on all: B2's rules, no new code). Toasts as the prototype: a sent line "Kitchen told to pack 1× Creamy Carbonara" / "Creamy Carbonara back to dine-in"; all lines "All items to takeaway", "All items to takeaway. Kitchen told to pack the sent ones", "All items back to dine-in". The kitchen hears of it from T12's printing and T15's queue; the toast's words stay the prototype's.

10. **Void a sent line** (b31 → b35): the sent-line dialog's Void item closes it, then `approveAndRun` (`features/staff/ui/approve_and_run.dart`) with `Permission.voidSentLine`, the catalogue's `void` reasons in the approval card (848, the reasons on the left: `reasons:`), what "Void 1× Cheesy Potato Wedges", confirm "Approve void"; then `LineVoided(orderId, lineId, reason, bill)`; toast (ok) "Cheesy Potato Wedges voided (Wrong item entered)". An unsent line is removed with the row's trash, as T5.

11. **Void or cancel the table's order** (T8's decision 2, default (a)). The table's ⋯ menu is the prototype's latest layer (`O.ordermenu4`'s wrapper at 7106, b37): **Print bill** (only while new items wait), **Move table** (off once a payment is on the order), **Clear new items** (only while new items wait), then one of these two; no order note (it is on the ticket) and no All to takeaway (in the dining option menu, call 9); ⋯ is hidden on an empty table ticket. The last row is
    - "Void order" (danger) when any line was sent and not voided: the void reasons and a manager's PIN (`approveAndRun`, `Permission.voidUnpaidOrder`, what "Void order T1-0421, Table T3", confirm "Approve void"), then `OrderVoided(orderId, reason, businessDate)`; toast (ok) "Order T1-0421 voided. Table T3 is free"; back to the floor;
    - "Cancel order" (danger) when nothing was sent: T5's cancel dialog (cancel reasons, no PIN), `OrderCancelled`; back to the floor.
    Both are off (`off`, disabled) once a payment is on the order (T5's `holdsPayment`). Why Void rather than Cancel with sent lines: the backend applies a cancel with sent lines but flags it `sent_lines_cancelled` (B9), and asks the app to send an approved `OrderVoided`. The prototype's menu has only Cancel order (expected difference, T9e).

12. **Print bill** (`BillPrinted(orderId)`): toast (neutral, as the prototype's `A.toast`) "Bill printed for Table T3"; the tile shows Bill until the bill changes (the reducer clears `bill_printed_at` on any bill change). On the ticket's footer when nothing is new ("Print bill" beside "Pay bill"); in the ⋯ menu while new items wait (the prototype's two places). Printing it is T12's.

13. **Pay bill** opens `table-checkout` for the order (T6's page): it pays and sends any unsent lines with the payment (T6's `pay`, `ticket_controller.dart:357`). Its header reads "Table T3" and "4 guests" (e34); the bill shows "Service charge 10%" ("Service charge 10% (dine-in items)" when a line is takeaway, e21). The Paid card's finish goes back to the floor with the toast (ok) "{said}. Table T3 is free" (the prototype's `done80`, e35); the takeaway ticket is untouched.

14. **Pick a table** (b29, `p80-pick`): Dining option → Dine-in on the takeaway ticket opens "Pick a table" (the free tables by area). Picking one with an order on the ticket sends `OrderSeated(orderId, tableId, guests: seats, bill)`: the takeaway order goes to the table **in place**, keeping its number and lines (B9's call), and the table's ticket opens; the Takeaway tab then starts a new order with the next number. With nothing on the ticket, the table's ticket just opens. Dine-in is not offered once a payment is on the order (`order_has_payment`). The prototype instead moves the unsent items and keeps the takeaway number for the next order: expected difference.

15. **Move and merge** (T9f): the floor's mode bar (`S.mv30`). Move: `OrderMoved(orderId, tableId)`; Merge: `OrdersMerged(orderId: the second table's order (the target), sourceOrderId: the first's, bill: the merged bill)`, the bill worked out by `pos_rules` on the joined lines and discounts. Step 1 offers seated tables (free ones faded); Move's step 2 offers free tables with at least as many seats as the order's guests; Merge's step 2 the other seated tables. A part-paid table (B10) is faded in both (`order_has_payment`). Toasts (ok) "T3 moved to T5", "T3 merged into T8". Refusals: bill discounts that clash (`one_bill_discount_per_order`, `discount_applied_twice`) "Remove the bill discount from T3 or T8 first."; any other "The tables changed, pick them again" (the prototype's) and the mode ends. From the ticket's ⋯ Move table: with new items, the toast "Send or clear the new items before moving the table"; else the floor in Move mode with this table picked (b07). Leaving Tables ends the mode with nothing changed.

16. **The floor board** (T9c) draws the catalogue's areas (`api.CatalogResource.areas`, `floorVersion`): the 1600 × 1100 board on a 24 px grid (`FloorBoard`, B9), pan and zoom (steps and Fit as the prototype's zoom pill; names only below 60 % zoom (the prototype's label threshold: b24 at 35 % shows it, b21's Fit at 70 % does not)), the area switch with counts of occupied tables, the Key (Card: Free, Bill; Time: < 30m, 30–60m, 1h+), and "Table display" in ⋯ (Amount, Dining time, Guests; at most two, the older dropped; default Amount and Dining time; kept in the device's settings, `core/settings/`). Dining time is now − `seated_at` (outlet clock, refreshed each minute): ring fill `max(18, round(min/75 × 100))` %, full at an hour; classes fresh < 30, mid 30–59, over ≥ 60 (crimson, the "1h+" badge). No QR badge, QR count or QR legend item (b18–b20 are B12 / T15's): expected difference.

17. **The floor editor** (T9g, T9h) works on a draft copy of the catalogue's areas, entered through `approveAndRun` (`Permission.editFloorPlan`, no reasons, confirm "Approve floor plan edit"). The approver is kept for the save. Save sends `PUT /floor` (`api` floor client, `terminalFloorUpdate`) with `staff_id` = the signed-in staff, `approval` = `{staff_id: approver, permission: edit_floor_plan}` when the signed-in staff lacks the permission, the catalogue's `floor_version`, and the whole floor (areas in order, each table's `id` or null for new, `name`, `seats`, `shape`, `x`, `y`, `rotation`); then the catalogue is fetched again (its version moved). A table with an open order is locked in the editor ("T3 is occupied. Edit it once it is free", the prototype's `fe30-lock`), so a save rarely meets 409 `table_in_use`. Online only (decision 2). The server's checks (`FloorBoard::problems`: grid, inside the board, rotation 0 or 90 for Long only; seats 1–`Table::MAX_SEATS` (99; the prototype's stepper stops at 20); unique names) are mirrored by the editor's domain so a draft can't break them; the draft is stricter where the prototype is (names 1–4 letters or numbers, seats up to 20), and snapping to a neighbour holds every corner on the 24 px grid (the prototype's centre-to-centre snapping leaves a corner off it, which the server refuses with a 422).

18. **The lock screen's "Occupied tables" KPI** (T3 left it "–", `features/lock/ui/lock_page.dart:280`) counts the tables seated or billed (T9c).

19. **`pos_rules` follows the contracts in place** (`apps/pos/resources/contracts/sync/`, committed at 91215bf7, unchanged since; no `POS_CONTRACTS` pin). A Dart/PHP disagreement goes to the notes, never into the contracts.

20. **The domain carries no copy** (T8's practice): enums and data in `domain/`, words in `ui/*_words.dart` extensions on `AppLocalizations`. New strings in `app_en.arb` (with `description`), `app_ms.arb` and `app_zh.arb` (translated, `"x-review": "needs a native speaker's review"`), under `tables…`, `tableTicket…`, `floorEditor…`.

21. **Training mode** is T16's for tables. In T9 the commands go through the same reducers, which refuse a command on a real order in training (`training_mode`, B15r): the action's toast says "End training first." (T8's wording). Starting a table in training is T16's (practice orders).

22. **Business day.** Tables already sits behind `BusinessDayGate` (`router.dart:168`); the commands that need a date (`OrderVoided`) take the open day's (`BusinessDayOpen.date`, `PreviousDayOpen.date`, as T8).

## Parts

| Part | Scope | References |
|---|---|---|
| **T9a** ([slice-T9a.md](./slice-T9a.md)) | `pos_rules`: the six table reducers and the merge, `recordsOf` for two orders, `SyncReducers.applyMerge`; `tables.json`, `rounds.json`, `merge.json` run, nothing skipped. No app code. | none |
| **T9b** ([slice-T9b.md](./slice-T9b.md)) | The app's data and domain: the reducer context's tables and orders' tables, the outbox and the fold for a merge, the fake sync server's merge and `PUT /floor`, `FloorView`, `TicketSource` and the table actions, `FloorRepository`. No widgets. | none |
| **T9c** ([slice-T9c.md](./slice-T9c.md)) | The floor board: header, board, tiles, rings, area switch, zoom pill, Key, Table display menu; the lock screen's KPI. | b01, b21, b23, b24, b28, b36 |
| **T9d** ([slice-T9d.md](./slice-T9d.md)) | The table's ticket: the route, header, "New, not sent" and the rounds, the Takeaway toggle, item options' serving option, the dining option menu on a table, Send, Pick a table. | b02, b29, b30, b32, b33, b34 |
| **T9e** ([slice-T9e.md](./slice-T9e.md)) | Sent lines and the order: the sent-line dialog, void line approval, the table's ⋯ menu (Print bill, Move table, Clear new items, Void / Cancel order), Print bill on the footer; checkout for a table and the Paid card's finish. | b31, b35, b37, e21, e34, e35 |
| **T9f** ([slice-T9f.md](./slice-T9f.md)) | Move and merge: the mode bar, the picks, Confirm, from the ticket. | b03–b11 |
| **T9g** ([slice-T9g.md](./slice-T9g.md)) | The floor editor: entering it (manager), the studio panel, select, stamp, drag, turn, shape, seats, name, duplicate, delete, multi-select, hand tool, Undo, locked tables; the editor's domain. | b12, b13, b14, b15, b25, b26 |
| **T9h** ([slice-T9h.md](./slice-T9h.md)) | The editor's areas and save: Add area, a banquet floor, Save layout and Discard, the save's errors. | b16, b17, b22 |

Not drawn: b18–b20 (QR pay-later tables, B12 / T15), b27 (a member on a table, T11).

## `pos_rules` work (T9a, in short)

B9's shared cases in `apps/pos/resources/contracts/sync/`, read in place: `cases/tables.json` (25 cases: `OrderOpened` dine-in, `OrderSeated`, `OrderMoved`, `BillPrinted`, `OrderHeld` at a table), `cases/rounds.json` (26: `RoundSent`, `LineVoided`, `LinesTakeawaySet`, a cancel with sent lines), `cases/merge.json` (20, record `order_merge`: state and expected `{into, from}`); the command schemas `commands/{OrderSeated,LineVoided,LinesTakeawaySet,BillPrinted,OrderMoved,OrdersMerged}.schema.json`; README's command, refusal and flag tables. Every case needs only commands `pos_rules` applies once T9a is done (none of T10's, T11's or T15's), so the three files move from `deferredFiles` to `runFiles` and the six types leave `deferredCommands`. `test/practice/cases/merge.json` stays T16's. Details: [slice-T9a.md](./slice-T9a.md).

## Decisions for the user

**1. When a table turns seated**
- **Decision:** whether a table counts as seated from its first item or from its first Send.
- **Options:** (a) from the first item: the order is stored at once (B9's derived state: an open order on the table is a seated table), so the tile shows its amount and leaving the ticket keeps the new items on the table; (b) as the prototype: new items wait on the tablet only, and the order is recorded at the first Send (`OrderOpened`, `LinesAdded` and `RoundSent` together), so the table stays free until then.
- **Recommendation:** (a): every item is recorded the moment it is added, as on a takeaway ticket, so nothing is lost if the tablet restarts, and the floor never shows a free table that has a ticket open.
- **If you don't answer:** (a).

**2. Editing the floor plan offline**
- **Decision:** what Edit floor plan does with no connection.
- **Options:** (a) it needs a connection: the ⋯ menu's Edit floor plan is disabled offline with "Editing the floor plan needs a connection."; a save that fails keeps the editor open with its draft; (b) edit offline and save when back online.
- **Recommendation:** (a): the floor plan is the server's (Back Office edits it too), and a save is checked against the floor it was drawn on (`floor_version`).
- **If you don't answer:** (a).

**3. The floor changed elsewhere while it was being edited**
- **Decision:** what Save does when Back Office changed the floor plan since the editor opened (409 `floor_changed`).
- **Options:** (a) say "The floor plan changed in Back Office. Your changes were not saved." and reload the floor, dropping the draft; (b) keep the draft and let the manager save it over the new floor.
- **Recommendation:** (a): (b) could undo Back Office's change without anyone seeing it, and floor edits are rare.
- **If you don't answer:** (a).

**4. A table's order emptied before anything was sent**
- **Decision:** with decision 1 (a), clearing every new item (or removing the last one) on a table that sent nothing leaves an open order with no lines, so the table reads seated at RM 0.00.
- **Options:** (a) the app cancels it in the same batch (`LinesRemoved` then `OrderCancelled` with the fixed reason "Cleared before sending", command data, not a prompt), and the table is free; (b) keep the empty order on the table: the floor reads it as free and the table's ticket reuses it, but seating or moving another order onto that table would put two orders on it; (c) take decision 1 (b), which never records an empty order.
- **Recommendation:** (a): the table frees as the cashier expects, and the record says why the order ended. The reason text shows in reports as written.
- **If you don't answer:** (a).

Details: calls 3, 11, 14, 17.

## Later, with two or more devices

Each piece B9 built for several devices at one outlet, what T9 does with one POS, and what it needs later:

| Piece (B9) | Now, one POS | Later |
|---|---|---|
| **Table leases** (`PUT`/`DELETE tables/{table}/lease`, `GET tables/leases`, 120 s, `table_leased` 409; `TableLeaseClient` in `packages/terminal_api`) | None taken or shown: no other device can hold a table. | Take the lease when a table's ticket opens (`staff_id` = signed in), renew every 30 s while it is open, release on leaving; on 409 `table_leased` say "Table T3 is open on {counter_name} ({staff_name})" and open the ticket read-only; show the holder on the tile from `GET tables/leases`. Leases stay advisory (commands are never refused for one). |
| **Reverb** (`:8085`, `POST broadcasting/auth`, `private-outlet.{outletId}`, `feed.advanced {head, catalog_version}`, `tables.leases`) | No client. The 15 s poll and `syncNow()` after each command keep the store current (call 2). | A Pusher-protocol client: on `feed.advanced`, `syncNow()` and refetch the catalogue when `catalog_version` moved; on `tables.leases`, read the leases again. Staging's Reverb process is the deploy slice's (notes-B9). |
| **Two open orders on one table** (`table_occupied`, two devices seating one table offline) | The tile shows the earliest seated (call 3); the other is reachable from Order history. | A count on the tile and a picker when it is tapped; a merge offered to put them on one bill. |
| **Move or merge racing another device** | The local reducer's refusal ends the mode with "The tables changed, pick them again" (call 15). | Hold both tables' leases while the mode runs; refuse to pick a table another device holds. |
| **Editing the floor while another device has a table open** | Tables with an open order are locked in the editor (call 17); `table_in_use` covers the rest. | The same, with leases: lock a table another device holds too. |
| **Banquet groups' leases** (not in B9) | n/a | B9 lists them as not built. |

## Backend: what B9 lacks for T9 (none blocking)

- No guest count edit (`OrderSeated` and `OrderOpened` take `guests`; nothing changes it later): guests stay the seats (call 6).
- An order document names its `table_id` only; a table taken off the floor since has no name in the catalogue: the app shows "Table" with no number for it (Order history shows the server's `table_name`).
- No command tells the kitchen that a sent line went takeaway beyond `LinesTakeawaySet` itself: the kitchen ticket is T12's, the queue T15's.
- `GET catalog` lists active tables only; a deactivated table with an open order (Back Office deactivated it) is not on the floor: its order is reached from Order history (rare; `table_in_use` stops the till's editor doing it).
- `PUT /floor` does not check that tables overlap (`FloorBoard::problems`): only the editor's draft prevents it (T9g).
- `takeaway_only` (MOD-015 Packaging) is a catalogue field that neither the backend nor `pos_rules` enforces; the app hides the group on premise (T9d).
- The Hungry House seeder has T9 as a 2-seat square where the prototype draws a 4-seat circle; the goldens redraw it (T9c's `floorCatalog`).
- A kept table may not take the name of a deactivated table, which the app cannot see: a 422 the save shows (T9h).

## Seams between parts (who creates what, in build order)

A later part uses what an earlier one made and does not create it again. Each part's map names its hooks; where two maps both claimed a piece, this table settles it.

| Piece | Made by | Then |
|---|---|---|
| `TicketSource` family, table actions, `FloorView`, `MoveMerge` (`from`, replace second pick), `tableDisplayProvider`, `FloorRepository` (`save` returns `FloorSaveResult`), `FloorDraftSave` in `domain/`, `floor_fixtures.dart` (`openTableOrderJson`) | T9b | all |
| route `table/:tableId` with a stub `TableTicketPage`; `floor_toast.dart` (`floorToastPlacement`: centre, bottom 90); `TilePick` on the tile; header slot; `floorAreaProvider`; `FloorViewport` and its controller (editor options too); `floorCatalog`, `seedB01Floor`, `addBanquetHall` | T9c | T9d replaces the stub; T9f, T9g, T9h reuse |
| `TablePage`, route `table-checkout` nested under `table/:tableId`; `PosSegmented` (from checkout's `_OfflineSwitch`); `onSentLine` and `onPrintBill` hooks ("Not available yet" until T9e) | T9d | T9e wires the hooks and builds table checkout |
| `move_merge_flow.dart` with `startMoveFromTicket`'s checks (new items, no order, payment) | T9e | T9f adds the Move mode step |
| `MoveMergeSession` (`end()`), the mode bar | T9f | T9g's `openFloorEditor` ends the mode |
| route `/tables/edit` (`floor-editor`), `FloorDraft`, the editor bar (callbacks, `saving`) | T9g | T9h fills Add area, Save, Discard |

## Checks for every part

- `fvm flutter analyze` clean; `fvm flutter test` passes; in `packages/pos_rules`, `fvm dart analyze` and `fvm dart test` pass; output through `| tail -n 40`.
- Screen parts: each golden measured against its reference (pixel-rules.md), the measurements saved where the notes say; a shared widget changed means every golden measured again (none worse).
- `git status` lists only `apps/pos-terminal/**` and `docs/plans/pos/notes-T9*.md` (and `screens-T9/` if the emulator ran). Don't edit `plan.md`, `code-index.md`, the contracts, the PHP app or the prototype.
- The report to the coordinator at most 15 lines, pointing to the notes (`notes-T9.md`, one file for the slice, a section per part).
