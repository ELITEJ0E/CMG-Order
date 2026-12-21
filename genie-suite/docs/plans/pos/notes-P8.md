# P8 notes (receipts, tax invoice, Paid card): plan, nothing built

Tools: full scratch run on the current tree (P6's uncommitted stepper and field edits in; the fixer's options-sheet edits as of the run): `GOLDEN_OUT=/tmp/p8/base slot test -- fvm flutter test --tags golden test/goldens` (208 PNGs, all pass); `pixeldiff.py --all --dir /tmp/p8/base --out /tmp/p8/base.tsv` (121 with a reference, the "no golden worse" baseline) and `--only e14,e15,e16 --out pixel-p8-before.tsv`. Per-region figures from `pixeldiff.py <golden> <ref> --region x,y,w,h --ref-region x,y,w,h` (the dialogs are taller or shorter than R's, so each part is compared at its own offset); inks from a pixel-count probe (/tmp/p8/probe.py); crops with `--crop`.

Only e14, e15, e16 have a reference. `t6_email_receipt_empty`, `t6_receipt_qr`, `t17_form_errors`, `t17_paid_requested` and the four `t17_status_*` have none: guarded against getting worse, plus the status sheet's three listed looks.

## Figures (pixel-p8-before.tsv; whole screen, so backdrop and fixtures are in)
worst gap / regions over 2 px / differing cells: e14 324/24/4655, e15 47/16/3213, e16 71/13/2761.

## Gaps over 2 px or off colour, cause, fix
1. **e14 footer line wraps differently (G "Sent to MyInvois once a manager / approves", R "…once a / manager approves"; line 2 58 against 118 wide).** The prototype's note is 207 wide (tax-invoice.md, "Dialog"), 8 px short of Cancel's left edge (599 - 384 = 215); `PosDialog`'s footer puts the `Expanded` hint straight against the first action (`lib/core/widgets/pos_dialog.dart` line 209, no gap), so the line fits in 215. Fix: an 8 px gap (`space.x2`, as between actions) after the hint when `actions` is not empty. Shared (`footerHint` is also in sent_line_dialog, order_detail_dialog, find_member_dialog, clock_dialog, email_receipt_dialog): measure all 121 after; if a referenced one gets worse (f13, a05 have a hint), give the tax dialog its own right padding of 8 instead.
2. **Colour: e15 row labels "Payment method", "Received" (and "Points earned") (51,65,85) in G, (75,85,101) in R.** `PaidRow` in `lib/features/checkout/ui/paid_parts.dart` line 306 uses `inkMuted` for the whole-order card (`inkSubtle` only for a split part's). Fix: `inkSubtle` for both (the part card already is). Values are `ink` in both.
3. **Colour: e15 "Receipt" label (15,23,42) in G, (51,65,85) in R.** `paid_parts.dart` line 124 `part ? inkMuted : ink`. Fix: `inkMuted` for both (the part card already is).
4. **Colour: e16 "Customer email" label (15,23,42) in G, (51,65,85) in R** (`lib/features/checkout/ui/email_receipt_dialog.dart` line 76, `c.ink`). Fix: `c.inkMuted`, as every other field label (e14's are equal).
5. **Status sheet, no reference (`lib/features/tax_invoice/ui/tax_invoice_status.dart`):** (a) valid: a 96 px empty strip right of the second QR (two 200 columns and 16 apart in a 512 body); (b) issued: "LHDN is checking it" sits at the top of the second place with no QR-sized box and no caption row; (c) stuck shows "Issued" as its stage line. Fix (a) and (b): two `Expanded` columns 248 wide, 16 apart, each with its QR (or the placeholder) centred, caption centred; the second place before valid is a 200 square soft box (`c.surfaceSoft`-type token, as the keypad's) holding the words centred, so both columns have one height; no new words. (c) stays: slice-T17 line 75 says stuck is "as issued", with the words in the second place; the verifier said either reading holds. Not the user's call (no ADR or note puts it to them). Moves only `t17_status_issued/valid/waiting/not_issued` (waiting and not_issued have no QR: unchanged).

## Within 2 px, no work
- e14 (dialog compared by parts, the box is 752 tall against 560 by T17's decision: twelve fields, 24 from the top and foot): frame x 360-920 both; title, order line, Company field and label within 1 (top region, worst 6 = the order id `T1-0421` against `T-0421`); labels (51,65,85), field boxes 512x48 and placeholder x equal; row pitch 26-27 against R's 26-27; foot line, Cancel (106x48) and Issue button (183x48), glow and ink equal, 24 px under; scrim (145,149,156) equal. The rows between (Registration type, SST, Phone, the email hint, line 2 and the rest), number | TIN swapped, and the Split bill button showing behind are T17's expected differences (slice-T17 "Expected differences").
- e15: with the Points earned row gone (fixture: R pays for a member, "+160 pts for Farah Z."), the card is 42 px shorter; the top part (check, title, tiles, rows) matches R at offset -20 within 2 (tile values 2 high at worst), the bottom part (Receipt label, Print/Email/QR buttons, Tax invoice, No receipt, foot line) at offset +21 within 2 (worst 2, most 1). Subtitle 6 wider only for `T1-0421`. Backdrop right half equal; the ticket and the "Discounts & vouche… 7" button behind are P7's fixtures. Colours of title, tiles (#F0F5F9, #DDF7EE), values and buttons exact.
- e16: dialog frame 108-452 against 107-452, title, subtitle, field (box, text), hint (2 lines), Cancel and Send receipt (and glow) within 1. Behind: G's Received RM 120.00 and enabled Confirm against R's RM 0.00 and disabled: the test's own note (no flow reaches R's state). The caret in G's focused field (and its lavender border) is real behaviour; R's field is unfocused. Not changed.

## Fixtures, not fixed
Order id `T1-0421`, member line in the Paid card, the backdrop ticket's "Mild" lines, e16's backdrop state, e14's extra fields.

## Does any fix touch lib/features/order
No. Files: `lib/core/widgets/pos_dialog.dart`, `lib/features/checkout/ui/paid_parts.dart`, `lib/features/checkout/ui/email_receipt_dialog.dart`, `lib/features/tax_invoice/ui/tax_invoice_status.dart`.

## Build order (when told)
1. Re-read `pos_dialog.dart`, `paid_parts.dart`, `email_receipt_dialog.dart`, `tax_invoice_status.dart` and anything the fixer or P6 changed (git status) before the first edit.
2. Fixes 2, 3, 4 (colours), then 1, then 5 (a, b), each with a widget test where one fits (a hint with actions leaves 8 px; Paid card ink; status sheet's two columns).
3. Scratch full run /tmp/p8/after; `pixeldiff.py --all --dir /tmp/p8/after --out pixel-p8-after.tsv`, compared with /tmp/p8/base.tsv: none worse (names which get better); list the moved repo goldens by differencing /tmp/p8/after against the repo PNGs (and against /tmp/p8/base to see what P8 alone moved). `--exclude-tags golden` once through the gate at the end. No repo golden regenerated.

## Decisions (the build's, not the user's)
- Dialog height 752 against 560: T17's call, already listed.
- Stuck's stage line "Issued": the map's.
- The status sheet's second place: a box with the words, no new copy.

## Built
Baseline redone on the committed tree (5492c94e): /tmp/p8/base2 (all pass), pixel-p8-before.tsv remade from it (same figures).
- Fixes 2-4 as planned (`paid_parts.dart` row labels `inkSubtle`, Receipt label `inkMuted` for both card kinds; `email_receipt_dialog.dart` label `inkMuted`). **Fix 1 scoped to the tax dialog:** the shared 8 px gap in `pos_dialog.dart` made the order detail's footer overflow 7.4 px (tax_invoice_flow_test "footer in ms with a long refund amount fits"), so `tax_invoice_dialog.dart` pads its hint 8 px on the right instead; e14's note now wraps as R ("once a / manager approves"). `pos_dialog.dart` unchanged. `lib/features/order` untouched.
- **Fix 5 not built.** The prototype (docs/plans/pos/prototype/v0.8, searched for "LHDN", "checking it", "scan to check") has no status sheet, so no selector or value settles the columns, the placeholder box or the stage line; the sheet is T17's own layout (slice-T17 line 138). Left as it is; the three looks stay listed for the user.
- Scratch full run /tmp/p8/after against /tmp/p8/base2 (121 referenced, pixel-p8-after.tsv for the three): nothing worse; e15 and e16 one ink mismatch fewer each; e35_table_paid cells -11, ink -5 (its Paid card labels). Moved repo goldens (none regenerated): every golden showing the dialog footer hint or the whole-order Paid card, e15, e16, e14, e35 among them.
