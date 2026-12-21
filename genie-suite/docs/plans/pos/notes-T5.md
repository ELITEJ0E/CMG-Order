# T5 notes: the Order screen (takeaway)

*The worker's notes for slice T5 ([slice-T5.md](./slice-T5.md)). After a compaction: read this and the map before any
code.*

## Progress

- [x] Part 1: the fixture (`apps/pos/tests/Feature/Terminal/CatalogFixtureTest.php`, written once with
  `POS_WRITE_FIXTURES=1`; validated with Opis against `openapi.json#/components/schemas/CatalogResource`, a negative
  check proved the ref resolves).
- [x] Part 2: domain (`lib/features/order/domain/`: `menu.dart`, `item_options.dart`, `order_bill.dart`, `ticket.dart`,
  `ticket_controller.dart` (+ `ticketEventsProvider`), `held_orders.dart`), tests in `test/features/order/` (menu,
  item_options, money_format, ticket_controller: 57 passing).
- [x] `lib/core/format/money_format.dart` (`formatRinggit`, `formatAmount`, `formatPercent`).
- [x] Part 3: shared widgets (`reason_list`, `pos_menu`, `pos_stepper`, plus `pos_text_field`).
- [x] Part 4: the screen (`lib/features/order/ui/`).
- [x] Part 5: removals (the Test sale row, `test_sale.dart`, its four strings), wiring, strings (EN, MS and ZH, the
  last two marked for review).
- [x] Tests (`order_screen_test.dart`, 21), goldens (`t5_golden_test.dart`, 18; h02 remade), checks.
- [x] Round 2: the verifier's styling list (verify-T5.md), every item not marked accepted.
- [x] Round 3: the remaining list (verify-T5.md, "Round 2 (FAIL)").

## Decisions (calls the map did not make, or changed)

- **Notifiers are recreated on rebuild in Riverpod 3** (CHANGELOG 3.0: "`Notifier` and variants are now recreated
  whenever the provider rebuilds"). So `TicketController` watches nothing in `build`: it `ref.listen`s to the open
  orders, the device, the business day and the signed-in staff, and keeps its own fields (current order ID, the last
  document known, the draft note, the action queue).
- **The ticket sells under `PreviousDayOpen` too** (the map says `BusinessDayOpen` only, and that the gate keeps the
  page away otherwise; the code's `BusinessDayGate` lets `PreviousDayOpen` through, so the till keeps selling under
  the open day until end of day).
- **e13 is 440 wide with no footer hint**: the screen shows a 440 card and no "Pick a reason to continue" (the map
  says 560 and the hint; `PosDialog.footerHint` is documented as never a hint that repeats the dialog).

- **Actions read the order from the store** (`RecordStore.read`) right before building their commands, inside the
  queue: the map says "the document the last submit returned, else the stream's". The store is what `submit` applies
  to, so this is the same intent without juggling a stream emission against a submit's answer.
- **The ticket's news is its own provider** (`ticketEventsProvider`, a Notifier holding the latest `TicketEvent`; the
  page `ref.listen`s): riverpod_lint refuses a public stream getter on a Notifier.
- **`NoTicket`** is a third `Ticket` state (no catalogue, not paired, no day, or no one signed in).
- **Domain files import `package:flutter/foundation.dart`** for `@immutable`, as `catalog.dart` does (no widgets).
- **Multi-pick options without `takes_quantity` are toggles** (the map); the prototype gives every picked option of a
  multi group a stepper, but the rules refuse a quantity over 1 on such an option (`quantity_not_allowed`).
- **An item with no groups quick-adds** (the prototype's base `tap-item` does too).
- **The HH fixture's defaults**: COM-002 Mild, Regular Fries, Iced Lemon Tea; DRK-002 Regular, Regular Sugar, Include
  Straw; COM-005 2x Coca-Cola, 2x Iced Lemon Tea.
- `test/helpers/api_container.dart` gained `ApiHarness.restart()` (a second container over the same store, for the
  restart test). `build_runner` also refreshed two stale `.g.dart` doc comments (`business_day.g.dart`,
  `sync_engine.g.dart`): generated, no code change.

- **Option prices on a ticket line are the charge times the line's quantity** (c02: Add Cheese Slice on 2 burgers
  reads "+5.00").
- **The charges chip ("+SST 6%") shows only when tax applies to takeaway** (`taxOnTakeaway`).
- **`lastOrderNumber: 420`** in `pumpOrderScreen`, so the draft is T1-0421 (the prototype's T-0420 is the one held
  before it, in c10).
- **Shared widgets changed:** `PosMenuCard.subtitle` and `PosMenuRow.icon` are optional, and the card's rows scroll;
  `StepBadge` takes a `color` (the item sheet's optional groups are slate); `PosStepper` has `large` (50 tall with
  40 px buttons, the sheet's Quantity in c03); new `PosTextField` (`lib/core/widgets/pos_text_field.dart`: the search
  pill, the item note, the order note).
