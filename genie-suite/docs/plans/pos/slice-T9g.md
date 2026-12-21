# Slice T9g: the floor plan editor, entering it and its tools

*The map for T9g's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T9 row. Read first, and only these:*
- *[slice-T9.md](./slice-T9.md) "Calls" (17 above all; 2, 3, 20, 21) and "Decisions for the user" (2: online only);*
- *[slice-T9b.md](./slice-T9b.md) §1 (`Catalog.areas`, `floorVersion`), §3 (`FloorDraftSave`, `FloorRepository`), §4 (`FloorView`, `floorViewProvider`), §6 (`test/helpers/floor_fixtures.dart`), and T9b's notes in `notes-T9.md`;*
- *[slice-T9h.md](./slice-T9h.md) "Asks of T9g" (folded in below) and its "The bar";*
- *[code-index.md](./code-index.md) §2, §3; [pixel-rules.md](./pixel-rules.md);*
- *the screens `reference/screens/b12-*`, `b13-*`, `b14-*`, `b15-*`, `b25-*`, `b26-*` (crops only); [prototype-inventory.md](./prototype-inventory.md) §2 row 2b, §4.6, §4.11.*

*Builders work from this map, the inventory and the screenshots; the map quotes the prototype's copy, rules and CSS. Don't open the prototype's HTML.*

*Keep notes in `notes-T9.md`, section "T9g". After a compaction, read them and this map before any code. T9g starts once T9b and T9c are committed (the editor's floor is T9c's viewport).*

## Goal

A manager, or a cashier with a manager's PIN, can:
- open the editor from the floor's ⋯ "Edit floor plan" (T9c draws the row) after the approval card; the nav hides and a dark edit bar takes its place (b12);
- see the area's tables on the 24 px dot grid, free ones with their seats, occupied ones locked with "Occupied" (b12); switch areas with the bar's tabs;
- add a table with a stamp (Square, Circle, Long): a tap puts it at the clear spot nearest the middle of the view, a drag drops it where released (b14);
- select a table (b13) and rename it, change its seats (1–20), its shape, turn a Long one (b15), duplicate it or delete it (Undo on the toast);
- pick several with a box drawn across the floor (b25) and move, duplicate or delete them together;
- drag tables, which jump to the grid or line up with a neighbour (dashed guides) and turn red where they would overlap; pan with the Hand tool (b26) or two fingers, zoom with T9c's pill;
- undo up to 60 changes.

Not here: Add area and its dialog (b16), Save layout and its errors, the save's busy state, the banquet floor (b17, b22): T9h's. T9g draws the bar whole and leaves `onAddArea`, `onSave` to T9h (call 9); the domain's `addArea`, `toSave`, `changed` are T9g's, so T9h only wires them. The floor's viewport (pan, zoom, pill, Fit, soft edges, dot grid, far view) is T9c's (call 4, "Asks of T9c").

## Calls this part makes (record any you change, with why)

1. **The editor is a route** `GoRoute(path: 'edit', name: 'floor-editor')` under `/tables` (`app/router.dart:104-136`, a child of the Tables branch as T6's `checkout` is of Takeaway), and `routesWithoutNav` (`router.dart:60`) gains `'floor-editor'`: the shell drops the top bar or side rail (`app_shell.dart:52, 90`) and keeps its `ModeBanner`; the page draws the edit bar itself. Not a full-screen route outside the shell: it keeps `BusinessDayGate`, the shell's `SafeArea` and the toast host, and the router's redirects (signing out) end it (T9h's ask 5). The route takes its start as `extra` (`FloorEditorStart {approverId, areaId}`); without one (a restored route) the page goes to `/tables`. Android's back is T9h's Discard (`PopScope(canPop: false)`); until T9h lands it leaves the editor.

