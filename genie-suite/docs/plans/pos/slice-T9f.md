# Slice T9f: move and merge tables

*The map for T9f's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T9 row. Read first, and only these:*
- *[slice-T9.md](./slice-T9.md) "Calls" (15 above all; 2, 3, 6, 16, 20, 21) and "Decisions for the user";*
- *[slice-T9b.md](./slice-T9b.md) §4 (`FloorView`, `FloorTableView`, `MoveMerge` in `lib/features/tables/domain/move_merge.dart`) and §5 (`TableActions`), then T9b's notes in `notes-T9.md` (the signatures as built);*
- *[slice-T9c.md](./slice-T9c.md) and T9c's notes (the floor page, header, board, tiles, the golden fixture you reuse), T9e's notes (the ticket's ⋯ menu row that calls you);*
- *[pixel-rules.md](./pixel-rules.md); [code-index.md](./code-index.md) §2, §3;*
- *the screens `reference/screens/b03-…` to `b11-…` (open crops only; b01 for the floor as it is out of the mode) and [prototype-inventory.md](./prototype-inventory.md) row 2a and §4.5.*

*Builders work from this map, the inventory and the screenshots; the map quotes the prototype's copy, rules and CSS. Don't open the prototype's HTML.*

*Keep notes in `notes-T9.md`, section "T9f". After a compaction, read them and this map before any code.*

## Goal

On the Tables floor a cashier or waiter can:
- tap **Move table** in the floor header, pick a seated table, then a free table with enough seats, and confirm: the order (its lines, rounds, guests, seating time, Bill state) goes to the free table (b03, b04, b05, b06);
- tap **Merge** in the floor header, pick two seated tables and confirm: the first table's order joins the second's on one bill (b08, b09, b10, b11);
- start a move from a table's ticket (⋯ › Move table): the floor opens in Move mode with that table already picked (b07);
- undo a pick from its chip, Cancel the mode, or leave Tables: nothing changes.

Other parts own: the floor board, its tiles, rings, area switch, zoom pill, Key and header (T9c: T9f adds only the tiles' pick states and the mode bar in the header's place); the ticket and its ⋯ menu (T9d, T9e: T9e draws the Move table row and calls T9f's entry point); the rules (`MoveMerge`) and the commands (`TableActions.move` / `merge`, T9b); `pos_rules`' reducers (T9a). QR pay-later tables (b18–b20) are T15's: the floor has no QR state (slice-T9 call 16).

## Calls this part makes

Beyond slice-T9's (which bind: call 15 for the whole flow, 2 for no leases, 20 for strings, 21 for training):

1. **The mode is one keepAlive notifier** (`MoveMergeSession`, state `MoveMergeState?`: null out of the mode), not widget state: the floor page sits in the shell's `IndexedStack`, so widget state would outlive "leaving Tables", and the ticket's ⋯ menu must start the mode from another route. The notifier holds T9b's `MoveMerge` and a `busy` flag; it carries no copy (call 20).
2. **The tiles' pick state is worked out from T9b's rules, live**: `picked` when the tile is `from` or `to`; else `pick` when `MoveMerge.canPick(t, floor)`; else `dim` (the prototype's `pickState`). It is recomputed from `floorViewProvider` on every build, so a poll that changes a table changes its tile at once; the picks themselves are re-checked only at Confirm (`stillValid`, as the prototype's `go30`).
3. **In the ready state the other pickable tables keep their ring, and tapping one replaces the second pick** (the prototype's `pick30`: `else m.to = no`; b05 and b10 show T10/T11 and T6/T7/T12 still ringed). Asked of T9b if its `pick` doesn't already do this ("Asks of T9b").
4. **Every refusal ends the mode**, the bill discount clash included: its toast sends the cashier to a ticket, which the mode's taps can't open, so keeping the picks would only cost a Cancel. Call 15 names the mode's end only for "any other"; this reads it for both.
5. **The floor's toasts are lifted above the area switch**: the shared `ToastHost` puts a toast 24 above the screen's foot, on top of the area switch and the zoom pill (y 717–741); b06 and b11 measure its foot at y 709, centred at x 640. T9f shows its toasts with `placement: (centerX: width / 2, bottom: 90)` through one helper, `floorToastPlacement(BuildContext)` in `lib/features/tables/ui/floor_toast.dart`. If T9c or T9d already added such a helper (T9d's "Sent to kitchen for Table T3" lands on the floor too), use theirs; else add it and say so in the notes so the floor's other toasts can use it.
6. **From the ticket** (`startMoveFromTicket`): the checks in the prototype's order (`p30-movefrom`): new items → the toast "Send or clear the new items before moving the table" and the ticket stays; no order on the table → "T3 has no order yet, so there is nothing to move"; else the floor opens on the table's area in Move mode with the table as the first pick (step 2, b07). A table whose order holds a payment can't be the first pick (`canPick`, B10's part-paid): T9e's row is off (disabled) then, as call 11's Void / Cancel rows; the entry point refuses it too (returns without a toast) as a guard.
7. **Confirm is pressed once**: the session's `busy` disables Confirm, Cancel, the chips and the tiles' taps while the command runs (one local submit: milliseconds, no spinner).
8. **Leaving Tables** (another tab, or the lock screen) ends the mode: the router's `onSelect` ends it for any tab but Tables, and the session drops to null when the signed-in staff goes (`signedInStaffProvider` → null). Tapping Tables again keeps the mode (the prototype's nav wrapper ends it only for `s !== "tables"`). The area switch, zoom and Key work in the mode (a pick may be in another area).

## Build

CSS is the prototype's (`#app.v4`, latest layer), in logical px at 1280×800. Type `--t-lg` 28, `--t-sm` 16; `--b-sm` 40. Colours: ink `#0F172A`, ink2 `#334155` (`PosColors.slate700`), ink3 `#4B5565`, tonal `#ECEFF6`, accent `#3A31D8` (`PosColors.indigo`), accent-soft `#EEF0FF` (`indigoSoft`), accent-line `#C5CBFF` (`indigoLine`), accent-ink `#261FA8` (`indigoInk`), the secondary button's border `#C5CDDF` (`lineStrong`, 1.5). Icons from `lucide_icons_flutter`: `arrowRightLeft` (`mv30`), `merge` (`mg30`), `arrowRight` (`ar30`), `plus`, `x`.

**References, measured** (all nine share b01's panel and board; the mode only swaps the header and adds the tiles' rings):
- Panel x 16–1263 from y 78 (1px (226,227,229) edge), content x 41–1238; the header row y 95–146 (52: the title's 32 + the line's 20); the board from y 163 (a 1px (230,234,242) line, then `#F4F6FA`). Identical in b01 and in the mode: the mode bar takes the header's place and height.
- Mode bar (b05): icon tile x 41–88, y 97–144; title "Move table" glyphs x 102–244, y 100–121 (b08 "Merge tables" x 102–268); step line glyphs from x 101, y 131–146 (b03 to x 336, b04 446, b05 442, b08 374, b09 404, b10 304); chips y 101–140: first x 767–840 (74), the arrow / plus x 848–867 (20; glyph 851–865), second x 876–950 (75); with one pick (b04, b09) the chip at x 877–950; Cancel x 966–1050 (85); Confirm x 1063–1238 (176) in every state (its min width holds it: Cancel never moves).
- Tiles (b04, b05, b10): T3 a circle x 444–579, y 286–421; T5 x 780–915, y 286–421; T8 x 444–579, y 454–589. `picked`: a 3px accent ring x 441–582, y 283–424, then accent-soft to x 436–587, y 278–429 (b04's T3; b05's T5 x 772–923; b10's T8 y 446–597). `pick`: a 2px `#C5CBFF` ring just outside the tile (b03's T3 x 442–581, y 284–423). `dim`: the tile at 40 % (b04's T1 white reads (248,250,252) over the board's (244,246,250)). A ringed tile loses its own drop shadow (b01's T3 shows (231,234,238) under its foot, b03 and b04 the board's colour).
- Toast (b06): x 550–729, y 662–709, `#161C30`, the green dot; b11 x 540–739, same y. Centred on x 640.

### Files

| File | Lines | Change | Calls (signature) |
|---|---|---|---|
| `lib/features/tables/domain/move_merge_session.dart` | new | `MoveMergeSession` (Riverpod, keepAlive), `MoveMergeState`, `TilePick`, `MoveMergeOutcome` | T9b: `MoveMerge`, `MoveMergeMode`, `MoveMergeStep`, `canPick`, `pick`, `unpick`, `ready`, `step`, `stillValid`; `floorViewProvider`; `tableActionsProvider.notifier.move/merge`; `signedInStaffProvider` |
| `lib/features/tables/ui/move_merge_bar.dart` | new | `MoveMergeBar` (the mode bar), `_PickChip` | `moveMergeSessionProvider`, `floorViewProvider` (names), `PosButton` |
| `lib/features/tables/ui/move_merge_flow.dart` | exists from T9e (built first: `startMoveFromTicket` with the new-items, no-order and payment checks); T9f adds the session step and `confirmMoveMerge` | `confirmMoveMerge(context, ref)`, `startMoveFromTicket(context, ref, tableId)` | the session, `toastsProvider`, `ticketControllerProvider(TableTicket(id))` |
| `lib/features/tables/ui/move_merge_words.dart` | new | `extension MoveMergeWords on AppLocalizations`: step line, Confirm label, outcomes' toasts | — |
| `lib/features/tables/ui/floor_toast.dart` | new unless T9c/T9d made one | `floorToastPlacement(BuildContext) → ToastPlacement` (call 5) | `ToastPlacement` (`core/widgets/toasts.dart:33`) |
| T9c's floor page (its map names it; today `lib/features/tables/ui/tables_page.dart`) | the header slot | the header, or `MoveMergeBar` when `moveMergeSessionProvider != null`; Move table / Merge `onPressed` → `session.start(MoveMergeMode.move / merge)` | — |
| T9c's tile widget | its decoration and tap | a `TilePick pick` parameter (default `none`) and the tap routed to the session in the mode | `session.tap(id)` |
| `lib/app/router.dart` | 91–95 (`onSelect`) | before `goBranch`: `if (tab != ShellTab.tables) ref.read(moveMergeSessionProvider.notifier).end()` | — |
| `lib/core/l10n/arb/app_{en,ms,zh}.arb` | end | the strings below | — |

### `MoveMergeSession` (`domain/move_merge_session.dart`)

- `enum TilePick {none, pick, picked, dim}`.
- `final class MoveMergeState {MoveMerge picks; bool busy}` (value equality).
- `@Riverpod(keepAlive: true) class MoveMergeSession`: `build()` returns null and `ref.listen(signedInStaffProvider, …)` sets null when it turns null (call 8).
  - `start(MoveMergeMode mode, {String? from})`: `MoveMergeState(MoveMerge(mode: mode, from: from))`.
  - `tap(String tableId)`: ignored when null or busy; else `picks.pick(tableId)` against `ref.read(floorViewProvider)` (T9b's `pick` undoes a picked one, the first undoing both; a table `canPick` refuses is ignored: the tile is dim and takes no tap anyway).
  - `unpick(…)`: T9b's `unpick(from|to)` (the first chip clears both, the second only itself: `p30-unpick`).
  - `end()`: null.
  - `TilePick pickOf(FloorTableView t, FloorView floor)`: none out of the mode; `picked` for `from` / `to`; `pick` if `picks.canPick(t, floor)`; else `dim` (call 2). A pure function of the state: put it on `MoveMergeState` so the board calls it per tile.
  - `Future<MoveMergeOutcome> confirm()`: only when `ready` and not busy; `busy = true`; reads the floor; `!picks.stillValid(floor)` → end, `MoveMergeChanged()`. Move: `tableActions.move(orderId: from.order!.id, tableId: to.id)`; merge: `tableActions.merge(sourceOrderId: from.order!.id, targetOrderId: to.order!.id)` (call 15: the second pick is the target). Success → end, `MoveMergeDone(mode, fromName, toName)`. `CommandRejected e` → end, `MoveMergeRefused(e.code, fromName, toName)` (call 4). Names from `floor.table(id)!.name`, read before the command.
- `sealed class MoveMergeOutcome`: `MoveMergeDone {mode, from, to}`, `MoveMergeChanged`, `MoveMergeRefused {code, from, to}`.

### The mode bar (`ui/move_merge_bar.dart`, `.k-hub-head.wide.k30-mbar`, b03–b05, b07–b10)

A `Row` filling the header's box (the panel's content width, 52 tall, `crossAxisAlignment: center`), gap 12:
- **Icon tile** `.k30-mic`: 48×48, radius 12, tonal `#ECEFF6`, the mode's icon 24, ink (`arrowRightLeft` for Move, `merge` for Merge).
- **Title column** `.k30-hl` (`flex: 0 1 auto`): the mode's name 28/800, line height 32, ink ("Move table" / "Merge tables"); the step line 16/600, line height 20, **ink2** `#334155` (the mode bar's `.k30-sub`; the floor header's own line is ink3), one line, no wrap. The copy under "Strings".
- **Spacer.**
- **Picks** `.k30-picks` (only once the first is picked): a row, gap 8, then 4 more before the row's gap (16 to Cancel in all). Each chip `.k30-pk`: 40 tall, padding 0 12 0 16, radius 10, 1.5px `#C5CBFF`, fill `#EEF0FF` (`#E2E5FF` while pressed; no hover), the table's name 16/700 `#261FA8`, gap 8, an `x` 16 in the same ink; semantics label "Undo T3", a button; a tap → `session.unpick(from / to)`. Between the two chips `.k30-pksep`: `arrowRight` (Move) or `plus` (Merge), 20, ink3 `#4B5565`; the separator and the second chip only once the second is picked.
- **Cancel**: `PosButton(size: sm, variant: secondary, padding: 16)`, "Cancel" (`actionCancel`), → `session.end()`.
- **Confirm** `.k30-ok`: `PosButton(size: sm, variant: primary, padding: 16)` in a `ConstrainedBox(minWidth: 176)`, label centred: the mode's name while not ready ("Move table", "Merge tables"), disabled (PosButton's 0.45: R's (166,162,237)); ready: "Move T3 to T5" / "Merge T3 and T8", enabled, flat (no keycap, no glow: R has none under it) → `confirmMoveMerge`.
- While `busy`: Confirm, Cancel and the chips are disabled (`onPressed: null`).

### The tiles' pick states (T9c's tile, `.k30-picking .k30-t.*`)

The board's tile widget takes `TilePick pick` (from `state.pickOf(t, floor)`; `none` out of the mode). Only the decoration and the tap change:
- `none`: T9c's tile as it is.
- `pick`: the tile's own drop shadow is replaced by a 2px ring `#C5CBFF` outside the border box (`BoxShadow(color: indigoLine, spreadRadius: 2)`, no blur), following the shape (radius 16 + 2 for Square and Long; a circle for Circle). Taps → `session.tap(id)`.
- `picked`: the shadow replaced by `[BoxShadow(indigoSoft, spreadRadius: 8), BoxShadow(indigo, spreadRadius: 3)]` (painted in that order: the halo under the ring). Taps → `session.tap(id)` (undoes it). Semantics `selected: true` (the prototype's `aria-pressed`).
- `dim`: the whole tile (ring, badges, text) at `Opacity(0.4)` with its own shadow kept, inside `IgnorePointer`; semantics `enabled: false` (`aria-disabled`).
- Free, seated and billed tiles all take these; the dining ring (T9c's) stays inside the tile and is not replaced. The ring and halo may overlap a neighbour's gap (tiles stand 32+ apart on the 24 grid; the halo is 8): paint them outside the tile's layout box (a `DecoratedBox` on the tile, the board's `Stack` with `clipBehavior: Clip.none`), so tile positions don't move.
- In the mode a tap on a tile never opens its ticket.

### Flows (`ui/move_merge_flow.dart`)

- **Start** (the floor header's Move table / Merge, T9c draws them): `session.start(mode)`; any floor popover open (Table display ⋯, Key) closes, as `p30-move` sets `tpo30 = 0`.
- **Confirm** `confirmMoveMerge(context, ref)`: `await session.confirm()`, then one toast, through `floorToastPlacement`:
  - `MoveMergeDone`: (success tone, the green dot) "T3 moved to T5" / "T3 merged into T8";
  - `MoveMergeChanged`: (neutral) "The tables changed, pick them again";
  - `MoveMergeRefused`: `one_bill_discount_per_order` or `discount_applied_twice` → (neutral) "Remove the bill discount from T3 or T8 first."; `training_mode` → "End training first." (call 21); any other → "The tables changed, pick them again".
  The floor redraws from the store (`floorViewProvider`): no navigation. The outbox nudges the sync (`SyncOutbox`'s `nudge` → `syncSoon`), as every command.
- **From the ticket** `Future<void> startMoveFromTicket(BuildContext context, WidgetRef ref, String tableId)` (T9e's ⋯ › Move table, after its menu closes): read `ticketControllerProvider(TableTicket(tableId))`'s ticket and `floorViewProvider.table(tableId)`:
  1. `ticket.unsent.isNotEmpty` → toast (neutral, default placement: the ticket's screen) "Send or clear the new items before moving the table"; stay.
  2. not an `OrderTicket` (a draft) → toast "T3 has no order yet, so there is nothing to move"; stay.
  3. `ticket.holdsPayment` → return (T9e's row is off; call 6).
  4. Else: T9c's selected area ← the table's `areaId`; `session.start(MoveMergeMode.move, from: tableId)`; go to the floor (`context.goNamed` the Tables branch's root, popping the ticket route). The floor opens at step 2 with T3 picked (b07 = b04).
- **Leaving Tables**: the router's `onSelect` (call 8). The ticket route inside the Tables branch can't be reached in the mode (taps pick), so no other exit needs handling.

## Strings

New, in `app_en.arb` (with `description`), `app_ms.arb`, `app_zh.arb` (translated, `"x-review": "needs a native speaker's review"`), prefix `tablesMove…` / `tablesMerge…` (call 20). Reuse `actionCancel`; reuse T9c's keys for the header's "Move table" and "Merge" where the copy is the same ("Move table" is also the Move mode's name: one key).
- Mode names: "Move table", "Merge tables".
- Steps, Move: "Step 1 of 2: tap the table to move"; "Step 2 of 2: tap a free table" (the first's guests 2 or fewer); "Step 2 of 2: tap a free table with {guests} or more seats" (more than 2: the prototype's `g>2`); "Ready: {from} moves to {to} with its order and guests".
- Steps, Merge: "Step 1 of 2: tap the first table to merge"; "Step 2 of 2: tap the table to merge {from} with"; "Ready: {from} joins {to} on one bill".
- Confirm when ready: "Move {from} to {to}", "Merge {from} and {to}".
- The chip's label (semantics): "Undo {table}".
- Toasts: "{from} moved to {to}", "{from} merged into {to}", "The tables changed, pick them again", "Remove the bill discount from {from} or {to} first.", "End training first." (reuse a `tables…` key if T9d or T9e added it), "Send or clear the new items before moving the table", "{table} has no order yet, so there is nothing to move".

The step line and Confirm label come from `MoveMergeStep` (T9b) in `move_merge_words.dart` (`String moveMergeStep(MoveMergeState s, FloorView floor)`, `String moveMergeConfirm(…)`, `String moveMergeOutcome(MoveMergeOutcome o)`).

## Tests

Runs: `fvm flutter analyze`; `fvm flutter test test/features/tables | tail -n 40`; the goldens `fvm flutter test test/goldens/t9f_golden_test.dart | tail -n 40`; then the whole `fvm flutter test | tail -n 40`.

- **`test/features/tables/move_merge_session_test.dart`** (a `ProviderContainer`; `floorViewProvider` over T9c's golden fixture; `tableActionsProvider` overridden with a fake that records calls and can throw `CommandRejected`):
  - `pickOf` for every tile of the fixture in each referenced state: b03 / b08 (seated and billed `pick`, free `dim`), b04 (T3 `picked`; T5, T10, T11 `pick`; T1, T2 (2 seats) and every seated table `dim`), b05 (T3, T5 `picked`; T10, T11 still `pick`), b09 / b10 (T3 / T3 and T8 `picked`; T6, T7, T12 `pick`; free `dim`); a part-paid order's table `dim` in step 1 and in merge's step 2;
  - `tap`: first pick, second pick, a third pickable tile in the ready state replaces the second (call 3), the first tapped again clears both, a dim table ignored; `unpick` of each chip; `end`;
  - `confirm`: move calls `move(orderId: T3's order, tableId: T5's ID)` and answers `MoveMergeDone`, the session ends; merge calls `merge(sourceOrderId: T3's, targetOrderId: T8's)`; a floor where T5 became seated since → `MoveMergeChanged`, no call; `one_bill_discount_per_order`, `discount_applied_twice`, `training_mode` → `MoveMergeRefused` with the code, the session ended; a second `confirm` while busy does nothing;
  - the signed-in staff signing out → null.
- **`test/features/tables/move_merge_screen_test.dart`** (`pumpPosApp` with a `database` seeded with T9c's floor fixture orders, the real outbox, as T9c's screen tests):
  - Move table → the mode bar ("Move table", "Step 1 of 2: tap the table to move", Confirm "Move table" disabled); tap T1 (dim): nothing; tap T3 → chip T3, "Step 2 of 2: tap a free table with 4 or more seats"; tap T5 → "Ready: T3 moves to T5 with its order and guests", "Move T3 to T5" enabled; Confirm → the toast "T3 moved to T5", the header back to "Tables", T5's tile shows T3's amount, T3 reads "4 seats"; the store's order has T5's `tableId`, an `OrderMoved` in the outbox.
  - Merge T3 into T8 → "T3 merged into T8"; T8's tile shows the joined bill; T3's order `merged`; Main Hall's count 6.
  - The chips: × on T5's chip leaves T3 picked; × on T3's clears both.
  - Cancel → the header, nothing in the outbox.
  - Leaving Tables: start the mode, tap Takeaway, tap Tables → the header (no mode).
  - From the ticket: T3's ticket (all sent) ⋯ Move table → the floor, "Move table" bar, chip T3, step 2; with an unsent line → the toast "Send or clear the new items before moving the table", the ticket stays.
  - Bill discounts on T3 and T8 → merge Confirm → "Remove the bill discount from T3 or T8 first.", the mode ended, both orders as they were.
  - The tables changed: pick T3 and T5, seat an order at T5 in the store, Confirm → "The tables changed, pick them again", the mode ended, nothing in the outbox.
  - Semantics: the picked tile `selected`; a dim tile not tappable (`tester.tap` reaches nothing: `warnIfMissed: false`, the state unchanged).

## Goldens

`test/goldens/t9f_golden_test.dart`, 1280×800, `golden()` / `matchesApp`, on `pumpPosApp` at `testNow` 2:31 pm with **T9c's golden fixture for b01** (share it, don't copy it: if T9c's helper is local to its golden test, move it to `test/helpers/floor_fixtures.dart`). The prototype's seed, which that fixture follows (`TABLES` patched by the North Star fix, amounts recomputed from `SEED30`'s rounds), Main Hall at 100 %:

| Table | Seats | State | Guests | Seated | Amount | Dining |
|---|---|---|---|---|---|---|
| T1, T2 | 2 | free | | | | |
| T3 | 4 | seated | 4 | 1:35 pm | RM 131.52 | 56m |
| T4 | 4 | (QR in R) | 3 | 2:02 pm | RM 98.76 | 29m |
| T5, T11 | 4 | free | | | | |
| T6 | 2 | billed | 2 | 1:20 pm | RM 58.88 | 1h 11m |
| T7 | 2 | seated | 2 | 2:10 pm | RM 51.42 | 21m |
| T8 | 4 | seated | 2 | 1:58 pm | RM 43.84 | 33m |
| T9 | 4 in R (2 in our catalogue fixture) | (QR in R) | 1 | 2:24 pm | RM 28.80 | 7m |
| T10 | 6 | free | | | | |
| T12 | 6 | seated | 6 | 1:05 pm | RM 164.99 | 1h 26m |

| Golden | Reference | State to set |
|---|---|---|
| `b03_move_pick_first` | `b03-move-table-pick-a-seated-table.png` | the fixture; `session.start(move)` |
| `b04_move_pick_second` | `b04-move-table-step-2-pick-a-free-table-t3-picked.png` | Move, T3 picked |
| `b05_move_ready` | `b05-move-table-ready-to-confirm-t3-to-t5.png` | Move, T3 and T5 picked |
| `b06_move_done` | `b06-move-table-done-t3-moved-to-t5.png` | b05, then Confirm tapped; pumped past the toast's enter, before its timer: T3 free "4 seats", T5 seated RM 131.52, 56m; Main Hall 7; the toast "T3 moved to T5" |
| `b07_move_from_ticket` | `b07-move-table-from-the-ticket-t3.png` | T3's ticket (from T9d's route), ⋯ › Move table (T9e's row) → the floor; identical to b04 |
| `b08_merge_pick_first` | `b08-merge-tables-step-1-pick-the-first-table.png` | `session.start(merge)` |
| `b09_merge_pick_second` | `b09-merge-tables-step-2-pick-the-second-t3-picked.png` | Merge, T3 picked |
| `b10_merge_ready` | `b10-merge-tables-ready-to-confirm-t3-and-t8.png` | Merge, T3 and T8 picked |
| `b11_merge_done` | `b11-merge-tables-done-t3-merged-into-t8.png` | b10, then Confirm: T3 free, T8 RM 175.37 (the joined bill `pos_rules` works out; R's figure), 56m (T3's earlier seating kept); Main Hall 6; the toast "T3 merged into T8" |
| `t9f_merge_discount_refused` | none (b11's twin) | T3 and T8 each with a bill discount, Merge T3 and T8, Confirm: the header back, both tiles as before, the toast "Remove the bill discount from T3 or T8 first." |

Measured against the references as pixel-rules.md says (the boxes above under "References, measured"); the final measurements saved to `docs/plans/pos/notes-T9f-measurements.md`. The board and the tiles are T9c's: measure them against T9c's b01 numbers only to check none got worse; measure the mode bar, the rings, the halo, the fades and the toast against b03–b11.

## Expected differences from the references

- **T4 and T9 are not QR tables** (call 16; b18–b20 are T15's). They draw as T9c's fixture draws them (plain seated tables, no QR badge, white fill, if T9c keeps their orders; say which in the notes). Seated, they are pickable in step 1 (b03, b08) and in merge's step 2 (b09, b10): a 2px ring at full strength where R fades them (the prototype never lets a QR table be picked); in Move's step 2 (b04, b05, b07) they are dim, as R. If T9c draws them free instead: dim in step 1 and merge (as R), and in Move's step 2 T4 (4 seats) is pickable where R fades it.
- (No fixture difference for T9: T9c's `floorCatalog` redraws it as R's 4-seat circle.)
- **Guests are the seats** for orders the app opens (call 6): T8 opened through the app would carry 4 guests, R's 2. The step line uses the first pick's guests (T3: 4 either way), so no golden shows it; the merged guests (R 6) aren't drawn.
- **b11's amount** is `pos_rules`' bill on the joined lines (service charge and SST on the merged subtotal): RM 175.37 as R if T9c's fixture lines reproduce R's two bills; a sen either way is the fixture's, not the merge's.
- **The chips' "Tap to undo" tooltip** is not drawn (a hover title on a touch screen); the chip's semantics label is "Undo T3".
- **The top bar's Orders badge** ("3") is T15's (T9c's difference).

## Checks before handing back

- `fvm flutter analyze` clean; `fvm flutter test` passes (output through `| tail -n 40`); `fvm dart run build_runner build --delete-conflicting-outputs` after adding the notifier (generated files committed).
- Each golden measured against its reference (pixel-rules.md): the mode bar's boxes and text within 2 px, the colours exact (ink2 step line, `#261FA8` chip ink, `#C5CBFF` ring, `#3A31D8` / `#EEF0FF` ring and halo, 0.4 fade); T9c's goldens measured again after the tile change (none worse: out of the mode the tile is unchanged).
- `grep -rn "T9f" apps/pos-terminal/lib | head -n 20` finds nothing left to do.
- `git status` lists only `apps/pos-terminal/**` and `docs/plans/pos/notes-T9*.md`. Don't edit `plan.md`, `code-index.md`, the slice maps, the contracts, the PHP app or the prototype.
- Notes "T9f" in `notes-T9.md`: the session's members, the toast helper and who else uses it, how T4 / T9 drew, departures from this map with why.
- The report to the coordinator at most 15 lines, pointing to the notes.

## Asks of T9b

For `MoveMerge` (`lib/features/tables/domain/move_merge.dart`), if it doesn't already:
1. `pick(id)` in the ready state replaces `to` with another table `canPick` allows (the prototype's `pick30`), and `canPick` of a third table in the ready state judges by `from` alone (b05, b10 keep the other candidates ringed).
2. A `MoveMerge` can be made at step 2 (`MoveMerge(mode: move, from: id)`) for the ticket's entry; value equality, immutable (`pick` / `unpick` answer a new one).
3. `TableActions.move` / `merge` let `CommandRejected` (with `.code`) reach the caller unwrapped (slice-T9b says so; T9f relies on it for the discount and training toasts).

## Asks of T9c and T9e (read their maps; if they don't give these, add them here and note it)

- T9c: the tile widget takes a `TilePick pick` (decoration and tap as above) and the board lets a ring paint outside the tile (`Clip.none`); the header is one widget the floor page can swap for `MoveMergeBar`; the selected area is a provider T9f can set (`startMoveFromTicket`); the b01 fixture is a shared helper.
- T9e: the ⋯ Move table row calls `startMoveFromTicket(context, ref, tableId)` after the menu closes, and is off while the order holds a payment.
