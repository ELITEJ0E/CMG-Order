# P18 notes (Sent lines, table order menu, table checkout): measured, nothing to build

Tools: `GOLDEN_OUT=/tmp/p18/run slot test -- fvm flutter test --tags golden test/goldens/t9e_golden_test.dart` (10 PNGs, all pass); `pixeldiff.py --all --only b31,b35,b37,e21,e34,e35 --dir /tmp/p18/run --out pixel-p18-before.tsv`; ticket by `--region 850,70,430,730`. At build: full run to /tmp/p18/base, `--all --dir /tmp/p18/base --out /tmp/p18/base.tsv`.

## Figures (pixel-p18-before.tsv; whole screen)
worst gap / over 2 px / cells: b31 79/18/2846, b35 79/14/1772, b37 79/34/3288, e21 15/4/1759, e34 3/2/1544, e35 6/8/1431. The 79s are the menu column behind the dialog and menu (as P17: Combo Meals, no Popular row).
Ticket panel alone: b31 worst 3 px (2 over), b37 19 px (9 over), b35 not run (dialog over a scrim).

## Drift
Against the repo's PNGs: b31, b37 and four no-reference ones differ in x 264-831 y 149-568 (P5's menu tile, as P17, toward R); b35 and `t9e_void_order_approval` 2217 px in x 728-1040 y 324-552 (P4's approval card); e21, e34, e35 3278, 3684, 7401 px in x 17-871 y 30-770 (bill and ticket text; P5's ticket line and P7's whole-order bill row change are the candidates, not isolated). All stay at the figures T9e recorded.

## Gaps over 2 px, cause, fix
1. Menu column: fixture. Kept.
2. b37 ticket behind the scrim: the footer chip, "Sent" rows and "6 items" row sit 3 px high (x 902-1065 y 493-608), chip 98 against 78 wide: the cumulative 23.2 against 23 line drift (notes-T9d, notes-T9e "2 px low as b02"), the width is the box finder on the scrimmed light chip. Recorded.
3. e21 x 62-237 y 513-550, 470-510, 740-762: ticket items 3 px high (T9e: "fifth line 3 px high, same 23.2 drift"); the footer row 15 px left: no "Farah Z. (Gold)" label (T11 member, expected in T9e). Recorded.
4. e35 x 481-603: LCD amount 3 px narrower and Tax invoice / No receipt buttons 4 px narrower (T6's, T9e); subtitle 6 wider, `T1-0420` for `T-0420` (fixture). x 661-687: the success check's box flips on its green fill. Recorded.
5. e34: 3 px, LCD "RM 151.60" narrower (T9e). Recorded.
Inks: Paid card row labels #334155 against R #4B5565, T6's and in approved e15 (T9e). Kept.

## Fix list
None in lib or test. Files a build touches: none. Item discount toast words: not this pass (slice-P).

## Not a call for the user
All recorded in notes-T9e-measurements, notes-T6, notes-T11, notes-T5; no ADR or deviation puts them to the user.
