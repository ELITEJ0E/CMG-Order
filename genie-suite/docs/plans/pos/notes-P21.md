# P21 notes (Floor editor: areas, banquet, saving): measured, nothing to build

Tools: the run of notes-P19 (`/tmp/p19/run`, `t9h_golden_test.dart`, 7 goldens, all pass); `pixeldiff.py --all --only b16,b17,b22 --dir /tmp/p19/run --out pixel-p21-before.tsv`; the dialog by `--region 440,380,420,70`. At build: full run to /tmp/p21/base, `--all --dir /tmp/p21/base --out /tmp/p21/base.tsv`.

## Figures (pixel-p21-before.tsv; whole screen)
worst gap / over 2 px / cells: b16 3/7/311, b17 3/3/300, b22 3/4/478. Against pixel-baseline.tsv: b17 and b22 equal, b16 one region fewer (8 to 7, cells 311 as before). No reference: `t9h_area_name_typed`, `t9h_saving`, `t9h_save_offline`, `t9h_save_name_refused`.

## Drift
b17, b22 and three no-reference goldens (`t9h_saving`, `t9h_save_offline`, `t9h_save_name_refused`) byte-equal to the repo's. `b16_add_area` (1 192 px) and `t9h_area_name_typed` (595 px) differ in x 457-589 y 393-407, the name field's hint text: now x 457-535 y 393-406 against R 458-535 y 392-405, 1 px low (gap 1, passes). Cause: a shared field change (`pos_text_field.dart`: P6 5492c94e or P14 f60baadb; not isolated). Also P2's Cancel padding 25.5 to 24 in `add_area_dialog.dart` (9cb20a77): the dialog's buttons hold.

## Gaps over 2 px, cause, fix
All flips of the box finder on a one-cell region; no real gap.
1. b16 x 503-566 y 305-323: the "Add area" title, G read as light-on-dark (63x18) against R dark-on-white (57x15); a crop shows both at the same place.
2. b16 x 709-726 y 453-467 and x 821-835 y 453-463, x 717-725 y 500-507, x 822-832 y 499-507, x 432-439 and 841-848 y 269-276: the area-type or swatch glyph and corner dots, 3 px by flip; same cell class as P16.
3. b17 x 1048-1060 y 125-133, x 1143-1151 y 536-543, x 394-405 y 757-765 and b22 the same three plus x 407-414 y 521-532 (the "occupied" label of a tile, 7x11 against 7x8, same ink #334155, box 0 px beside it): flips as P20.
The save refusal's words stay (notes-T9).

## Fix list
None in lib or test. Files a build touches: none.

## Not a call for the user
Nothing here is a call; notes-T9h-measurements lists nothing.
