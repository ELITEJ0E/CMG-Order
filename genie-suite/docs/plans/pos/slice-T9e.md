# Slice T9e: sent lines, the table's order menu, and checkout for a table

*The map for T9e's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T9 row. Read first, and only these:*
- *[slice-T9.md](./slice-T9.md) "Calls" (here: 4, 7, 9–13, 15, 20, 21, 22) and "Decisions for the user" (the build takes each default);*
- *[slice-T9b.md](./slice-T9b.md) §5 (`TicketSource`, the table actions on `TicketController`) and §4 (`FloorView`, `MoveMerge`); T9b's and T9d's notes in `notes-T9.md` (the names they actually gave: the table ticket's route, header, sent-line row, footer slot, serving-option segment, the test helper);*
- *[pixel-rules.md](./pixel-rules.md); [code-index.md](./code-index.md) §2 and §3;*
- *the screens `reference/screens/b31-*.png`, `b35-*.png`, `b37-*.png`, `e21-*.png`, `e34-*.png`, `e35-*.png` (crops only), and `b02-*.png` for the footer without a scrim; inventory §2 rows 3, 5, 7; §3 `p08-sent`, `ordermenu4`, `approve`; §4.2, §4.11, §4.12.*

*Builders work from this map, the inventory and the screenshots; the map quotes the prototype's copy, rules and CSS. Don't open the prototype's HTML.*

*Keep notes in `notes-T9.md`, section "T9e". After a compaction, read them and this map before any code.*

## Goal

At a table's ticket (T9d's screen), a cashier or waiter can:
- tap a sent line to see when it went and whether it is served, flip it to takeaway or back, or void it with a manager's PIN and a void reason (b31 → b35);
- open the ticket's ⋯ menu for the table: Print bill (while new items wait), Move table, Clear new items, and Void order (something sent) or Cancel order (nothing sent) (b37);
- print the bill from the footer when nothing is new (beside Pay bill);
- void the whole unpaid order with a manager's PIN, or cancel it while nothing was sent, and land back on the floor with the table free;
- pay the table's bill at Checkout ("Table T3", "4 guests", the service charge "(dine-in items)" when a line is takeaway), and finish on the floor with "{said}. Table T3 is free" (e21, e34, e35).

Owned elsewhere: the ticket itself, its header and ⋯ button, the rounds, the row's Takeaway toggle, the dining option menu with All to takeaway / All back to dine-in, Send and Pay bill's button (T9d); the floor and the tile's Bill state (T9c); Move mode on the floor (T9f); split bill (T10); a member on the bill (T11); printing (T12).

## Calls this part makes (record any you change, with why)

Beyond slice-T9's calls 10–13, which this part builds as written except where said:

