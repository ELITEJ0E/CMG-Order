# P13 notes (Order history, detail, refund): plan, nothing built

Tools: scratch run `GOLDEN_OUT=/tmp/p13/run slot test -- fvm flutter test --tags golden test/goldens/t8_golden_test.dart test/goldens/t17_golden_test.dart` (18 PNGs, all pass; tree had uncommitted P8 files); `pixeldiff.py --all --only f04,f05,f11,f12,f13 --dir /tmp/p13/run --out pixel-p13-before.tsv` (plus `t17_order_detail` against f13 by hand, last line); regions from `pixeldiff.py <golden> <ref> --max 500`, row scans of single pixel lines for edges and fills. At build: full run to /tmp/p13/base, `--all --dir /tmp/p13/base --out /tmp/p13/base.tsv`.

Five have a reference: f04, f05, f11, f12, f13. `t17_order_detail` is byte-identical to `f13_order_detail` (same set-up, Tax invoice button in both): measured on f13. No reference: `t8_detail_refunded`, `t8_refund_cash`, `t8_refund_approval`, `t8_history_offline`, `t8_history_empty`.

## Figures (pixel-p13-before.tsv; whole screen)
worst gap / regions over 2 px / differing cells: f04 42/69/2738, f05 37/49/2278, f11 30/31/2115, f12 30/8/541, f13 42/51/2219. The counts are high because every table row repeats the same few differences, and the box finder merges whole rows.

