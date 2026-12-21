# P9 notes (split equally and by amount, rest as one): plan, nothing built

Tools: scratch run of the two files on HEAD's tree (P8's uncommitted edits to `pos_dialog.dart`, `paid_parts.dart`, `email_receipt_dialog.dart` were in the tree by the end of it): `GOLDEN_OUT=/tmp/p9/run slot test -- fvm flutter test --tags golden test/goldens/t10c_golden_test.dart test/goldens/t10e_golden_test.dart` (13 PNGs, all pass); `pixeldiff.py --all --only e07,e22,e23,e24,e25,e26 --dir /tmp/p9/run --out pixel-p9-before.tsv`; regions from `pixeldiff.py <golden> <ref> --max 40`, crops with `--crop`. At build: full run to /tmp/p9/base, `--all --dir /tmp/p9/base --out /tmp/p9/base.tsv`.

Six have a reference: e07, e22, e23, e24, e25, e26. No reference: `t10c_six_guests_paying`, `t10c_part_paid_cash`, `t10c_settled`, `t10e_*` (4).

## Figures (pixel-p9-before.tsv; whole screen)
worst gap / regions over 2 px / differing cells: e07 20/6/1079, e22 15/2/1062, e23 58/17/2360, e24 15/3/971, e25 15/2/1706, e26 23/14/1379.

## Gaps over 2 px or off colour, cause, fix
The right pane (mode switch, Guests stepper, guest cards, circles, amounts, Continue, chips, Back to full bill) is within 1 px of R, colours exact, in all six. Every region over 2 px is a fixture or another slice's:
1. **Left ticket rows (e07 #1-#5, #8-#12, e22-e26 ticket regions, 3 px tops, 20 px at worst).** Ours lists "Mild", "Regular Sugar", "Include Straw" (T5's demo options); R's Latte has "Large (+2.00)" only. Row pitch per line equal; the last row has no hairline (P7's fix holds). Fixture, no fix.
2. **Header subtitle (all six, 51 against 54 wide).** R: "4 guests, Farah Z. (Gold)", a member on the order; ours "4 guests". Fixture (member; `t11_checkout_member` covers it). The "order number's width" in the slice row is `T1-0421` against `T-0421` in e23/e26's dialog subtitle (+5): fixture.
3. **Discounts footer button (x 44-247, y 740-762, 15 px, all six).** R left-aligned, truncated, round badge "7" (T11's, as P7 gap 3); ours centres the full label. Not P9.
4. **e23/e26 behind the scrim: bottom of the pay pane (region 454-1250 x 708-774, bg #626392 against R's grey).** Ours still shows the disabled "Record card payment (RM 95.67)" button under the scrim; R's pane there has a different state (no Record button, "Simu…" dashed card at the far right, x 917-1040). Backdrop state, as P8's e16; the dialog is not affected. Not changed.
5. **e23/e26 dialog (frame, tiles, "Amount paid", RM 95.67, rows, Print/Email/QR, Continue and glow).** Within 1 to 2 px of R. Ink of "Payment method", "Left to pay", "Receipt" labels belong to P8's `paid_parts.dart` fixes 2 and 3 (R's colours); P9 touches nothing there.

No P9 fix is needed in lib. None of the above touches `pos_dialog.dart`, `paid_parts.dart`, `email_receipt_dialog.dart` or `tax_invoice_status.dart`, and none touches `lib/features/order`.

## No reference
All 13 differ from the repo PNGs (earlier slices' shared changes: P2 to P8, P7's hairline), as expected; none regenerated. `t10c_six_guests_paying` now shows "Pay rest as one" beside the chips (the fifth chip fades out, row scrolls), so the stale golden is explained (notes-T10). `t10c_part_paid_cash`, `t10c_settled` (same 2428 px moved, bottom-left footer only), `t10e_*`: no layout change without a prototype citation; none is proposed.

## Not a call for the user
Fixtures and the Discounts badge are in notes-T6, T11, P7; the order-number width is the demo id (notes-T5 "Expected differences"). No ADR or deviation puts any of it to the user.

## Build order (when told)
1. Rebuild baseline (/tmp/p9/base, full run), re-read files changed since (git status: P8's four lib files and `pos_dialog_test.dart`).
2. Nothing to edit in lib unless the re-measure finds a gap P8's changes introduce in e23/e26 (it should not). Then only a test is possible: none fits.
3. Scratch run /tmp/p9/after; `--all` against base.tsv: none worse; list the 13 PNGs that differ from the repo's. `--exclude-tags golden` once through the gate. Write pixel-p9-after.tsv. No repo golden regenerated.
