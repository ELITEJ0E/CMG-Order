# Verify T8 (order history, voids and refunds): commits 34656517 (T8a), 8f393b12 (T8b)

**Verdict: PASS.** No blocking finding. Five minor findings (one layout, four test gaps).

Method: my own scripts (scratchpad `v8/m.py`, `tl.py`, `s1.py`: edge scans, text-line boxes, solid colours; goldens against `reference/screens/` f04, f05, f11, f12, f13, all 1280x800). Crops opened only for the f13 Reprint button, f05's reason list, f04's rows and f04's bottom fade.

## Runs

| Command | Result |
|---|---|
| `fvm flutter analyze` (apps/pos-terminal) | No issues found |
| `fvm flutter test` (apps/pos-terminal) | 609 passed, 0 failed (as expected) |
| `fvm dart test` (packages/pos_rules) | 2603 passed, no skip (as expected; the only "skip" text in the log is test names) |
| `git diff 34656517^ 8f393b12 -- test/goldens/*.png` | 10 files, all added; no existing golden changed. The golden comparator is Flutter's default (exact), so T7's goldens did not move. |
| `grep "'T8'\|(T8)"` in lib and pos_rules | only three doc comments naming T8 as a user |

## Per screen (pixel-rules: boxes and text lines within 2 px, solid colours exact)

| Screen | Result | Measured gaps |
|---|---|---|
| f13 order detail | PASS | Dialog x 360-919, y 130-669 against R 130-670 (1 px at the bottom). Text lines: title, subtitle, 5 ledger rows (pitch 43), total row, note, footer: every y within 1 px, every x edge identical except the title (385-562 against 385-552: "T1-0418" against "T-0418", expected). Ledger row fills (248,250,253), (255,255,255), total (242,244,250) exact; ledger edge lines match up to anti-aliasing. Reprint 384-505 and Refund 726-895 match R in x; y 598 against 599 (1 px). Refund fill (255,245,247) and ink (176,18,56) exact. Scrim colours exact. |
| f05 refund reason | PASS | Dialog top 95 exact, bottom 704 against 705. All 11 text lines within 1 px in y; x edges within 1 px (title "Refund order T1-0418" 10 px wider: expected). Reason list rows pitch 48 against 47.5, row lines and the centre divider off by a half pixel (divider drawn on 2 px at half tint). Radio ring colour (156,168,194) exact. Required chip (254,243,199) exact. Disabled Refund fill (255,250,251) against (255,251,251): 1 level. Cancel 1 px narrower. |
| f12 no results | PASS | Empty state: disc, "No orders match “pasta”" (630-649 y 431-451), line 2 (540-739), Clear filters (495-784): every box exact in x, within 1 px in y. Search text 69-135 exact. Pills: Today and Channel sit 6 px left of R because "Channel: POS" is 7 px narrower than R's "Channel: Kiosk" (expected, map). Status pill and Clear filters exact. Accent-soft (238,240,255) and fill colours exact. |
| f11 filters active | PASS, with minor F1 | Head, filter bar y 159-224, pill boxes (x 699-764, 790-1082, 1108-1211), accent-soft fills (x runs 792-936, 949-1080, y 174-209), Clear filters: identical to R. Row y (305-324, 362-381) and row lines (343 ...) identical. Table columns: dividers at G 142.5/237.5/325.5/779.5/892.5/979.5 against R 129.5/226/316/770.5/885.5/975: Order column +13, others -1.5 to -4.5 (see F1). Items column 454 against 454.5. |
| f04 order history | PASS | Panel edge, head row, filter bar (y 159-224, border (226,231,242), fill (246,248,252)), table box (x 41, y 241, bottom 766), header and row lines at y 286/343/400/457/514/571/628/685/742, row text y every row exact, fade start exact; panel edge colours (226,227,229) and the shadow match. Title 1 px taller at the top. Segmented switch 144-462 against 144-523 (no Incoming/Queue counts: expected). Find delivery order disabled (246,247,250) against R's enabled (236,239,246): expected. Items column 454.5 against 454.5. The other column dividers differ from R (G 137.5/228/311.5/766/873/992.5, R 138/220.5/353.5/808/906/1015) because R's Channel column holds Kiosk, GrabFood, Mini Program (expected, map). Row 1's items ellipsis fits the same way. |

Whole-image share of pixels differing by more than 40 (sum of channels): f04 8.9 %, f05 5.2 %, f11 7.7 %, f12 1.4 %, f13 4.9 %; this is text anti-aliasing plus the data differences above.

The t8_* goldens have no reference except `t8_refund_approval`, which matches g18's card (white box x 420-859, y 109-690, exactly).

## Behaviour and test findings

