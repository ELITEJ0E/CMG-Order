# P20 notes (Floor editor: tools and approval): measured, nothing to build

Tools: the run of notes-P19 (`/tmp/p19/run`, `t9g_golden_test.dart`, 12 goldens, all pass); `pixeldiff.py --all --only b12,b13,b14,b15,b25,b26 --dir /tmp/p19/run --out pixel-p20-before.tsv`. At build: full run to /tmp/p20/base, `--all --dir /tmp/p20/base --out /tmp/p20/base.tsv`.

## Figures (pixel-p20-before.tsv; whole screen)
worst gap / over 2 px / cells: b12 3/3/474, b13 3/2/492, b14 3/2/519, b15 3/2/486, b25 3/1/451, b26 3/2/439. Identical to pixel-baseline.tsv. No reference: `t9g_edit_approval`, `t9g_drag_aligned`, `t9g_drag_overlap`, `t9g_stamp_ghost`, `t9g_locked_toast`, `t9g_deleted_toast`.

## Drift
11 of 12 goldens byte-equal to the repo's PNGs, the six with a reference included. `t9g_edit_approval` differs 1 738 px in x 444-836 y 361-590, the approval card: each reason row's lower edge is 1 px higher, the lines 1 px shorter (x 446-568 y 463-470 against 463-469). Shared approval card and dialog changes (P2's `manager_approval.dart`, P13's `pos_dialog.dart`); 1 px, no reference. The repo's PNG stays until a user-approved regeneration.

## Gaps over 2 px, cause, fix
All are one-cell regions where the box finder flips between ink and background; none is a gap.
1. b12, b26 x 1048-1060 y 125-133 and b13, b14, b15 x 1086-1097 y 125-133: the "Add table" heading's last glyphs, G taken as light-on-navy (bg #0F172A) against R dark-on-white; T9g measured this heading at 1 px.
2. b12, b17 x 1143-1151 y 536-543: a 5x6 against 2x3 faint ink; a tile's edge dot.
3. b12 to b15, b25 x 394-405 y 757-765 (b26 x 555-566): the select/hand switch's lower rim, bg #161C30 in R; the "Select" and "Hand" labels are 0 px by T9g.
The bar's "Undo" and "Discard" text stays at 1 to 2 px (accepted, notes-T9g-measurements); light-on-navy glyphs heavier in Flutter (accepted). Colours: no mismatch beyond the flips above.

## Fix list
None in lib or test. Files a build touches: none.

## Not a call for the user
Accepted in notes-T9g-measurements and slice-P's P20 row.
