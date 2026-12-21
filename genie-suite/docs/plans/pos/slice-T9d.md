# Slice T9d: the table's ticket

*The map for T9d's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T9 row. Read first, and only these:*
- *[slice-T9.md](./slice-T9.md) "Calls" (4–9, 13, 14, 20, 21 bind this part) and "Decisions for the user" (the build takes each default: decision 1 (a), every item is recorded when added);*
- *[slice-T9b.md](./slice-T9b.md) §5 (`TicketSource`, the family, the table actions, `seatAt`) and §4 (`floorViewProvider`), and T9b's notes in `notes-T9.md` (the signatures as built);*
- *[pixel-rules.md](./pixel-rules.md); [code-index.md](./code-index.md) §2, §3;*
- *the screens `reference/screens/b02-*`, `b29-*`, `b30-*`, `b32-*`, `b33-*`, `b34-*` (crops only), and `c02-*`, `c12-*` for the takeaway twins; inventory §2 row 3, §3 rows `item`, `p80-pick`, `p08-type`, §4.2.*

*Keep notes in `notes-T9.md`, section "T9d". After a compaction, read them and this map before any code.*

*Builders work from this map, the inventory and the screenshots; the map quotes the prototype's copy, rules and CSS. Don't open the prototype's HTML.*

## Goal

A cashier or waiter can:
- open a table from the floor and see its ticket inside the Tables tab (Tables lit): the category rail and menu as on Takeaway, and the ticket headed "Table T3" with a back arrow, the Dining option pill and ⋯ (b02);
- add items to it (the first item opens the dine-in order at the table, slice-T9 call 5), each unsent line with its stepper, a Takeaway toggle and the trash (b30, b34); the item options sheet carries a Serving option (Dine-in / Takeaway) and leaves out Packaging (b32);
- see what went to the kitchen: one section per round, newest first, "Sent to kitchen 2:05 pm" or "Served 1:38 pm", each sent line with its quantity, its tag (Preparing / Served) and amount (b02);
- see the totals with "+10% SC & SST" and its breakdown ("Service charge 10% (dine-in items)" once a line is takeaway, b34);
- send the new items to the kitchen ("Send 1 new"): a toast, back to the floor;
- put every item to takeaway or back from the Dining option menu (b33);
- on the Takeaway ticket, choose Dine-in and pick a free table ("Pick a table", b29): the order goes to that table and its ticket opens.