2. **Entering** (`openFloorEditor(BuildContext, WidgetRef)`, the ⋯ row's tap): first the blocks, each a toast (failure) and nothing else: offline (`connectionMonitorProvider` is `ConnectionOffline`, decision 2) "Editing the floor plan needs a connection."; training (`trainingModeProvider`) "End training first." (`endOfDayToastTraining`'s words, slice-T9 call 21; the server answers 409 `training_mode` to a save in training, so editing in training would only fail later). Then `approveAndRun(context, ref, Permission.editFloorPlan, what: "Edit floor plan", approveLabel: "Approve floor plan edit", run: (approval) async => approval, done: (_) => null, refused: (code) => code)` (no reasons; always asked, even of a manager: the prototype's `needApproval` and `approveAndRun`'s rule; `refused` can't happen, nothing is recorded). With an approval: T9f's mode ends (the prototype's `S.mv30=null`), then `context.goNamed('floor-editor', extra: FloorEditorStart(approverId: approval.approverId, areaId: <the floor's area>))`. T9c's row fades (`.45`) while `floorEditBlockProvider` is not null and still toasts the reason when tapped (decision 2's "disabled offline", with the reason said).

3. **The controller** `FloorEditor` (`@riverpod`, autoDispose, a family on `FloorEditorStart`, value equality): built from `catalogProvider`'s `areas` and `floorVersion` (T9b §1) and the locked tables (call 7); state `FloorEditorState {FloorDraft draft, EditorTool tool, String approverId, String floorVersion, bool saving}`. It lives as long as the page watches it, so leaving drops the draft (T9h's ask 3). `setSaving(bool)` and `keepApprover(String)` for T9h. The floor version is the one read when the editor opened (a later catalogue refresh doesn't move it: T9h's 409 `floor_changed` depends on that).

4. **The domain is pure Dart, no copy** (slice-T9 call 20): `floor_geometry.dart` (the board's rules) and `floor_draft.dart` (`FloorDraft`, immutable; each edit answers a `DraftResult(draft, outcome)`, the outcome a sealed `DraftOutcome` the UI words). The UI holds no geometry.

5. **The draft mirrors the server's checks**, so a save can't fail them (slice-T9 call 17; `FloorBoard::problems`, `TableShape::size`, `FloorController` rules, `FloorLayout::records`): every place it makes is on the 24 px grid and keeps the table 24 px inside the 1600 × 1100 board (stricter than the server's 0 … 1600 − w); rotation 90 only for Long; seats 1–20 from the stepper (the server allows 1–99: a table Back Office gave more keeps its count, plus off); names 1–4 letters or numbers, unique ignoring case (server: 1–20, unique exactly); a kept table (with an ID) may not take the name of a table deleted in the same draft (`FloorLayout::records` "T3 is the name of a table taken off the floor", T9h's ask 6); a table with an open order can't be deleted (409 `table_in_use`). Areas: names trimmed, 1–50 characters, unique ignoring case. `FloorDraft.problems()` (a test aid) lists any break; a fuzz test keeps it empty.

6. **Alignment only where it lands on the grid** (deviation from the prototype). The prototype's magnetic snap (`snapA30`) lines up edges and middles of different-size tables, which leaves a corner off the 24 px grid (a Circle's middle on a Square's: 16 px off), and the server refuses that place (`x`/`y` "on the 24 px grid", 422). So a candidate alignment counts only when the moved table's corner lands on the grid (`dx % 24 == 0`); otherwise the grid snap applies. Left-to-left and top-to-top always count; middles and far edges count for tables of one size (the usual case: rows of one shape). The guides show only what lined up.

7. **Locked tables** are the tables whose `FloorTableView.state` is not `free` (T9b §4: seated or billed; decision 1 (a) makes a ticket with items an open order, which covers the prototype's "free table with unsent items"). The controller watches `floorViewProvider` and keeps `FloorDraft.locked` (catalogue IDs) current; a table that becomes locked while picked leaves the pick. Locked tables draw "Occupied", can't be picked, dragged, boxed, deleted or duplicated; a tap toasts "T3 is occupied. Edit it once it is free".

8. **The new table's name** (`nextNo30`): "T" + one more than the highest `T<n>` among the catalogue's table names and the draft's (so a table deleted in the draft still holds its number), skipping any used; case ignored.

9. **The bar is drawn whole** (b12; T9h's ask 4): `FloorEditBar({required List<DraftArea> areas, required String current, required bool canUndo, required bool saving, required ValueChanged<String> onArea, required VoidCallback onAddArea, required VoidCallback onUndo, required VoidCallback onDiscard, required VoidCallback onSave})`. T9g wires `onArea` → `selectArea`, `onUndo` → `undo`; `onDiscard` → leave (pop to `/tables`, no toast: T9h replaces it with `discardFloor`); `onAddArea`, `onSave` → nothing until T9h (drawn enabled, as b12). `saving` is T9h's: Undo, Discard, tabs off; T9g passes `state.saving`.

10. **No keyboard shortcuts** (the prototype's arrows, Delete, Ctrl+Z, Ctrl+D, Esc, Space): a touch tablet; Undo, Delete, the × and the Hand tool cover them. Expected difference.

11. **Toasts in the editor** sit over the floor left of the panel: `placement: (centerX: 480, bottom: 96)` (`ToastPlacement`, `core/widgets/toasts.dart:33`; the prototype's `left: calc((100% - 320px) / 2); bottom: 96px`). Successes (ok): added, duplicated; neutral: everything else; Delete's toast carries Undo (`ToastAction.undo`).

## Build

CSS is the prototype's (`#app.v4`, the latest layer), in logical px at 1280×800. `--t-xs` 14, `--t-sm` 16, `--t-md` 18, `--t-lg` 28; `--b-sm` 40. Ink `#0F172A`, ink2 `#334155`, ink3 `#4B5565`, accent `#3A31D8`, accent-soft `#EEF0FF`, accent-ink `#261FA8`, `--slate` `#161C30` (`PosColors.navy`), `--bad` `#B01238` (`crimsonInk`), `--k-tonal` `#ECEFF6`, canvas `--pool` `#E5E9F1`. Use `PosColors` where they hold the value.

### Files