All behaviours in the map's goal and calls are implemented and have a test that would fail without them, except the gaps below. Shared cases: refunds.json 34 run, status.json's 8 voids and drawer.json's 4 refunds run, none skipped (`sync_cases.dart` runFiles has 'refunds'; the deferred entries are gone).

- **F1 (minor), table column widths in f11 off from R by more than the data explains.** `lib/features/orders/ui/history_table.dart:163-242`. In f11 the Order column is 101.5 px against R's 88.5 (+13); the other columns are 1.5-4.5 px narrower. "T1-0421" against "T-0421" accounts for 6 px of content, about 7 px is left over (the other columns follow Chrome's proportional share of the leftover within 1 px, the Order column does not). Rows, header, pills and line positions are unaffected; Time to Actions text starts are 13 px right of R. Confirmed by measurement; the cause (Order column measured wider than its text) suspected. Not blocking.
- **F2 (minor), the refusal toasts have no test.** `lib/features/orders/ui/history_words.dart:100-105` (`refund_exceeds_paid`, `order_not_completed`, `training_mode`, other with its code) and `order_detail_dialog.dart:65`: no test in `test/features/orders/` reaches `refundNothingLeft`, `refundNotPaid`, `refundTraining` or `refundFailed`. The map's call 8 lists all four. The only related test is the second-till refusal in `refunds_test.dart:249`, which checks the sync-time refusal, not the toast.
- **F3 (minor), the closed day and PreviousDayOpen paths of `RefundActions.refundWhole` are untested.** `lib/features/orders/domain/refunds.dart:128-132`: the `business_date` of `PreviousDayOpen` (call 9) and the `StateError` on a closed day have no test (the screen tests only check the button is hidden: `order_history_screen_test.dart:342`). Training likewise only tests the hidden button (`:355`) and `refundabilityOf`; the reducer's `training_mode` refusal of a refund is covered only by pos_rules' practice cases.
- **F4 (minor), the detail's offline and failure states have no test.** `order_detail_dialog.dart:163-176` (the detail read fails: "Order history needs a connection." / "didn't load" in the dialog). The list's offline state and Try again are tested (`order_history_screen_test.dart:204`), and `order_history_repository_test.dart:139` tests the failure mapping.
- **F5 (minor), a cancelled order has no screen test.** `order_history_screen_test.dart:324` covers refunded and voided (Reprint only); cancelled is tested in the domain (`order_detail_test.dart:136`, `:231`; `order_history_test.dart:168`) but no screen shows a Cancelled row or detail.

## Checked and correct

- The refund maths: `RefundPlan.whole` (lines with units left, `RefundCalculator.saleOf`, `tenders` cash first, cash part rounded to 5 sen) is checked by `refunds_test.dart` against the real reducer and the fake server: cash (the fixture's RM 13.67 rounds, so the rounding path is reached), card, mixed, partly refunded, no drawer, an order only the server holds, refused by a second till, all with no `refund_differs`, `refund_tenders_differ` or `rounding_differs` flag after sync.
- The drawer effect: the cash sale's refund fills `cash_refunds` locally and on the server and the outbox stores both refs; a card refund touches no drawer; mixed sends only the cash; with no drawer the refund is applied and flagged `cash_without_drawer` (`refunds_test.dart:82-174`).
- The pending overlay (a refund reads Refunded before it syncs), Last hour's prefix (59 min kept, 61 dropped, paging stops), oldest first (all pages of 100, reversed, flipped back with no read), a filter change dropping a late answer, the search's pause, Today for open, previous-day and closed days (`order_history_test.dart`).
- Screens: the hub with Incoming, Queue disabled; pills and Clear filters; scrolling loads the next page; the empty states; Details and the row tap; Refund, reason step, Cancel back to the detail, reason, approval, toast, row Refunded; Cancel on the approval records nothing; Reprint alone for refunded and voided; day closed shows the note with no button; training hides Refund; Reprint toasts.
- Strings: 74 new keys in en, ms and zh, all present in the three files, every ms/zh entry with `x-review`, every en entry with a description; the map's string list is covered; the ones equal to English (POS, DuitNow QR, "{quantity}× {name}", "SST {rate}") are proper nouns or patterns.
- All ten golden tests of the map's table exist.

## Not checked

- The emulator run against the real backend (map's "On the emulator" section; the coordinator arranges it, and the brief forbids an emulator).
- Gaps that need a mutation of the code (I changed no file), so "a test that would fail without it" was judged by reading each test's assertions.
- Wording of the ms and zh strings (needs a native speaker; both are marked for review).
- The Chrome prototype's HTML (not opened); the references are the screenshots.
- The final T7 golden remeasurement: not needed, since no golden file changed and the exact comparator passes.