Other parts own: tapping a sent line (the sent-line dialog, its serving option and Void item: T9e; T9d leaves a callback), the ticket's ⋯ menu for a table and Print bill's action (T9e; T9d draws the footer's Print bill slot), checkout for a table and its Paid finish (T9e; T9d adds the route and opens it), Move table (T9f), the floor and its tile tap (T9c), the member row's Find (T11).

## Calls this part makes (beyond slice-T9's; record any you change, with why)

1. **One Order screen, two sources.** `takeaway_page.dart`'s body becomes `OrderScreen({required TicketSource source})` (new `order_screen.dart`); `TakeawayPage` is `OrderScreen(source: TakeawayTicket())` plus its `OrderGone` listener (unchanged), and the new `TablePage(tableId)` is `OrderScreen(source: TableTicket(tableId))`. The source is passed **explicitly** down to every action (`order_actions.dart`'s functions take a `TicketSource`), not through an inherited widget: the item sheet and the dialogs open in their own routes, above any scope the screen could put up. T9b moves the call sites to `const TakeawayTicket()`; T9d replaces those constants with the screen's source.
2. **The Tables tab always opens the floor.** `router.dart:91`'s `onSelect` passes `initialLocation: true` for `ShellTab.tables` (the prototype's dock and back arrow both `nav("tables")`); other tabs keep their branch's place. Leaving a table's ticket loses nothing (decision 1 (a): its items are recorded).
3. **Packaging is never offered at a table.** `ItemOptionsDraft` leaves out the catalogue's `takeawayOnly` groups (MOD-015 Packaging, on every fixture item) on a table's ticket, whatever the line's serving option, as the prototype (`groupsFor` reads the order's type, `onPremise()`, and the sheet doesn't redraw its groups when the serving option flips). Why not show it for a takeaway line: the row's Takeaway toggle flips lines without the sheet, so a takeaway line would carry Packaging or not depending on how it was flipped, and a line flipped back to dine-in would keep it. The takeaway ticket keeps showing Packaging (c03–c06 unchanged).
4. **The item sheet's trash goes left of the commit**, on both tickets: b32's `.k08-addrow` puts the 56 danger trash first, 8 apart, then the commit (flex 1). T5 put it right; no reference showed it until b32. `t5_item_edit` (ours, no reference) is recorded again; no other golden has the trash.
5. **The breakdown follows `.k-bkd`** (b34, the first reference with it open), on both tickets: rows 16 ink, amounts bold, 4 apart, 8 under, a 1px `#EAEEF5` line under the block. T5's 14 muted rows had no reference; no takeaway golden shows the breakdown open.
6. **One segmented control.** `record_stage.dart`'s private `_OfflineSwitch` (`.k-seg2`, lines 178–257) moves to `core/widgets/pos_segmented.dart` as `PosSegmented<T>`, gaining an optional icon per option, a size (`.k08-sv`'s 40 tall, 16 text) and the "to go" look (`.on.togo`); the item sheet's serving option uses it, and T9e's sent-line dialog (b31) will. e17 and e18 must not move.
7. **The table routes** (slice-T9 call 4): T9c added `table/:tableId` (name `table`) with a stub `TableTicketPage`; T9d replaces the stub with the ticket and adds `checkout/:orderId` named `table-checkout` **nested under `table/:tableId`** (so Checkout's back lands on the ticket; `routesWithoutNav` gains it), so Pay bill works now; T9e builds what checkout does differently for a table.
8. **The footer's Print bill is drawn here** (b33 needs it) with an `onPrintBill` callback that toasts "Not available yet" (`showNotYet`) until T9e wires `printBill()`. Likewise a sent line's tap calls `onSentLine(OrderLine)`, `showNotYet` until T9e's dialog.
9. **The floor's toast placement** exists from T9c (`lib/features/tables/ui/floor_toast.dart`); T9d uses it: `floorToastPlacement(BuildContext) → ToastPlacement` = `(centerX: width / 2, bottom: 90)` (slice-T9f call 5, which uses it). Send's toast shows there, after the floor is back.
10. **Lines and counts leave voided lines out** (slice-T9 call 7): the ticket draws no voided line and "6 items" doesn't count one (ask of T9b below).
11. **A line's tag and its round's band**: a sent line reads "Served" when the line is `served` or its round is `ready` / `collected`, else "Preparing"; the round's band reads "Served" (green dot) when every one of its non-voided lines reads Served, else "Sent to kitchen" (the prototype's `served = ls.every(…)`, and call 7's round rule, which agree while nothing marks a single line served).
12. **The Dining option menu's Takeaway row is off on an empty table's ticket** (nothing to pack; the prototype toasts "All items back to dine-in" there). Dine-in on the takeaway ticket is off once a payment is on the order (call 14).
13. **"Pick a table"'s line for one item** reads "The 1 item on this ticket goes to the table you pick." (the prototype's "go" is its plural template).
14. **A refusal** of any table action is `runTicketAction`'s failure toast, except `training_mode`: "End training first." (call 21; T8's wording, a new `tableTicketTraining` key or reuse `refundTraining`'s text through a shared key: say which in the notes). Send refused stays on the ticket.
15. **Send is one tap**: the button shows its pending state (disabled) while `send()` runs, so a double tap can't send twice; with nothing unsent there is no Send button.

## Build

CSS is the prototype's (`#app.v4`, latest layer), logical px at 1280×800. Tokens as T8: `--t-xs` 14, `--t-sm` 16, `--t-md` 18, `--t-lg` 28; `--b-sm` 40, `--b-md` 48, `--b-lg` 56; ink `#0F172A`, ink2 `#334155`, ink3 `#4B5565`, ok `#066B49`, accent `#3A31D8`, accent-soft `#EEF0FF`, accent-ink `#261FA8`, `--k-tonal` `#ECEFF6`, bad `#BE123C` (`PosColors`). Icons Lucide: `utensils` (the prototype's `ktable`), `shoppingBag` (`bag`), `chevronLeft` (`back`), `printer`, `check`, `trash2`, `ellipsis`.

### 1. Routes and pages

