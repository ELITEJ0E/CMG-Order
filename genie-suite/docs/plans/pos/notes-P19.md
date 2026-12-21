# P19 notes (Move and merge tables): measured, nothing to build

Tools: `GOLDEN_OUT=/tmp/p19/run slot test -- fvm flutter test --tags golden test/goldens/t9f_golden_test.dart test/goldens/t9g_golden_test.dart test/goldens/t9h_golden_test.dart` (29 PNGs, all pass, shared with P20 and P21; tree as of P14 plus P13's `pos_dialog.dart`); `pixeldiff.py --all --only b03,b04,b05,b06,b07,b08,b09,b10,b11 --dir /tmp/p19/run --out pixel-p19-before.tsv`; regions from `pixeldiff.py <golden> <ref> --max 400`. At build: full run to /tmp/p19/base, `--all --dir /tmp/p19/base --out /tmp/p19/base.tsv`.

## Figures (pixel-p19-before.tsv; whole screen)
worst gap / regions over 2 px / differing cells: b03 3/3/749, b04 3/2/519, b05 3/2/564, b06 4/4/723, b07 3/2/519, b08 3/3/756, b09 3/3/752, b10 3/3/797, b11 4/3/684. Identical to pixel-baseline.tsv line for line (the ones checked: b03, b04, b05, b06, b08, b11).

## Drift
None. All nine goldens and `t9f_merge_discount_refused` are byte-equal to the repo's PNGs (0 px differ).

## Gaps over 2 px, cause, fix
All recorded, none ours.
1. b03, b08, b09, b10 x 608-763 y 281-410 and y 449-536 (up to 5 px tall): R fades the QR tables (T4 and the like: fill #F3F6FC, ink #A9A7EC); ours rings them as ordinary tables. Recorded: notes-T9f-measurements ("T4 and T9 have a ring where R fades them (not QR tables: expected)"). QR orders are not built (slice-T9c C5).
2. b04, b05, b07 x 661-763 y 289-346 (3 px narrower, fill #F7F9FC against #F3F6FC); b06, b11 x 661-763 y 285-346: the T4 "3 QR" tile, same cause. Kept.
3. b04, b05, b07 x 1039-1055 y 472-495 (13 against 16 wide): the faded T12 name's left glyph edge; a crop shows both at the same place. Box finder on faded ink. Not a gap.
4. Single-cell regions (b03, b08, b09, b10 x 571-582 y 531-538, x 610-618 y 535-546, x 743-750 y 535-542; b06, b11 x 675-685 y 418-425 and 586-593): ring dots and a tile's amber dot, boxes flip on a 1-cell sliver (as P16). Not gaps.
The step line, chips, Cancel and Confirm, toast and header hold at 1 px (notes-T9f-measurements).

## Fix list
None in lib or test. Files a build touches: none.

## Not a call for the user
The QR fade is recorded in notes-T9f-measurements and slice-T9c; no ADR or deviation puts it to the user.
