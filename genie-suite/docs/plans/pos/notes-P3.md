# P3 notes (lock, sign-in, clock): plan, nothing built

Baseline: scratch run `GOLDEN_OUT=/tmp/p3/base slot test -- fvm flutter test --tags golden test/goldens/t3_golden_test.dart test/goldens/t7_golden_test.dart test/goldens/t9c_golden_test.dart` (45 goldens, on the tree with P2b's edits), then `pixeldiff.py` by region and `box`-style ink boxes. PinPad is drawn on a01, a04, a06 and t7_clock_who (and, as `PinKeypad`, in manager_approval, P4's), so verify-P2's g05 finding (1-cell AA fragments at keys' corners) belongs to P3 for the lock's keypad. The repo goldens a01 and pairing and t7_clock_who equal the scratch run pixel for pixel (P2/P2b moved none of them); `t9c_lock_occupied` differs in 183 px at x 66-81, y 540-559 (the kitchen-queue count), the known stale one.

Whole-screen figures (worst 52 to 91, 11 to 25 regions over 2 px) are noise from absent or different data; the real gaps are below.

## Within 2 px, no work
- Lock right card: status dot and label, language box (521-1210 x 51-89 against R's 50-89), footer (537-1215 x 729-749, identical), staff chip, 6 dots, 12 keys: all in x, width and height within 1; their y is 2 lower in R (see gap 1).
- a03 picker: six rows, avatars, role labels, Cancel: same boxes. Names and order differ (R: Aisyah, Ken, Priya, Faizal, Mei L., Hafiz; ours: alphabetical, "Mei Ling W."): fixture, not layout.
- a06 banner (y 0-48): text +1, boxes equal. a04 message "Wrong PIN, 2 tries left": same words and ink (#B01238), 2 px apart like the column.
- g15 staff menu card: 731-1171 x 60-368 in both, rows within 1. The page behind it (Current drawer against R's Counter & modes) is T7's accepted backdrop.
- a05 clock dialog: title, "Clocked in", 9:56 am, Clock out (788-883 against 789-883) and Switch staff within 2 px on the lines both have. Not drawn by decision (notes-T7 "decision 2"): scheduled hours, Breaks today row, Start break, so Done/Cancel differ and the dialog is 74 px shorter. Photos behind it are T8p's.
- Left out by T3's decisions (notes-T3, "Left out of the lock screen"): merchant logo tile, full-screen button, device-warning strip (a01 y 711-759), "N orders waiting" in the banner; the third language segment is tofu in the test font. Not gaps; they stay out.

## Gaps over 2 px or off colour, and the fix
1. **Centre column 2 px high (a01, a04, a06; within the bar, but it is the source of the key-edge fragments).** Chip top 337 against 339, dots 401 against 403, key tops 391/455/519 against 393/457/521: all 2 px. With it the keys sit on a fractional y: our top edge is two AA rows (213 then 234 at y 401-402) where R has one crisp row (213 at 403): that is the 1-cell fragments verify-P2 saw (keys' bottom corners differ by 1 px, 19 cells in g05, 7 regions in a01). Cause: `_PinEntry` / its Center in `lib/features/lock/ui/lock_page.dart` (lines 453-545) centres the column in the card's free height, which lands on a half pixel. Fix: place the column on whole pixels (offset it so its top is an integer, +2 to match R; measure the card's free height first), then re-measure that the key tops, chip and dots are 0 off and the digits (now R-equal at y 432, which would go to 434) stay put by lifting the digit 2 in the key.
2. **Keycap lip 4 px against R's 3 (PIN pad keys).** Column x 740: R solid lip rows 3 (459-461) under a 1 px border at 458, ours 4 (457-460) under 456. Cause: `PosButton.keycapTravel = 4` (`lib/core/widgets/pos_button.dart` line 124), shared by every keycap. R's f07 keypad shows 2 solid rows, so the CSS is probably `0 3px 0` on the keys against 4 on commit buttons. Fix: a per-button lip depth (`keycapLip`, default 4) with `KeypadDigitKey` passing 3; `KeypadGrid` already subtracts `keycapTravel`, so it takes the key's own value. Then measure f07, g12, g05 (PinKeypad, MoneyKeypad: P4's goldens move; their regions must not get worse), and decide the lip for those from R's f07 crop before changing the shared default.
3. **Clock "2:31 pm" 3 px high and 4 px wide (a01, a04, a06, a03).** Ours x 60-199 y 267-310 (139x43), R 60-195 y 270-313 (135x43); the date line 2 px high (238 against 240). Cause: `_LockBrand` (lock_page.dart, lines 205-262): the clock uses `.tabular` figures (wider "1"), R draws proportional digits; the four-way space-between puts the date and clock 2 and 3 px above R's. Fix: drop `.tabular` on the clock only if width then equals R's 135 (test with a scratch run; if not, a letter-spacing from the CSS); replace the space-between by explicit `Spacer(flex:)` values solved from R's positions (date 240, clock 270, KPI cards 415-503/516-604 which already match), or a 2 to 3 px offset on the middle group, without moving the KPI cards.
4. **Outlet name 2 px high (y 97 against 99).** The 48 px row is centred but R's text sits at 99-114 beside its logo tile; ours has no logo. Within 2 px: leave, unless the clock fix touches that column.
5. **Backspace glyph 3 px high on a04 (548-565 against R 551-567), 2 px of it the column's.** After gap 1, 1 px: the flat key centres on the face (`KeypadFlatKey`); re-measure, fix only if still over 2.
6. **a01/a03/a04/a06 KPI value baselines and "Pending online" dot**: values are "–" (fixture) against R's 7/12, 3 with a red dot, 4, 2. The data's source is T9/T15/T7 (the notes list it); not a gap. The cards' boxes and labels are within 1.

## t9c_lock_occupied (stale, regenerate here, in P16's list too)
Differs in 183 px in the kitchen-queue count's tile (66-81 x 540-559): it now counts "In kitchen queue" (notes-T15a). The fix needs no code; the golden is to be regenerated with the rest of P3's, after gaps 1 to 3 (the lock's column moves in it too).

## Goldens that will move (list at build, from a scratch run against /tmp/p3/base)
Expected: a01_lock, a03_staff_picker (clock), a04_wrong_pin, a06_lock_offline, t9c_lock_occupied, pairing (brand panel), t7_clock_who (keys); through a shared keycap lip: g05_change_pin, f07, g12 and the checkout keypads (P4 re-measures them), if gap 2 changes the shared lip. a05 and g15 do not change.

## Order of work
1. gap 2 (lip, per-key), 2. gap 1 (whole-pixel column), 3. gap 3, 4. scratch run `tools/run.sh p3` for the three test files and the full set, cmp against before: no golden worse; list the moved ones. No repo golden is regenerated; no emulator; tests through the gate.

## Built
- Gap 2: `PosButton.lipDepth` (null keeps `keycapTravel` 4); `KeypadDigitKey.lipDepth` 3 for digit keys; `KeypadGrid` row gap is `gap - 3`, and a trailing `SizedBox(keycapTravel - 3)` keeps the grid's height as it was, so nothing below a keypad moves.
- Gap 1: the lock's keypad sits in a fixed-height `SizedBox` + `OverflowBox`, so the trailing lip does not count in the centred column (chip, key tops and lip start match R: 339 / 403 / 467).
- Gap 3: the date/clock group is shifted 2 px down, the date-to-clock gap is x2 + 1, the clock no longer uses tabular figures. Clock box is 119 wide against R's 115 (4 px over): not fixed, tabular was not the cause.
- g05: the gap above the dots is 26 (was 25) so the keys' tops land on R's rows (a 25 left them 1 px high and worse in cells).
- Test: `change_pin_dialog_test.dart`, the close X closes the dialog, and does nothing while saving.
- No `borderWidth` change: the digit keys keep their 1.5 px border (a 2-row top edge against R's 1 is left).

## Measured (scratch run /tmp/p3/b8 against pixel-p3-before.tsv; files pixel-p3-before.tsv, pixel-p3-after.tsv)
No golden is worse. a01 differing cells 1077>810, a04 1114>824, a06 1245>978, a03 891>875. f07 worst 4>2, regions over 2 px 11>0, cells 850>839. g12 worst 4>3, regions 13>2, cells 962>928. g05 worst 5>4, regions 23>5, cells 991>971.
Moved goldens (none regenerated): a01_lock, a03_staff_picker, a04_wrong_pin, a06_lock_offline, t9c_lock_occupied (also stale in its kitchen-queue tile), pairing, t7_clock_who, g05_change_pin, f07_cash_pickup, g12_count_close_drawer, plus the other keypad goldens (checkout, approvals) through the 3 px lip.

## Fix after verify-P3 (blocking 1 and 2, OverflowBox)
- Clock: `letterSpacing -0.8` (`.k-lk-clock`) and `.tabular` back (element is `.num`). a01 clock ink 143 px against R 144 (was 149).
- Date: the CSS cascade ends at `.k-txs{font-weight:600}`, after `.k40-date{font-weight:700}` (same specificity, later wins), so the date is w600; the code had `.bold` (700). Now plain `xs`. a01 date 180 against R 177 (was 183); the remaining 3 px is not explained by the CSS (size 14, no spacing), left.
- Keypad: `_padHeight` is now 4*56 + 3*gap + keycapTravel (252, exactly the keypad); the OverflowBox is gone, and a leading `SizedBox(keycapTravel)` in the pin column keeps the centred column where it was (key tops 339/403/467/531 unchanged).
- Measured /tmp/p3fix against pixel-p3-after.tsv (pixel-p3-fix.tsv): a01, a03, a04, a06 each one region fewer over 2 px, cells equal; g03_summary_report +1 differing cell (1263 to 1264), the rest equal.
