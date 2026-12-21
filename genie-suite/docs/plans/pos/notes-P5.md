# P5 notes (order screen: ticket and menu)

Tools: scratch run `GOLDEN_OUT=/tmp/p5/<n> slot test -- fvm flutter test --tags golden test/goldens/t5_golden_test.dart` (script /tmp/p5/run.sh), `pixeldiff.py --all --dir /tmp/p5/<n> --only c01,c02,c07,c08,c09,c10,c11,c12,j01 --out docs/plans/pos/pixel-p5-<before|after>.tsv`. Baseline /tmp/p5/base = pixel-p5-before.tsv.

Whole-screen figures are mostly fixtures (R has a Popular row, other items, c02's "Mild" line +19 px, rail rows); the real gaps are found by matching cards and lines by content.

## Gaps over 2 px or off colour, cause, fix
1. Menu tile price 2-3 px low against R (name2 to price 30 against 28; row 1 price 202 against 199). Cause: price line 1.5 (27 px) in `MenuTile`; R is the body's 1.45 (26.1) and its glyph sits higher in the line. Fix `lib/features/order/ui/menu_tile.dart`: price height 1.45, gap 2 above and 2 below. After: name +1, price +1 (c01 rows 149/172/200 against 148/171/199).
2. Menu tile content top-aligned when the grid stretches a short tile to a taller neighbour (c09 Pancake Stack 11 px high against R's centred). Cause: Stack loose constraints. Fix `menu_tile.dart`: `Stack(fit: StackFit.passthrough)`.
3. Ticket trash button colours (255,245,247)/(242,184,198) against R (254,242,242)/(254,202,202). Fix: `PosColors.trashWash/trashLine` (core/theme/pos_colors.dart), used by `TrashButton` (ticket_line.dart; also drawn in the options sheet, P6).
4. Ticket empty state 2 px high in circle/title, hint 1 low. Fix `ticket_panel.dart` `_Empty`: hint line 1.45. After: circle, title equal, hint -1.
5. Menu no-match block (c08) 2-3 px low. Fix `menu_grid.dart`: 5 px bottom padding in the centred block.

## Within 2 px, no work
Ticket header, band, "5 items", line rows after c02's Mild line (all within 1), footer total and Pay (+1), rail rows (within 2, same words), card widths (278), c09 sub-line (+2 against R's 172).

## Checked, left as it is
- c11/c12 ticket rows: separators in G (463, 581) follow c02's rows (R c02 444, 563; +19 is c02's Mild line); R's c11/c12 draw the older compact rows (no trash button): accepted, as T5 left them.
- c10: Held orders dialog boxes equal R (T1-0420 for T-0420, tofu "⋯"). c07: toast position, tinted new line, Mild: expected differences. c09 sub-line 2 px low (174 against 172), inside the bar.
- Ticket footer overflow at RM 99,999.99 (notes-T10): not touched, no test added.
- Photo slot c09 Pancake Stack: now centred like R (fix 2).

## Figures (pixel-p5-before.tsv, pixel-p5-after.tsv; whole screen, so fixtures included)
regions over 2 px / differing cells: c01 24/3135 > 19/2885, c02 32/4042 > 29/3820, c07 37/4364 > 34/4147, c08 15/1481 > 12/1426, c09 25/2342 > 16/2122, c10 33/2647 > 22/2616, c11 37/3196 > 28/3160, c12 37/3204 > 28/3168, j01 23/3398 > 23/3401 (+3 cells: Big Breakfast's tall dimmed row now centres its neighbour, R has no such row).
Ink-mismatch and one-sided counts rose (c01 46>61): the boxes now match, so regions split into smaller glyph-edge regions; no solid ink mismatch remains in the ticket or tiles (trash colours now exact).
Real gaps (matched by content): tile name +1, price +1 (were +1, +3); trash fill and border exact; ticket empty state 0/0/-1 (was +2/+2/-1); c08 block now within 1 (was +3/+2/+2).

## Moved goldens (scratch full run /tmp/p5/full against repo PNGs; none regenerated)
Everything that draws the menu tile (x 264-1247, y 149-648): c01, c02, c07, c08, c09, c10, c11, c12, j01, d01-d03, t11_*, h02, h03, h03_back_online_toast, t16_order_training*, t5_* (clear_new_items, no_menu, order_note, item_edit), b02, b29-b34, b37, t9d_*, t9e_*, e13; trash colour: c03, b32, t9d_item_options_takeaway, t5_item_edit. Other differences against the repo PNGs (keypads, locks, checkout, history, a05, g05) are P2 to P4's, not P5's.
Outside P5 the same tile and trash change applies on the table and checkout order screens; their menu boxes follow c01's figures. No full before-run existed to difference the whole suite, so "no golden worse" is shown for P5's nine only.
