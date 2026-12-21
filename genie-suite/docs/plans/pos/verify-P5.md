# Verify P5 (order screen: ticket and menu)

PASS. Own scratch golden run (121 goldens, /tmp/v5/g, all.tsv at /tmp/v5/all.tsv) and `--exclude-tags golden` (1724 passed, 1 skipped) both green.

## 1. Own measurements (G against R, by region)
- c01 menu tile row 1 (y 140-222 box): name top +1, price bottom +1, card tops 140/140, 255 vs 254 (+1). Rows 3 and 4 differ by 2 to 12 px because the fixtures differ (R has Classic Beef Burger, Cafe Latte; G has Big Breakfast with a reason line); seen in a crop, not a tile gap.
- c01 ticket empty state (840,230 440x300): worst gap 1, no region over 2 px.
- c08 no-match block (264,140 700x500): worst gap 2 (block at -1/-1), 0 regions over 2 px.
- c09 tile text: name and price +1/+2 (bottom edge of name box +2, top +1); card sub-line gap +/-1. Pancake Stack photo/sub-block regions 2-3 px (#3 top +2, #5 top +3, ink none, photo slot only; the notes' c09 +2 sub-line, accepted). Within noted expectations.
- c10: no trash button in the screen (0 pixels of either colour in G and R); the Held-orders boxes are not tile or trash related. Pixeldiff c10 33>22 regions.
- Trash colours, c02: G has (254,242,242) x2246 and (254,202,202) x160 in the ticket column x 1208-1247; R has the same two colours x2543 / x152 in the same column. Exact.

## 2. Whole run against pixel-p3-fix.tsv
Same 121 goldens. None worse: no golden gained a region over 2 px, none gained 15 cells. 20 improved: a05, b02, b29-b31, b33, b34, b37, c01, c02, c07-c12, d03, h02, h03, h03_back_online_toast (regions down 1-11, cells down 7-250). Worst gap per golden unchanged in all. The rest (d01, d02, t11, t9d, t9e, e13, c03, b32 ...) changed by at most 1 region / under 15 cells: noise. Cause of the improvements: the menu tile price line (1.45) and the trash colours.

## 3. StackFit.passthrough (menu_tile.dart)
The tile is a Container(minHeight 92) holding a Stack of a Positioned bar and a Padding(Row). Passthrough passes the minimum height to the Padding, so a taller grid row makes the content centre (Row is centred across). The Stack is still sized by the Padding child, which has no fixed height, so a long name, a reason line or the count badge grow the tile; nothing is clipped or can overflow vertically. Tested: no widget test of MenuTile exists (test/features/order/menu_test.dart is logic only). Goldens c01, c09 (sold-out, breakfast reason line), c11, j01 render with no exception. Untested: a three-line name, a discount (the tile shows only the plain price: no discount drawn), a sold-out badge in a taller row, unbounded-height parent. Suggest a widget test, low risk.

## 4. Colours
`PosColors.trashWash` (FEF2F2) and `trashLine` (FECACA) sit in lib/core/theme/pos_colors.dart next to crimsonWash/crimsonLine and follow the same naming. TrashButton (ticket_line.dart ~403-455) has no hard-coded colour; the three `Color(0xFF...)` left in the file (lines 243, 383, 541) are outside it (switch knob, a tint, white), unchanged by P5. Not checked: whether crimsonWash/crimsonLine are now unused.

## 5. Gate
`--exclude-tags golden`: All tests passed (+1724, ~1 skipped). Golden run: All tests passed (+208).

## Not checked
No emulator; D5b files not reviewed; the repo goldens were not compared by pixel (scratch run only, none regenerated); no test of TrashButton colours exists beyond the golden.
