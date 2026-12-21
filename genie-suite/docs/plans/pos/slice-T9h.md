# Slice T9h: the floor editor's areas, the banquet floor, and saving

*The map for T9h's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T9 row. Read first, and only these:*
- *[slice-T9.md](./slice-T9.md) "Calls" (17, 20, 21 above all) and "Decisions for the user" 2 and 3 (the build takes each default);*
- *[slice-T9b.md](./slice-T9b.md) §3 (`FloorRepository`, `FloorDraftSave`, `FloorSaveFailure`) and T9b's notes in `notes-T9.md`;*
- *[slice-T9g.md](./slice-T9g.md) (the editor screen, its bar, its tools, `FloorDraft`) and T9g's notes in `notes-T9.md`: T9h builds on them. Where T9g's names differ from the ones below, T9g's win; "Asks of T9g" lists what this part needs from it;*
- *[pixel-rules.md](./pixel-rules.md); [code-index.md](./code-index.md) §2 and §3;*
- *the screens `reference/screens/b16-edit-floor-plan-add-area.png`, `b17-edit-floor-plan-area-added-terrace.png`, `b22-edit-floor-plan-banquet-hall-32-tables.png` (and `b12-edit-floor-plan.png`, T9g's, the same editor with nothing open), cropped; inventory row 2b, overlay `p30-area`, §4.6.*

*Builders work from this map, the inventory and the screenshots; the map quotes the prototype's copy, rules and CSS. Don't open the prototype's HTML.*

*Keep notes in `notes-T9.md`, section "T9h". After a compaction, read them and this map before any code.*

## Goal

With the floor editor open (T9g: a manager's PIN, the studio panel, the tools), a manager can:
- switch the editor between the outlet's areas with the tabs in the editor's dark bar, and add an area ("+ Area", the "Add area" dialog, b16); the new area joins the draft after the last one, is selected, and shows an empty board at 100% (b17); Undo takes it away again;
- edit a large floor: the Banquet Hall's 32 tables B1–B32, framed by Fit at 60% when the editor opens on it (b22);
- **Save layout**: the whole floor goes to the server (`PUT /floor`) with the approver kept since the editor opened; on success "Floor plan saved", the editor closes and the floor redraws from the refreshed catalogue; on a failure the toast says why and the editor stays open with its draft, except when Back Office changed the floor meanwhile (the draft is dropped and the floor reloads, decision 3);
- **Discard**: the editor closes; "Floor plan changes discarded" when the draft differed from the floor. Android's back does the same. Any other way off the editor (the till locks, the device is unpaired) drops the draft silently.

T9g owns: entering the editor, the bar's drawing (title, tabs, Undo, Discard, Save layout), the board in the editor, the studio panel, every table tool, Undo's history, locked tables, `FloorDraft` and the editor's controller. T9c owns the floor board, its tiles, zoom pill and Fit, and the floor's selected area. T9b owns `FloorRepository` and the fake server's `PUT /floor`.

## Calls this part makes (record any you change, with why)

Beyond slice-T9's calls 17 and 20–21 and decisions 2–3:

1. **The area switch** (the prototype's `fe30-ar`): tapping a tab selects that area; it clears the multi-select and the name being typed, and the selected table when it is in another area (the prototype keeps a selection only in its own area). Not an undo step. Each area keeps its own view in the editor (pan, zoom) for as long as the editor is open; the first time an area shows, it is at its Fit: every table 16 px clear, at most 100%; **an empty area shows the board's top left corner at 100%** (the prototype's `fit30`; b17 reads "100%"). The view itself is T9c's / T9g's; T9h checks it on b17 and b22.
2. **Add area** (`fe30-newarea` → `p30-area` → `fe30-areaadd`): the dialog's Add area is off while the name, trimmed, is empty. Add with a name: one undo step (`hist30(D,"area")`); the area is appended after the last (the server's order is the list order), selected; selection and multi-select cleared; the draft changed; the dialog closes. The bar's tab row scrolls so the new tab shows (`.k30-etabs` scrolls sideways, no scrollbar).
3. **Area names** (the prototype checks none; the server needs them unique per outlet and 1–50 characters, `FloorController` rules, `FloorLayout::records`): trimmed; the field takes at most 50 characters; Add with a name already in the draft (case-insensitive, as the prototype's table names: `toLowerCase()`) keeps the dialog open and toasts (neutral) "Terrace is already an area name" (the prototype's table rename wording, "T3 is already a table name"). An area Back Office took off the floor may be named again: a new entry with no ID takes back the outlet's record of that name (notes-B9 "Floor save").
4. **"Changed"** is the draft against the floor it opened on, by value (T9g's `FloorDraft.changed`): Add area then Undo is unchanged. The prototype's `dirty` flag sticks once set; ours follows what would be saved.
5. **Save layout with nothing changed** closes the editor with no request and no toast (nothing was saved; it also works offline). The prototype toasts "Floor plan saved" anyway (expected difference).
6. **Save layout** (slice-T9 call 17, T9b §3): `FloorRepository.save(draft.toSave(staffId: signed-in staff, approverId: null when the signed-in staff holds `Permission.editFloorPlan`, else the approver T9g kept, floorVersion: the catalogue's `floor_version` **when the editor opened**))`. The version is the one the draft was drawn on, never the catalogue's current one: if the 15 s poll brings Back Office's change while the editor is open, the editor keeps its draft and the save meets `floor_changed` (decision 3). While it runs, the editor is busy (call 8). On success: toast (success) "Floor plan saved"; the editor closes; the floor shows the area that was selected in the editor, by its position in the list (the server keeps the order, so a new area's place finds it under its new ID); the floor's views go back to Fit (the prototype's `dropv30("s")`: "a saved layout sends Service back to Fit").
7. **Save failures** (T9b's sealed `FloorSaveFailure`), each a failure toast; the editor stays open with its draft unless said:
   - `FloorOffline`: "Saving the floor plan needs a connection." (decision 2). Save can be pressed again.
   - `FloorChanged` (409 `floor_changed`): "The floor plan changed in Back Office. Your changes were not saved." The editor closes, the draft is dropped, the catalogue is fetched again (`catalogRepositoryProvider.refresh()`, its failure ignored: the feed's `catalog_version` brings it within one poll, `sync_engine.dart:594`); the floor shows the area the editor opened on (decision 3, default (a)).
   - `FloorTablesInUse(names)` (409 `table_in_use`): one name "T3 has an open order. Keep the table, or move its order first."; more "T3 and T7 have open orders. Keep the tables, or move their orders first." (names joined as T8's `orderDetailAnd`, "T3, T5 and T7" past two). Rare: the editor locks the tables its store shows occupied (call 17), so this means an open order the server has and the tablet has not read yet. Undo brings a deleted table back.
   - `FloorNotAllowed` (403 `manager_approval_required`: the approver lost the permission or was deactivated since): toast "A manager needs to approve saving the floor plan.", then `requestApproval(context, Permission.editFloorPlan, what: "Save the floor plan")` (`features/staff/`, the 440 PIN card, confirm T9g's "Approve floor plan edit"); approved: the save runs again with the new approver, who is kept; cancelled: nothing more.
   - `FloorInvalid(errors)` (422): "The floor plan wasn't saved: a name or a place isn't allowed. Check the tables and save again." The server's messages go to the debug log, not the screen (they are English only). The editor's domain mirrors the server's checks (call 17), so this means a gap in that mirror: a test of T9g's should then be added.
   - training (409 `training_mode`, see "Asks of T9b"): "End training first." (call 21's wording).
   - `FloorFailed(failure)`: "The floor plan wasn't saved. Try again."
8. **Save's busy state** (the prototype saves at once; ours waits for the server): from the tap until the answer and the catalogue refresh, Save layout reads "Saving…" with a 16 px white spinner (2 px stroke) in place of its check icon and keeps its primary fill (it is working, not off); Discard, Undo and the area tabs are off (`.k30-ebar .k-btn:disabled`, opacity .4); the board and the studio panel take no input (`AbsorbPointer`); Android's back is ignored. A second tap on Save sends nothing.
9. **Discard and leaving** (`fe30-cancel` and the prototype's nav wrapper: "leaving Tables for another page drops an unsaved draft"): Discard closes the editor, drops the draft, and toasts (neutral) "Floor plan changes discarded" only when it changed (call 4); the floor shows the editor's selected area if it is a saved one (has an ID), else the area the editor opened on (the prototype sets the floor to the editor's area even when that area was never saved). Android's back is Discard. The nav is hidden while editing (`hide08`), so the only other ways off are the till locking or the device being unpaired (the router's redirects): the editor's controller is disposed with its route, the draft is dropped, no toast, no request; signing in again shows the floor, not the editor. Nothing is kept on the device (decision 2: the floor plan is the server's).

## Build

### Files

| File | Lines | Change | Calls (signature) |
|---|---|---|---|
| `lib/features/tables/ui/add_area_dialog.dart` | new | The `p30-area` dialog (below). Answers the trimmed name, or null on Cancel / scrim. | `showAddAreaDialog(BuildContext, {required bool Function(String) taken}) → Future<String?>`; `PosDialog(width: PosDialogWidth.narrow)`, `PosTextField(large: true)`, `PosButton` (as `features/checkout/ui/email_receipt_dialog.dart:42-97`, the same field pattern without its subtitle, hint and note) |
| `lib/features/tables/ui/floor_editor_save.dart` | new | The flows, as T7's `drawer_action_flows.dart`: `addArea`, `saveFloor`, `discardFloor` (calls 2, 5–9). No widgets of their own. | `Future<void> addArea(BuildContext, WidgetRef)`; `Future<void> saveFloor(BuildContext, WidgetRef)`; `void discardFloor(BuildContext, WidgetRef)`; `FloorRepository.save(FloorDraftSave) → Future<FloorSaveResult>` (returns `FloorSaved` or a `FloorSaveFailure`, never throws for a server answer); `requestApproval(context, Permission.editFloorPlan, what:)`; `toastsProvider.notifier.show(text, tone:)`; `catalogRepositoryProvider.refresh()` |
| `lib/features/tables/ui/floor_save_words.dart` | new | `extension FloorSaveWords on AppLocalizations`: `String floorSaveFailure(FloorSaveFailure f)` (call 7's copy), `String tableNames(List<String>)` (join with `orderDetailAnd`). | call 20 |
| T9g's editor bar (`floor_editor_bar.dart` or T9g's name) | T9g's | Wire `onArea` → the controller's `selectArea`, `onAddArea` → `addArea`, `onDiscard` → `discardFloor`, `onSave` → `saveFloor`; `saving` from the controller (call 8). No drawing change if T9g drew the bar whole (b12); else add what "The bar" below lists. | T9g's |
| T9g's editor page / route | T9g's | `PopScope(canPop: false, onPopInvokedWithResult: …)`: back → `discardFloor` unless saving (call 9). `AbsorbPointer(absorbing: saving)` around the board and the studio panel. | T9g's |
| T9g's editor controller | T9g's | Add `bool saving`, `setSaving(bool)`, `keepApprover(String)` if T9g lacks them. | "Asks of T9g" |
| `lib/core/l10n/arb/app_{en,ms,zh}.arb` | end | The strings below. | call 20 |
| `test/helpers/floor_fixtures.dart` | T9b's | `void addBanquetHall(Map<String, Object?> catalogJson)` (if T9c has not added it for b21): appends an area "Banquet Hall" with fixed IDs and 32 tables as `apps/pos/database/seeders/catalogs/banquet-hall.json` (the backend's seed for it): B1–B8 `long` 6 seats at x 48 + 192c, y 48; B9–B16 and B17–B24 `circle` 4 seats at y 264 and 480; B25–B32 `square` 2 seats at y 696; rotation 0. Use as `hungryHouseCatalog(change: addBanquetHall)`. | |
| `test/helpers/floor_editor_screen.dart` (or T9g's helper) | new or T9g's | `FakeFloorRepository implements FloorRepository` (as `helpers/orders_screen.dart:20`'s `FakeOrderHistoryRepository`): records each `FloorDraftSave` in `saves`; answers from a queue of `FloorSaved` or `FloorSaveFailure`; `Completer? hold` to keep a save pending (busy); on `FloorSaved`, writes the next catalogue it is given into the store (as `refresh()` would), so the floor redraws. | |

### The bar (T9g draws it; T9h's goldens check it on b16, b17, b22)

`.k-edit-bar.k30-ebar`: `#161C30` (22,28,48), y 0–58, then a 1 px line (46,51,69) at y 59; padding 0 24, gap 12. The pieces T9h wires (measured on b17):
- **Area tabs** `.k30-etabs`: `flex: 0 1 auto; min-width: 0; display: flex; align-items: center; gap: 4px; padding: 4px; border-radius: 12px; background: rgba(255,255,255,.08)` (on the bar: (40,46,64)); scrolls sideways, no scrollbar. b17: x 204–664, y 6–52 (48 tall). b12 / b16 (three areas): x 204–583. b22 (Banquet Hall fourth): x 204–695.
- **A tab** `.k30-etab`: 40 tall, padding 0 14, radius 8, no border, transparent, `#CBD5E1` (203,213,225), 14/700 (`--t-xs` 14 in v4), one line. `.on`: `#FFFFFF` fill, ink `#0F172A`. b17: Main Hall text x 223–280, Outdoor 314–365, Private Room 398–481, Terrace (on) tab x 499–575 y 10–48, its text 514–561 y 25–35. Semantics: a tab, selected when on.
- **"+ Area"** `.k30-etab.add`: the same tab with a 16 px plus icon, gap 6, "Area". b17: icon x 596–607, text 616–646, y 24–34.
- **Discard** `.k-btn.sm.ghost-dk`: 40 tall, padding 0 16, `rgba(255,255,255,.10)` fill ((46,51,69) on the bar), `rgba(255,255,255,.18)` 1 px border, white 16/700 (`.k-btn.sm` is `--t-sm`, 16 in v4: T9g's map, which draws the bar, rules). b17: x 1014–1103, y 9–49.
- **Save layout** `.k-btn.sm.pri`: 40 tall, padding 0 16, `#3A31D8` (58,49,216), a 16 px white check, gap, "Save layout" white 16/700. b17: x 1115–1255, y 9–49. Busy: call 8.
- **Undo** (T9g's): x 905–1001; enabled after Add area (b17: (46,51,69) fill), disabled with nothing to undo (b16, b22: opacity .4, (32,37,56)).

### The "Add area" dialog (`p30-area`, b16)

The prototype: `sh("Add area","",<div class="k-fld"><label>Area name</label><input class="k-in" placeholder="Your area name">…, <span class="k-sp"></span><button class="k-btn lg tonal">Cancel</button><button class="k-btn lg pri" disabled-while-empty>Add area</button>, "s440")`, `DLGW4["p30-area"]=440`. No ×, no subtitle; the scrim closes it (no `lockScrim`).
- `PosDialog(title: "Add area", width: PosDialogWidth.narrow, showClose: false)`, shown with `showPosDialog(dismissible: true)`. Reference b16: dialog x 420–859, y 272–527 (440 × 256); white, rounded. The scrim over the editor: (137,142,153) over the board, (20,26,44) over the bar.
- Title "Add area": the dialog's title style, ink `#0F172A`; b16 x 445–563, y 302–323.
- Label "Area name" (`.k-fld>label`: 14/700, `--ink2` `#334155`): b16 x 444–513, y 352–362; 8 under it the field.
- Field (`.k-in`, `PosTextField(large: true)`): b16 x 444–835, y 375–423 (48 tall), 1 px border (197,205,223), white. Placeholder "Your area name" (`.k-in::placeholder`: `--ink3` `#4B5565`, 700): x 458–585, y 392–405. Not focused when the dialog opens (b16 has no focus ring; the prototype's input has no autofocus): the keyboard opens on a tap. `maxLength: 50`, `textInputAction: done`, submit = Add; `onChanged` rebuilds for the button.
- Footer (`.sh-foot`): a 1 px line (241,244,249) at y 439 across the dialog; the buttons right-aligned, gap 8: Cancel (`PosButton` lg, 48, tonal: (236,239,246), ink label) x 595–702, y 456–504, label x 622–675; Add area (lg, 48, primary, keycap as the email dialog's Send) x 711–835, y 456–504, label x 735–810; while the name is empty it is off: (166,162,237) fill, white label (the PosButton's disabled primary).
- Add (call 2, 3): `taken(name)` true → toast "{name} is already an area name", stay open; else pop the name. `addArea` then calls the controller's `addArea(name)` and scrolls the new tab into view.

### The editor on a large floor (b22)

No new widget: T9c's board and T9g's editor draw any number of tables. What T9h checks, on `hungryHouseCatalog(change: addBanquetHall)` with the floor on Banquet Hall and the editor opened there:
- the Banquet Hall tab on (fourth, after Private Room); its Fit: zoom pill "60%" (b22: pill text x 91–116); every table full (name and seats: 60% is above the names-only view, b24's 35%);
- the tiles (b22, white): B1 x 28–129, y 61–120 (long); B8 x 830–931; row 2 (B9–B16, circles) x 28–105 … 830–907, y ≈ 190–268; row 3 (B17–B24) y ≈ 319–397; row 4 (B25–B32, squares) x 28–86 … 830–888, y 448–506. Pitch 114.5 px (192 × 0.596);
- the panel as b12 (nothing selected), Undo off.
If Fit or the tiles miss these, the cause is T9c's or T9g's code: fix it there and measure their goldens again (pixel-rules "A shared widget changed").

## Strings

`app_en.arb` with a `description` each; `app_ms.arb`, `app_zh.arb` translated with `"x-review": "needs a native speaker's review"`. Prefix `floorEditor…`. The bar's own words ("Edit floor plan", "Area", "Undo", "Discard", "Save layout") and the approval's "Approve floor plan edit" are T9g's.

- Dialog: `floorEditorAddAreaTitle` "Add area"; `floorEditorAreaNameLabel` "Area name"; `floorEditorAreaNameHint` "Your area name"; `floorEditorAddAreaConfirm` "Add area"; `floorEditorAreaNameTaken` "{name} is already an area name".
- Save: `floorEditorSaving` "Saving…"; `floorEditorSaved` "Floor plan saved"; `floorEditorDiscarded` "Floor plan changes discarded"; `floorEditorSaveApprovalWhat` "Save the floor plan".
- Failures: `floorEditorSaveOffline` "Saving the floor plan needs a connection."; `floorEditorSaveChanged` "The floor plan changed in Back Office. Your changes were not saved."; `floorEditorSaveTablesInUse` "{count, plural, =1{{tables} has an open order. Keep the table, or move its order first.} other{{tables} have open orders. Keep the tables, or move their orders first.}}"; `floorEditorSaveNotAllowed` "A manager needs to approve saving the floor plan."; `floorEditorSaveInvalid` "The floor plan wasn't saved: a name or a place isn't allowed. Check the tables and save again."; `floorEditorSaveTraining` "End training first."; `floorEditorSaveFailed` "The floor plan wasn't saved. Try again."
- Joining names: `orderDetailAnd` "{a} and {b}" (T8's) for the last two, ", " before.

## Tests

`test/features/tables/floor_editor_areas_save_test.dart`, on T9g's editor helper (`pumpFloorEditor` or T9g's name: `pumpPosApp` with Aisyah signed in, the editor opened with Faizal's approval, `faizalPin`) with `FakeFloorRepository` overriding the repository provider:
- **Area switch**: tapping Outdoor shows O1–O4 and Outdoor on; a table selected in Main Hall is no longer selected; switching back keeps Main Hall's pan and zoom.
- **Add area**: "+ Area" opens the dialog (title, label, placeholder); Add area off while empty and with "   "; "Terrace" typed: on; Cancel and a scrim tap add nothing; Add: the Terrace tab after Private Room and on, the board empty at "100%", the dialog gone, Undo on; Undo: Terrace gone, Main Hall on. "main hall" typed: the toast "main hall is already an area name", the dialog still open, no area added. 51 characters: the field keeps 50.
- **Save**: one table moved and Terrace added → `saves.single`: `staffId` Aisyah, `approverId` Faizal, `floorVersion` the fixture's, the areas in order (Main Hall, Outdoor, Private Room with their IDs; Terrace with `id: null` and no tables), every table with its ID; the toast "Floor plan saved" (success); the editor closed, the nav back; the floor on Terrace's position from the new catalogue. With Faizal signed in: `approverId` null. The catalogue's `floor_version` changed in the store while the editor is open: the save still sends the opening one.
- **Nothing changed**: Save layout closes, `saves` empty, no toast; Add area then Undo then Save: the same.
- **Discard**: after a change, the toast "Floor plan changes discarded" (neutral), no save, the floor unchanged; with no change, no toast; Android's back (`tester.binding.handlePopRoute()`) the same; after Add area and Discard, the floor shows the area the editor opened on.
- **Busy**: with `hold` pending, "Saving…" on Save layout; a second tap, Discard, an area tab and back do nothing; completing it closes the editor.
- **Failures**, one test each (call 7): offline (the copy; the editor open with Terrace still there; a second Save that succeeds closes it); changed (the copy; the editor closed; the catalogue fetched again; the floor on the area it opened on); tables in use with `['T3']` and `['T3', 'T7']` (both copies; the editor open); not allowed (the copy, the PIN card with "Save the floor plan"; `enterPin(faizalPin)` → a second save with the approver; Cancel → one save only, the editor open); invalid (the copy, the editor open); training (the copy); other (the copy).
- **Leaving**: signing out (the signed-in staff set to null) while editing → the lock screen; signing in again shows the floor, no editor, no save.
- **The banquet floor**: `addBanquetHall`, the floor on Banquet Hall, the editor opened: 32 tiles B1–B32, the zoom pill "60%".

Runs: `fvm flutter test test/features/tables | tail -n 40`; `fvm flutter test test/goldens/t9h_golden_test.dart | tail -n 40`; then the whole `fvm flutter test | tail -n 40`.

## Goldens

`test/goldens/t9h_golden_test.dart`, 1280×800, `golden()` with real shadows. Fixture for b16 and b17: T9g's b12 state (the Hungry House catalogue; Main Hall T1–T12 at the prototype's places; open dine-in orders on T3, T4, T6, T7, T8, T9 and T12, so they read Occupied and locked; Aisyah signed in, the editor opened with Faizal's approval; nothing selected; Fit "93%").

| Golden | Reference | State to set |
|---|---|---|
| `b16_add_area` | `reference/screens/b16-edit-floor-plan-add-area.png` | b12's state, "+ Area" tapped: the dialog open over the scrim, the field empty and unfocused, Add area off; Undo off |
| `b17_area_added` | `reference/screens/b17-edit-floor-plan-area-added-terrace.png` | b12's state, "Terrace" added: the Terrace tab on (fourth), the board empty at "100%" (its top left corner), the panel's "Add table" and "No table selected", Undo on, no toast (let it time out, or pump past it) |
| `b22_edit_banquet` | `reference/screens/b22-edit-floor-plan-banquet-hall-32-tables.png` | `hungryHouseCatalog(change: addBanquetHall)`, no orders, the floor on Banquet Hall, the editor opened: Banquet Hall on, Fit "60%", nothing selected, Undo off |
| `t9h_area_name_typed` | none (b16's twin) | b16 with "Terrace" typed: Add area on |
| `t9h_saving` | none (b17's twin) | b17's state, Save layout tapped, the save held: "Saving…" with the spinner, Discard, Undo and the tabs at .4 |
| `t9h_save_offline` | none | b17's state after a save answered `FloorOffline`: the editor open, the toast "Saving the floor plan needs a connection." |

Measured against the references as pixel-rules.md says (each box above within 2 px; the scrim, tab, button and field colours exact); the final measurements saved to `docs/plans/pos/screens-T9/t9h-measurements.md` (or the path the notes name).

## Expected differences from the references

- The toast's position is the shared ToastHost's (pixel-rules 12); the goldens with a reference carry no toast.
- A duplicate area name is refused (call 3); the prototype accepts any name.
- Save waits for the server, shows "Saving…" and may fail (calls 7, 8); the prototype saves at once and never fails.
- Save with nothing changed closes quietly (call 5); the prototype toasts "Floor plan saved".
- Discard's toast follows whether the draft differs from the floor (call 4); the prototype's flag stays set after Undo.
- The Banquet Hall is a real area of the catalogue (here the test's fixture of the backend's `banquet-hall.json`), not the prototype's preset (`big30`); its tables, places and seats are the same.
- Occupied tables in b16 are the fixture's open dine-in orders (T9g's b12 state), not the prototype's sample tables; the same seven.

## Checks before handing back

- `fvm flutter analyze` clean; `fvm flutter test` passes (`| tail -n 40`); `fvm dart run build_runner build --delete-conflicting-outputs` after any provider change.
- Each golden measured against its reference (the boxes above); if T9c's or T9g's shared widgets changed (the bar, the board, Fit), their goldens measured again, none worse.
- `git status` lists only `apps/pos-terminal/**` and `docs/plans/pos/notes-T9.md` (and `screens-T9/` for the measurements). Don't edit `plan.md`, `code-index.md`, the contracts, the PHP app or the prototype.
- Notes "T9h" in `notes-T9.md`: the flows' places and signatures, departures from this map with why, the measurement file.
- The report to the coordinator at most 15 lines, pointing to the notes.

## Asks of T9b

1. **Training mode**: `PUT /floor` also answers 409 `training_mode` ("The counter is in training mode: end training first.", `app/Http/Terminal/FloorController.php:35`), which slice-T9b §3's `FloorSaveFailure` doesn't name. Add `FloorTraining` (else T9h reads the code off `FloorFailed`'s `ApiFailure`).
2. **A save that succeeded is a success** even when the catalogue refresh after it fails (offline right after the PUT): `save` answers `FloorSaved` and logs the refresh's failure; the feed's moved `catalog_version` brings the catalogue within one poll (`sync_engine.dart:594`). Otherwise the editor would say "not saved" for a saved floor.
3. Settled in slice-T9b §3: `save` returns a sealed result (`FloorSaved` or a `FloorSaveFailure`); `saveFloor` switches on it.

## Asks of T9g

(slice-T9g.md was not written when this map was; check each against it.)
1. `FloorDraft` carries the areas in order: `List<DraftArea>` with a draft-local `key` (stable for new areas), `String? id` (null for a new area), `String name`; each table names its area by `key`. `toSave({required String staffId, String? approverId, required String floorVersion}) → FloorDraftSave` (T9b's body: areas in order, each with its tables, a new table's `id` null).
2. `addArea(String name)`: appends, selects it, clears the selection and the multi-select, is one Undo step (Undo removes it and selects the area that was on). `selectArea(String key)`: call 1 (not an Undo step). `bool hasAreaNamed(String name)` (trimmed, case-insensitive). `bool get changed` by value against the opening floor (call 4).
3. The editor's controller keeps the approver's ID (from `approveAndRun`'s `Approval`) and the catalogue's `floor_version` read when the editor opened (call 6), and lives as long as the editor's route (`autoDispose`), so leaving drops the draft (call 9).
4. The bar drawn whole for b12 (tabs from the draft, "+ Area", Undo, Discard, Save layout) with callbacks `onArea(key)`, `onAddArea`, `onDiscard`, `onSave` and a `saving` flag (call 8); its tab row scrolls sideways and can bring a tab into view.
5. The editor as a route under `/tables` hidden from the nav (`routesWithoutNav`), so `PopScope` and the router's redirects end it (call 9).
6. The editor's name rules mirror one more server check: a kept table (with an ID) may not take the name of a table deleted in the same draft (`FloorLayout::records`: "T3 is the name of a table taken off the floor", 422). The prototype's rule (1–4 letters or numbers, unique) already keeps names within the server's 20.
7. A test helper that opens the editor (`pumpFloorEditor` or T9g's name) taking `catalog`, open orders, the signed-in staff and `overrides` (for `FakeFloorRepository`).

## Asks of T9c

- The floor's selected area can be set from outside the floor (T9h sets it when the editor closes, calls 6 and 9), and the floor's views can be sent back to Fit (after a save).
- If T9c adds the banquet fixture for b21 first, name it `addBanquetHall` in `test/helpers/floor_fixtures.dart` (T9h's b22 uses the same).
