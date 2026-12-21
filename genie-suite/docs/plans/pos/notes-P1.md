# Notes P1: the tool, the baseline, the shell

## Made
- `tools/pixeldiff.py` (run with `python3`, not `-I`: Pillow and numpy are in the user site). Modes: `G R [--region x,y,w,h] [--ref-region x,y,w,h] [--max N]` (differing regions cut by empty gaps of 5 px in the diff mask; per region the ink box of G and R, gaps, commonest solid inks, flags GAP>2 and INK; regions with ink on one side only are counted apart as "one-sided"); `G R --crop x,y,w,h [--scale n] [--out f.png]` (side by side, golden left); `--all [--only prefix,..] [--out f]` (every golden with a reference, by name prefix `a01_` to `a01-*.png`, plus the shell aliases in the tool).
- `tools/shell-measure.sh`: the shell's goldens by region against their references; output in `pixel-p1-shell.txt`.
- `pixel-baseline.tsv`: 121 goldens measured on the untouched tree (worst gap, regions over 2 px, differing 8 px cells, ink mismatches, one-sided regions). Compare a later run's columns line by line; a golden gets worse when over, cells or one-sided rise. Whole-screen figures are noisy where a screen's data differs from R (fixtures); cells is the steadiest column.
- Ink mismatches are mostly anti-aliasing (the commonest ink of a text box can be an edge tint); open a crop before believing one.

## The shell, measured (before = after: nothing needed fixing)
Shell goldens draw the Tables page, so each is measured by region against the reference that shows the same part:
- top bar vs b01 (y 0-100): worst gap 2, none over. Text 1-2 px right/low, boxes equal.
- side rail vs j01 (x 0-116): every item within 2 px (labels y +1/+2, badge -1); rail 16-104 x 16-784, tile 72x60, colours #161C30 and #3A31D8 exact. The only "over" is the active tile (Tables in ours, Takeaway in j01: a state, not a gap).
- banners: offline vs a06 (48 px, text +1 y), training vs h01 and training+offline vs h02 (62-110, text +1 y, border and fill colours exact): worst 2.
- toast vs c07: height 64 at the same y, pill 40 tall, 67 wide against about 69 (within 2), right edge 774 in both (width differs with the text). R's c07 toast is a different element (`.k-co2-toast`, 1 px white edge at 14 %); the shared toast has none: not changed. Our message weight looks heavier on navy (accepted, P20 row).
- dialog vs a05: panel 560 wide in both, title at 28 px from the panel's top in both, left padding 24, footer 24 px between button and panel bottom; subtitle +1.
So no code change and no golden regenerated. `fvm flutter test --tags golden test/goldens/shell_golden_test.dart`: 8 passed (`p1-shell-test.log`).

## Goldens changed
None.

## Left
- The map's "Train banner height / rail Orders badge: check" are checked: equal.
- Other screens' goldens did not move (no shell change).