1. **The table's ⋯ menu is the latest layer's, not the brief's longer list.** The prototype's last wrapper of `O.ordermenu4` (7106–7112) drops "Add/Edit order note" (the note is on the ticket itself since round 2) and "All to takeaway" / "All back to dine-in" (now in the dining option menu, `p08-type` on a table: T9d's). b37 shows exactly Print bill, Move table, Clear new items, Cancel order. So the table's menu is, in order: **Print bill** (only while new items wait), **Move table**, **Clear new items** (only while new items wait), then **Void order** or **Cancel order** (slice-T9 call 11). No Held orders at a table.
2. **Rows that turn off once a payment is on the order** (`Ticket.holdsPayment`): Void order and Cancel order (call 11), and **Move table** (call 15 fades a part-paid table on the floor; the ticket's row matches). Print bill and Clear new items stay.
3. **⋯ hides on an empty table ticket** (a draft, no lines): `OrderMenu.hasRows` answers false. The prototype still shows Move table there and toasts "T3 has no order yet, so there is nothing to move"; with no order nothing in the menu applies.
4. **The sent-line dialog with a payment on the order:** Void item and the serving option are disabled (the reducers refuse both with `order_has_payment`; the prototype's "Approve change" unlock for part-paid orders is T10's).
5. **`table-checkout` nests under the table's ticket route**, `GoRoute(path: 'checkout/:orderId', name: 'table-checkout')` as a child of T9d's `table/:tableId` (so `/tables/table/<tableId>/checkout/<orderId>`), not directly under `/tables` as slice-T9 call 4 words it. Why: Checkout's back ("Back to Table T3") is `router.pop()` (`checkout_page.dart:182-189`), which goes to the parent route: nested, that is the table's ticket; under `/tables` it would be the floor. Still in the Tables branch, so Tables stays lit behind it and `routesWithoutNav` hides the navigation.
6. **"Bill printed for Table T3" is a neutral toast**, not (ok) as slice-T9 call 12 says: the prototype's `A.toast` (4627) marks ok only for /sent|emailed|changed|claimed/. "Send or clear the new items before moving the table" is neutral too (6349). Every other toast here is (ok) as the prototype's `{ok:1}`.
7. **Leaving Checkout for a table:** back pops to the table's ticket; the order gone while Checkout shows it (T6 call 2's `_leave`) goes to the floor (`goNamed('tables')`) with T5's `orderGone` toast, since the table's ticket would be empty; the Paid card's finish goes to the floor (call 13).
8. **Cancel order at a table** keeps T5's dialog (e13, cancel reasons, no PIN) and toast ("Order cancelled and saved to history"), then goes to the floor (the prototype's `cancel-order` ends in `nav("home")`, which is Tables in full service).
9. **Toasts shown after returning to the floor** (void order, cancel order, the Paid card's finish, `orderGone`) sit at bottom 90, centred, through `floorToastPlacement(BuildContext) → ToastPlacement` (`lib/features/tables/ui/floor_toast.dart`, slice-T9f call 5: the shared ToastHost's 24 would cover the area switch and zoom pill). T9e is built before T9f: use T9c's or T9d's helper if one exists, else create it as slice-T9f describes. So the void order's `approveAndRun` answers `done: null` and the toast is shown after `goNamed('tables')`.

## Build

### 1. The sent-line dialog (`lib/features/tables/ui/sent_line_dialog.dart`, new)

`Future<void> showSentLineDialog(BuildContext context, WidgetRef ref, {required TableTicket source, required String lineId})`. T9d's sent row (its file and widget in notes-T9 "T9d") calls it on tap; if T9d left the tap empty, wire it there (one line).

