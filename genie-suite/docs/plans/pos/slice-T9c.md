# Slice T9c: the floor board

*The map for T9c's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), the T9 row. Read first, and only these:*
- *[slice-T9.md](./slice-T9.md) "Calls" (3, 4, 15, 16, 18, 20 bind this part) and "Decisions for the user" (decision 2's default);*
- *[slice-T9b.md](./slice-T9b.md) §4 (`FloorView`, `FloorArea`, `FloorTableView`, `DiningBand`, `TableDisplay`, `diningClockProvider`) and §6 (the test helpers); T9b's notes in `notes-T9.md` (the names as built);*
- *[pixel-rules.md](./pixel-rules.md); [code-index.md](./code-index.md) §2 and §3;*
- *the screens `reference/screens/b01-…`, `b21-…`, `b23-…`, `b24-…`, `b28-…`, `b36-…` (open crops only); [prototype-inventory.md](./prototype-inventory.md) §2 row 2, §4.5, §4.6.*

*Builders work from this map, the inventory and the screenshots; the map quotes the prototype's copy, rules and CSS. Don't open the prototype's HTML.*

*Keep notes in `notes-T9.md`, section "T9c"; the final measurements in `notes-T9c-measurements.md`. After a compaction, read them and this map before any code. Bound every command's output (grep `-l`/`-c`/`| head -n 40`, `sed -n` ≤ 60 lines, test and build output `| tail -n 40`).*

## Goal

A cashier or waiter on the Tables tab sees the outlet's floor as the prototype draws it (b01, b28):
- the panel's header: "Tables", the outlet's name, Move table, Merge, the ⋯ button;
- the board: the area's tables at their places on a 24 px dot grid, panned by a drag, zoomed by pinch, double tap, the zoom pill's − / + and Fit; zoomed out below 60 % each table shows its name only (b21, b24);
- each tile: free (name, "n seats"), seated or Bill (name, the Bill or 1h+ badge, the two chosen values, the dining-time ring on its edge), live from the store and ticking each minute;
- the area switch with each area's count of occupied tables; the Key (b23); ⋯'s Table display chips (at most two) and the Edit floor plan row with its Manager tag, disabled offline (b36, decision 2);
- a tap on a table opens its ticket (the route `table/:tableId`);
- the lock screen's "Occupied tables" reads "7 / 18" (call 18).

Other parts own: the ticket behind the route (T9d), the move / merge mode bar, the pick states' drawing and the Move / Merge buttons' action (T9f), entering and drawing the editor (T9g, T9h: they reuse this part's board, zoom pill and cameras). This part leaves each of them one named hook (call C4).

## Calls this part makes (beyond slice-T9's; record any you change, with why)

**C1. The floor's look is v0.8's latest layer.** The board is not drawn as a card: the canvas has no fill or edge (`.k30-cv {background:none; box-shadow:none}`), the viewport carries the dots, so dots fill the whole floor at every pan. Tiles, text, borders and rings scale with the zoom (one transform over the board); the dots and the floating controls don't.

**C2. Views per area, kept for the app's session.** Each area opens at Fit the first time it is shown; after that its zoom and pan are kept (the prototype's `S.vw30["s:<area>"]`) while the app runs, across leaving and coming back to Tables (not stored on disk). The selected area is kept the same way; the default is the catalogue's first area. If the selected area is gone from the catalogue (an editor save removed it), the first area.

**C3. The names-only far view** below 60 % by the label (`round(z × 100) < 60`; 60 % still shows everything), the prototype's `k30-far`: b24 is at 35 %, b21 at 70 % (Fit for 32 tables) shows everything.

**C4. Hooks for the parts after this one** (the coordinator's asks from T9f and T9h, folded in):
- **Route** (call 4): T9c adds `GoRoute(path: 'table/:tableId', name: 'table')` under the Tables branch (`router.dart` beside the takeaway's `checkout`), its page a stub `TableTicketPage(tableId:)` (`lib/features/tables/ui/table_ticket_page.dart`: `PageFrame` titled with the table's name, nothing else) so the tap is testable. T9d replaces the stub's builder with the ticket (and may move or rename the page). A tile tap: `context.goNamed('table', pathParameters: {'tableId': id})`.
- **Header slot** (T9f): the page builds its header in one place, `_header()`, returning `FloorHeader`; T9f returns its `MoveMergeBar` there while a mode runs. Move table and Merge call `_startMode(MoveMergeMode.move | merge)`, which in T9c closes any popover and does nothing else; T9f fills it (`session.start(mode)`).
- **Tile pick state** (T9f): `enum TilePick {none, pick, picked, dim}` in `floor_tile.dart`; `FloorTile` takes `TilePick pick = TilePick.none` and `VoidCallback? onTap`. T9c draws `none` only; T9f adds the other three's decoration (its map's "The tiles' pick states"). The board's `Stack` uses `clipBehavior: Clip.none` so a ring or halo can paint outside a tile without moving it.
- **Selected area and views** (T9f, T9h): `floorAreaProvider` (keepAlive `Notifier<String?>`, `select(String areaId)`) and `floorCamerasProvider` (keepAlive, a map of view key → `FloorCamera`, with `reset()` dropping every Service view so each area opens at Fit again: T9h calls it after a save). Both settable from outside the page.
- **Edit floor plan** (T9g): the row is drawn and enabled online; its tap closes the popover and calls `_editFloorPlan()`, which in T9c does nothing else; T9g fills it (`approveAndRun`, `Permission.editFloorPlan`, the editor). Offline it is disabled (decision 2's default, below).
- **The board for the editor** (T9g): `FloorViewport` and `FloorZoomPill` take the view key (`s:<areaId>` here, T9g uses `e:<areaId>`), the content to keep in reach, and a right inset (0 here, 320 in the editor: `PANEL30`), so T9g reuses them unchanged.
- **Floor toasts** (T9f): `floorToastPlacement(BuildContext) → ToastPlacement` in `lib/features/tables/ui/floor_toast.dart` = `(centerX: 640, bottom: 90)` in the toast host's coordinates (the prototype's `#app:has(.k30-pg) .toast {bottom: 90px}`; b06 / b11 put the toast's foot at y 709): the centre of the panel, which is the screen's. T9c shows no toast itself; T9d–T9f use it for toasts shown over the floor.

**C5. QR tables T4 and T9 are plain seated tables** (call 16; agreed with T9f). The b01 fixture seeds them as ordinary open dine-in orders with the prototype's QR lines, guests and seated times, so they draw as seated tiles (white, slate or amber ring, no "3 QR" / "1 QR" badge, ink names) with R's amounts (RM 98.76, RM 28.80) and times, and Main Hall counts 7 as in R. Their tint and badge are the expected difference.

**C6. The fixture's T9 is redrawn as R's.** The catalogue fixture has T9 as a 2-seat Square; the prototype patches it to 4 seats, which makes it a Circle (b01). The shared floor fixture changes T9 to `seats: 4, shape: circle` in its catalogue copy (`prototypeT9`), so b01's goldens match and T9f's carry no difference. The backend's seeder keeps its Square (not this part's to change; reported).

**C7. Dining time words.** Minutes = whole minutes since `seatedAt` (floored), shown at least 1: "1m" … "59m", then "1h", "1h 11m", "2h 5m" (the prototype's `dur`: "56m", "1h 11m"; a fresh seat reads "1m" as `commit30`'s). Band and ring use the raw minutes (T9b's `DiningBand`, `ringPercent`). Refreshed by `diningClockProvider` (each minute).

**C8. Long amounts don't wrap.** A value wider than the tile's content box (Square 104 − 20 padding − 3 border) scales down to fit (`FittedBox(fit: BoxFit.scaleDown)`), where the prototype lets it overflow; no reference shows one.

**C9. No tables.** A catalogue with no areas: the panel's header as usual, the floor with its dots and, centred in it, "No tables set up yet." (18/800 ink) over "A manager can add them in Edit floor plan." (16/600 ink3), no area switch, the zoom pill and Key still drawn. An area with no tables: the dots only (Fit shows the board's top left, the prototype's `fit30`). Before the catalogue loads: a 20 spinner centred in the floor.

**C10. Lock KPI** (call 18): "{occupied} / {total}", occupied = `FloorView.occupied`, total = every table of every area (the fixture's 18); "–" while no catalogue is stored (T3's goldens, which store none, are unchanged).

## Decisions for the user

None new. Decision 2's default (a): offline, Edit floor plan is disabled with "Editing the floor plan needs a connection." (C4, Build §6).

## Build

CSS is the prototype's (`#app.v4`, latest layer), in logical px at 1280×800. Type `--t-xs` 14, `--t-sm` 16, `--t-md` 18, `--t-lg` 28 (Urbanist); ink `#0F172A`, ink2 `#334155`, ink3 `#4B5565`, slate `#161C30`, tonal `#ECEFF6`, ok `#066B49`, bad `#B01238` on `#FDE3E9`, over ink `#BE123C`, accent `#3A31D8`, accent-ink `#261FA8` (use `PosColors` / `PosTokens` where they hold these). Text with no line height of its own takes the body's 1.45 (`TextLeadingDistribution.even`, pixel-rules 1). Shadows as `BoxShadow(offset, blurRadius, spreadRadius)` from the CSS (`0 8px 20px -12px` = offset (0, 8), blur 20, spread −12).

| File | Change | Calls (signature) |
|---|---|---|
| `lib/features/tables/domain/floor_board.dart` | new: board geometry and the camera math (pure), `floorCamerasProvider`, `floorAreaProvider` | §1 |
| `lib/features/tables/ui/tables_page.dart` | the placeholder (lines 1–12) becomes the floor page | `floorViewProvider`, `tableDisplayProvider`, `diningClockProvider` (T9b) |
| `lib/features/tables/ui/floor_header.dart` | new: `FloorHeader` | `deviceSessionProvider` (`.value?.outletName`) |
| `lib/features/tables/ui/floor_viewport.dart` | new: `FloorViewport` (dots, transform, gestures), `FloorZoomPill` | §1 |
| `lib/features/tables/ui/floor_tile.dart` | new: `FloorTile`, `TilePick`, `DiningRingPainter` | `FloorTableView` (T9b) |
| `lib/features/tables/ui/floor_area_switch.dart` | new: `FloorAreaSwitch` | `FloorArea.occupied` |
| `lib/features/tables/ui/floor_key.dart` | new: `FloorKeyButton`, `FloorKeyPanel` | |
| `lib/features/tables/ui/table_display_menu.dart` | new: the ⋯ popover | `TableDisplayChoice` (T9b) |
| `lib/features/tables/ui/floor_toast.dart` | new: `floorToastPlacement` (C4) | `ToastPlacement` (`core/widgets/toasts.dart:33`) |
| `lib/features/tables/ui/tables_words.dart` | new: display text, an extension on `AppLocalizations` (call 20) | |
| `lib/features/tables/ui/table_ticket_page.dart` | new stub (C4; T9d replaces) | |
| `lib/app/router.dart` | 108–121: the `table/:tableId` route under the Tables branch (C4) | |
| `lib/features/lock/ui/lock_page.dart` | 278–281 (doc) and 297–310: the first card's value (C10) | `floorViewProvider` |
| `lib/core/l10n/app_{en,ms,zh}.arb` | the strings below | |
| `test/helpers/floor_fixtures.dart` | T9b's file: T9c adds the shared floor fixture (Tests) | |

### 1. Geometry and the camera (`domain/floor_board.dart`, no Flutter widgets, no copy)

The prototype's `CW30, CH30, G30`, `SZ30`, `ZS30`, `FOOT30`, `fit30`, `cont30`, `bnd30`, `clampv30`, `zstep30`, `setv30`:
- `FloorBoard.width = 1600`, `height = 1100`, `grid = 24`, `foot = 72` (the strip at the floor's foot the pills float in, left out of Fit), `steps = [.25, .35, .5, .65, .8, 1, 1.25, 1.5, 2]`, `minZoom .25`, `maxZoom 2`.
- `Size tableSize(TableShapeValue shape, int rotation)`: Square 104×104, Circle 136×136, Long 176×104, Long at 90 → 104×176. `Rect tableRect(FloorTableView t)` = (x, y) + that size.
- `FloorCamera {double zoom, double x, double y}` (value equality): board point p shows at viewport point `(x + p.dx·zoom, y + p.dy·zoom)`. `int get percent => (zoom × 100).round()`; `bool get far => percent < 60` (C3).
- `FloorCameraMath` (static, all in viewport coordinates; `safe` = `Rect.fromLTRB(0, 0, width − rightInset, height − foot)`):
  - `content(List<Rect> tables)`: the tables' bounding box grown by 24 on each side; none → the board grown by 24 (`[-24, -24, 1624, 1124]`). The editor (T9g) passes the board alone.
  - `clamp(Rect safe, Rect content, FloorCamera c)`: per axis, `a = safe.left − content.left·z`, `b = safe.right − content.right·z`, x clamped to `[min(a, b), max(a, b)]` (bigger content never leaves a gap at an edge, smaller stays inside); y likewise with top / bottom.
  - `fit(Rect safe, List<Rect> tables)`: none → `clamp(z 1, x safe.left, y safe.top)`; else the tables' box grown by **16**, `z = max(.25, min(1, W/w, H/h))`, `x = jsRound(safe.left + (W − w·z)/2 − x0·z)`, `y` likewise, then clamped. `jsRound(v) = (v + 0.5).floor()` (JS `Math.round`).
  - `step(FloorCamera c, int dir, Offset anchor, …)`: the next step above `c.zoom + .001` (in) or below `c.zoom − .001` (out), else max / min; zoomed round `anchor` (default: the safe rect's centre) so the board point under it stays put: `x' = ax − (ax − x)·z'/z`; clamped.
  - `zoomTo(c, z, anchor)`: the same for a given zoom (tests, b24's golden).
  - `dotPitch(z) = 24 · max(1, round(1/z)) · z` (dots stay 19–31 px apart up to 125 %, and each dot is a snap point).
- Checks (unit test): b01's Main Hall in a 1246×619 viewport → `FloorCamera(1, 91, 74)`; the Banquet Hall → zoom 547/784 (≈ .6977, "70%"), x 59, y −22; that view `zoomTo(.35)` round the middle → (.35, ≈340.1, ≈125.3); `step` from .6977 in → .8, out → .65; an empty area → (1, 0, 0).
- **Providers** (Riverpod, keepAlive, generated): `floorAreaProvider` (`String?`; `select(String id)`), `floorCamerasProvider` (`Map<String, FloorCamera>`; `put(key, camera)`, `reset()` drops every `s:` key). The page reads the selected area as `selected ?? areas.first.id`, falling back to the first when it is gone (C2).

### 2. The page (`tables_page.dart`)

`TablesPage` (ConsumerStatefulWidget). State: `_menuOpen`, `_keyOpen` (one at a time: opening one closes the other; the prototype's `tpo30`, `key30`).
- **Page** (`.k-page.pg-tables.k30-pg`): padding 16 on the canvas `#E5E9F1`.
- **Panel** (`.k-hub-main.k-panel.k30-panel`): white, 1px `rgba(15,23,42,.12)` (measures `#E2E3E5`), radius 18, padding 16 24 (25, 17 inside the 1px edge, as `OrdersHub`, `features/orders/ui/orders_hub.dart:33-46`), a column, gap 16. Not clipped (the popover sits inside it anyway); only the floor's bottom corners are rounded. Reference (b01): panel x 16–1263, y 78–783 (its edge pixel rows / columns).
- **Header** (`_header()` → `FloorHeader`, C4): a row, gap 12, centred, at the panel's top padding; b01: y 95–146.
- **Floor** (`.k30-matw`): fills the rest; margin 0 −24 −16 (the panel's full inner width, down to its bottom edge); a 1px `#E6EAF2` line on top (b01: y 163); the viewport under it (b01: x 17–1262, y 164–782, 1246×619), radius 0 0 17 17. Floating over it, bottom 16: the zoom pill (left 16), the area switch (centred on the viewport), the Key (right 16).
- **Scrims** (`.k30-scrim`): while ⋯ is open, a transparent layer over the whole panel below the header (the header stays tappable: Move table / Merge close the popover via `_startMode`); a tap on it closes the popover. While the Key is open, the same scrim under the Key's button (the Key button toggles it; a tap anywhere else closes it, and does nothing else: a table under it doesn't open). Both are panel-only: the top bar and nav stay live.
- **Taps**: a table → `context.goNamed('table', …)` (C4). An area → `floorAreaProvider.select(id)`, closes the popover. The page watches `floorViewProvider` (T9b), `tableDisplayProvider` (T9b: the chosen values), `diningClockProvider` (T9b), `floorAreaProvider`, `floorCamerasProvider`, `connectionMonitorProvider` (`ConnectionOffline` → Edit floor plan off).

### 3. The header (`floor_header.dart`)

- **Title block** (`.k30-hl`): "Tables" (`navTables`) 28/800, line height 32, ink, a header in semantics; under it the outlet's name (`deviceSessionProvider.value?.outletName`) 16/600, line height 20, ink3. b01: "Tables" glyphs x 42–124, y 100–121; "Mid Valley Megamall" x 42–191, y 131–146.
- A spacer, then **Move table** and **Merge**: `PosButton` sm secondary (40, padding 0 16, radius 10, 1.5px `#C5CDDF`, white, 16/700 ink; `.k30-panel .k-btn.sm {padding: 0 16px}`: pass `padding: 16`). b01: Move table x 976–1092, Merge x 1104–1186, y 100–140; labels x 995–1074 and 1123–1168.
- **⋯** (`.k-btn.ic-sm`): 40 round, `#ECEFF6`, lucide `ellipsis` 20 ink2; semantics "Table options", `expanded` while open. Open: `#E4E8F1`, the icon ink (b36's fill). b01: x 1199–1239.

### 4. The viewport (`floor_viewport.dart`)

`FloorViewport({required String viewKey, required List<Rect> tables, Rect? content, double rightInset = 0, required List<Widget> children})`: `children` are `Positioned` in board coordinates inside a 1600×1100 `Stack(clipBehavior: Clip.none)`, drawn through one `Transform` (translate x, y, scale zoom, origin top left). The viewport clips to itself.
- **Fill and dots**: `#F4F6FA`; dots `#C9D2E1`, a solid disc of radius 1.2 fading out by 1.7 (the CSS `radial-gradient(circle, #C9D2E1 1.2px, transparent 1.7px)`), the same size at every zoom, `dotPitch(z)` apart, centred at `(x + k·p, y + k·p)`. A `CustomPainter` under the board. b01 (z 1, x 91, y 74): dot cores at screen x 35–36 + 24k, y 189–190 + 24k (pixels 34–37 / 188–191 with their edges).
- **Camera**: `floorCamerasProvider[viewKey]`, or `fit` on first layout (written back). Kept clamped on resize.
- **Gestures** (the prototype's "Service: drag anywhere to pan, a flick glides on, past the tables the floor gives a little and springs back, two fingers pinch, a double tap on the floor zooms in a step"):
  - one `ScaleGestureRecognizer` on the viewport: a drag pans; past the clamp range the floor follows with growing resistance, at most 120 px (`rb30`: `lo − 120·(1 − 1/((lo − r)·.55/120 + 1))`), and springs back on release (240 ms, ease-out cubic); a flick keeps the finger's speed and slows (decay `exp(−dt/90 ms)`, `/24` once past an edge) then springs; two fingers pinch round their midpoint, zoom kept within .25–2.
  - a double tap on the floor (not on a table) zooms one step in round the tap; at 200 % it goes back to Fit. Detect it from two background taps within 300 ms and 24 px, **not** a `DoubleTapGestureRecognizer`, so a table's tap is not delayed.
  - zoom steps, Fit and double tap ease in 200 ms (ease-out cubic, zoom interpolated in log space round the anchor); one animation at a time, a touch on the floor stops it. `MediaQuery.disableAnimationsOf` → jump to the end.
  - a drag that starts on a table pans and doesn't open it (the tap recogniser loses past the slop).
- **`FloorZoomPill(viewKey)`** (`.k30-zoom`), b01: x 33–222, y 717–766 (190×50): white, 1px `#DCE2EE`, radius 14, padding 4, gap 2, shadow `0 10px 24px -10px rgba(15,23,42,.25)`. In order: − (40×40, radius 10, transparent, lucide `minus` 16 ink; "Zoom out"), the label (min width 48, centred, "100%" 14/700 ink2 tabular), + (`plus`, "Zoom in"), a divider (1×24 `#DCE2EE`, margin 0 2), Fit (40 tall, padding 0 12, "Fit" 14/700 ink). Group semantics "Zoom". b01's ink: − x 52–63, "100%" x 88–119 (y 737–746), + x 144–155, divider x 174, "Fit" x 192–205. − at .25 and + at 2 stay enabled (no-op, as the prototype).

### 5. The tiles (`floor_tile.dart`)

`FloorTile({required FloorTableView table, required List<TableDisplay> display, required DateTime now, required bool far, TilePick pick = TilePick.none, VoidCallback? onTap})`, positioned at the table's `x, y` with `tableSize`; semantics a button with the label below (Strings).
- **Every tile** (`.k-ft.k30-t`): a column, centred both ways; radius 16 (Square, Long), a circle for Circle; border 1.5 inside the box.
- **Free** (`.k-ft.free`): white, 1.5px `#DCE3F0`, padding 12 8, gap 4: the name 28/800, line height 28, ink2, letter spacing −0.3, no wrap; "2 seats" 14/600, line height 20, ink3. No shadow, no ring. b01 T1 (box x 156–259, y 286–389): "T1" glyphs y 316–335, "2 seats" y 349–358; T5 (Circle, x 780–915, y 286–421): y 332–352 / 365–374; T10 (Long, x 948–1123): as T1.
- **Seated** (`.k-ft.busy`): white, 1.5px `#C8D1E2`, shadow `0 8px 20px -12px rgba(15,23,42,.20)`, padding 12 10, gap 2: the name 28/800 line height 28 ink; then the values in a column, gap 0: the first 16/700 line height 20 ink (`.k-ft-val`), the second 14/700 line height 20 ink at opacity .72 (`.k-ft-pax`; measures `#525866` on white). Each value: Amount `formatRinggit(amount)` ("RM 131.52"), Dining time (C7), Guests a lucide `user` 16 + "2/4" (gap 4, guests / seats). Dining time at an hour or more is `#BE123C`, opacity 1, either place (`.k30-over`). Tabular figures. b01 T7 (Square, x 156–259, y 454–557): "T7" glyphs y 475–494, "RM 51.42" y 505–517, "21m" y 526–535; T3 (Circle, x 444–579, y 286–421): y 323–343, 353–365, 374–383.
- **Billed** (`.k-ft.bill`): `#EEFAF5`, 1.5px `#6ED4B0`, shadow `0 8px 20px -12px rgba(6,107,73,.20)`, the name ok `#066B49`; otherwise as seated. b01 T6 (x 300–403, y 454–557): "T6" y 475–495, "RM 58.88" y 505–517, "1h 11m" y 525–535 `#BE123C`.
- **Badge** (`.k-ft-stage`, seated or billed only; Bill wins over 1h+): 26 tall, padding 0 8, radius 8, gap 4, an icon 16 and 14/700 text, line height 1, with a 2px white ring round it (`box-shadow 0 0 0 2px #FFF`). Bill: ok fill, white, lucide `receipt`, "Bill". 1h+ (no bill, 60 minutes or more): `#FDE3E9`, `#B01238`, 1px `#FDA4AF`, lucide `clock`, "1h+". Placed: Square and Long, its right edge 12 inside the tile's padding box (1.5 + 12 from the outer right), its centre on the tile's top edge; Circle, centred at 85.4 % across and 14.6 % down (on the rim at 45°). b01: T6's Bill x 337–389, y 442–467 (ring to 440 / 469); T12's 1h+ x 1053–1109 ("1h+" x 1081–1100).
- **Dining ring** (`rim30`, `DiningRingPainter`), seated and billed only, over the tile's fill and border: a 4 px stroke whose centre line runs 2 px inside the tile's outer edge (so it covers the outer 4 px: b01 T3's top pixels 286–289 for a box from 286, T7's right 256–259 for a box to 259), as a rounded rectangle of radius 14 at the centre line (Square, Long) or a circle (Circle). The track: the whole path, `rgba(15,23,42,.08)`, butt caps. The fill: from the top centre, clockwise, `ringPercent` % of the path's length (`PathMetric.extractPath`), round caps; `#64748B` fresh (< 30 min), `#F59E0B` mid (30–59), `#E11D48` over (≥ 60, 100 %).
- **Far view** (C3, `.k30-far`): padding 0; the name only, 13 px on screen (`13 / zoom` in board units), line height 1.2, the state's colour and weight; border 1.5 on screen (`1.5 / zoom`); no values, seats or badge; the ring's stroke 9 board units (its centre line still 2 inside). b24 (35 %): B1's box x 374–435, y 306–342, "B1" glyphs y 320–328.
- **Display order**: `display[0]` first, `display[1]` second (T9b's `TableDisplayChoice`: the older first; a third choice drops the older). Free tiles ignore it.
- `pick` (C4): T9c draws `none` only; `onTap` null → no tap.

### 6. The area switch, the Key and the ⋯ popover

**`FloorAreaSwitch`** (`.k-fl-area-float.k30-areas`): centred on the viewport, bottom 16; white, 1px `#DCE2EE`, radius 14, padding 4, gap 4, shadow `0 10px 24px -10px rgba(15,23,42,.24)`. One button per area in catalogue order: 40 tall, padding 0 16, radius 10, gap 8, no wrap; the name 16/700 ink2, then the occupied count 14/700 ink2 at opacity .75, tabular. The selected: slate `#161C30` fill, white text. b01: x 448–831, y 717–766; Main Hall (on) x 452–567, "Main Hall" x 469–535, "7" x 544–551; "Outdoor" x 588–646, "0" 656–663; "Private Room" x 701–794, "0" 804–811. b21 (four areas, Banquet Hall on): x 376–903; Banquet Hall x 763–896.

**`FloorKeyButton`** (`.k30-keyb`): right 16, bottom 16; 50 tall, padding 0 16 0 14, radius 14, white, 1px `#DCE2EE`, shadow `0 10px 24px -10px rgba(15,23,42,.25)`, gap 8: lucide `info` 18 and "Key" 16/700 ink2; open: slate fill and border, white. Semantics `expanded`. b01: x 1165–1244, y 717–766; icon x 1178–1195, "Key" x 1205–1228.

**`FloorKeyPanel`** (`.k30-keyp`, a dialog in semantics labelled "Key"): above the button, 8 between, right edges aligned; padding 16, gap 12, radius 14, white, 1px `#DCE2EE`, shadow `0 16px 40px -16px rgba(15,23,42,.30)`, no wrap. Rows (`.k30-krow`, centred, gap 16): a label 40 wide 14/700 ink3, then legend items (gap 8: a 10×10 dot, radius 3, and 14/700 ink2):
- "Card": a free dot (`#F8FAFD`, 1.5px `#C5D0E4`) "5 Free", an ok dot "1 Bill" (the area's free and billed counts; no QR, C5);
- "Time": `#64748B` "<30m", `#F59E0B` "30–60m", `#E11D48` "1h+";
- the note "Tile size reflects 2, 4, and 6-top seating" 14/600 ink3.
b23: panel x 963–1245, y 590–708; rows' glyphs y 611–622, 644–655, the note 676–690; "Card" x 979, its first dot x 1034–1044, "5 Free" from x 1053.

**`TableDisplayMenu`** (`.k-prop-pop.k30-pop.k30-more`): under the ⋯ button, its right edge on the button's, its top 52 below the button's (12 between); 368 wide; padding 16, gap 12, radius 16, white, 1.5px `#CBD3E2`, shadow `0 18px 38px -12px rgba(15,23,42,.28)`; enters with the prototype's 140 ms pin-in (none under reduced motion; goldens settled). b36: x 871–1238, y 153–391.
- Head (`.k30-pophd`, centred, gap 8): "Table display" 16/700 ink, a spacer, "Max 2" 14/600 ink3 (glyphs y 176–191).
- Chips (wrap, gap 8; `.k-prop-chip.k30-chip`): 40 tall, padding 0 12, radius 10, 1.5px `#D5DCEB`, `#F6F8FC`, gap 8, an icon 16 and 14/700 ink2; chosen: slate fill and border, white. "Amount" (lucide `banknote`), "Dining time" (`clock`), "Guests" (`user`), in that order. Tap → `tableDisplayProvider.toggle(d)` (T9b's rule: a third drops the older, the last stays); the popover stays open. Semantics `selected`. b36: Amount x 888–988, Dining time x 997–1121, y 205–245; Guests x 888–982, y 254–293.
- Divider (`.k30-popdiv`): 1px `#E2E8F0` across the whole popover (margin 4 −16; b36 y ≈ 309).
- **Edit floor plan** (`.k30-edrow`): 48 tall, margin 0 −8, padding 0 8, radius 12, gap 12: lucide `pencil` 20 ink2, "Edit floor plan" 18/700 ink, a spacer, the tag "Manager" (`.k-tag`: 24 tall, padding 0 8, radius 6, 14/700, `#ECEFF6` / ink2). Tap → close the popover, `_editFloorPlan()` (C4). b36: pencil x 889–907, the label from x 921, the tag x 1148–1222, glyphs y 341–361. **Offline** (`ConnectionOffline`): the row at opacity .45 (`.k30-panel .k-btn:disabled`), no tap, semantics disabled, and under it "Editing the floor plan needs a connection." 14/600 ink3, line height 20, starting at the label's x (32 in), 0 above, the popover growing to hold it.

### 7. The lock KPI (`lock_page.dart` 282–310)

`_Kpis` watches `floorViewProvider`: the first card's value is `tablesOccupiedOfTotal(occupied, total)` when the floor view has a catalogue (C10), else `lockKpiNone`. The doc comment (278–281) drops "occupied tables (T9)". Nothing else on the lock screen changes.

## Strings

New in `app_en.arb` (with `description`), `app_ms.arb`, `app_zh.arb` (translated, `"x-review": "needs a native speaker's review"`), prefix `tables…` (call 20). Reuse `navTables` for "Tables". T9f reuses the header's "Move table" / "Merge" keys.
- Header: `tablesMoveTable` "Move table", `tablesMerge` "Merge", `tablesOptions` "Table options" (⋯'s semantics).
- Tiles: `tablesSeats` "{count, plural, =1{1 seat} other{{count} seats}}"; `tablesBill` "Bill"; `tablesLongStay` "1h+"; `tablesMinutes` "{minutes}m"; `tablesHours` "{hours}h"; `tablesHoursMinutes` "{hours}h {minutes}m"; `tablesGuestsOfSeats` "{guests}/{seats}"; semantics `tablesTileFree` "{name}, free, {seats}", `tablesTileSeated` "{name}, seated, {amount}, {time}", `tablesTileBilled` "{name}, bill printed, {amount}, {time}".
- Zoom: `tablesZoom` "Zoom", `tablesZoomOut` "Zoom out", `tablesZoomIn` "Zoom in", `tablesZoomPercent` "{percent}%", `tablesFit` "Fit".
- Areas: `tablesAreaSemantics` "{area}, {count} occupied".
- Key: `tablesKey` "Key", `tablesKeyCard` "Card", `tablesKeyTime` "Time", `tablesKeyFree` "{count} Free", `tablesKeyBill` "{count} Bill", `tablesKeyUnder30` "<30m", `tablesKeyThirtyToSixty` "30–60m", `tablesKeyNote` "Tile size reflects 2, 4, and 6-top seating" ("1h+" reuses `tablesLongStay`).
- Table display: `tablesDisplayTitle` "Table display", `tablesDisplayMax` "Max 2", `tablesDisplayAmount` "Amount", `tablesDisplayDiningTime` "Dining time", `tablesDisplayGuests` "Guests", `tablesEditFloorPlan` "Edit floor plan", `tablesManagerTag` "Manager", `tablesEditNeedsConnection` "Editing the floor plan needs a connection."
- Empty (C9): `tablesNoneTitle` "No tables set up yet.", `tablesNoneBody` "A manager can add them in Edit floor plan."
- Lock (C10): `tablesOccupiedOfTotal` "{occupied} / {total}".
- `tables_words.dart`: `diningTime(Duration)` (C7), `tableDisplayLabel(TableDisplay)`, `tileSemantics(FloorTableView, now)`.

## Tests

**The shared floor fixture** (`test/helpers/floor_fixtures.dart`, T9b's file; T9c adds these, T9d–T9h reuse them, don't copy):
- `void prototypeT9(Map<String, Object?> json)`: T9 → `seats: 4, shape: 'circle'` (C6). `void addBanquetHall(Map<String, Object?> json)`: appends the area "Banquet Hall" (fixed IDs) with B1–B32 as `apps/pos/database/seeders/catalogs/banquet-hall.json`: B1–B8 `long` 6 seats at x 48 + 192c, y 48; B9–B16 and B17–B24 `circle` 4 at y 264 and 480; B25–B32 `square` 2 at y 696; rotation 0 (T9h's b22 uses the same). `Catalog floorCatalog({bool banquet = false})` = `hungryHouseCatalog(change: …)` with `prototypeT9`, and `addBanquetHall` when asked.
- `List<OrderDocument> b01FloorOrders(Catalog catalog)` and `Future<void> seedB01Floor(AppDatabase db, Catalog catalog)` (stored as the server's, nothing pending), from T9b's `openTableOrderJson`. The prototype's `S.tables` (patched: T2 free, T8 seated, T9 four seats), seated times as `testNow` (2:31 pm) minus the dining time, the lines as `SEED30` / `QR30` (item codes; each line's default options, no surcharge), every line sent, rounds with their `sent_at` and status (Served → `collected`, Preparing → `preparing`), bills by `billAfter(catalog, dineIn, …)`, guests the prototype's (C5):

| Table | Number | Guests | Seated (dining) | Rounds: sent at, status, lines | Bill total |
|---|---|---|---|---|---|
| T12 | T1-0401 | 6 | 1:05 pm (1h 26m) | 1:10 Served 2× COM-001, 2× COM-002; 1:50 Served 2× SID-001, 3× DRK-003 | RM 164.99 |
| T6 (billed, `bill_printed_at` 1:50 pm) | T1-0402 | 2 | 1:20 pm (1h 11m) | 1:24 Served COM-001, COM-002 | RM 58.88 |
| T3 | T1-0403 | 4 | 1:35 pm (56m) | 1:38 Served 2× COM-002, COM-001, PAS-001; 2:05 Preparing SID-003 | RM 131.52 |
| T8 | T1-0404 | 2 | 1:58 pm (33m) | 2:00 Served COM-001, DRK-002 | RM 43.84 |
| T4 | T1-0405 | 3 | 2:02 pm (29m) | 2:02 Served 2× COM-002; 2:10 Served KID-002; 2:24 Preparing 2× DRK-003 | RM 98.76 |
| T7 | T1-0406 | 2 | 2:10 pm (21m) | 2:12 Served 2× DRK-002; 2:22 Preparing DES-002 | RM 51.42 |
| T9 | T1-0407 | 1 | 2:24 pm (7m) | 2:24 Preparing COM-001 | RM 28.80 |

  Prices (fixture, sen): COM-001 2470, COM-002 2580, PAS-001 2470, SID-001 750, SID-003 1180, DRK-002 1290, DRK-003 850, DES-002 1830, KID-002 1610; service charge 10 % on dine-in, SST 6 % (e.g. T3: 112.80 + 11.28 + 7.44 = 131.52). A total off by a sen means the lines carry a surcharge: fix the fixture, not the bill. The numbers are T9c's choice; T9d / T9e may change T3's if a reference shows one (the floor shows none).

**Domain** (`test/features/tables/floor_board_test.dart`): `tableSize` for each shape and a turned Long; `content`, `clamp` (content bigger and smaller than the floor), `fit` (the four checks in §1, an empty area), `step` in and out from a step and from between steps, at the ends, anchored (the anchor's board point stays put); `dotPitch` at .35, .7, 1, 2; `far` at 59.4 % and 60 %; the providers' `select`, `put`, `reset`.

**Screen** (`test/features/tables/tables_page_test.dart`, `pumpPosApp(catalog: floorCatalog(), database: …)` seeded with `seedB01Floor`, landing on Tables):
- the header (title, "Mid Valley Megamall", Move table, Merge, ⋯); Main Hall's twelve tiles, free ones with "2 seats" / "4 seats" / "6 seats", seated ones with their amount and time ("RM 131.52", "56m", "1h 26m"), Bill on T6, 1h+ on T12 only;
- the area switch's counts (Main Hall 7, Outdoor 0, Private Room 0); Outdoor shows O1–O4 free; back to Main Hall keeps its view (pan first, switch, come back: the tile's rect unchanged); leaving Tables and coming back keeps the area and the view;
- a store change redraws: a new open order on T1 (stored) → T1 seated, Main Hall 8; T6's order paid → T6 free;
- the clock moves 5 minutes (`diningClockProvider` over a moved clock) → T3 reads "1h 1m", its badge 1h+;
- Key: opens with "5 Free", "1 Bill" and the Time row; a tap on the floor closes it without opening a table; opening ⋯ closes it;
- ⋯: chips Amount and Dining time on; Guests → Amount drops, tiles read "33m" then "2/4" (T8); Dining time off leaves Guests alone, and Guests then stays on (the last one); the choice survives leaving Tables (the device settings); a tap outside closes the popover; Edit floor plan closes it (T9g's hook called: a test-only override, or no route change); offline: the row is disabled and the line shows;
- zoom: + → "125%", − twice → "80%", Fit → "100%"; − to 50 % → no "2 seats" and no "RM 131.52" found, the names still there (far view); a double tap on the floor → one step in; a drag moves T1's rect by the drag (clamped at the content's edge after release);
- a tap on T1 (free) and on T3 (seated) → the location `/tables/table/<id>`; a drag starting on T3 doesn't navigate;
- no areas in the catalogue → "No tables set up yet." (C9).
- **Lock** (`test/features/lock/lock_page_test.dart`, extend): with the fixture seeded, "7 / 18"; no catalogue, "–".

Runs: `fvm flutter analyze`; `fvm flutter test test/features/tables test/features/lock | tail -n 40`; then the whole `fvm flutter test | tail -n 40`.

## Goldens

`test/goldens/t9c_golden_test.dart`, 1280×800, `golden()` / `matchesApp`, `pumpPosApp` at `testNow` 2:31 pm, Aisyah signed in, online, catalogue `floorCatalog()` (or `banquet: true`), the store seeded with `seedB01Floor`, display Amount + Dining time unless named.

| Golden | Reference | State to set |
|---|---|---|
| `b01_tables_floor` | `b01-tables-floor-plan.png` | Main Hall at Fit (100 %, x 91, y 74), nothing open |
| `b28_sign_in_tables` | `b28-full-service-sign-in-lands-on-tables.png` (pixel-equal to b01 but anti-aliasing) | `signedIn: null`, then `enterPin` Aisyah's PIN: lands on Tables as b01 (the router's `Routes.home`) |
| `b23_tables_key` | `b23-tables-floor-plan-key-open.png` | b01 with the Key open |
| `b36_tables_more` | `b36-tables-more-menu-table-display.png` | b01 with ⋯ open, Amount and Dining time chosen |
| `b21_banquet_hall` | `b21-tables-floor-plan-banquet-hall-32-tables.png` | `floorCatalog(banquet: true)`, Banquet Hall selected (`floorAreaProvider.select`), at Fit (70 %), every B table free |
| `b24_banquet_far` | `b24-tables-floor-plan-banquet-hall-at-35-names-only.png` | as b21, the camera put to `zoomTo(.35)` round the safe rect's middle (≈ x 340.1, y 125.3) |
| `t9c_more_offline` | none (b36's twin) | b36 with `ConnectionOffline`: Edit floor plan faded, the line under it |
| `t9c_display_guests` | none | Dining time and Guests chosen (Dining time first): T8 "33m" / "2/4", T12 "1h 26m" red / "6/6" |
| `t9c_outdoor` | none | Outdoor selected at Fit: O1–O4 free |
| `t9c_lock_occupied` | none (a01's twin) | the lock screen (`signedIn: null`), the fixture seeded: "7 / 18" |

Measured against the references as pixel-rules.md says, with the boxes in Build (b01's tiles: screen = board + (108, 238) at 100 %); the final measurements in `notes-T9c-measurements.md`. T3's lock goldens (no catalogue stored) must not change.

## Expected differences from the references

- **T4 and T9 are not QR tables** (C5, call 16): white seated tiles with a slate ring and ink names, no "3 QR" / "1 QR" badge, no indigo tint or glow; the Key's Card row has no "2 QR" item, so b23's panel is narrower (its right edge stays at x 1245).
- **The top bar's Orders badge** ("3" in b01, "2" in b36) is T15's: none.
- **The ⋯ button while open** takes b36's fill `#E4E8F1` (the prototype's hover over its open state).
- **Dining times tick** each minute (the prototype's are fixed strings); the goldens hold the clock at 2:31 pm.
- **The lock KPI's total** counts every area's tables (18 in the fixture), where a01 reads "7 / 12" (the prototype counts Main Hall's until the floor is first shown).
- **Long amounts scale down** rather than overflow the tile (C8); no reference shows one.
- **Guests on T3, T4, T8, T9** are the prototype's in the fixture (2, 3, 1 on four seats); orders this tablet seats take the seats (call 6).

## Checks before handing back

- `fvm flutter analyze` clean; `fvm flutter test` passes (output `| tail -n 40`); `fvm dart run build_runner build --delete-conflicting-outputs` after the providers (generated files committed).
- Each golden measured against its reference (pixel-rules.md); the measurements in `notes-T9c-measurements.md`; T3's goldens unchanged.
- `grep -rn "T9c\|placeholder" apps/pos-terminal/lib/features/tables | head -n 20`: only the hooks of C4 (`_startMode`, `_editFloorPlan`, the stub page) say which part fills them.
- `git status` lists only `apps/pos-terminal/**` and `docs/plans/pos/notes-T9*.md`.
- Notes "T9c" in `notes-T9.md`: for T9d–T9h, the hooks' places and signatures (C4), the fixture helpers, departures from this map with why.
- The report to the coordinator at most 15 lines, pointing to the notes.

## Asks of T9b

- Name the chosen-values provider `tableDisplayProvider` (`List<TableDisplay>`, `toggle(TableDisplay)`), or say its name in the notes.
- `openTableOrderJson` takes the rounds (sent at, status, line IDs), each line's status, `bill_printed_at` and `guests`, and works out the bill with `billAfter` (dine-in) unless one is given, so the fixture above is one call per table.
- `FloorView` keeps the catalogue's area order and each area's tables in the catalogue's order, and says whether a catalogue is loaded (`FloorView.empty` or a nullable provider value), for the lock KPI's "–" (C10).

## Asks from later parts (folded in by the coordinator after this map was written)

T9g's map (`slice-T9g.md`, "Asks of T9c", items 1–4) needs the floor's viewport to serve the editor too. Build `FloorViewport` and its controller so they can:
- take the editor's options: children, an underlay and overlay in screen px, the safe area, the reach, the dot colours, and a view key per mode and area;
- expose `FloorViewportController` (`view`, `toBoard`, `toScreen`, `middle()`, `reveal()`, `fit()`, `step()`, and the pan / pinch / double-tap calls);
- expose the far view (< 60 %) as a flag.

The ⋯ row's `_editFloorPlan()` is T9g's `openFloorEditor(context, ref)`; it fades while `floorEditBlockProvider` is not null. Draw the floor's own use through the same controller, so T9g only adds options; it adds no second viewport.