## Gaps over 2 px or off colour, cause, fix
Frame, title, seg switch, filter bar, header row, row height (57), hairlines, status tags, Reprint (104 against 105 wide), Details (82 against 82: the "78 against 84" of notes-P2 was the region's clipped box; a scan of y=300 gives 1121-1202 in G, 1143-1224 in R), the dialogs (title, ledger rows, total, reason grid, footer, Cancel, Refund) are within 1 px. Every flagged region is one of:
1. **Counts and badges (all five; x 235-263 y 105-133 Incoming badge, x 504-617 y 16-45 Orders badge, x 346-507 y 110-132 Incoming/Queue words and "4", seg 60 px narrower).** R shows 2 or 3 on Orders and Incoming and 4 on Queue; ours none. T15c: Incoming, its count and the rail badge stay off (notes-T15a lines 78, 110). Not fixable here.
2. **Find delivery order (x 1061-1228 y 108-132, ink #91959E against #0F172A).** Off in T15c, so the disabled grey. Same note.
3. **Search placeholder (f04, f11, x 96-260 y 185-200).** "Search order # or item" against "Search order #, item, or payment": slice-T8 call 15 (no payment search, B8). Decision, kept.
4. **Columns and row text (f04, f11, 40+ regions, x 54-1204).** Order "T1-0421" against "T-0421" (+6 wide; the demo id, notes-T5), Channel column 84 against 133 (R's Kiosk, GrabFood, Mini Program rows; ours has POS only, `HistoryChannel {all, pos}`), so Time col +7, Items +42 start, Total +42, Status +32, Actions +22, Reprint/Details +22. Items width 454 both, Reprint to Details gap 10 both, the actions' offset from the panel edge follows the same proportional share. Rows' text +1 y (known, notes-T8). Different order numbers and channels. Data, no fix.
5. **f11 rows (ours seven, R two).** R filters its own rows to POS and Paid; ours lists f04's seven. Fixture; no layout gap. Optional: seed two rows (not proposed: moves nothing a rule measures).
6. **f12 Channel pill (x 793-916).** "Channel: POS" against "Channel: Kiosk" (6 px narrower, pills after it +6); ink flag is a pixel count (text #261FA8 in both). Data.
7. **Fade and last row (y 758-769, many 1-3 px "ink" boxes).** The ninth row's content differs (R `A-0431`, ours another); fade's last 4 px 4 levels darker is T8's recorded figure. Not a gap in boxes.
8. **Dialog height (f05, f13).** Edge scan at x=372: G top 94/95 and bottom 703/704 (f05), R 93/94 and 704/705: each edge 1 px, within 2. Rows keep +1 in y below the top; footer rule and Cancel the same y. Passes, no fix.
9. **Dialog close circle (f05 #115, f13 #117; x 856-896 y 117-193): fill off.** G fill (241,244,249) = #F1F4F9, R (236,239,246) = #ECEFF6 (`--k-tonal`; the same R fill in g05, P2b already passed `surfaceTonal` there). The × stroke (51,65,85) matches. **Fix:** `PosDialog`'s header close uses the tonal fill (`pos_dialog.dart` line 177, `const DialogCloseButton()` becomes `DialogCloseButton(background: tokens.colors.surfaceTonal)`; or the default of `DialogCloseButton`, line 277, if a full run shows no reference golden worse: item options sheet and keypad card also use the default). This is the one real change in lib.
10. **Tax invoice button (f13 and t17_order_detail, x 518-672 y 599-646).** One-sided (R has none): notes-T17 keep.
11. **Backdrop's Takeaway icon ink (x 289-313 y 18-43, #334155 against #667180).** Same size and box; a pixel-count artifact of the shell icons (P1 measured the top bar).

## No reference
Each differs from the repo PNG, by changes that earlier slices explain; none shows a layout the CSS does not give: `t8_history_empty` 1302 px (y 99-138: the Queue label, T15a), `t8_history_offline` 1424 (also the empty state's button, 560-680 x 560-640: P2), `t8_refund_cash` 4886 (Queue label, Reprint column, Cancel at 400-440 x 600-660: P2's tonal border), `t8_detail_refunded` 20390 and `t8_refund_approval` 23624 (every row's actions: P2's Reprint padding; the dialogs). No prototype value to cite, so no layout change.
The close fill fix applies to `t8_detail_refunded` and `t8_refund_cash` (they draw the same dialog) only as the same colour.

## Regenerate (for the user's batch; never in a worker)
The ten t8 goldens (slice-P "certain") and `t17_order_detail` (18849 px from the repo's: the same causes plus the Tax invoice button). `t17_form_errors`, `t17_paid_requested`, `t17_status_*`, `e14_tax_invoice` also differ from the repo (3611-18475 px, x 17-871): P8's, not P13's.

## Not a call for the user
The counts and Find delivery order (T15c), the placeholder (T8 call 15), the Tax invoice button (T17) and the data are all decided in notes, ADR-free. No deviation puts any to the user.

## Files a fix touches
`apps/pos-terminal/lib/core/widgets/pos_dialog.dart` (shared; the close's fill). Tests: none needed beyond a golden. Check against P12 (End of day: `t7_golden_test`): does any g01 to g10 dialog draw `PosDialog`'s close ×? If P12 edits `pos_dialog.dart` too, merge by hand. Tree note: `pos_text_field.dart`, `availability_dialog.dart`, `queue_card.dart` show as modified by another slice; `pos_text_field.dart` draws the search field and filter pills here: re-run the baseline after it settles.

## Build order (when told)
1. Full scratch run /tmp/p13/base, `--all` to /tmp/p13/base.tsv; re-read files changed since (git status).
2. Edit `pos_dialog.dart` close fill; scratch run /tmp/p13/after; `--all` against base.tsv: none worse (f05 and f13 better by 1 flagged ink each); list PNGs that differ from the repo's.
3. pixel-p13-after.tsv; full scratch run (121 not worse); `--exclude-tags golden` once through the gate. No repo golden regenerated.

## Built
`DialogCloseButton.background` is nullable and defaults to `tokens.colors.surfaceTonal` (`pos_dialog.dart`); the hard-coded `#ECEFF6` in `discounts_sheet.dart` and the `surfaceTonal` arguments in `find_member_dialog.dart` and `change_pin_dialog.dart` removed (no golden moved from that). Moved by the default (21 PNGs, vs /tmp/p13/base): b32, c03, c04, c05, c06, c10, f05, f07, f13, g12, t17_order_detail, t17_status_issued/not_issued/valid/waiting, t5_item_edit, t7_add_float, t7_count_variance_reason, t8_detail_refunded, t8_refund_cash, t9d_item_options_takeaway. Figures: pixel-p13-after.tsv; only c10 differs in the table (cells 2616 to 2619); the circle fill is now exact in c03 and c10 (R 236,239,246). Full tests (no golden) pass; analyze: 3 infos in files not touched.