`PosDialog(width: PosDialogWidth.narrow)` (440; the prototype's `DLGW4["p08-sent"]=440`), no ×, dismissible (the scrim closes it, `data-a="close"`). It watches `ticketControllerProvider(source)`; if the line is gone or voided, it pops.
- **Title** "1× Cheesy Potato Wedges" (`{quantity}× {name}`).
- **Subtitle** "Sent at 2:05 pm, preparing" / "Sent at 1:38 pm, served", then, when the line has options, ". " and the options joined with ", " ("Sent at 1:38 pm, served. Regular Fries, Iced Lemon Tea"; the prototype's `lineSubText` = `mods08(l).map(m=>m.t).join(", ")`, the option texts as the ticket row shows them, `soldOptionText`). The time is the line's round's `sentAt` (`Ticket.rounds`, the round whose `id == line.roundId`) in outlet time: `formatClockTime(outletClock(round.sentAt, zone), locale)` (`core/time/`), as T9d's round headers. "served" when the round is `ready` or `collected`, else "preparing" (slice-T9 call 7).
- **Body** (`.k08-sv`: column, gap 8): "Serving option" (16/700 `#0F172A`), then the segment (`.k-seg2`: two equal columns, gap 4, padding 4, radius 12, track `#EEF1F6`; each button 40 tall, radius 8, 16/700, icon 16, gap 8; off: transparent, `#334155`; on: `#FFFFFF` with shadow `0 1px 4px rgba(15,23,42,.14)`, ink `#0F172A`; Takeaway on (`.on.togo`): ink `#261FA8`, its icon `#3A31D8`). Buttons: Dine-in (`LucideIcons.utensils`) on unless `line.takeaway`; Takeaway (`LucideIcons.shoppingBag`) on when it is. **Use the segment T9d built for the item options' serving option (b32, the same `.k08-sv`; its name in notes-T9 "T9d")**; if T9d drew it privately, move it to `features/order/ui/serving_option.dart` and use it from both, never a copy. (T6's `_OfflineSwitch`, `record_stage.dart:178`, is the same `.k-seg2` at 40 tall; folding it in is optional.)
- Tapping the other side: `ticket.setTakeaway([lineId], value)` through `runTicketAction`, then the toast (ok) "Kitchen told to pack 1× Cheesy Potato Wedges" (to takeaway) or "Cheesy Potato Wedges back to dine-in" (back); the dialog stays open, the segment following the line. Tapping the side already on does nothing.
- **Footer** (`sh-foot`, hairline `#F0F3F8` above): left, "Void item" (`PosButton` lg `danger`, through `footerHint`, as T8's Reprint); right, "Done" (lg `primary`, closes). Both 48 tall.
- **Void item**: the dialog pops (one overlay at a time), then `approveAndRun<void>(context, ref, Permission.voidSentLine, what: "Void 1× Cheesy Potato Wedges", reasons: <the catalogue's void reasons>, approveLabel: "Approve void", run: (approval) => ticket.voidLine(lineId, <the ReasonChoice whose id is approval.reasonId>, approval), done: (_) => "Cheesy Potato Wedges voided (Wrong item entered)", refused: l10n.orderRefused)` (`features/staff/ui/approve_and_run.dart:25`). Void reasons as `cancel_order_dialog.dart:19-26` builds cancel reasons: `catalog?.reasons(api.ReasonKind.void_)` (check the generated enum's member name) → `ReasonChoice(id, label: text)`; the fixture has six ("Wrong item entered", "Customer cancelled", "Item out of stock", "Order prepared wrongly", "Payment issue", "Other": exactly b35's, so the card lays them in two columns as g17).
- With `holdsPayment`: the segment and Void item are disabled (call 4).

**Reference (b31):** dialog x 420–859, y 258–541 (440 × 284). Title ink band y 287–314, x from 445; subtitle y 325–340, ink `#4B5565`; "Serving option" y 364–379; segment track x 444–835, y 390–438; Dine-in (on) x 448–637, y 394–434, its icon and label x 506–580; "Takeaway" label x 688–785 (`#334155`); footer hairline y 454; Void item x 445–571, y 471–519 (fill `#FFF5F7`, border (245,196,208), ink `#B01238`); Done x 748–835, y 471–519 (`#3A31D8`). Behind the scrim: the T3 ticket as T9d draws it, footer "Print bill" + "Pay bill" (nothing new).

**Reference (b35):** the approval card x 216–1063, y 146–653, the same box as `g17_approval_six_reasons` (measure against both): "Manager approval", "Void 1× Cheesy Potato Wedges", "1 Reason" with the Required pill, the six reasons, no reason picked, Faizal R. selected, no PIN, Cancel and "Approve void" (faded). Behind: the ticket as in b31, the sent-line dialog closed.

### 2. The table's ⋯ menu (`lib/features/order/ui/order_menu.dart`, 76 lines)

`showOrderMenu(BuildContext anchor, WidgetRef ref, {TicketSource source = const TakeawayTicket()})` (T9b moved it to the family with the takeaway source; give it the parameter). The takeaway branch stays line for line (c11 must not move). On a `TableTicket`:
- `PosMenuCard(title: "Table T3", subtitle: null, rows: …)` (`menu4(…, S.table?"":…)`: no subtitle at a table);
- rows (`PosMenuRow`, `dense: true`): "Print bill" (`LucideIcons.printer`) if `ticket.unsent.isNotEmpty`; "Move table" (`LucideIcons.utensils`, off when `holdsPayment`); "Clear new items" (`LucideIcons.trash2`, danger) if unsent; then, if the ticket has lines, "Void order" (`LucideIcons.x`, danger) when `ticket.anySent`, else "Cancel order" (`LucideIcons.x`, danger); either off when `holdsPayment` (`onTap: null`).
- `OrderMenu.hasRows(ticket, heldCount:)` → at a table, `!ticket.isEmpty` (call 3).
- Choices:
  - **Print bill**: `runTicketAction` → `ticket.printBill()`; toast (neutral) "Bill printed for Table T3".
  - **Move table**: after the menu closes, `startMoveFromTicket(context, ref, tableId)` (`lib/features/tables/ui/move_merge_flow.dart`, T9f's entry point; its signature and checks in slice-T9f.md "From the ticket"). T9e is built first, so it creates that function with the checks that need no floor mode, in the prototype's order (`p30-movefrom`): new items → toast (neutral) "Send or clear the new items before moving the table", the ticket stays; a draft → "T3 has no order yet, so there is nothing to move" (`{table} has no order yet, so there is nothing to move`); `holdsPayment` → return; else nothing yet. T9f fills in the last step (the floor in Move mode with this table picked, b07) and its test.
  - **Clear new items**: T5's `showClearNewItemsDialog` with the source (`clear_new_items_dialog.dart`, give it `source`); the ticket stays.
  - **Void order**: `approveAndRun<void>(…, Permission.voidUnpaidOrder, what: "Void order T1-0421, Table T3", reasons: <void reasons>, approveLabel: "Approve void", run: (a) => ticket.voidOrder(<reason>, a), done: (_) => null, refused: l10n.orderRefused)`; when it answers (not null), `context.goNamed('tables')`, then the toast (ok) "Order T1-0421 voided. Table T3 is free" at `floorToastPlacement` (call 9).
  - **Cancel order**: T5's `showCancelOrderDialog` with the source (`cancel_order_dialog.dart:18`, give it `source`; its title and copy unchanged, "Order T1-0421 hasn't been paid…"); once cancelled, at a table, `goNamed('tables')` and its toast at `floorToastPlacement` (call 8).
- The table name for the copy: `ref.read(floorViewProvider).table(tableId)?.name`; none (a table taken off the floor) → the copy without the number (slice-T9 "Backend lacks"): use T9d's helper for "Table T3" / "Table" if it made one, else add `tableTitle(l10n, String? name)` in `features/tables/ui/table_words.dart`.

**Reference (b37):** card x 807–1247 (440), y 141–456; title "Table T3"; rows 48 tall, 8 apart, at y 216–263, 272–319, 328–375, 384–431; Print bill and Move table white with a 1px border, Clear new items and the last row `#FFF5F7` with `#B01238` ink. The same card as `c11_order_menu` without the subtitle (c11's first row starts at 243: 28 lower for the subtitle). Behind: T3's ticket with 1 new item (T9d's: "6 items", "RM 151.58", Pay bill + "Send 1 new").

### 3. Print bill on the footer (T9d's ticket footer, the slot it left)

At a table with lines and nothing new: "Print bill" (`PosButton` lg, the default secondary variant, `keycap: true`, `expand: true`, child `Row(LucideIcons.printer 20, 8, "Print bill")`) in the left slot, Pay bill (primary) right; the widths as the takeaway footer's Hold / Pay (`ticket_panel.dart:540-548`: `base 51 + free / 2.45`, `.k-btn.lg` flex 1 : 1.45). Tap: as the menu's Print bill (toast "Bill printed for Table T3"). With a payment the prototype's Pay reads "Pay RM x left": T9d's. **Reference (b31, under the scrim; b02 for the button edges):** Print bill x 867–1025, y 714–770 (lip to 774); its icon and label x 900–992, y 734–751; Pay bill from x 1034 to 1246.

### 4. Checkout for a table (`lib/app/router.dart`, `features/checkout/ui/`)

- **Route** (`router.dart:104-122`): inside T9d's `GoRoute(path: 'table/:tableId', name: 'table')`, `routes: [GoRoute(path: 'checkout/:orderId', name: 'table-checkout', pageBuilder: … NoTransitionPage(child: CheckoutPage(orderId: …)))]` (call 5). `routesWithoutNav` (line 60) gains `'table-checkout'`. T9d's Pay bill goes `context.goNamed('table-checkout', pathParameters: {'tableId': …, 'orderId': order.id})`; if T9d pointed it elsewhere or left it, set it here.
- **`CheckoutPage`** (`checkout_page.dart`, 321): it already takes the ticket source from its order (T9b). For a table's order (`order.tableId != null`):
  - `_back` (182–189): `pop()` (to the table's ticket); can't pop → `goNamed('table', pathParameters: {'tableId': order.tableId})`. `_leave` (128–137): the floor (call 7).
  - `_pay` (141–168): after `showPaidCard`, `goNamed('tables')` and the toast (ok) "{said}. Table T3 is free" (`paidFinishedTable`) at `floorToastPlacement` (call 9), not `paidFinished(said, next)`; don't read the takeaway ticket's number. The takeaway ticket is untouched. `_leave`'s `orderGone` toast for a table goes there too.
- **`CheckoutBill._Header`** (`checkout_bill.dart:56-140`): title "Table T3" (not "Order T1-0421"), the line under it "4 guests" (`order.guests`, ICU plural; not "Takeaway"); the back button's semantics label "Back to Table T3" (the prototype's `title`). Same styles (`md.heavy` 1.3, `xs` `inkSubtle`). **Reference (e34):** back circle x 33–72, y 31–70; "Table T3" ink x 85–155, y 33–47; "4 guests" x 85–135, y 58–71 (`#4B5565`); Split bill from x 290 (T6's).
- **`_Line`** (179–272): after the note (≈227–253), when `line.takeaway`, a 4 gap then the tag (`.k-tag.k80-tkt`: height 24, padding 0 8, radius 6, `#EEF1F6`, 14/700 `#334155`, `LucideIcons.shoppingBag` 16 (`.k60-ln .k80-tkt svg` 16 beats the general 14), gap 4) "Takeaway". If T9d built a takeaway tag for the ticket's rows, use it with the icon size as a parameter. **Reference (e21):** under "1× Classic Burger Combo", tag x 73–174, y 297–320.
- **`_Totals`** (274–330): the service-charge row reads "Service charge 10% (dine-in items)" when the order is dine-in and any line not voided is takeaway (the prototype's replace at 8190: `totals().tk`), else "Service charge 10%" as now. If T9d added the string for the ticket's breakdown, use its key.
- **`paid_card.dart`** (380): the subtitle (line 251) for a table's order "Order T1-0420, Table T3" (`paidSubtitleTable`); a takeaway's unchanged. **Reference (e35):** card x 360–919, y 154–… (the same box as `e15_paid_receipt_choice`); subtitle ink x 448–616, y 222–234.

### 5. Wiring

- `features/order/ui/order_actions.dart:28` `runTicketAction`: takes the source (if T9b didn't already), so the table's actions run on its controller.
- The ⋯ button in T9d's table header calls `showOrderMenu(anchor, ref, source: TableTicket(tableId))`.
- Nothing in `domain/` gains copy (slice-T9 call 20): the menu's choices and the dialog's labels are in `ui/`.

## Strings

`app_en.arb` with a `description` each, `app_ms.arb` and `app_zh.arb` translated with `"x-review": "needs a native speaker's review"`. Reuse a key T9d added for the same words (see its notes) rather than adding a second.

- `tableTicket…`, sent-line dialog: "{quantity}× {name}" (if T5 has none), "Sent at {time}, preparing", "Sent at {time}, served", "{status}. {options}" (or one ICU string per state with an optional options part), "Serving option", "Dine-in", "Takeaway", "Void item", "Done"; toasts "Kitchen told to pack {quantity}× {name}", "{name} back to dine-in".
- Void: "Void {quantity}× {name}", "Approve void", "{name} voided ({reason})", "Void order {number}, Table {table}", "Void order {number}" (no table name), "Order {number} voided. Table {table} is free", "Order {number} voided".
- Menu: "Table {table}", "Table", "Print bill", "Move table", "Void order" ("Clear new items" and "Cancel order" exist: `orderMenuClearNew`, `orderMenuCancel`).
- Toasts: "Bill printed for Table {table}", "Send or clear the new items before moving the table".
- Checkout: "{count, plural, =1{1 guest} other{{count} guests}}", "Back to Table {table}", "Service charge {rate} (dine-in items)", "Order {number}, Table {table}" (paid subtitle), "{said}. Table {table} is free".

## Tests

Bounded runs: `fvm flutter test <files> 2>&1 | tail -n 40`.

**Screen tests, `test/features/tables/table_order_actions_test.dart`**, on T9d's helper for a table's ticket (notes-T9 "T9d"; else `pumpPosApp` with the order seeded through T9b's `floor_fixtures.dart` `openTableOrderJson` and `goNamed('table')`), with T3 as the b31 fixture (Goldens):
- tapping the 2:05 pm line opens the dialog: "1× Cheesy Potato Wedges", "Sent at 2:05 pm, preparing", Dine-in on; a 1:38 pm line reads "Sent at 1:38 pm, served. Regular Fries, Iced Lemon Tea"; Done and the scrim close it;
- Takeaway: the stored line is takeaway, the bill drops its service charge, toast "Kitchen told to pack 1× Cheesy Potato Wedges", the dialog stays with Takeaway on; Dine-in: "Cheesy Potato Wedges back to dine-in";
- Void item: the dialog closes before the approval opens; the card shows "Void 1× Cheesy Potato Wedges", six reasons, "Approve void" disabled until a reason; "Wrong item entered" and `enterPin` → the line leaves the ticket, the total drops by 11.80 + its charges, toast "Cheesy Potato Wedges voided (Wrong item entered)", the outbox's `LineVoided` has the reason's text and `approval {staff_id: manager, permission: void_sent_line}`; Cancel on the approval records nothing;
- a payment on the order (seed a `paymentJson`, `test/features/checkout/support/orders.dart`): Void item and the segment disabled; in ⋯, Void order and Move table off;
- ⋯ rows: sent + new → Print bill, Move table, Clear new items, Void order; sent, nothing new → Move table, Void order; nothing sent → Print bill, Move table, Clear new items, Cancel order; an empty table → no ⋯; the takeaway ticket's menu unchanged (c11's rows);
- Print bill from the menu and from the footer: `BillPrinted` in the outbox, toast "Bill printed for Table T3", `floorViewProvider` reads T3 billed;
- Move table (`startMoveFromTicket`) with new items: the toast, the ticket stays; with a payment the row is off; the Move mode itself is T9f's test;
- Void order: "Void order T1-0421, Table T3", a reason, the PIN → the floor, toast "Order T1-0421 voided. Table T3 is free", T3 free, the order `voided`;
- Cancel order with nothing sent: e13's dialog, a reason → the floor, T3 free, the order `cancelled`;
- in training mode a void is refused with T5's refusal toast and records nothing (slice-T9 call 21).

**Flow, `test/features/checkout/table_checkout_test.dart`**, on `Till` with `FakeSyncServer` (`test/helpers/till.dart`, T9b's `Till.seatTable` / `Till.sendRound`) and the screen:
- Pay bill opens `table-checkout` with the navigation hidden; "Table T3", "4 guests"; back returns to T3's ticket;
- the service-charge label with and without a takeaway line; the Takeaway tag on that line only;
- paying cash with one unsent line: one batch with `PaymentTaken`, `RoundSent`, `OrderCompleted`; the Paid card's subtitle "Order T1-0420, Table T3"; No receipt → the floor, toast "No receipt. Table T3 is free", T3 free; after `sync()` no flags and the server's document equals the tablet's; the Takeaway tab's next number unchanged;
- the order voided elsewhere while Checkout shows it → the floor with `orderGone`.
- Every T5/T6 order and checkout test passes unchanged.

## Goldens

`test/goldens/t9e_golden_test.dart`, 1280×800, `golden()` / `matchesApp`. Fixture: `hungry_house_catalog.json`, `testNow` 2:31 pm, Aisyah signed in, T3 (Main Hall, 4 seats) with one open dine-in order, guests 4, number 420 ("T1-0420"), seated 1:30 pm:
- round 1, sent 1:38 pm, status `collected` (reads "Served"): 2× Spicy Chicken Combo (COM-002, Regular Fries, Iced Lemon Tea) 51.60; 1× Classic Burger Combo (COM-001, Regular Fries, Coca-Cola) 24.70; 1× Creamy Carbonara (PAS-001) 24.70;
- round 2, sent 2:05 pm, status `new` ("Sent to kitchen", the line "Preparing"): 1× Cheesy Potato Wedges (SID-003) 11.80;
- bill: subtotal 112.80, service charge 11.28, SST 7.44, total 131.52 ("5 items").
The "b37 order" adds 1× New York Cheesecake (DES-001, 17.20) unsent: subtotal 130.00, service charge 13.00, SST 8.58, total 151.58 ("6 items"; cash 151.60, rounding +0.02). The "e21 order" is the T3 order with 1× Spicy Chicken Combo (2× Truffle Mayo, +5.80; note "Sauce on the side, extra napkins") 31.60 and 1× Classic Beef Burger (BUR-001, Add Cheese Slice) 19.70 added and sent, the Classic Burger Combo takeaway, order note "Nut allergy, use clean prep tongs": subtotal 164.10, "Service charge 10% (dine-in items)" 13.94, SST 10.68, total 188.72 (cash due 188.70, rounding −0.02).

| Golden | Reference | State to set |
|---|---|---|
| `b31_sent_line_dialog` | `b31-table-t3-sent-item-dialog-serving-option-void-item.png` | T3 order; the 2:05 pm Wedges line tapped |
| `b35_void_line_approval` | `b35-table-t3-void-a-sent-item-manager-approval.png` | as b31, Void item tapped: the approval, no reason, no PIN |
| `b37_table_order_menu` | `b37-table-t3-order-menu.png` | the b37 order; ⋯ open: Print bill, Move table, Clear new items, Void order |
| `e34_table_checkout` | `e34-checkout-table-t3.png` | the b37 order, Pay bill: Cash tab, nothing typed |
| `e35_table_paid` | `e35-paid-table-t3-cash.png` | e34, Exact, Confirm cash payment: the Paid card |
| `e21_table_checkout_takeaway_line` | `e21-table-t3-one-item-takeaway.png` | the e21 order, Pay bill, "100" typed (Short by RM 88.70) |
| `t9e_sent_line_takeaway` | none (b31 after Takeaway) | b31, Takeaway tapped: Takeaway on, the toast "Kitchen told to pack 1× Cheesy Potato Wedges" settled |
| `t9e_order_menu_nothing_sent` | none (b37's twin) | T3 with 1× Spicy Chicken Combo and 1× Creamy Carbonara unsent, nothing sent; ⋯ open: Print bill, Move table, Clear new items, Cancel order |
| `t9e_void_order_approval` | none (b35's card) | the T3 order, ⋯ › Void order: "Void order T1-0420, Table T3", the void reasons, "Approve void" |
| `t9e_bill_printed` | none (b02's footer) | the T3 order, footer Print bill tapped: the toast "Bill printed for Table T3" |

Measured against the references as pixel-rules.md says (boxes and lines of text within 2 px, solid colours exact), with the boxes quoted in Build; the final measurements saved where the notes say. `c11_order_menu`, `e13_cancel_order`, `e15_paid_receipt_choice`, `e20_cash_short`, `g17_approval_six_reasons` and every other T5/T6 golden must not move (run them before and after; a shared-widget change means measuring each again, none worse).

## Expected differences from the references

- b37's last row reads "Void order", not "Cancel order": lines were sent (slice-T9 call 11).
- e21's subtitle is "4 guests" with no member ("Farah Z. (Gold)" is T11's); its Discounts & vouchers count is T6's (the prototype's 7 counts the member's vouchers).
- Order numbers carry the counter: "T1-0420" (e35's subtitle, the void copy), as T5 and T6.
- Guests are the table's seats (slice-T9 call 6): T3 reads "4 guests" as the references do.
- The toast's position is the shared ToastHost's (pixel-rules 12).
- With a payment on the order, Void item, the serving option, Void order, Cancel order and Move table are off; the prototype's part-paid unlock is T10's.

## Checks before handing back

- `fvm flutter analyze` clean; `fvm flutter test 2>&1 | tail -n 40` passes (the new files, then the whole suite).
- `grep -rn "T9e" apps/pos-terminal/lib | head -n 20` finds nothing left to do.
- Each golden above measured against its reference; the T5/T6/T7 goldens named in Goldens measured again, none worse; the measurements and differences in the notes.
- `git status` lists only `apps/pos-terminal/**` and `docs/plans/pos/notes-T9.md`.
- Don't edit `plan.md`, `code-index.md`, the contracts, the PHP app or the prototype.
- Notes "T9e" in `notes-T9.md`: the names T9f and later parts call (`showOrderMenu`'s source, `showSentLineDialog`, the route, the strings' keys), departures from this map with why; the report to the coordinator at most 15 lines, pointing to the notes.

## Asks of T9b

1. **`runTicketAction`, `showClearNewItemsDialog`, `showCancelOrderDialog`, `showOrderMenu` taking the source** (T9b §5 moves them to the family with `const TakeawayTicket()`; a parameter defaulting to it lets T9e pass `TableTicket`). If T9b hardcodes the takeaway source, T9e adds the parameter.
2. **An emptied table order** (an open question for the coordinator): with decision 1 (a), clearing every new item (or trashing the last one) on a table that sent nothing leaves an open order with no lines, so the floor shows T3 seated at RM 0.00 until someone cancels it. Either `clearNew()` / `removeLine()` on a `TableTicket` with nothing sent cancels the emptied order (`OrderCancelled` needs a reason's text: the prototype has none for this), or the floor shows such a table free and its ticket reuses the order. T9e builds Clear new items as T5's either way.
