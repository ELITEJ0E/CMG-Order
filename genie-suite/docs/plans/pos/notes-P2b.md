# P2b notes (menus and fields): plan, nothing built

Baseline: P2's scratch run `/tmp/p2/b7` (208 goldens, GOLDEN_OUT) and `pixel-p2-after.tsv`. Reference crops cut with `pixeldiff.py --crop`. A build ends with `tools/run.sh p2b` (scratch run, `--all`, cmp against before) and the list of moved goldens below. No repo golden regenerated.

## Findings so far (measured on b7 images, before any edit)
1. **f14 "Mark sold out" row button**: G 128x40 (x 994-1122), R 124x40 (x 998-1122), 5 rows, same height and right edge: 4 px of width. The same box is the "Refresh menu 4 px narrower" of notes-T15b (that note's menu = the table's action column, not the footer: the footer Refresh button 924-1040 matches R within 1). Widget: `PosButton` outline/sm via `availability_table.dart` line 284 (`IntrinsicWidth`); column `action = max(173, button + 2*14 + 4 + 2*side)` (line 115). Probable cause: outline sm side padding 2 px too wide (border 1.5 + padding, as P2 found for tonal). Measure: `tools/tw.py`-style widths of every outline sm button in R vs G (f14, f13 "Details", f04) and PosButton's sm padding; fix PosButton once, then re-fit `_Columns.action`.
2. **f14 table foot**: G fades the last row to white (ShaderMask in `core/widgets/scroll_fade.dart`, used at `availability_table.dart` line 48, also ticket panel and category rail); R shows the row under a soft grey vertical gradient (about 20 px, ending in the dialog's foot rule at y 562), the toggles still visible through it. Measure: R's column of pixels at x 300 and x 1000, y 540-565 (the gradient's start/end colours); G the same. Fix: a new `ScrollFade` variant (a grey-to-transparent overlay in place of the dstIn mask) for the availability table only, so the ticket and rail goldens (c01, c02, j01, which have R fades) do not move; check them in `cmp.py`.
3. **f14 / f11 / T15b pill menu** (`core/widgets/pill_menu.dart` `showPillMenu`, caller `availability_dialog.dart` ~line 354, `orders/ui/history_filter_bar.dart`): its width is the pill's, at least as wide, `IntrinsicWidth`; R's menu is not on a golden (closed in f14, f11). Measure: the open state's width needs a scratch set-up (R's `f11` filter pill open if the prototype shows it; else the CSS min-width of `.k-pill-menu` in the prototype page). To decide at build: if R has no open menu image, the width cannot be passed by measurement and is dropped to "no reference" in the notes.
4. **c11 / c12 `PosDialog` menu card ("Takeaway", Clear new items, Cancel order)**: measured now, within 1-2 px (panel and both rows), no work. `PosMenuCard` itself (`core/widgets/pos_menu.dart`): measure at build on c11 only, plus staff_menu (g15).
5. **c11 ticket stepper** (`PosStepper`, 64x53 box): G 280-344 x 494-547, R 280-343 x 488-539: x within 1, y offset is the ticket line's position (row content differs by fixture), not the widget: measure the stepper's own box (width 64, height) at build; c03-c06 steppers belong to P6.
6. **Fields and lists with no gap known yet** (measure at build, fix only over 2 px): `PosTextField` on g05 / a05 / e12 offline reason (field box, label, border colour), `PosSwitch` on f14/g04 (track 44x24 G against R 36x27 in f14 at x 154-204: G 44x24, R 36x27 incl. shadow; the toggle columns at x 362-460 inside 2 px of R), `PosSegmented` (g04 counter modes, e22), `PosChoice` and `ReasonList` (f05 reason list, e13, e18).
   - f14 switch: G 157-201 x 540-564 (44x24), R 162-198 x 538-565 (36x27) in the first column; looks like R's switch is drawn with a thumb shadow and a narrower box: measure from a crop of both, then correct `PosSwitch` size (all goldens with switches: f14, g04, h02, t9d).

## Order of work
1. Measure each item above on b7 (script: pixeldiff regions, one per widget).
2. Fix PosButton outline/sm (1), then PosSwitch if confirmed (6), ScrollFade foot (2), pill menu (3).
3. `tools/run.sh p2b`, cmp vs before; no golden line may get worse; list moved ones here.

## Moved goldens
(to fill at build)

## Built
- `PosButton` sm: a bordered one without custom `colors` (secondary, tonal, danger) pads 12 inside its 1.5 border (was 14, tonal only); primary and custom-colour buttons (the training banner's End training, the toast's Undo) keep 14. f14 "Mark sold out" 124 = R, was 128; the banner button (R 108) kept.
- `ScrollFade(shadow: true, extent: 24)`: a grey gradient (0x1A0F172A at the foot) over the foot while more is below, no fade of the row; used by `availability_table.dart` only. Foot colours (575, 580-604) 247/237/233 against R 247/238/232 pixel for pixel within 1; ticket and rail fades untouched.
- g05: `DialogCloseButton(background: surfaceTonal)` at the right pane's top 16, right 16 (R circle 964-1003 x 178-216, glyph #334155); closes like Cancel, ignores taps while saving. Glyph now matches R's box.
- Not changed: the T15b pill menu (R has no open menu image; the closed pill matches), `PosSwitch` (48x28 on f14, columns within 2 px; the 44x24 vs 36x27 boxes I noted earlier were the photos), c11/c12 menu cards (within 1-2 px), `PosStepper`.
- Not measured further (no gap found where an R image exists): `PosTextField`, `PosSegmented`, `PosChoice`, `ReasonList`: f05/e13/g04 regions are fixture differences.

## Moved goldens (scratch run /tmp/p2/q2 vs b7; repo goldens not regenerated)
f14_item_availability, g05_change_pin, t15b_offline, t15b_sold_out. `--all` vs b7: none worse; f14 cells 2497 to 2479, one-sided 22 to 14; g05 993 to 991. Tests: 1701 non-golden pass; 208 goldens pass in scratch.