| File | Lines | Change | Calls (signature) |
|---|---|---|---|
| `lib/features/tables/domain/floor_geometry.dart` | new | The board's rules (below). Pure Dart. | `FloorBoard.width/height/grid`, `sizeOf(TableShapeValue, {bool turned}) → (int w, int h)`, `snap(num) → int`, `fits(...)`, `nearestClear(...)`, `alignment(...)`, `guides(...)` |
| `lib/features/tables/domain/floor_draft.dart` | new | `FloorDraft`, `DraftArea`, `DraftTable`, `FloorPick`, `DraftResult`, `DraftOutcome` (below). Pure Dart. | `FloorDraft.fromCatalog(List<api.CatalogAreaResource>, {required String areaId, required Set<String> locked})`; `toSave(...) → FloorDraftSave` (T9b) |
| `lib/features/tables/domain/floor_editor.dart` | new | `FloorEditorStart`, `EditorTool {select, hand}`, `FloorEditorState`, the `FloorEditor` notifier (call 3) and `floorEditBlockProvider` (`FloorEditBlock? {offline, training}`, call 2). | `floorEditorProvider(FloorEditorStart)` |
| `lib/features/tables/ui/floor_editor_entry.dart` | new | `openFloorEditor(BuildContext, WidgetRef)` (call 2). T9c's ⋯ row calls it. | `approveAndRun` (`features/staff/ui/approve_and_run.dart:25`) |
| `lib/features/tables/ui/floor_editor_page.dart` | new | The page: the bar, then the card with T9c's viewport, the tool switch, T9c's zoom pill and the studio panel. `PopScope` (call 1). | T9c's `FloorViewport` (ask 1) |
| `lib/features/tables/ui/floor_edit_bar.dart` | new | `FloorEditBar` (call 9). | `PosButton(size: sm, colors: …)` |
| `lib/features/tables/ui/floor_studio_panel.dart` | new | The 288 px panel: Add table, nothing selected, Selected table, Selected tables. | `PosStepper(style: PosStepperStyle.panel)`, `PosButton` |
| `lib/features/tables/ui/editor_table_tile.dart` | new | `EditorTableTile` (free, locked, picked, dragged, bad) and `StampGhost`. | |
| `lib/features/tables/ui/editor_gestures.dart` | new | The pointer state machine over the floor and the stamps (below); the guide and box painters. | T9c's `FloorViewportController` (ask 2) |
| `lib/features/tables/ui/floor_editor_words.dart` | new | `extension FloorEditorWords on AppLocalizations`: `String draftOutcome(DraftOutcome)`, `String shapeName(TableShapeValue)`, `String pickedNames(List<String>)`, `String floorEditBlock(FloorEditBlock)`. | call 20 |
| `lib/app/router.dart` | 60, 104–136 | `'floor-editor'` in `routesWithoutNav`; the route under the Tables branch (call 1). | `FloorEditorPage(start: state.extra as FloorEditorStart?)` |
| `lib/core/widgets/pos_stepper.dart` | 13–87 | `PosStepperStyle {quantity, panel}` (default `quantity`, unchanged). `panel` is `.k30-step`: fills its width (count centred between the buttons), padding 4, radius 12, 1.5 px `#C5CEDF` (`PosColors.lineStrong` `#C5CDDF`), white; buttons 40, radius 8, minus `#F1F4FA` ink, plus accent white, icons 20, disabled `.4`; the count 18/800 ink, tabular. A shared widget changed: every golden with a stepper measured again (none worse). | |
| `lib/core/l10n/arb/app_{en,ms,zh}.arb` | end | The strings below, `floorEditor…`. | call 20 |
| `test/helpers/floor_editor_screen.dart` | new | `pumpFloorEditor(tester, {catalog, openTables, staff, overrides, areaId})` (T9h's ask 7): `pumpPosApp` with the store seeded (T9b's `openTableOrderJson` per table name), signed in, online, then the editor opened through its route with a fixed `FloorEditorStart(approverId: <Faizal>)` (no approval card); `floorEditorCatalog()`: the fixture with T9 turned into a 2-seat **circle** (the prototype's; every reference draws it so); `editorFinder` helpers (`tileFinder('T5')`, `stampFinder(shape)`). | `pumpPosApp`, `seedStore` (`helpers/pump_app.dart`) |

### The board's rules (`floor_geometry.dart`)

The prototype's `CW30 1600`, `CH30 1100`, `G30 24`, `SZ30` (Square 104 × 104, Circle 136 × 136, Long 176 × 104; Long turned 104 × 176): `TableShape.php`, `FloorBoard.php`.
- `snap(v)` = `(v / 24 + 0.5).floor() * 24` (JS `Math.round`: Dart's `round()` differs on negative halves).
- `fits(rect, others, {pad = 0})` (`fits30`): `x ≥ 24`, `y ≥ 24`, `x + w ≤ 1576`, `y + h ≤ 1076`, and no other table of the area within `pad` (`x < o.right + pad && o.x < right + pad`, same for y). A drop or a drag may touch (`pad` 0); a tap-added or duplicated table keeps 24 clear (`pad` 24).
- `nearestClear(x, y, w, h, others, {pad})` (`near30`): snap x and y, then ring by ring of grid steps (`r` 0 … 48, the cells with `max(|dx|, |dy|) == r`, dy outer loop then dx, each from −r) the first that fits; null for none.
- `alignment(others, moving, tolerance)` (`snapA30`): per axis, the smallest offset `t − m` with `|t − m| ≤ tolerance` between any of the other boxes' left / middle / right (top / middle / bottom) and the moving box's, **kept only when the moved corner lands on the grid** (call 6); `tolerance` = 8 / zoom (8 screen px).
- `guides(others, at)` (`lines30`): for each other box and axis, the first of its middle, start, end that equals one of `at`'s (within 0.5), a line at it from the nearer start to the farther end of the two boxes; lines at one position merged (min start, max end).
- `shapeForSeats(n)`: ≤ 2 Square, ≤ 4 Circle, else Long (`TableShape::forSeats`; the new table's seats by shape: Square 2, Circle 4, Long 6).

### The draft (`floor_draft.dart`)

- `DraftArea {String key, String? id, String name}`: `key` = the catalogue ID, or `new-area-<n>` (stable). `DraftTable {String key, String? id, String areaKey, String name, int seats, TableShapeValue shape, int x, int y, bool turned}` with `rect`; `key` = the catalogue ID, or `new-<n>`.
- `FloorPick`: sealed, `NoPick`, `OnePick(key)`, `GroupPick(List<String> keys)` (two or more; the prototype's `sel` / `ms`). `List<String> get picked` (`sel30`).
- `FloorDraft {List<DraftArea> areas; String area; List<DraftTable> tables; FloorPick pick; Set<String> locked; history; bool canUndo; bool get changed}`. `changed` compares the areas and tables by value with the opening floor (T9h's ask 2), so undoing back to the start reads unchanged. `inArea(key)`, `table(key)`, `isLocked(key)` (its `id` in `locked`), `nextName()` (call 8), `hasAreaNamed(name)` (trimmed, ignoring case), `problems()`.
- **History** (`hist30`): every edit below that changes the floor first keeps a snapshot (areas, tables, `area`, `pick`), at most 60 (the oldest dropped). `undo()` restores the last (`NothingToUndo` when none; the bar's Undo is off then). Picking, `selectArea` and the tool are not steps.
- **Edits** (each `DraftResult(FloorDraft draft, DraftOutcome? outcome)`; a refusal returns the draft unchanged with its outcome):
  - `addNear(shape, middleX, middleY)` (stamp tap, `addAt30`): `nearestClear(middle − size / 2, pad 24)`; none → `NoRoom`. Else a step; the table (name `nextName()`, seats by shape, not turned) is added and picked; `TableAdded(name)`.
  - `dropAt(shape, x, y)` (stamp drag): `fits(pad 0)` else `DropOverlaps`; added and picked; `TableAdded(name)`.
  - `pickOne(key)` (locked → `TableLocked(name)`, no change), `pickMany(keys)` (locked left out; one → `OnePick`, none → `NoPick`), `clearPick()`.
  - `moveBy(keys, dx, dy)` (a drag's end): every key `fits(pad 0)` with the group left out, else `WouldOverlap(name or null for several)`; a step; one key ends picked alone, a group stays the group. `(0, 0)` does nothing.
  - `setSeats(n)` (the picked one): clamped 1–20 (a count above 20 from Back Office may only go down); a step.
  - `setShape(shape)`: same shape does nothing; the new size about the old middle (`x + w/2 − nw/2`), `nearestClear(pad 0)`; none → `NoRoomForShape`; turned is kept only Long to Long. Seats unchanged.
  - `turn()` (Long only): the turned size about the middle, `nearestClear(pad 0)`; none → `NoRoomToTurn(name)`.
  - `rename(typed)`: trimmed; equal to its name → nothing; not `^[A-Za-z0-9]{1,4}$` → `NameInvalid`; another draft table's name ignoring case, or (for a table with an ID) a deleted catalogue table's name → `NameTaken(typed)`; else a step.
  - `duplicate()` (`fe30-dup`): for each picked, `nextName()`, `nearestClear(x + w + 24, y, pad 24)` in its area, same shape, seats, turn; stop at the first with no room. None made → `NoRoom` (no step). One → picked, `Duplicated(from, to)`; several → the group, `DuplicatedMany(n)`. Answers the new keys (the page reveals them).
  - `delete()` (`fe30-del`): the picked, unlocked; a step; pick cleared; `Deleted(name)` / `DeletedMany(n)`. The toast's Undo runs `undo()` while the last step is still that delete (else nothing: the prototype's re-add fallback isn't kept).
  - `selectArea(key)` (`fe30-ar`): the group cleared, a single pick kept only when in that area.
  - `addArea(name)` (T9h's ask 2): appends `DraftArea(new-area-n, null, trimmed)`, shows it, clears the pick; one step.
- `toSave({required String staffId, String? approverId, required String floorVersion}) → FloorDraftSave` (T9b §3): areas in order, each with its tables (the catalogue's in catalogue order, then new ones in the order made), `id` null for new, `rotation` 90 when turned.

### Entering (`floor_editor_entry.dart`) and the route

Call 2. The approval card is T7's PIN card (440 wide, g18's), title as `approveAndRun` draws it, "Edit floor plan" under it, the primary "Approve floor plan edit" (the prototype's `AP60`). Cancel: nothing changes, the floor stays.

### The page (`floor_editor_page.dart`)

A column: the bar (60), then the page body on `--pool` with padding 16 (`.k-page.norail.pg-tables.k30-pg`).
- **The card** (`.k-hub-main.k-panel.k30-panel.k30-edit`): white, 1 px `rgba(15,23,42,.12)` (measures (226,227,229) with the soft shadow, pixel-rules 7), radius 18, padding 0, clipped. Reference (b12): x 16–1263, y 76–783; the floor inside x 17–1262, y 77–782.
- **The floor** (T9c's `FloorViewport` with the editor's options, ask 1): radius 17; editor fill `#EEF2FA`, dots `#C5CFE0` (radius 1, fading by 1.5), a whole number of grid steps apart (`24 · max(1, round(1/z)) · z`); safe area right 320 (16 + 288 + 16), bottom 72; reach: the whole board ± 24 (`cont30`); opens at its own Fit each time and per area (`dropv30("e")`). b12's Fit: 93% (z 0.926), view x −30, y 22.2 (floor px): T1 at x 31–127, y 143–240.
- **Tiles** (`EditorTableTile`, `.k-ft.free.k30-et`) on the board at their place and size, scaled with it: white, 1.5 px `#DCE3F0`, radius 16 (Circle a circle), padding 8 4, a centred column gap 4: the name 28/800 ink2, line height 28, one line; then `"{n} seats"` / "1 seat" 14/600 ink3, line height 20. Locked (`.ed-lock`): fill `#F5F7FA`, border `#CBD5E1`, name ink3, and a lock icon 12 (`LucideIcons.lock`) gap 4 "Occupied" in place of the seats; full opacity. Picked (`.k30-on`): above the others, border accent plus a 1.5 px accent ring outside (b13 T5's ring x 608–735, y 143–270). Dragged (`.k30-drag`): on top, the ring plus `0 12px 28px -8px rgba(15,23,42,.35)`; where it can't land (`.k30-bad`): border and ring `#B01238`, fill `#F9EEF1` (7% bad on white), name and seats `#B01238`. Below 60% the far view (T9c's): the name only, 13 px on screen, the ring `1/z`.
- **Guides** (`.k30-gd`): 1 px dashed accent at 55% (`#3A31D8` alpha 0x8C), drawn in screen px under the tiles, each 8 px past the outer tables.
- **The box** (`.k30-marq`): screen px over the floor, 1 px accent, radius 2, fill accent 8%.
- **The stamp ghost** (`.k30-gh`): a free tile at the board's zoom with only the next name, accent border, `0 12px 28px -8px rgba(15,23,42,.35)`, solid, above everything (an `Overlay` entry); `#B01238` border where it can't drop.
- **The tool switch** (`.k30-tool`): bottom 16, centred on the floor left of the panel (centre x 480 on screen); white, 1 px `#DCE2EE`, radius 14, padding 4, gap 2, shadow `0 10px 24px -10px rgba(15,23,42,.25)`. Buttons `.k30-tb`: 40 tall, padding 0 14 0 12, gap 8, radius 10, 14/700 ink2, icon 16 (`LucideIcons.mousePointer2` "Select", `LucideIcons.hand` "Hand"); on: navy fill, white. b12: x 388–572, y 717–766; Select on x 393–478, y 722–761. b26: Hand on.
- **The zoom pill**: T9c's, left 16, bottom 16 (b12: x 33–222, y 717–766, "93%").

### The bar (`floor_edit_bar.dart`, `.k-edit-bar.k30-ebar`)

Navy `#161C30`, 60 tall with a 1 px `rgba(255,255,255,.10)` line at its foot ((46,51,69) at y 59), padding 0 24, a centred row, gap 12. b12:
- `LucideIcons.layoutGrid` 20 white (x 25–42, y 21–37); "Edit floor plan" 18/800 white, one line (text x 57–170, y 22–40).
- A divider 1 × 24 `rgba(255,255,255,.18)`, margin 0 4 (x 187).
- **Area tabs** `.k30-etabs`: padding 4, radius 12, `rgba(255,255,255,.08)` ((40,46,64)), gap 4, scrolls sideways with no scrollbar, shrinks first (b12: x 204–583, y 6–52). A tab `.k30-etab`: 40, padding 0 14, radius 8, transparent, `#CBD5E1` 14/700, one line; on: white fill, ink (Main Hall x 208–295). "+ Area" `.k30-etab.add`: a plus 16, gap 6, "Area" (icon x 516–526, text 536–565). Semantics: tabs, the current one selected. Tapping a tab: `onArea`; it scrolls into view.
- A spacer; then **Undo** `.k-btn.sm.ghost-dk.k30-undo` (`LucideIcons.undo2` 16, "Undo"), **Discard** `.k-btn.sm.ghost-dk`, **Save layout** `.k-btn.sm.pri` (`LucideIcons.check` 16). `.k-btn.sm`: 40 tall, padding 0 16 (`.k30-ebar .k-btn.sm`), radius 10, 16/700 (`--t-sm`), icon gap 8. ghost-dk (`PosButtonColors` passed in: no new variant): `rgba(255,255,255,.10)` fill ((46,51,69)), 1 px `rgba(255,255,255,.18)`, white. Primary: accent, white. Disabled `.4` (Undo with nothing to undo: fill (32,37,56), text (115,119,131)). b12: Undo x 905–1001, Discard 1014–1103, Save layout 1115–1255 (icon and text x 1133–1239), all y 9–49.

### The studio panel (`floor_studio_panel.dart`, `.k-ed-insp.k30-insp`)

Floats over the floor's right: top, right, bottom 16 (b12: x 959–1246, y 93–766: 288 wide); white, 1 px `#DCE2EE`, radius 16, padding 16, a column gap 16, shadows `0 16px 40px -16px rgba(15,23,42,.30), 0 2px 6px -2px rgba(15,23,42,.08)`; scrolls when it must. Content x 976–1229, y 110–749. One job at a time (the prototype's note, 8 Dec):
- **Nothing picked** (b12, b26): section "Add table", then the empty state filling the rest.
  - Heading `.k30-ih`: min height 32, row gap 8; "Add table" 18/800 ink (text x 976–1057, y 118–132).
  - Stamps `.k30-stamps`, 12 under: three equal columns, gap 8; each `.k30-stamp` 84 tall, radius 12, 1.5 px `#DCE2EE`, white, a centred column gap 8: the shape mark `.k30-sh` (2 px `#64748B`, fill `#F1F4FA`, radius 6; Square 30 × 30, Circle 32 round, Long 46 × 28), then the name 14/700 ink2 ("Square", "Circle", "Long"). Pressed: accent-soft fill. Semantics "Add a Square table". b12: x 976–1053, 1065–1141, 1152–1229, y 154–237; marks at y 167–196 / 166–197 / 168–195; labels y 210–223.
  - Empty `.k-emp.k30-none` (the section below, 16 under, `flex: 1`, padding 16 8, centred, gap 8): a 48 `--k-tonal` disc with `LucideIcons.pointer` 24 ink3, "No table selected" 18/800 ink, then 16/600 ink3 (max width 320), centred: Select "Tap a table to edit it, or drag across the floor to pick several." (two lines), Hand "Tap a table to edit it.". b12: disc x 1079–1126, y 434–481; title y 495–509; lines y 529–544, 552–567. b26: disc y 446–493, title 507–521, line x 1029–1176, y 541–556.
- **One picked** (b13, b14, b15): the section fills the panel.
  - Heading: "Selected table" 18/800 ink, the name tag (`.k-oh-tag.acc`, latest layer: `#E5EAF3` / ink, padding 4 12, pill, 14/700), a spacer, × (`.k-btn.ic-sm.k30-x`: 40 round, `--k-tonal`, ink2, `LucideIcons.x` 18, margin −4 −8 −4 0; semantics "Done with this table"). b13: text x 977–1093, y 118–132; tag x 1102–1143, y 112–139; × x 1198–1237, y 106–145.
  - Row (`.k30-row2`, grid 88 / rest, gap 12), 16 under the heading: "Table name" and "Seats" (`.k30-fl` 14/700 ink3; label and control gap 8; b13 labels y 158–169). The name field (`.k-ed-inp`): 40, padding 0 12, radius 10, 1.5 px `#CBD3E2`, white, 18/800 ink, at most 4 characters typed (a longer name from Back Office shows whole); focused: accent border and a 3 px accent-soft ring; Enter or leaving the field commits (`rename`); a refusal toasts and puts the name back; what is being typed survives a rebuild (the prototype's `typing`). b13: x 976–1063, y 182–222. Seats: `PosStepper(style: panel, min: 1, max: 20, label: "seat")`, b13: x 1076–1229, y 182–233.
  - "Shape" label, then `.k30-shrow` (row, gap 8): three `.k-shape-btn` (40, radius 10, 1.5 px `#D5DCEB`, white, ink2 14/700; on: accent-soft, accent border, accent-ink), then the turn button `.k30-sb.k30-rotb` (40, radius 8, `#F1F4FA`, ink, `LucideIcons.rotateCw` 20; on (turned): accent, white; off unless Long, `.4`; semantics "Rotate 90 degrees", pressed state). b13: label y 250–264; buttons x 976–1039, 1047–1110, 1118–1181, y 273–313; turn x 1190–1229.
  - Actions `.k30-iacts` at the foot (`margin-top: auto`), a row gap 8, each half: Duplicate (`.k-btn.sm`, secondary, `LucideIcons.copy` 16) and Delete (`.k-btn.sm.danger`, `LucideIcons.trash2` 16). b13: x 976–1098 and 1107–1229, y 710–749.
- **Several picked** (b25): heading "Selected tables" with the count tag (b25: text x 977–1101, tag "3" x 1110–1141), the × ("Done with these tables"); then `.k30-iemp` (gap 4): the names 16/700 ink2 joined ", " (more than six: the first six "and {n} more"; b25 "T5, T10, T11" x 976–1055, y 159–171), "Drag one to move them together." 14/600 ink3, line height 20 (y 185–199); the same actions at the foot.

### Gestures (`editor_gestures.dart`)

One `Listener` over the page body (floor and panel) runs the prototype's pointer machine (`P30`); a move under 8 screen px is a tap. Pan, pinch, glide, spring and double tap are T9c's controller's (ask 2).
- **Two fingers** anywhere on the floor: pinch (whatever the first finger began is undone).
- **Stamp**: a tap adds near the view's middle (`addNear` at `controller.middle()`, `vpMid30`); a drag shows the ghost under the finger, centred; over the floor it snaps (alignment, else grid) and shows guides and its red state; released over the floor → `dropAt`; elsewhere nothing.
- **Select tool, on an unlocked tile**: a drag moves it, or the whole group when it is in the group (a single tile not picked becomes the pick as the drag starts). The offset follows the finger in board px, then `alignment` per axis (8 / z) else the grid snap of the grabbed corner; the tiles move live, red where any can't fit (`fits(pad 0)`, the group left out), guides at the landed place. Release: `moveBy` (or back where they were with its toast). A tap picks it (`pickOne`).
- **Select tool, on the floor**: a drag draws the box; tiles it crosses (unlocked, this area) ring live; release → `pickMany`. A tap clears the pick; a double tap zooms a step (T9c).
- **Hand tool**: every drag pans; a tap still picks a tile or clears the pick.
- **A locked tile**: a tap toasts `TableLocked`; it never drags or joins a box.
- After a duplicate, `controller.reveal(rects)` (`reveal30`: eases the view by the least needed to show them 24 px inside the safe area, zoom kept, 240 ms).

## Strings

`app_en.arb` with `description`; `app_ms.arb`, `app_zh.arb` translated with `"x-review": "needs a native speaker's review"`. Prefix `floorEditor…`.
- Entry: "Edit floor plan" (the ⋯ row's label is T9c's; reuse its key if it exists), "Approve floor plan edit", "Editing the floor plan needs a connection.", training reuses `endOfDayToastTraining` ("End training first.") or a new key with the same words.
- Bar: "Edit floor plan", "Area", "Undo" (`toastUndo` exists: a new key for the button), "Discard", "Save layout", "Areas" (tab row semantics).
- Tools: "Select", "Hand", "Tool".
- Panel: "Add table", "Square", "Circle", "Long", "Add a {shape} table", "No table selected", "Tap a table to edit it, or drag across the floor to pick several.", "Tap a table to edit it.", "Selected table", "Selected tables", "Done with this table", "Done with these tables", "Table name", "Seats", "seat" (the stepper's label), "Shape", "Rotate 90 degrees", "Duplicate", "Delete", "{names} and {count} more", "Drag one to move them together.".
- Tiles: "{count, plural, =1{1 seat} other{{count} seats}}", "Occupied".
- Toasts: "{name} added", "No room left here. Move or delete a table first", "Tables can't overlap. Drop it on a clear spot", "{name} would overlap another table", "Those tables would overlap another table", "{name} is occupied. Edit it once it is free", "{from} duplicated as {to}", "{count} tables duplicated", "{name} deleted", "{count} tables deleted", "No room for that shape here", "No room to turn {name} here", "A table name is 1 to 4 letters or numbers", "{name} is already a table name", "Nothing to undo".

## Tests

Runs: `fvm flutter analyze`; `fvm flutter test test/features/tables test/core/widgets | tail -n 40`; then `fvm flutter test | tail -n 40`.

- `test/features/tables/floor_geometry_test.dart`: `snap` (11 → 0, 12 → 24, 36 → 48); `sizeOf` all shapes and Long turned; `fits` at each board edge (x 24 fits, 0 not; 1576 − w fits) and touching versus pad 24; `nearestClear` ring order (the b14 case: Circle at the middle of b12's view (532.4, 318.3) → (312, 384) on `floorEditorCatalog()`, (504, 360) on the plain fixture; T10 turned → (888, 24)); `alignment` ignores off-grid candidates (Circle beside Square) and takes left-to-left; `guides` merges lines at one position.
- `test/features/tables/floor_draft_test.dart`: `fromCatalog` keys, order, locked; each edit and each outcome above; `nextName` (T13; after deleting T12 still T13; skips a renamed "t13"); `rename` rules (5 characters, a symbol, "t5" when T5 exists, a deleted catalogue table's name for a kept table refused, allowed for a new one); seats 1 and 20 limits, 24 from Back Office only down; shape and turn keep the middle; duplicate to the right and its `NoRoom`; delete skips locked and its Undo; undo restores pick and area; 61 steps keep 60; `selectArea`, `addArea`, `hasAreaNamed`; `changed` false after undoing everything; `toSave` (order, `id` null for new, rotation 90, the approver only when given); **fuzz**: 2000 seeded random edits (adds, drops at random points, moves, shapes, turns, seats, renames, duplicates, deletes, undos) on the fixture with three locked tables leave `problems()` empty and never touch a locked table.
- `test/features/tables/floor_editor_screen_test.dart` (`pumpFloorEditor`; entering on `pumpPosApp`): ⋯ Edit floor plan → the card → `enterPin` → the editor, no nav (no `TopBar`), Main Hall, Undo off; Cancel on the card stays on the floor; offline and training toast and open nothing; tap T5 → its panel (name, 4 seats, Circle on, turn off); seats + → 5, Undo on, Undo → 4; type "T55" → T55 on the tile and tag; "T1" → the toast and T5 back; tap T3 → the locked toast, panel unchanged; Circle stamp tap → T13 at (312, 384), picked, toast; drag the Long stamp onto a clear spot → a table there; onto T5 → "Tables can't overlap…"; drag T5 down 336 board px → moved, on the grid; onto T4 → back with the toast; box over T5–T11 → "Selected tables" 3; drag one of them → all three move; Duplicate → "T5 duplicated as T13"; Delete → "T5 deleted", the toast's Undo brings it back; Hand tool: a drag pans (view moved, T5 in place), a tap picks; area tab Outdoor → O1–O4; × clears the pick; back (Android) leaves to the floor; the editor's draft is gone after leaving (open again: T5 at its catalogue place).
- `test/core/widgets/pos_stepper_test.dart` (exists or new): the panel style fills its width and keeps its limits.

## Goldens

`test/goldens/t9g_golden_test.dart`, 1280×800, on `pumpFloorEditor` with `floorEditorCatalog()` (T9 a circle), open dine-in orders (any items) on **T3, T4, T6, T7, T8, T9, T12** (locked; the prototype's T4 and T9 are QR tables, ours plain seated), T1, T2, T5, T10, T11 free; 2:31 pm; online; Main Hall; the view at its Fit (93%).

| Golden | Reference | State to set |
|---|---|---|
| `b12_edit_floor_plan` | `b12-edit-floor-plan.png` | opened, nothing picked, Select, Undo off |
| `b13_edit_t5_selected` | `b13-edit-floor-plan-t5-selected.png` | T5 tapped |
| `b14_edit_table_added` | `b14-edit-floor-plan-table-added-circle-stamp.png` | the Circle stamp tapped: T13 at (312, 384), 4 seats, picked; the toast "T13 added" (ok) at its editor placement; Undo on |
| `b15_edit_long_turned` | `b15-edit-floor-plan-long-table-turned-t10.png` | T10 tapped, turn tapped: T10 at (888, 24) 104 × 176, picked, Long and turn on; Undo on; no toast |
| `b25_edit_three_picked` | `b25-edit-floor-plan-three-tables-picked-t5-t10-t11.png` | a box drawn over T5, T10, T11 (T12, locked, crossed and left out); Undo off |
| `b26_edit_hand_tool` | `b26-edit-floor-plan-hand-tool.png` | Hand tapped, nothing picked |
| `t9g_edit_approval` | none (g18's card) | the floor (b01's state, T9c), ⋯ Edit floor plan tapped: the approval card "Edit floor plan", "Approve floor plan edit" off until 6 digits |
| `t9g_drag_aligned` | none | T5 held after a drag of 336 board px down (at (672, 384)): ringed and lifted, a vertical guide through x 740 from T11's top − 8 to T5's bottom + 8 |
| `t9g_drag_overlap` | none | T5 held over T4 (moved 168 left): red |
| `t9g_stamp_ghost` | none | the Long stamp held over the floor near board (360, 408): the ghost "T13" on the grid |
| `t9g_locked_toast` | none | T3 tapped: "T3 is occupied. Edit it once it is free" |
| `t9g_deleted_toast` | none | T5 tapped, Delete: "T5 deleted" with Undo; nothing picked |

Measured against the references as pixel-rules.md says (boxes above); the final measurements saved to the path the notes name.

## Expected differences from the references

- The bar's tab row, Undo, Discard and Save layout are drawn as b12 but Add area and Save layout do nothing until T9h.
- Alignment only where it lands on the grid (call 6): a few guides the prototype shows between tables of different sizes don't show.
- No keyboard shortcuts (call 10).
- T4 and T9 are seated dine-in orders, not QR tables (slice-T9 call 16); locked alike, so the screens match.
- The approval is asked of a manager too (the prototype's rule), and the editor can't be opened offline or in training (call 2; the prototype has neither).
- With a mode banner showing (offline mid-edit), the shell draws it above the edit bar; the prototype draws it under (`edit30` + `banners()`).
- The toast's pill is the shared `PosToast` (pixel-rules 12); its place is the prototype's (call 11).
- The plain fixture's T9 is a 2-seat Square; the goldens turn it into a Circle (`floorEditorCatalog()`) as every reference draws it.

## Checks before handing back

- `fvm flutter analyze` clean; the runs above pass, output through `| tail -n 40`; `fvm dart run build_runner build --delete-conflicting-outputs` after the providers (generated files committed).
- Each golden measured against its reference (the boxes above); the goldens with a `PosStepper` (T5's ticket lines, T6) measured again after the style change, none worse.
- `grep -rn "T9g" apps/pos-terminal/lib | head -n 20` leaves nothing to do but T9h's two callbacks.
- `git status` lists only `apps/pos-terminal/**` and `docs/plans/pos/notes-T9.md`.
- Notes "T9g" in `notes-T9.md`: the names T9h wires (`FloorEditBar` callbacks, `FloorEditor.setSaving`, `keepApprover`, `FloorDraft.addArea / selectArea / hasAreaNamed / changed / toSave`, `pumpFloorEditor`), departures with why.
- The report to the coordinator at most 15 lines, pointing to the notes.

## Asks of T9b

- `FloorDraftSave` and its rows (`FloorSaveArea {String? id, String name, List<FloorSaveTable> tables}`, `FloorSaveTable {String? id, String name, int seats, api.TableShapeValue shape, int x, int y, int rotation}`) as plain values in `lib/features/tables/domain/floor_draft_save.dart`, which `floor_repository.dart` maps to the request: the domain's `toSave` then needs nothing from `data/`.
- `Catalog.areas` and `Catalog.floorVersion` (T9b §1) and `FloorTableView.state` per table ID (§4): used as named.

## Asks of T9c

1. **`FloorViewport`** takes what differs in the editor: the board's children (the tiles), an underlay and overlay in screen px (guides under the board, the box over it), the safe area (right 320, bottom 72), the reach (the whole board ± 24 rather than the tables ± 24), the dot colours (editor `#EEF2FA` / `#C5CFE0`, radius 1 / 1.5), a view key per mode and area (`e:<area>`, dropped on each opening so the editor opens at its own Fit), and a switch to leave one-finger gestures to the caller.
2. **`FloorViewportController`** with `view` (z, x, y), `toBoard(Offset)`, `toScreen(Offset)`, `middle()` (`vpMid30`), `reveal(List<Rect>)`, `fit()`, `step(int)`, and the gestures as calls the editor's listener makes: `panStart / panUpdate / panEnd(velocity)` (soft edges, glide, spring), `pinchStart / pinchUpdate / pinchEnd`, `doubleTapAt(Offset)`; the service floor's own gesture layer uses the same calls.
3. The floor's selected area readable and settable from outside (the editor opens on it; T9h sets it on leaving), and the far view (< 60%) as a flag the editor's tiles read.
4. The ⋯ menu's "Edit floor plan" row (with its quiet "Manager" tag) calls `openFloorEditor(context, ref)` and fades while `floorEditBlockProvider` is not null (call 2).

## Asks of T9f

- A way to end Move / Merge mode from outside (`openFloorEditor` ends it, as the prototype's `startEdit30` sets `S.mv30 = null`). Settled: T9f's `moveMergeSessionProvider.notifier.end()` (slice-T9f.md, the session's `end()`); `openFloorEditor` calls it.
