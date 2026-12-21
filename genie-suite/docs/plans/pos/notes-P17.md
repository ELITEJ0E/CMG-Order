# P17 notes (Table's ticket): measured, nothing to build

Tools: `GOLDEN_OUT=/tmp/p17/run slot test -- fvm flutter test --tags golden test/goldens/t9d_golden_test.dart` (10 PNGs, all pass); `pixeldiff.py --all --only b02,b29,b30,b32,b33,b34 --dir /tmp/p17/run --out pixel-p17-before.tsv`; ticket panel by `--region 850,70,430,730`. At build: full run to /tmp/p17/base, `--all --dir /tmp/p17/base --out /tmp/p17/base.tsv`.

## Figures (pixel-p17-before.tsv; whole screen)
worst gap / over 2 px / cells: b02 78/18/3428, b29 52/16/2157, b30 78/20/3519, b32 20/4/1778, b33 79/26/3061, b34 78/18/3478. The 78s are the menu column: ours opens on Combo Meals with no Popular row, R on Popular (notes-T9d "Not compared", notes-T5 "Expected differences"); title "Combo Meals" against "Popular" (x 265-439 against 265-361), a rail of 10 rows against 11, the card grid shows other items.
Ticket panel alone (x 850-1280): b02 worst 2 px, 0 over; b34 worst 2, 0 over; b30 5 px, 1 over; b33 (menu card) and b29, b32 as in T9d.

## Drift
Against the repo's PNGs: b02, b29, b30, b33, b34 and the four with no reference differ in x 264-1247 y 149-568 (b32 and t9d_item_options_takeaway x 143-1247 y 52-766). Cause: P5 (15d003e4, `menu_tile.dart` price line 1.45, gap 2, `ticket_line.dart`, `ticket_panel.dart`; its notes item 1, "tile name +1, price +1 against R") and the trash colour (b32, `t9d_item_options_takeaway`). Moves toward R. The ticket panel stays at T9d's 2 px.

## Gaps over 2 px, cause, fix
1. Menu column (about 14 regions, 2 to 78): fixture, above. Kept.
2. b30 x 1217-1239 y 634-644 (16x4 against 8x4, faint ink #ECC7D0): trash button's lower edge sliver; the same sliver class as x 1242-1251 y 307-382 (4x29, ink #FDCACA, R only) on b02, b30, b34: the trash button's 1 px border on the panel's edge in R. Flip of the box finder on a pale pink fill; boxes within 1. Not a gap.
3. b32 (5 px, T9d: not ours): Quantity stepper 5 px narrower, R's commit 4 px past the pane. T5's, as in c03 to c06, recorded. Kept.
4. b33: `PosMenuCard` subtitle line height 1.5 against R's 1.45: recorded in notes-T9d, shared. Kept.
5. Ticket text lines 2 px high from the second sent line down: R's 16 px lines are 23.2, ours 23 (notes-T9d). Recorded; same as P5's.
No colour mismatch other than the recorded flips.

## Fix list
None in lib or test. Files a build touches: none.

## Not a call for the user
Popular row and demo items: notes-T5; the rest notes-T9d. No ADR or deviation sends them to the user.
