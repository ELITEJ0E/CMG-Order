# P11 notes (Cash & Setup pages): plan, nothing built

Tools: scratch run of the file on the current tree (P8's uncommitted `paid_parts.dart`, `email_receipt_dialog.dart`, `tax_invoice_dialog.dart` in; none is drawn by these goldens): `GOLDEN_OUT=/tmp/p11/run slot test -- fvm flutter test --tags golden test/goldens/t7_golden_test.dart` (26 PNGs, all pass); `pixeldiff.py --all --only f06,g13,g03,g04,g05,g06,g09 --dir /tmp/p11/run --out pixel-p11-before.tsv`; regions from `pixeldiff.py <golden> <ref> --max 1000` (flag `GAP>2`, `INK`), crops with `--crop`. At build: full run to /tmp/p11/base, `--all --dir /tmp/p11/base --out /tmp/p11/base.tsv`.

Seven have a reference: f06, g13, g03, g04, g05, g06, g09. No reference: `t7_drawer_closed`, `t7_side_rail_cash_setup`.

## Figures (pixel-p11-before.tsv; whole screen)
worst gap / regions over 2 px / differing cells: f06 3/1/836, g13 2/0/738, g03 22/12/1264, g04 16/3/902, g05 4/5/971, g06 2/0/826, g09 26/5/1064.

## Gaps over 2 px or off colour, cause, fix
The Cash & Setup panes and every dialog are within 1 px of R, colours exact. Every flagged region is a tool artifact, a fixture or a recorded departure:
1. **f06 (#45, x 394-411 y 112-130, 3 px).** One glyph of the title where the box finder's background flips (G dark-on-white read as white-on-dark); same 14x18 box, same ink count. Artifact, no fix.
2. **g05 (#15, #16 step circles 29 against 33 wide; #78 "PIN" of "Save new PIN", 3 px).** Circles: same flip, crop shows equal circles. Label: the whole "Save new PIN" box is within 1 px; ours has more white pixels (128 against 78): glyph tint on the light disabled primary button, the P2 button's, not a gap. Dialog height, heading gap, hint wrap and the three step cards are within 1 px (P2's g05 fix holds). #89/#95 are the backdrop's icon glyph (same flip).
3. **g04 (#1, #2, #9, #20, #31, #32, #43, #50; up to 16 px).** All on the right of the panel: "Not available yet" beside the disabled switches (notes-T7 "Departures"), the Layout row after Language (T1: Top bar / Side rail, ours), 中文 as tofu (accepted, notes-T7). The rail, the heading, the card, the Training / Offline / Menu sync / Counter / Language rows, the Sync now button and the EN / BM chips are within 1 px. Departures recorded; no fix.
4. **g09 (12 regions, 26 px).** The dialog (title, rows, avatars, "In since", Done, shadow) is within 1 px. The regions are behind the scrim: ours lists the 4-row pre-close block (one green) from `hubClockEntries`' End of day, R's the 3 amber rows then "Ready & automatic" 54 px higher. P12's screen (g01/g07 refs) and the fixture. No fix here.
5. **g03 (12 regions, 22 px).** The dialog (title, Counter select, six ledger rows, footer) is within 1 px. The regions are the lock behind it: R has the logo, "Monday, 30 November 2026", counts (7 / 18, 3, 3, 2), the scanner banner; ours has no logo, the fake clock's date, "-" in the tiles, no banner. Fixture of the test's lock (`signedIn: null`, no hub data); P3's lock goldens carry the lock's layout. A test-only fixture change could show R's state (seed the tables, orders and queue counts, the logo, a scanner status), but no layout is wrong: not proposed unless you want it.

No P11 fix is needed in lib. None touches `pos_dialog.dart`, `paid_parts.dart`, `email_receipt_dialog.dart`, `tax_invoice_dialog.dart` or `tax_invoice_status.dart`.

## No reference and the repo's PNGs
- `t7_drawer_closed`, `t7_side_rail_cash_setup`: identical to the repo PNGs (0 px). No change.
- Also identical: f06, g13, g06.
- `g04_counter_modes` differs by 678 px (x 711-816 y 216-231): "Not available yet" beside Training is gone (the Training switch is on offer, notes-T16b section 7). Stale, to regenerate.
- `g05_change_pin` (179388 px, dialog 241-1056 x 153-703): P2's dialog fix (447 against 477 tall). `g03_summary_report` (16082 px, lock backdrop and ledger labels 1-2 px): P3's lock changes (kitchen queue count, footer). `g09_clock_out_staff` (942 px, "Clock out" labels 1 px): P2 buttons. All explained by earlier slices; each is "regenerate" in the slice row's terms only if the user agrees to regenerate (rule: never regenerate a repo golden in a worker).

## Not a call for the user
The Layout row, "Not available yet" and 中文 tofu are in notes-T7 and T1; the stale g04 is in slice-P. No ADR or deviation puts any of it to the user.

## Build order (when told)
1. Full scratch run /tmp/p11/base, `--all` to /tmp/p11/base.tsv; re-read files changed since (git status: P8's files).
2. Nothing to edit in lib. Optionally (not planned) a test-only fixture for g03's lock.
3. Scratch run /tmp/p11/after; `--all` against base.tsv: none worse; list the 9 PNGs that differ from the repo's (g03, g04, g05, g09 expected); pixel-p11-after.tsv; `--exclude-tags golden` once through the gate. No repo golden regenerated.