- **Photos are icons** (option A): a bag for combos, a plus for items with no groups, a bowl otherwise.
- **The remove toast is "{item} removed"** with Undo (the prototype's text); the held toast is the success tone.
- **New strings `orderSearchMenu` ("Search menu") and `orderAllCategories`** (the strip's menu title); MS takeaway is
  "Bungkus", as the nav's `navTakeaway`.
- **The side rail's category strip** has a chevron that opens all categories in an anchored `PosMenuCard`.
- **The Test sale row's removal** changed g15, g16 and g18 (the Cash & Setup page behind them) and the h03 goldens;
  h02 is remade over the Order screen with c02's ticket, as the map says.
- **`pumpPosApp` seeds a store**: it takes `database:` (default in-memory, closed in teardown after the container),
  seeded by the public `seedStore(db, device:, staff:, catalog:)` with the device row, the staff and the catalogue,
  so `SyncOutbox.submit` works in widget tests.
- **`RecordStore.openOrders()`** (a one-shot read) for the controller's settle: `watchOpenOrders().first` never
  completes under `testWidgets`' fake async (drift's stream query waits on a timer that `.first` cancels), which left
  the ticket at `NoTicket`. The `get()` read completes with pumps. `test/helpers/order_screen.dart` pumps 10 ms steps
  (`settleTicket`, `pumpUntil`, `pumpUntilDone`/`onTicket`) rather than `tester.runAsync`.
- **Ticket actions and their toasts capture what they need before any await** (`_TicketRunner` in
  `order_actions.dart`: the localizations and the `ProviderContainer`): a removed line's context is gone by the time
  the removal answers, and when the cashier taps Undo. `runTicketAction(context, action)` lost its `ref`.
- **pos_rules ran against the contracts at c879f5e1** (`POS_CONTRACTS=<export>`): B11 changed the contracts in place,
  and the Dart catch-up is the coordinator's.

### Round 2 (verify-T5.md)

- **Values come from the prototype's CSS, the latest layer winning** (`#app.v4`, `.k-r5`): the options dialog is the
  `k50-*` rules (not `k-mod-*`), the rail and menu tiles `k-r5`'s `.k-dark-rail` and `.k-mi`, the cancel dialog
  `reasons08` (`.k08-rsn-h`, `.k08-rad`). Muted text is `inkSubtle` (#4B5565, the prototype's ink3).
- **Measured off R where the CSS left it open:** a tile's sub-line runs on 1.4 (card heights 103/125), the ticket
  footer's total row is 42 tall and the keycap's 4px lip counts against the footer's bottom padding (12), the band
  line is 20 (36 between its hairlines).
- **Content-sized menu cards** (minHeight 92); a dimmed card is the whole card at 50% opacity.
- **`ScrollFade`** (`lib/core/widgets/scroll_fade.dart`) is `.k50-more`: a 36px mask at the foot of a list while it
  has more below. On the ticket lines, the options dialog's left pane, the menu grid and the dark rail, as the CSS
  lists them.
- **The "New, not sent" band is a pinned sliver header** (the prototype's band is sticky): the lines scroll under it.
- **The just-added line flashes** (`lineFlashProvider`, `line_flash.dart`): adding or editing a line tints it for
  1.2 s and scrolls it into view. The prototype's own add (`k50-qadd`) also puts the new line at the end; c07's
  reference tints `cart[0]` only because its demo state flashes that line.
- **Search:** field 242 wide, 229 while active (the prototype's ring and 2px border sit inside the same box); a 3px
  `0x243A31D8` ring and an accent icon while focused or searching (`PosTextField`, pill only); placeholder w600.
- **Fixture state:** c09 has nothing sold out (the prototype's state has none); c11/c12 have the Orders badge at 2
  and no held order. The "Held orders (n)" row shows only with held orders (the prototype's `S.held08`), with the
  bag icon. c07's toast reads RM 25.80, the item's price: the prototype's "RM 26.80" is a stale hard-coded string.
- **Cancel dialog:** "Reason" 16 bold, an amber `#FEF3C7` Required pill that turns to a green "Selected" once a reason
  is picked (new key `cancelSelected`), lg buttons padded 24, rows 14 in and 48 a row with the hairline
  (`ReasonList(inset:)`, 12 by default for the approval card).
- **Order page padding** is 16 16 12 in both layouts (`.k-ord`); the side-rail layout had 16 at the foot.
- **Shared widgets changed, moving T3/T4 goldens** (regenerated): `PosMenu` dense rows (12 corners, `#DCE2EE`,
  selected accent-ink 800) and card subtitle (g15, c11/c12), `StepPill` 12 in (g16–g18), `ReasonList` row pitch
  (g16–g18), the toast always 12 24 so one with Undo is 64 tall (toast, h03), and the ticket panel (h02, h03).
### Round 3 (verify-T5.md, "Round 2 (FAIL)")

- **Line heights follow the page's 1.45 (`body { line-height: 1.45 }`) wherever a rule sets none**, with the leading
  split evenly (`TextLeadingDistribution.even`, as CSS does; Flutter's default puts most of it above the text, about
  2px low at 14–16px). Applied where the screens measured it: the ticket row's name, price and note, the options
  dialog's right pane (label, price, selected rows, warning), the no-match block, `PosDialog`'s subtitle (16
  semibold) and title (1.25, from `.sheet .sh-h h2`), the cancel dialog's "Reason", and `StepPill` (now 28 tall, as
  `.k-mod-pill`). Not made global: it would move every slice's goldens.
- **Hold and Pay** split as CSS flex does with `flex: 1` / `flex: 1.45` on border-box buttons: each starts at its
  padding and border (51) and the rest is shared 1 : 1.45 (`LayoutBuilder` in `ticket_panel.dart`). Round 2's plain
  100 : 145 made Hold 10px short.
- **Ticket rows sit in a `Container` with the bottom rule**, so the 12 bottom padding is kept inside the 1px rule (a
  `DecoratedBox` drew the rule over the last pixel of padding).
- **Toast:** Undo is 12 + 6 from the text (`.toast .btn`'s margin-left).
- **No-match block** is `.k-emp`: 8 between every part, a 24 icon in ink3, the title 800.
- **Cancel dialog:** the body's own extra 8 at the top is gone (`.sh-h` 8 + `.sh-body` 8); both lg buttons take 25.5
  at each end (24 inside the 1.5 border CSS adds to the width; Keep's is transparent).
- **Approval card (T3):** the keypad's last keycap lip and the primary's lip were laid out on top of CSS's padding;
  the PIN panel's bottom padding is 20 with a keypad and `ApprovalFooter`'s bottom 12, and the footer lines its
  buttons up by their tops. The cards now match R's edges exactly (g16–g18). `ApprovalFooter` is shared with the
  change-PIN dialog (same lip).
- **h03 goldens** pump the Order screen with the catalogue and c02's demo ticket (`pumpOrderScreen` +
  `fillDemoTicket`), as R; `_open` in `t4_golden_test.dart` went with it.
- **Goldens moved outside T5:** `dialog.png` (the `PosDialog` header), g16–g18 (pill, lips), h02/h03, `toast.png`.

## Expected differences from the screens (not to chase)

- Placeholder icons where the prototype has photos; no Popular row (opens on Combo Meals); `T1-0421`, not `T-0420`;
  merge and Undo position (calls 3 and 7).
- c02's Spicy Chicken Combo line lists "Mild" too: COM-002's spice level is required in the catalogue, the
  prototype's demo line leaves it out.
- c07's toast covers Hold: the shared `ToastHost` centres toasts on the screen; the prototype's sits left of the
  ticket (centre about x 550). c07's tint is on our new line, at the end of the list and scrolled into view; R
  tints the first line (see Decisions, round 2).
- j01's and c11/c12's ticket rows are the prototype's older compact rows (the map: follow c02).
- G9 (accepted): the catalogue has Add-ons and Merchandise as two categories, so the rail has 10 rows.
- The golden font has no "⋯", so the held toast in c10 shows a box there (the device font has it).

## For later slices

- **Shared widgets:** `PosMenuCard`/`PosMenuRow` + `showAnchoredMenu` (any ⋯ menu: T6 tables, T7 orders), `ReasonList`
  (T9 voids, T11 refunds, B15), `PosStepper` (`large` for sheets), `PosTextField`, `TrashButton` (ticket_line.dart),
  `StepBadge(color:)`.
- **Ticket:** `TicketController` (`lib/features/order/domain/ticket_controller.dart`) is takeaway only; T6 (tables)
  adds the dine-in path and replaces `showNotYet` on the dining pill's Dine-in; T9 (checkout) replaces Pay's
  `showNotYet` in `ticket_panel.dart`; T15 replaces the 86 pencil's; the member row's Find waits for its slice.
- **Order actions:** call `runTicketAction(context, action)` before awaiting anything else, or take a `_TicketRunner`
  at the top, so the toast and Undo outlive the control.
- **Widget tests on the store:** `pumpOrderScreen` / `pumpPosApp(database:)`; pump in 10 ms steps
  (`pumpUntil`, `onTicket`); avoid `.first` on drift watch streams in code a widget test drives.

## State at handoff

Round 3 done: analyze clean, app tests 274 passed, pos_rules 1839 passed / 8 skipped (contracts at c879f5e1), all
goldens regenerated. Not staged or committed. Open: the toast placement on Takeaway (shared `ToastHost`) and native
review of the MS and ZH strings (`cancelSelected` included).
