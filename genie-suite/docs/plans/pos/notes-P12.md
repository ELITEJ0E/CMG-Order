# P12 notes (End of day, Day closed): plan, nothing built

Tools: scratch run of the file on the current tree (only pnpm-lock.yaml modified): `GOLDEN_OUT=/tmp/p12/run slot test -- fvm flutter test --tags golden test/goldens/t7_golden_test.dart` (26 PNGs, all pass); `pixeldiff.py --all --only g01,g02,g07,g08,g10 --dir /tmp/p12/run --out pixel-p12-before.tsv`; regions from `pixeldiff.py <golden> <ref> --max 300` (flags `GAP>2`, `INK`), crops with `--crop`. At build: full run to /tmp/p12/base, `--all --dir /tmp/p12/base --out /tmp/p12/base.tsv`.

Five have a reference: g01, g02, g07, g08, g10. No reference: `t7_eod_offline`, `t7_eod_drawer_open`.

## Figures (pixel-p12-before.tsv; whole screen)
worst gap / regions over 2 px / differing cells: g01 112/10/1614, g02 2/0/951, g07 112/7/1276, g08 112/10/1612, g10 2/0/949.

## Gaps over 2 px or off colour, cause, fix
g02 and g10 (Day closed card, circle, Z card, buttons, lock): within 2 px, no region over; the 33 ink flags are glyph tint (same boxes). Nothing to fix.

g01, g07, g08: the head, the Day summary card (rows, Close day, Print summary) and every row's icon, title, line, button and "Done" / "Auto" are within 1 to 2 px of R at the same offset. Every flagged region is one of three recorded departures:
1. **Fourth Pre-close row, "Drawers counted" (g01/g08 x 291-572 y 416-572 and all rows below, g07 y 447-593; 54 px, 56 in g07 where rows are 56 tall).** Ours lists it, R has three rows. The "worst 112" is this shift counted twice (a row and its button). Rows below sit R + 54 (g01) exactly. notes-T7 "Departures" and slice-T7 line 259: the server's check blocks on it (call 12), the prototype has none. Kept; it is also P11's g09 difference (the End of day behind the scrim lists the same four rows).
2. **Row 2 wording (g01/g08 x 351-538 y 525-572 and the button x 739-839).** R "7 open tables", "View tables"; ours "7 orders not paid", "View orders". slice-T7 lines 72, 259, 320, 337: the check's items carry no order type; "View tables" is left for T9 once they do (B-slice contract change). Fixture/contract, not layout.
3. **Header button (g01/g08 x 1036-1166 y 122-141, g07 x 1054-1180 y 108-155).** R "Simulate all clear" / "Show 3 open" (the prototype's own demo switch); ours has none. slice-T7 lines 78, 260: left out on purpose.
4. Ink flags on the remaining regions: glyph anti-aliasing (same ink colour, different pixel counts), as P10 and P11.

## No reference and the repo's PNGs
All seven goldens are pixel-identical to the repo PNGs in `test/goldens/` (0 px). `t7_eod_offline`, `t7_eod_drawer_open`: no reference, so no layout change (no prototype value to cite).

## Fix list
None in lib or test.

## Not a call for the user
All three are recorded in slice-T7 and notes-T7 "Departures"; no ADR or deviation puts them to the user. Matching R would mean dropping a server-blocking check, or a contract change (T9's), or a prototype demo control: not this slice. P11's g09 and g01's "offset 54 fixed in T7" are the same row.

## Build order (when told)
1. Full scratch run /tmp/p12/base, `--all` to /tmp/p12/base.tsv; re-read files changed since (git status).
2. Nothing to edit unless the rebuilt baseline shows a new gap.
3. Scratch run /tmp/p12/after; `--all` against base.tsv: none of the 121 worse; the 7 PNGs equal the repo's; pixel-p12-after.tsv; `--exclude-tags golden` once through the gate. No repo golden regenerated.