| File | Lines | Change |
|---|---|---|
| `lib/app/router.dart` | 59, 91–95, 104–124 | T9c's `table` route's page becomes `TablePage(tableId: …)` (inside `BusinessDayGate`), with a child `GoRoute(path: 'checkout/:orderId', name: 'table-checkout', … CheckoutPage(orderId: …))`; `routesWithoutNav = {'checkout', 'table-checkout'}`; `onSelect`'s `initialLocation: tab == ShellTab.tables \|\| tab.index == shell.currentIndex` (call 2). |
| `lib/features/order/ui/order_screen.dart` (new) | — | `OrderScreen({required TicketSource source})`: `takeaway_page.dart` 34–153 moved as is (rail 232, ticket 416, gaps 16, padding 16 16 12), watching `ticketControllerProvider(source)`, passing `source` to `MenuGrid`'s `onTapItem` (`tapMenuItem(context, ref, source, menu, item)`) and to `TicketPanel(source:, ticket:, catalog:)`. |
| `lib/features/order/ui/takeaway_page.dart` | 18–154 | `TakeawayPage` keeps its name (`app_shell_test.dart:36`), `railWidth`/`ticketWidth` move to `OrderScreen` (keep aliases or update the users), and its build is the `OrderGone` listener (69–75) around `const OrderScreen(source: TakeawayTicket())`. |
| `lib/features/tables/ui/table_page.dart` (new) | — | `TablePage({required String tableId})` = `OrderScreen(source: TableTicket(tableId))`. If T9c left the tile tap to T9d: the floor's tile → `context.goNamed('table', pathParameters: {'tableId': table.id})`. |
| `lib/features/tables/ui/floor_toast.dart` (T9c's) | — | Call 9: use, don't create. |

### 2. The ticket panel for a table (`ticket_panel.dart`, 641 lines)

`TicketPanel` gains `required TicketSource source`; everything below keys off `source is TableTicket` (the takeaway branch stays line for line, so c01–c12 and T6's goldens don't move). Reference (b02): panel x 848–1263, y 78–787, as c02 (T5's `.k-bask`, unchanged).

**Header** (`_Header`, 95–157; `.k-bh` 64 tall, padding 12 16 8, gap 8). For a table:
- the back button `.k-btn.ic-sm`: 40 round, `--k-tonal` `#ECEFF6`, `chevronLeft` 20 ink2; semantics "Back to Tables"; tap → `context.goNamed('tables')`. b02: x 865–904, y 93–132;
- "Table T3" `.k08-title` 18/800 ink, no wrap (b02: ink x 918–983, y 105–119); the name from `floorViewProvider`'s `table(tableId)?.name`, else the order's table, else "Table" alone (slice-T9 "Backend");
- a spacer, then the Dining option pill (`_DiningPill`, 159–198, gains `icon` and `label`): `utensils` + "Dine-in", or `shoppingBag` + "Takeaway" when the ticket has lines and every one is takeaway (the prototype's `serve08`). b02: x 1078–1198, y 93–132 (121 wide; content x 1093–1181); taps `showTableDiningMenu` (§5);
- ⋯ (8 after the pill; b02 x 1207–1246): T9e's table menu. Until T9e, ⋯ shows when the ticket has lines and opens T5's `showOrderMenu` with the source (Clear new items, Cancel order work on either source).
- No guest count (v0.8 dropped `"4 guests"`), no order number.

**Member row and note row**: T5's `_MemberRow` and `_NoteRow` unchanged (Find stays "Not available yet": T11). The note works on the table's order (`setNote` through the source).

**Lines** (`_Lines`, 303–353): a `CustomScrollView` of `SliverMainAxisGroup`s, one per section, each with its pinned `SliverPersistentHeader` band, so a section's band sticks while its lines scroll and the next band pushes it off (`.k52-grp>.k-tsec-h{position:sticky;top:0}`). In `ScrollFade` as now.
- **"New, not sent"** (T5's `_BandHeader` as is, `.k-tsec-h.live`): the unsent lines, `{n} items` counting their quantities. b02: band fill y 226–261 `#F4F5FF`, line under at 262.
- **Each round, newest first** (`ticket.rounds` sorted by `sentAt` descending; a round's lines are the ticket's non-voided lines with that `roundId`, in ticket order): band `.k-tsec-h` (`.k08-bask` padding 8 16, gap 8): fill `#F6F7FB`, a 1px `#EAEEF5` line **under only** (the band is its section's first child: `border-top:0`), 14/700 `#5B6476`, line height 20 (T5's band); the 8×8 dot: `#5B6476` (currentColor) for "Sent to kitchen", ok `#066B49` for "Served"; the time right-aligned, tabular, `formatClockTime(outletClock(round.sentAt, outletTimezone), locale)` ("2:05 pm"; the zone from `deviceSessionProvider`, as `clock_dialog.dart:207`). b02: "Sent to kitchen" band y 358–394 (dot x 865–872, y 372–380; text x 881–974; "2:05 pm" ends x 1246); "Served" band y 443–479 (dot `#066B49`; "1:38 pm" x 1201–1246).
- **An unsent line** (`TicketLine`, `ticket_line.dart`): T5's Option D row; on a table it gains the **Takeaway toggle** between the stepper and the spacer (150–156: `[PosStepper, 8, toggle, Spacer, TrashButton]`, `.k-pm-ctl` gap 8). New parameter `ValueChanged<bool>? onTakeaway` (null on takeaway: nothing drawn). The toggle `.k-btn.sm.k08-tk`: 40 tall, padding 0 12, gap 8, radius 10, 1.5px `#D5DCEB`, white, 16/700 ink2, `shoppingBag` 16 + "Takeaway"; on (`.sel`): 1.5px accent, accent-soft fill, accent-ink text at 800, `check` 16 accent. Semantics: a toggle button "Takeaway", toggled. Tap → `setTakeaway([line.id], !line.takeaway)`, **no toast** (the prototype toasts only for sent lines). b02 (off): x 976–1102, y 306–346, content x 990–1088; b30 (on): x 976–1102, y 444–484, text x 1014–1088 `#261FA8`.
- **A sent line** (new `SentTicketLine` in `ticket_line.dart`, `.k-trow.sent.k08-sent`): a row, padding 12 16, gap 12, top-aligned, a 1px `#EDF0F6` line under (none on its section's last row); `"{q}×"` 28 wide, 16/700 `#64748B`; the text column (flex): the name 16/700 `#475569`, then T5's option lines (`soldOptionText`, 14 ink3, as `TicketLine`'s) and the note (amber, pencil), then, for a takeaway line, the tag (`.k-tag.k80-tkt`, 4 above: 24 tall, padding 0 8, radius 6, gap 4, `#EEF1F6`, 14/700 ink2, `shoppingBag` 14); the status `.k-sent-st` 14/700, 8 before the price: "Preparing" `#B45309`, "Served" ok `#066B49`; the price `.k-tprice` 68 wide, right-aligned, 16/700 tabular `#475569` (line total). Tap → `onSentLine(line)` (call 8). b02 "1× Cheesy Potato Wedges": row y 395–442; "1×" x 865–877; name x 905–1069; "Preparing" x 1098–1158; "11.80" ends x 1246. "2× Spicy Chicken Combo": name y 497–512, options at y 523 and 543 (pitch 20), "Served" x 1114–1158 at y 496.
- **Empty** (no lines): T5's `_Empty` ("Ticket is empty", "Tap an item to add it.").

**Footer** (`_Footer`, 450–600; geometry is T5's, b02 matches c02: footer line y 649–650, totals row 662–702, buttons from y 715, lip to 774):
- **Totals line**: `"{n} items"` (`orderItems(ticket.itemCount)`); the chip when the bill carries tax or a service charge: "+10% SC & SST" (`tableTicketChargesChip(formatPercent(serviceChargeRate))`) while `bill.serviceCharge` is not zero, else "+SST 6%"; the total. On takeaway the chip stays as T5 (`taxOnTakeaway`).
- **Breakdown** (call 5; `.k-bkd`: a column, gap 4, padding-bottom 8, a 1px `#EAEEF5` line under, then the footer's gap 12): rows 16 (line height 1.45) ink, label regular, amount bold tabular: "Subtotal" `bill.net`; "Service charge 10%" when charged, "Service charge 10% (dine-in items)" when any non-voided line is takeaway; "SST 6%". b34: footer line y 547–548, rows' text tops y 569, 596, 623 (pitch 27; first x 866, amounts end x 1246), the line under at y 649–650, totals row 662.
- **Buttons** (T5's 1 : 1.45 row, gap 8; the left `.k-commit-sec`, the right primary `.k-commit-cta`, both 56 keycaps):
  - new items waiting: "Pay bill" (left) + "Send {n} new" (right, n = unsent units); b02: Send x 1036–1246;
  - lines, nothing new: "Print bill" (left, `printer` 20 before the label, `onPrintBill`, call 8) + "Pay bill" (right, primary) (b33);
  - empty: "Pay bill" alone, primary, full width, off (`.k-commit-cta.off`).
  - Pay bill → `context.goNamed('table-checkout', pathParameters: {'tableId': tableId, 'orderId': order.id})`, enabled whenever the order has lines (a part-paid table pays the rest at checkout; the prototype's "Pay the rest" label is T10's).
  - Send → `_send` (§4).

### 3. Item options on a table (`item_options_sheet.dart` 638, `domain/item_options.dart` 340)

- `ItemOptionsDraft`: `forNew(catalog, item, {bool atTable = false})` and `forLine(catalog, line, {bool atTable = false})`; `_groupsOf` (244–270) drops groups whose `resource.takeawayOnly` when `atTable` (call 3), and their defaults aren't picked. New field `bool takeaway` (`forLine` takes `line.takeaway`; new lines false), `withTakeaway(bool)`, and `bool atTable` (the sheet draws the serving option only then).
- `TicketController` (T9b's file; two lines each): `_add` puts `takeaway: draft.takeaway` on the `NewLine` (388–403); `replaceLine` (93–108) passes `takeaway: draft.takeaway` to `_change` (460–483 gains `bool? takeaway`). LineChanged already carries `takeaway`.
- `order_actions.dart` `tapMenuItem` / `editTicketLine` / `openItemSheet` (102–191): build the draft with `atTable: source is TableTicket`; a tile with no required choice still quick-adds a dine-in line.
- **The serving option row** (`.k50-rn.k08-sv`, in `_RightPane` 379–565 between the head's divider and "Item note"): padding 16 20, a column gap 8, a 1px `#EAEEF5` line under; "Serving option" 16/700 ink (`.k08-sv>.k50-lab`); `PosSegmented` (call 6): track `#EEF1F6`, padding 4, gap 4, radius 12, two equal halves 40 tall, radius 8, 16/700 ink2, icon 16, gap 8: `utensils` "Dine-in", `shoppingBag` "Takeaway"; the on half white with `0 1px 4px rgba(15,23,42,.14)`, ink; Takeaway on (`.on.togo`): accent-ink text, accent icon. Tap → `onChanged(draft.withTakeaway(…))`. b32: label ink y 221–236 at x 842; track x 842–1139, y 247–294; the on half y 251–290 from x 846; "Dine-in" content x 880–954; "Takeaway" content x 1015–1113; the line under y 311.
- **Commit row** (call 4, 546–557): `[TrashButton(size: 56), 8, Expanded(commit)]` when editing. b32: trash x ≈842–897 (`#FFF5F7`, 1.5px `#F2B8C6`), commit x 906–1141, y 693–747 (lip to 751), "Update item, RM 25.80".

### 4. Send (`order_actions.dart`, new `sendTableTicket(BuildContext, TableTicket)`)

`final units = await runTicketAction(context, source, (t) => t.send())`; when `units > 0`: `context.goNamed('tables')`, then `toasts.show(l10n.tableTicketSent(tableName), tone: ToastTone.success, placement: floorToastPlacement(context))` ("Sent to kitchen for Table T3"). Refused: the failure toast (call 14), stays. Kitchen printing is T12's.

### 5. Dining option menus (`dining_option_dialog.dart`, 38 lines)

- **On a table** `showTableDiningMenu(anchor, ref, TableTicket source)`: the same `showAnchoredMenu` + `PosMenuCard` as c12 (440 wide, under the pill, right-aligned to it), title "Dining option", subtitle "Table T3. Takeaway packs every item to go; the table stays on the bill." (two lines), rows `utensils` "Dine-in" and `shoppingBag` "Takeaway", the current one `selected` (accent-ink, a `check` at the right). Tapping the current row closes; the other → `setAllTakeaway(toTakeaway)` and a toast (ok): "All items to takeaway" / "All items to takeaway. Kitchen told to pack the sent ones" (any line sent) / "All items back to dine-in" (slice-T9 call 9). Takeaway off with no lines (call 12). b33: card x 759–1198 from y 141; title y 172–198; subtitle y 209–224 and 232–247 ink3; the Dine-in row (on) y ≈266–313, Takeaway y ≈322–370; card foot ≈393. Same widget as c12 (c12's card x 759–1198, y 141): only the copy and the selected row differ.
- **On the takeaway ticket**: Dine-in now opens Pick a table (replacing `showNotYet`, line 37); Dine-in is `enabled: false` while the order `holdsPayment` (call 12).

### 6. Pick a table (new `lib/features/tables/ui/pick_table_dialog.dart`)

`Future<String?> showPickTableDialog(BuildContext context, {required int items})`: `PosDialog` regular, 560 wide (b29: x 360–919, y 106–693, centred), no close ×, dismissible.
- Title "Pick a table"; the line under: `items > 0` → "The 2 items on this ticket go to the table you pick." (ICU, call 13), else "Free tables". b29: title ink y 136–157 from x 385; line ink3 y 174–189.
- Body: per area of `floorViewProvider` (catalogue order) with at least one `TableState.free` table: the area name (`.k80-arh` 14/700 ink3, 8 under; areas 16 apart), then a grid 4 across, gap 8 (`.k80-tg`), of tiles `.k80-tb`: 56 tall, radius 12, white, 1px `#E2E6F0`, a centred column: the name 18/800 ink, "{n} seats" 14/600 ink3 (ICU "1 seat"). b29: "Main Hall" y 212–223 at x 384; tiles 122 wide, x 384–505, 514–635, 644–765, 774–895; rows y 236–292 and 300–356; "Outdoor" y 392; its tiles y 417–472; "Private Room" y 510; tiles y 533–588. Tile "T1": name y 247–259, "2 seats" y 272–281.
- No free table: `.k-emp` in the body: "No free tables", "Seat the guests when a table frees up, or take the order as Takeaway." (T8's empty-state layout without the disc).
- Footer (a 1px `#EBEFF5` line above at y 605): Cancel (48 tonal, right; b29 x 789–895, y 622–669).
- Tile tap pops its ID. The caller (`dining_option_dialog.dart`): with an order on the takeaway ticket, `runTicketAction(context, const TakeawayTicket(), (t) => t.seatAt(id))`, then (not refused) `context.goNamed('table', pathParameters: {'tableId': id})`; with none, just go. The takeaway ticket shows its next draft (T9b's `_moveOn`).

## Strings

`app_en.arb` with a `description`, `app_ms.arb` and `app_zh.arb` translated with `"x-review": "needs a native speaker's review"`. Reuse: `orderNewNotSent`, `orderItems`, `orderDineIn`, `orderTakeaway`, `orderSubtotal`, `orderServiceCharge`, `orderTax`, `orderTaxChip`, `orderEmptyTitle`/`Body`, `diningTitle`, `actionCancel`, `orderNotYet`.
- `tableTicket…` (ticket): "Table {name}", "Table" (no name), "Back to Tables", "Sent to kitchen", "Served" (band), "Preparing", "Served" (line tag: its own key), "{quantity}×", "+{rate} SC & SST", "Service charge {rate} (dine-in items)", "Pay bill", "Send {count} new", "Print bill", "Sent to kitchen for Table {name}", "Table {name}. Takeaway packs every item to go; the table stays on the bill.", "All items to takeaway", "All items to takeaway. Kitchen told to pack the sent ones", "All items back to dine-in", "End training first." (call 14).
- `item…`: "Serving option".
- `tables…` (pick): "Pick a table", "{count, plural, =1{The 1 item on this ticket goes to the table you pick.} other{The {count} items on this ticket go to the table you pick.}}", "Free tables", "{count, plural, =1{1 seat} other{{count} seats}}", "No free tables", "Seat the guests when a table frees up, or take the order as Takeaway."

## Tests

Screen tests, `test/features/tables/table_ticket_screen_test.dart`, on `pumpPosApp` with the store seeded through T9b's `floor_fixtures.dart` (`openTableOrderJson`) and the Hungry House catalogue, or on `Till` where the server must agree; the takeaway twins in `test/features/order/order_screen_test.dart` (`pumpOrderScreen`).
- The route: `/tables/table/<T3 id>` shows "Table T3", the Tables tab lit, the menu; Back → the floor; the Tables tab from the ticket → the floor; Takeaway tab then Tables → the floor (call 2).
- A free table: empty ticket, Pay bill alone and off; a tile tap → an open dine-in order at T3 (`tableId`, `guests` 4, service charge in the bill), "New, not sent · 1 item", Pay bill + "Send 1 new".
- Rounds: two rounds seeded (1:38 pm ready, 2:05 pm new) → "Sent to kitchen 2:05 pm" above "Served 1:38 pm"; tags; a voided line not drawn and not counted.
- Takeaway toggle: `LinesTakeawaySet` with the line; the breakdown reads "Service charge 10% (dine-in items)"; no toast.
- Send: one `RoundSent` with every unsent line; the floor shows; the toast "Sent to kitchen for Table T3" at the floor placement; in training, "End training first." and the ticket stays.
- Footer states: new → Pay bill + Send n new; nothing new → Print bill + Pay bill; Pay bill → `table-checkout` with the order.
- Item sheet at a table: "Serving option" shown, no Packaging group; Add with Takeaway → a takeaway line; editing keeps the flag and Update changes it; the trash left of the commit. On takeaway: no serving option, Packaging shown (T5's tests pass).
- Dining menu at a table: Takeaway → every line takeaway, the pill reads Takeaway, the toast for sent / unsent; Dine-in back; Takeaway off when empty.
- Pick a table: Dine-in on the takeaway ticket opens it with the free tables by area; a pick with lines → `OrderSeated`, same order ID and number, the table's ticket open, the takeaway ticket on the next number; empty ticket → the table opens, nothing recorded; no free table → the empty state; a payment on the order → Dine-in off.
- A sent line's tap calls `onSentLine` (until T9e: "Not available yet").
- `PosSegmented` widget test (`test/core/widgets/`): on, togo, taps.

Runs: `fvm flutter analyze`; `fvm flutter test test/features/tables test/features/order test/features/checkout test/core | tail -n 40`, then `fvm flutter test | tail -n 40`.

## Goldens

`test/goldens/t9d_golden_test.dart`, 1280×800, `testNow` 2:31 pm. The seed (the prototype's `SEED30.T3` and `blank50`): T3 (Main Hall, 4 seats), seated 1:35 pm, guests 4; round 1 sent 1:38 pm, status `ready`, lines `served`: 2× Spicy Chicken Combo (COM-002, defaults Regular Fries, Iced Lemon Tea; 51.60), 1× Classic Burger Combo (COM-001, Regular Fries, Coca-Cola; 24.70), 1× Creamy Carbonara (PAS-001; 24.70); round 2 sent 2:05 pm, status `new`, line `sent`: 1× Cheesy Potato Wedges (SID-003; 11.80). Sent subtotal 112.80. The ticket scrolled to the top, breakdown closed unless said.

| Golden | Reference | State to set |
|---|---|---|
| `b02_table_ticket` | `b02-table-with-orders-t3.png` | T3's seed + unsent 1× New York Cheesecake (DES-001, 17.20); "6 items", "+10% SC & SST", RM 151.58 (130.00 + SC 13.00 + SST 8.58); Pay bill + Send 1 new; Popular selected |
| `b30_table_new_items` | `b30-table-t3-new-items-with-row-controls.png` | T3's seed + unsent, in order: 1× Spicy Chicken Combo (defaults, 25.80); 2× Classic Beef Burger (BUR-001, takeaway, 34.40); 1× Spicy Chicken Combo with 2× Truffle Mayo, note "Sauce on the side, extra napkins" (31.60); 1× Classic Beef Burger with Add Cheese Slice (19.70, under the fade); "5 items" in the band, "10 items", RM 257.89; Send 5 new |
| `b32_item_options_table` | `b32-table-t3-item-options-with-serving-option.png` | T3's seed + unsent 1× Spicy Chicken Combo (defaults); that line opened to edit: Serving option Dine-in, no Packaging, "Update item, RM 25.80", the trash left; behind it the ticket at RM 161.61 |
| `b33_dining_option_table` | `b33-table-t3-dining-option-menu.png` | T3's seed only ("5 items", RM 131.52, Print bill + Pay bill); the Dining option menu open, Dine-in on |
| `b34_table_one_takeaway` | `b34-table-t3-one-item-to-takeaway.png` | T3's seed + unsent 1× Chocolate Lava Cake (DES-002, takeaway, 18.30); breakdown open: Subtotal RM 131.10, "Service charge 10% (dine-in items)" RM 11.28, SST 6% RM 8.54; "6 items", RM 150.92 |
| `b29_pick_table` | `b29-full-service-dine-in-asks-for-a-table.png` | Takeaway tab: an order with 1× Classic Burger Combo and 1× Café Latte (DRK-002), RM 39.86; open orders on T3, T4, T6, T7, T8, T9, T12 so the free ones are T1, T2, T5, T10, T11, O1–O4, P1, P2; Pick a table open, "The 2 items on this ticket go to the table you pick." |
| `t9d_table_empty` | none (b02's twin) | T5 free: header "Table T5", "Ticket is empty", Pay bill alone, off |
| `t9d_item_options_takeaway` | none (b32's twin) | b32 with Takeaway on (`.on.togo`) |
| `t9d_sent_takeaway` | none | T3's seed with the Cheesy Potato Wedges line takeaway: its Takeaway tag; "+10% SC & SST", breakdown open with "(dine-in items)" |
| `t9d_pick_no_free` | none (b29's twin) | every table seated; "No free tables" |

c01–c12 and T6's goldens don't move; `t5_item_edit` is recorded again (call 4); e17/e18 don't move (call 6). Measured against the references as pixel-rules.md says; the final measurements saved to the path the notes name. Compare `b33` and `b32`'s dialogs and the ticket only where the scrim covers the rest as the reference does.

## Expected differences from the references

- No order number on a table's ticket and checkout numbers carry the counter ("T1-0421"), as T5–T8; b29's ticket behind the dialog reads "Order T1-0420".
- The member row is T5's (Find "Not available yet": T11).
- b29: picking a table moves the takeaway **order** to the table, keeping its number (slice-T9 call 14); the prototype moves the unsent items and keeps the number for the next order. The dialog itself matches.
- The one-item line reads "goes" (call 13); none of the references shows it.
- Every round T9 sends reads "Sent to kitchen" until T15 (call 7); b02's "Served" round is seeded.
- Packaging is hidden at a table even for a takeaway line (call 3: the prototype's behaviour, stated).
- Until T9e: a sent line's tap and Print bill toast "Not available yet" (call 8); ⋯ is T5's menu.
- Toasts after Send sit at the floor's placement (bottom 90), the shared ToastHost's look (pixel-rules 12).

## Checks before handing back

- `fvm flutter analyze` clean; `fvm flutter test` passes; output through `| tail -n 40`.
- Each golden measured against its reference (b02, b29, b30, b32, b33, b34), the measurements saved where the notes say; T5's and T6's goldens measured again after the ticket panel, ticket line, item sheet and `PosSegmented` changes (none worse; `t5_item_edit` changed only by the trash's place).
- `grep -rn "showNotYet" apps/pos-terminal/lib/features/order | head -n 20`: only the member row's Find, the 86 pencil, and call 8's two placeholders remain.
- `git status` lists only `apps/pos-terminal/**` and `docs/plans/pos/notes-T9.md`.
- Notes "T9d": the signatures T9e needs (`TicketPanel(source:)`, `onSentLine`, `onPrintBill`, `showTableDiningMenu`, `PosSegmented`, `floorToastPlacement`, `sendTableTicket`), departures from this map with why. The report to the coordinator at most 15 lines, pointing to the notes.

## Asks of T9b

- **Voided lines off the ticket**: `Ticket.lines`, `unsent` and `itemCount` leave out `LineStatus.voided` lines (or a `Ticket.liveLines` T9d uses everywhere); `billAfter` already leaves them out of the bill. Takeaway is unaffected (no voided lines there).
- **The round of a line**: `Ticket.rounds` (given) plus a way to read a line's round (`roundId` is on `OrderLine`; enough).
- **`seatAt`** answers once the takeaway ticket has moved on, so the caller can navigate; a refusal throws `CommandRejected` (as `runTicketAction` expects).
- **`send()`** throws `CommandRejected` on a refusal (training) rather than answering 0, so the screen can tell "nothing to send" from "refused".
- Confirm `ticketEventsProvider`'s `OrderGone` concerns the takeaway source only (the table page listens to nothing of it).
