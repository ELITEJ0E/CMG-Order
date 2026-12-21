# P4 notes (approval card and keypads): plan, nothing built

Baseline: scratch run `GOLDEN_OUT=/tmp/p4/base slot test -- fvm flutter test --tags golden test/goldens/t3_golden_test.dart test/goldens/t6_golden_test.dart test/goldens/t7_golden_test.dart` on the tree with P3's edits (all pass), then `pixeldiff.py --all --dir /tmp/p4/base --only g16,g17,g18,g19,e11,f07,f08,g12 --out docs/plans/pos/pixel-p4-before.tsv` (always pass `--out`: the default is pixel-baseline.tsv; `python3`, not `-I`). Dialog-only figures: `--region` on the card's box (the whole-screen figures are the backdrops and fixtures).

## Whole screen (pixel-p4-before.tsv)
f07 worst 2, 0 regions over 2 px, 839 cells. f08 worst 2, 0, 882. g12 worst 3, 2, 928. e11 worst 47, 14, 1734. g16 91/9/1166, g17 317/7/3377, g18 65/8-11/1736-1773, g19 36/1/626. g16/g17/g18/g19 and e11 are the scrim backdrops (accepted for g16, g18) and fixtures.

## Card by card (region = the card's box)
Card boxes equal R: g16/g17 216-1031 x 147-652 (R right edge 1032), e11/g18/g19 420-859 x 109-626 (g18 to 690, the six-reason-less add-float form), f07 260-989 x 162-637, f08 420-859 x 195-604, g12 260-987 x 151-648.
- g16, g17 (three and six reasons, one column): title 116x26 and 110x25 boxes equal R (T7's 31 px line holds), avatar 33x35 equal, reason chip equal. Over 2 px: one text, 41x14 at x 969-1010 y 234-248 (R 5x2 there): the second approver's name differs (fixture), and the "ML" glyph box 1 px. Keypad region of g17 (216,380,820,280): worst 2, 0 over 2 px.
- g18 (solo, add float), g19, g16_close_day, g18_add_float: no gap over 2 px in the card (title, subtitle, chip, buttons within 1). g19 only the same 41x14 name text.
- e11: card gaps are words only: subtitle "Service Recovery RM 5 for Order T1-0421" (288 wide) against R "Staff meal for Ken T. (Combo Meals)" (256), second approver "Mei Ling W." against "Mei L." (fixture, same as a03). Avatar initials, chip box, border (R's 1.5 px sits on a half pixel: 1 px) within 1.
- f07, f08: no gap over 2 px (worst 2). g12: one 4-cell cluster (x 460-478 y 182-200, the title's glyphs; boxes equal in the crop): not a gap.
- Keypads (column x 880 transitions, G against R): PinKeypad key tops 392/453/513 against R 393/454/514 and bottom lips 402/471/... equal after P3's 3 px lip; MoneyKeypad (f07, g12) key tops 411/471/531 against 412/472/532, pitch 60 both, lip rows within 1. MoneyValue letter-spacing holds (no region over 2 px around the amount in f07, g12).
- Colours: every flagged ink mismatch is glyph anti-aliasing or a fixture word; commonest solid inks equal (card #FEFFFF, header #F5F8FC, chip #EDF0FF, primary #3A31D8, muted #334155).

## Gaps over 2 px or colour mismatch: none to fix
Nothing in `ApprovalCard`, `KeypadCard` or `MoneyKeypad` is over the bar. The one-pixel offsets (keys 1 px high, chip border on a half pixel) are inside it; the 1 px key offset comes from the keypad's fractional start and is left, as P3 left the lock's 1.5 px border.

## What P3 moved in P4's goldens (scratch /tmp/p4/base against the repo goldens, pixel counts)
Only the keypad area (3 px digit lip): g16_approval_three_reasons, g17_approval_six_reasons, g16_close_day_approval 2217 px each (x 728-1040, y 324-552); g18_approval_solo, g18_add_float_approval, g19_open_day_approval 1758 each (x 444-835, y 361-589); f07_cash_pickup 3132, g12_count_close_drawer 3160, t7_add_float 3148, t7_count_variance_reason 3160 (x 618-996). f08_open_drawer 0 (no keypad). e11_approval_discount 5035 px over the whole screen (x 62-835, y 30-770): its backdrop moved through P2/P2b/P3 edits, not the card. These ten plus e11 will need regenerating with the user's say; none was.

## Build (when told)
1. Re-read P3's files (pin_pad.dart, pos_button.dart, lock_page.dart, change_pin_dialog.dart) before any edit.
2. No code change planned. Optional, only if the user wants zero: 1 px key offset in KeypadGrid/MoneyKeypad (start the grid on a whole pixel); measured gain nil against the bar, so not planned.
3. Run `tools/run.sh p4` style scratch run of t3/t6/t7 again after any edit; write pixel-p4-after.tsv and measurements/P4.txt; no golden worse.
4. Goldens to regenerate (user's say, only these 11, by name with `--update-goldens --plain-name`): the ten keypad goldens above and e11.
