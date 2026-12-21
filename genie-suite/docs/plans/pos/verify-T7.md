# T7 (cash and the business day) against the map: verifier round 1

Commits d53fd22b..962a7563 on feature/pos-plan (T7a to T7e). G = golden, R = reference, px, 1280x800.

**Runs (this checkout, HEAD 962a7563, nothing edited):**
- `fvm flutter analyze`: no issues.
- `fvm flutter test`: 523 passed, 0 failed (as the notes say).
- `pos_rules`, `POS_CONTRACTS=.../contracts-1187c728/... fvm dart test`: 2414 passed, 12 skipped (drawer.json's 4 T8 refund cases among them); `fvm dart analyze` clean.
- Not run: emulator and real backend, APK build.

**Measuring:** my own `/private/tmp/claude-502/s/647048544139/scratchpad/t7v/vm.py` (`run.sh GOLDEN REF`): ink components (gradient > 40, dilated 9x2 so glyphs merge into lines), each R component paired with the G one of best overlap, deltas over 2 px listed. It reads no spec, so it cannot skip a line. Settled the rest with the builder's `scratchpad/t7/measure.py` (`runs`, `text`, `px`, `cmp` with its specs), colour histograms (`t7v/cols.py`), and crops (`t7v/crop.py`, opened cropped only). Sanity: vm.py on f06 against g13's reference reports dozens of differences, so it does detect.

**Result: FAIL on the strict 2 px bar, no blocking miss. 21 references: 14 pass, 7 fail, every fail minor.** All figures, copy and states are right; the fails are 3-4 px on one element each, or a shared card inherited from T3.

## Per screen

| Ref | Golden | Result | Numbers |
| --- | --- | --- | --- |
| f06, g11 | f06_current_drawer | PASS | vm: 38 of 38 boxes within 2, 0 over, none unmatched, against both references. Worst text 1. Rail, card, ledger, total, actions card, buttons exact. Flat colours equal (rail shadow at x 5: 3 levels off) |
| g13 | g13_drawer_history | PASS | 28 of 28 within 2. Card bottom edge 406 against 407 (1) |
| f08 | f08_open_drawer | PASS | worst 2 (first reason label 2 low: ReasonList, as in T6); dialog, footer, buttons exact; the disabled commit fill is (165,161,237) against R (166,162,237), 1 level, 5552 px (minor) |
| g01 | g01_eod_open_checks | PASS | every line both screens have is within 1. G has a fourth Pre-close row (expected), so the left column below it sits **54** lower than R, not the notes' 57 (R's three failing rows are 64.7 tall, G's 64): shifted 54, 8 of 8 lower elements pair exactly. Summary column, pill, head, buttons within 1 |
| g08 | g08_eod_previous_day | PASS | as g01; head "Sun 29 Nov 2026, all counters" within 1. "Simulate all clear" absent (call 11) |
| g07 | g07_eod_ready | PASS | rows 243/299/355 same y as R; lower left column +55/+56 (the added row); summary and Close day (327-387) within 1 |
| g09 | g09_clock_out_staff | PASS | worst 2 (names, role, "In since", Clock out label 1-2 low); avatars, buttons (785-879), Done (820-895) exact |
| g02 | g02_day_closed | PASS | 33 of 33 within 2; fills equal |
| g10 | g10_day_closed_previous_day | PASS | 33 of 33 within 2 |
| g03 | g03_summary_report | PASS | worst 2 (ledger labels 1-2 low); dialog, selects, stripes, Done and Print exact. The lock behind is T3's (dark panel (16,22,37) against R (19,26,45)): listed expected |
| g06 | g06_devices | PASS | 36 of 36 within 2; fills equal |
| a05 | a05_clock_dialog | PASS | dialog 74 shorter by decision 2, so compared from its own top: title 29 / 29, subtitle 68 / 67, "Clocked in" 117 / 116, time 134 / 132, Clock out within 1; left edge x 360 both. Backdrop thumbnails differ (demo data) |
| g15 | g15_staff_menu | PASS (note) | menu card edges and rows within 1 (rows 161 against 160). Backdrop is Current drawer, R's is Counter & modes: see M6 |
| f07 | f07_cash_pickup | FAIL (minor) | amount "RM 800.00" ends x 840 against 843 (3 px): M1. Every box within 1: dialog, panel, value box, keys (pitch 60; lip 1 row taller), footer, fills equal |
| g12 | g12_count_close_drawer | FAIL (minor) | counted "RM 1,290.00" ends 858 against 861 (3 px): M1. Dialog 500 tall as R; Cancel label 2 left; commit fill 751-994 against 750-993 |
| g04, g14 | g04_counter_modes | FAIL (minor) | "Sync now" button x 775-875 (100) against R 779-875 (96), label 791 against 793 (4 px wide, M2). 中文 box tofu, group 16 right (M3). Rows, switches, titles within 1 |
| g16 | g16_close_day_approval | FAIL (minor) | title y 177-205 against R 175-202 (+2/+3), what line +2: T3's card (M4). Reasons, keypad, footer exact; dialog edges x 216 / 1064 same |
| g18 | g18_add_float_approval | FAIL (minor) | same +2/+3 title (M4); the what line reads "(Top up change)", R "(Change money)" (the fixture catalogue has no such add-float reason: data) |
| g19 | g19_open_day_approval | FAIL (minor) | same +2/+3 title, +2 subtitle (M4); keys within 1; "Mei Ling W." against R "Mei L." (fixture) |

## Misses (file, expected, actual, severity)

- **M1, minor.** `lib/core/widgets/keypad_card.dart` `MoneyValue` (f07, g12). Expected the amount's glyphs to end where R's do (843, 861); actual 840, 858. Same 28/800 tabular size, left and top equal; the notes say Chrome spaces the digits wider, tabular or not. Over the 2 px bar by 1.
- **M2, minor.** `lib/features/cash_setup/ui/counter_modes_section.dart:95` (g04, g14). Expected Sync now 97 wide (padding 14 a side around a 69 label, box 779-875); actual 101 (775-875, padding 16, `PosButtonSize.sm`'s default). Other sm buttons in T7 had their padding set to R's; this one was missed, and the builder's spec boxed it from x 780 so it read as a match.
- **M3, minor, known.** g04's Language group sits 16 px right because 中文 draws as tofu 37 wide in the test font (R 59 wide). A harness font gap, as T6's lock goldens; the real label's width is unmeasured.
- **M4, minor, pre-existing.** `ApprovalCard` heading (T3; `lib/core/widgets/approval_card.dart`, moved in T7c): title and what line 2-3 px low in g16, g18, g19. The same y (177-205) is in the pre-T7 g16 golden, so T7 did not cause it; the goldens it reaches (g16, g18, g19) fail the bar for it. All of them are closer to R than before T7: differing 8 px cells g16 3115 to 1337, g18 3705 to 2013, g15 3808 to 1956.
- **M5, minor.** `lib/features/cash_setup/ui/devices_section.dart:63,72` (call 17). Expected "Looking for barcode scanner" and "Test page sent to receipt printer" (the prototype: `Looking for ${name.toLowerCase()}`, `Test page sent to ${name.toLowerCase()}`). Actual "Looking for Barcode scanner" and "Test sent to Receipt printer" (the test asserts these). Not in the notes' departures. T12 replaces them.
- **M6, minor.** What sits behind the scrim (pixel rule, T6 F9): g15's backdrop is Current drawer where R's is Counter & modes; g16 and g18's backdrop is End of day / Current drawer, R's Counter & modes. The first is a prototype artefact (its g16 dialog is the close-day one yet sits over Counter & modes), so the flow's own page is the right one; g15 could open Counter & modes to match R.
- **M7, minor.** `test/goldens/` has no `g05_change_pin` (map's Goldens table: T3's Change PIN dialog over Counter & modes). Not in the notes.
- **M8, minor (notes).** notes-T7 says g01's rows below sit "57 lower, within 1"; they sit 54 lower (exact at 54). Harmless; the claim is wrong.

## Calls 1 to 24

Built as stated, checked in code and by test: 1 (child routes, enum, tab returns to Current drawer), 2 (dual rail: container x 16-351 #0E1322, sub-rail x 112-343 #1C253B from y 24), 3, 4 (`DrawerOpened` then `FloatAdded`), 5 (approval always asked via `requestApproval`, `what` lines and toasts match the ARB), 6 and the RM 0.00 call (`MoneyEntry`: `0` or `00` on empty gives an entered RM 0.00, `isEmpty` false, ink not placeholder; 0 then 5 reads 0.05; ⌫ empties it; Count & close's Close stays off until a key is typed; Add float and Cash pickup show RM 0.00 but do not commit it; Checkout's `CashEntry` untouched, decision 5a), 7 (calm line, then crimson plus reasons in kept space, Close gating), 8 (`recordsAlsoChanged`, stored `records` column v4, `refsOf`, `_reject`, the fake server), 9, 10, 11 to 14 (checks, key per attempt, error codes, `LastZReport`, figures and colours), 15, 16, 18 to 22, 23 (toasts only), 24 (reducer refusal in the port, drawer actions and close hidden in training, clocking real). Decisions 1a, 2a, 3a, 4a, 5a are what is built.

Departures in notes-T7 (T7a to T7e), judged:
- Justified by the reference (verified by my pairing): Drawer history rows 18/700, ledger baseline alignment, sub-rail padding 13, "00" a keycap, f08 footer padding, keypad footer gap 14 / commit 246, failing icon a triangle, Devices names 18/700, Clock out staff's tonal sm button, Done padding.
- Justified by the map or the decisions: fourth Pre-close row, no Simulate switch, no schedule or breaks (a05), "Not available yet" beside the switches, `anyStaff` approval for the lock's who + PIN, `DrawerActions` taking the reason's label, `clockOut` taking the entry.
- Acceptable additions: "No drawer movements yet.", End of day's "Try again", the Z-report-less Day closed line, no success toast after a close (the closed day replaces the page).
- Misses (not recorded): M5, M2, M7 above.

No wrong behaviour found. Notable: the Day closed figures colour (green Exact, amber Over/Short), the `close` key reuse only after `CloseOffline`, and `already_clocked_in` kept as a flag (as PHP) match the map.

## Coverage against the map's "Tests" (all listed items found, except these)

All of `pos_rules` (drawer 23 run and 4 skipped, clock 13, `recordsAlsoChanged` four cases, routing, `DaySummary` round trips), the domain tests, the controller tests (including the pre-v4 outbox row, `already_clocked_in` from two devices, retry reusing the key, every close error, closed day after sync) and the screen list are present. Gaps:
1. **No test of the pluralised copy** the map names for `end_of_day_test.dart` ("1 order still waiting for pickup", "1 order not paid", "1 still clocked in: X", "2 issues", "None today"): only "4 orders", "7 orders", "1 issue", "1 pickup" are asserted; the domain test asserts counts, not text. `endOfDayPickupsNone` is used in `end_of_day_section.dart:381` and untested.
2. **Screen test of Close day (all passed) to the Day closed card** is missing: `end_of_day_screen_test.dart` closes only with open checks and asserts the kept Z-report, and the card test starts from a closed day. The step between is covered at controller level only.
3. **Close-error toasts at screen level**: the loop covers NotAllowed, Offline, InTraining; "Something changed. Check the day again." (Blocked), "This day is not open.", the already-closed and failed toasts have no screen test.
4. **Close Sunday**: `lock_page_test.dart` asserts `EndOfDaySection`, not that it closes Sunday's date (the map: "End of day for Sunday").
5. **`LastZReport` after a restart online** (GET z-reports in `build`) is not tested directly; offline-with-none is.
6. No golden `g05_change_pin` (M7).

## Not checked

Emulator and real-backend runs (the map's last section; this brief did not ask), APK build, the MS and ZH wording (only that all 508 keys exist in all three ARBs, every new EN key has a description, MS / ZH carry `x-review`), a real device's CJK width, drift migration beyond the passing migration test, T5 and T6 goldens beyond "their PNGs are byte-unchanged and the suite passes". Relied on the builder's measure.py for f06 / g13 / g12 / g04 details where I re-measured only the edges quoted above.
