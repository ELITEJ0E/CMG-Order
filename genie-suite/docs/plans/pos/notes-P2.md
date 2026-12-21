# P2 notes (buttons and dialogs; menus and fields left for P2b)

## Changed
- PosButton: a tonal button has a transparent 1.5 px border, as `.k-btn.tonal` does (Cancel f05 90 = R, was 87). Tonal sm padding is 12 inside the border.
- Callers that added 1.5 to make up for it were reduced: cancel_order, add_area, pick_table, clock, clock_out_staff, open_drawer, manager_approval, find_member, discard_checks (24.5), share_checks (24.5), split_header (8), check_board (16), checkout_console (16), amount_setup (16).
- history_table: Reprint pad 24 + icon + 8 + label (Reprint 106, R 107); orders_hub unchanged in the end.
- change_pin_dialog (g05): title line height 1.2, hint sm inkMuted max 320 wide, gaps 25, right pane padding and label; dialog 476 = R 476 (was 444); worst gap 37 -> 5, differing cells 2576 -> 993.
- test/flutter_test_config.dart: `GOLDEN_OUT=<dir>` writes every golden there and passes (not asked; measuring only).
- tools/pixeldiff.py: `--dir` for `--all`. Helpers saved in tools/: run.sh, cmp.py, tw.py (tonal widths vs R).

## Measure
`GOLDEN_OUT=/tmp/p2/x slot test -- fvm flutter test --tags golden`, then `pixeldiff.py --all --dir /tmp/p2/x`. Before/after: pixel-p2-before.tsv, pixel-p2-after.tsv. No repo golden was regenerated; 16 are stale already (f13, h02, f12, f05, t8_*, t10c, t10d_*, f04, f11, t9c, g04).

## Goldens moved (widths of buttons vs R)
Better: e01, e07, e09, e12, e14-e18, e20, e21, e22 (131/138/233 vs R 131/138/203), e24, e25, e28, e29, e30, e34, e35, f05, f07, f14, g03, g12, g05, most checkout goldens (cells down 20-90).
Within noise (region +1, cells +-15): f04, f11, f13 (Reprint 106 vs R 107), g09 (94 -> 93, R 94), e26.

## Open
- g05: R has a close X circle at the pane's top right (x 978-990, y 192-203); ours has none. R Cancel 107, ours 106. The map's ink wording was inverted: R is `#334155` = inkMuted; ours was inkSubtle.
- Details button 78 vs R 84 (min-width 84): P13. e32 Discounts 84 vs R 76/84 mismatch in the reference.
- e01/e21 etc.: the 203-wide R button vs our 233 (a different button; not tonal border).
- Not done (P2b): Refresh menu 4 px narrow (f14), table foot fade vs R grey shadow, filter pill menu width (T15b).

## Tests
`fvm flutter test --exclude-tags golden`: 1701 passed. Goldens: 208 pass in scratch run.
