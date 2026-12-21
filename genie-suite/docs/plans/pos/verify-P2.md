# Verify P2 (buttons and dialogs)

Verdict: FAIL on the strict letter (g05 regions over 2 px 17 -> 23; f14 "Mark sold out" 4 px wider than R; g05 X missing), otherwise the fixes hold and tests are green.

## Method
Own scratch run (`GOLDEN_OUT=/tmp/vp2 slot test -- fvm flutter test --tags golden test/goldens`: 208 passed), `pixeldiff.py --all --dir /tmp/vp2`: my table equals pixel-p2-after.tsv on every column of every golden. `--exclude-tags golden` through the gate: 1701 passed, All tests passed. (Scratch comparator always passes, so "208 pass" says nothing about the repo goldens; they are stale on purpose, later slices regenerate.)

## Listed fixes, by region against R
- f05 dialog (region 360,95,560,610): 1 region over 2 px, the title (R "T-0418", ours "T1-0418": data, width +11). Cancel (tonal md) within 2 px. PASS.
- g05 dialog (255,155,770,490): worst 5, 21 regions over 2 px, but 19 are 1-cell fragments at the keypad keys' corners (PinPad, P3/P4; same pattern in f07 and g12) and the Save label glyph (-3 left, 2 cells). Dialog box 476 tall = R, title, rows, hint (two lines), Cancel, Save within 2 px (no gap listed). Left: R has a close X circle at the pane's top right, ours none (one-sided region; builder's notes-P2 "Open"). Not matched = FAIL on "each box within 2 px", small.
- g03: no button region over 2 px; those left are the sidebar nav and top bar (other slices). PASS.
- g12, f07: dialog boxes, buttons, text within 2 px; only keypad corner 1-cell fragments (+3/+4, pre-existing, 0 cells changed by P2). PASS.
- f14: rows' "Mark sold out" outlined button 128 wide, R 124 (gap left -4, 5 rows, x 994-1122). Not touched by the diff, same before (worst 50 unchanged). Row text, Refresh menu, foot fade are listed/kept in P2b/P14. FAIL on the bar for that button (suspected: the same 12-inside-the-border padding applies to outlined sm).
- e07, e09, e22, e35 (checkout): buttons within 2 px (e22 footer buttons same box, label differs by the "7" badge; e35 button width -2). Regions over 2 px that remain are ticket data (e07 y 124-417, e09 same) and e35 header, not buttons. Cells down 90 to 120 each. PASS.

## Whole after-run against pixel-p2-before.tsv (and baseline)
Worse than noise (more than 1 extra region over 2 px, or more than about 15 cells): only g05 by region count (17 -> 23, ink mismatches 27 -> 60) while its cells fall 2576 -> 993 and worst gap 37 -> 5. Cause: before, the dialog sat 30 px off so the keypad corners did not cluster; now aligned, the 1-cell corner fragments show. Not a regression in substance.
Noise: f04 (+1 region, +2 cells), f05 (+1 region, -10 cells), f07 (+4 cells), f11 (+15 cells, one-sided +2), f13 (+1 region, same cells), g09 (+1 cell). Everything else equal or better (about 40 checkout goldens, cells down 20 to 120).
Against pixel-baseline.tsv: f04, f11, f12, f13, g04, h02 differ already in p2-before (stale goldens), so p2-before is the right base.

## Behaviour (git diff)
No tap target, onTap, dismissal or barrier change. Changes are: PosButton tonal gets a transparent 1.5 border (md/lg tonal 3 px wider in every screen; sm tonal padding 14 -> 12, so 1 px narrower); callers that added 1.5 or 2 px to make up were reduced (clock, clock_out_staff, open_drawer, manager_approval, find_member, cancel_order, add_area, pick_table, discard/share checks, split_header, check_board, checkout_console, amount_setup); history_table Reprint width; change_pin_dialog layout (title line height 1.2, hint sm inkMuted max 320, gaps 25, pane padding bottom 21, label xs inkMuted, row padding x4).
Risk, not measured: 34 files use a tonal PosButton; those without a reference (e.g. checkout footers, lock, t16 screens) widen 3 px for md/lg. Inside the 2 px bar, but their goldens move; later slices regenerate. change_pin_dialog's error note now uses sm inkMuted max 320 wide too (`noteIsError` text), its error look is not in any reference.
Also added, not asked: `GOLDEN_OUT` scratch comparator in test/flutter_test_config.dart (inert without the env var).

## Not checked
Menus and fields (P2b). Repo goldens against the code (stale by design). Any screen without a reference. Browser/emulator behaviour.
