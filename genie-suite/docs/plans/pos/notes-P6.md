# P6 notes (order screen: options sheet, edit, notes, cancel): plan, nothing built

Tools: scratch run /tmp/p6/run.sh base = `GOLDEN_OUT=/tmp/p6/base slot test -- fvm flutter test --tags golden test/goldens/t5_golden_test.dart` (18 PNGs, all pass), on the tree with P5's uncommitted edits; `pixeldiff.py --all --dir /tmp/p6/base --only c03,c04,c05,c06,e13 --out docs/plans/pos/pixel-p6-before.tsv`. Per-region figures from `pixeldiff.py <golden> <ref> --max 400`; text rows and the stepper's edges from pixel profiles.

## Figures (pixel-p6-before.tsv; whole screen, so backdrop and fixtures are in)
worst gap / regions over 2 px / differing cells: c03 20/7/1964, c04 12/6/1365, c05 12/4/1354, c06 12/5/1552, e13 18/1/6727.

## Gaps over 2 px or off colour, cause, fix
1. **Quantity stepper 5 px narrow and 1 px short (c03-c06, the sheet's footer).** G outer 1010-1139 x 630-680 (130x50), R 1005-1139 x 629-680 (135x51). Parts: R padding 4 (G 3.5), value cell 44 wide (G 40: `minWidth: button`, `x3` padding), plus button 1095-1134 equal, minus 40 equal. Cause: `PosStepper` `large` in `lib/core/widgets/pos_stepper.dart`: height 50, padding 3.5, value cell min 40. Fix: `large` height 51, padding 4, value cell minWidth 44 (the `guests` style is already 51 / 4 / 135 wide, the same box). The options sheet's counted-option rows also use `large` (item_options_sheet.dart line 351): no reference has one; keep them in step with the Quantity one and say so in the build notes. Moves: c03-c06, t5_item_edit, b32, t9d_item_options_*.
2. **Item note placeholder 3 px right (c03-c06: G 858, R 855; the field's box is equal, 841-1139).** Cause: `PosTextField` large `contentPadding` left 12 (`lib/core/widgets/pos_text_field.dart` line 202); R's is about 9. Also used by add_area_dialog, tax_invoice_dialog, email_receipt_dialog, member_sign_up (other slices' goldens). Fix: measure those goldens' references first in the scratch run; if their text also sits 3 px left in R, change the shared left padding to 9, else give the sheet's field its own inset parameter. Re-measure all large fields: none worse.
3. **Packaging heading (c06) 2 to 3 px low; c03 Drink section 1 px, c04 last section 1.** Text rows of the left pane against R: 0 in the first section, +1 at the second, +2 at the third (c06 rows 575-602 against 573-600 (+2) and the chip 2 low; box detector said 3). Tile pitch equals R (65), so the drift enters between sections (the hairline's margin 24 + 1 + 16, `item_options_sheet.dart` line 85) or in a group's last tile row. Fix: measure the gap between a section's last tile bottom and the next heading in G and R (c06 Toppings to Packaging), then take the difference out of the hairline margin; accept if it ends within 1. Not over the bar at 2, so do it only if the change leaves c03 and c04 equal or better.

## Within 2 px, no work
- Sheet frame, photo (offset 0, 0: box 849-906 x 60-109 equal in c03), title and price, description, close button, Item note label, Selected options rows ("Included" right edge), footer Add to order button (1005-1251 x 710-779, equal box and ink #272687 / #3A31D8), left panel's tick circles (28x28, 144-171 equal), chips (Required (254,243,199), Complete, Optional: fills equal), option tile text rows 0 to +1, right pane rows all within 1 (c03, c04, c05, c06 profiles). c05's two-line title: second line about 1.5 px low (G line height 1.25, R closer to 1.2): inside the bar; try 1.2 with gap 3, keep if the title's box stays within 1.
- Scrim tint: (146,149,156) over the page, equal to R in c03-c06 at the corners and the footer (122/121 differences of 1 at the lowest edge). No fix.
- e13 dialog (box 420-859 equal): title, reason list, radios, Required chip, Keep order and Cancel order buttons all within 1 (text +1 low, the usual). The only wider box is the subtitle's second text: G 91 against R 71 wide because the fixture order id is T1-0421 against R's T-0421 (same cause as c10). Colours exact (card #FEFFFF, tonal button #EBEFF6, disabled Cancel pink #FEFBFB, ink #DA94A5 within 1 step).

## Backdrop and fixtures (not fixed)
- e13: R's backdrop is the checkout screen (no rail, keypad), ours the order screen: its scrim over the top bar reads (132,137,148) in R against our (146,149,156) only because the backdrop under it differs. Accepted, as T5 left it.
- c04, c05, c06: the rail's active category is one row higher in G than R (c04 452 against 506, c05 266 against 320, c06 214 against 268), and the rail's row text colours follow: fixture (the category the test taps), not layout. c03: ticket rows behind the scrim 19-20 px apart (c02's Mild line, as P5), their trash buttons with them.
- Tiny regions at the top (c04 x 947 and 994, y 63): 1-cell glyph boxes in the dimmed top bar behind the scrim.
- t5_item_edit, t5_order_note: no reference; they take fix 1 and 2 (item_edit draws the sheet and TrashButton in the add row; P5's trash colours already apply). Guarded only against getting worse.

## Build order (when told)
1. Re-read the files P5 changed (ticket_line.dart, pos_colors.dart, menu_tile.dart) before any edit; no P6 edit touches them.
2. Fix 1 (`pos_stepper.dart`), then fix 2 after the large-field measurement, then fix 3 if it measures.
3. Scratch run /tmp/p6/<n> of t5, plus t8, t9d, t10 and the other goldens that draw `PosStepper large` or a large field (grep -l), `pixeldiff.py --all --only ... --out pixel-p6-after.tsv`: no golden worse, list the moved ones. Unit/widget tests through the gate with `--exclude-tags golden` for stepper and options sheet tests (a width of 40 may be asserted). No repo golden regenerated.

## Built
- Fix 1: `PosStepper` `large`: 51 tall, padding 4, count cell min 44 (`pos_stepper.dart`).
- Fix 2: `PosTextField` large left padding 9, shared: e16_email_receipt and b16_add_area got better, e14_tax_invoice's field text now 10 px from the box edge against R's 10.5 (was 12.5); no reference disagrees, so no inset for the sheet.
- Fix 3 tried and reverted: hairline bottom margin 16 to 15 took c03 and c06 down but made c04 (cells 1365 to 1537) and c05 worse. The drift is not the same in every sheet (tile heights follow content), so it stays inside the bar (at most 2).
- Tests: `--exclude-tags golden` all pass (1728). No repo golden regenerated.

## Measured (scratch full run /tmp/p6/f3, all 121; pixel-p6-after.tsv)
Against a full run on the P5 tree (/tmp/p6/fbase) only these moved: b16_add_area regions 8>7; b32_item_options_table 6>5 regions, cells 2050>2001; c03 7>5, 1964>1913; c04 6>4, 1365>1310; c05 4>2, 1354>1303; c06 5>3, 1552>1499; e16_email_receipt cells 2764>2761; e14_tax_invoice cells 4646>4655 (+9: text now nearer R, the rest of that screen is another layout). c11 and c12 do not change (the ticket's stepper is not `large`). Against pixel-p5-after.tsv / pixel-p3-fix.tsv (121 covered): nothing worse that P6 caused; b32 and c03 worst 19>20 and e13 +1 cell were already so in fbase (P5's commit), e14 +9 is the one P6 cost.
Moved goldens (none regenerated): c03-c06, b32, t5_item_edit, t9d_item_options_*, b16_add_area, e14, e16, member sign-up and add-area dialogs if their fields draw.

## Fix 3 redone (headings of the options sheet's left pane; pixel-p6-fix.tsv, scratch /tmp/p6fix2, all 121)
- Cause: a priced tile is 60.5 tall in R (name 16 x 1.25 + 4 + price 14 x 1.25 = 17.5, plus 19); Flutter rounded the price line to 18, so every priced row was 61 and each section ran 0.5 per row long. The browser also snaps each section to whole pixels, so a half carries down as a whole one.
- Change (`item_options_sheet.dart`): the price Text sits in a SizedBox of font size x 1.25 (17.5), and each `_GroupSection` is wrapped in `_WholePixelHeight` (height rounded up).
- Section headings against R (c03 / c04 / c05 / c06, 2nd and 3rd): before +0,+1 / 0,0 / 0,+1 / +1,+2; after 0,0 / 0,0 / 0,0 / 0,0. Hairline margin stays 24 + 1 + 16.
- Against pixel-p6-after.tsv only b32, c03-c06 moved: cells b32 2001>1778, c03 1913>1690, c05 1303>1272, c06 1499>1219, c04 1310>1342 (+32); regions over 2 px b32 5>4, c03 5>4, c06 3>2; ink mismatches c03 97>147, c06 65>118, b32 117>167 (text edges between pixel rows). Gate `--exclude-tags golden` all pass (1730).
