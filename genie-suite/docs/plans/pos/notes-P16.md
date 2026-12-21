# P16 notes (Floor board): measured, nothing to build

Tools: `GOLDEN_OUT=/tmp/p16/run slot test -- fvm flutter test --tags golden test/goldens/t9c_golden_test.dart test/goldens/t9_fixes_golden_test.dart` (14 PNGs, all pass, tree as of P14 plus P13's uncommitted `pos_dialog.dart`); `pixeldiff.py --all --only b01,b21,b23,b24,b28,b36 --dir /tmp/p16/run --out pixel-p16-before.tsv`; regions from `pixeldiff.py <golden> <ref> --max 400`. At build: full run to /tmp/p16/base, `--all --dir /tmp/p16/base --out /tmp/p16/base.tsv`.

## Figures (pixel-p16-before.tsv; whole screen)
worst gap / regions over 2 px / differing cells: b01 4/4/693, b21 2/0/593, b23 5/5/796, b24 2/0/371, b28 4/4/693, b36 4/7/763. No reference: `t9c_display_guests`, `t9c_more_offline`, `t9c_outdoor`, the four `t9_fixes_*`, `t9c_lock_occupied` (P3's).

## Drift
None. Against the repo's PNGs all 13 goldens other than `t9c_lock_occupied` are byte-equal (0 px differ). `t9c_lock_occupied` differs 24 424 px (x 49-1039, y 219-603): P3's lock and the Queue counts, regenerated in P3, not here.

## Gaps over 2 px, cause, fix
All recorded, none ours.
1. b01, b28, b23, b36 region x 661-763 y 285-346: R's table T4 has a "3 QR" badge, tinted fill (#F3F5FF) and blue name; ours is a plain table. QR orders are not built (slice-T9c "C5"; notes-T9c-measurements: "2 QR" legend missing, expected). Kept.
2. b23 x 1122-1233 y 608-626: the key's "2 QR" legend item missing, same cause. Kept.
3. Single-cell regions at x 675-685 y 418-425 and 586-593, x 571-582 y 531-538 (4 to 8 px wide, 1 to 2 px tall): the table ring's anti-aliased dots and a tile's amber dot; flip of the box finder on a 1-cell sliver. Not gaps (the tiles' boxes match within 1).
Tiles, zoom pill, area switch, header, "⋯" menu (b36, 0 px by T9c, 4 now only from item 1) hold at 1 px.

## Fix list
None in lib or test. Files a build touches: none.

## Not a call for the user
The QR badge and legend are recorded departures (slice-T9c, notes-T9c-measurements); no ADR or deviation puts them to the user.
