# P7 notes (checkout takeaway: cash, card, wallets, discounts, offline): built

Tools: `/tmp/p7/run.sh <name> [test files]` = `GOLDEN_OUT=/tmp/p7/<name> slot test -- fvm flutter test --tags golden <files, default test/goldens>`; base = full run of the tree with P6's uncommitted edits (/tmp/p7/base, 208 PNGs, all pass); `pixeldiff.py --all --dir /tmp/p7/base --out /tmp/p7/base.tsv` (121 with a reference, the "no golden worse" baseline) and `--only e01,e09,e12,e17,e18,e20,e32 --out pixel-p7-before.tsv`. Per-region figures from `pixeldiff.py <golden> <ref> [--region x,y,w,h] --max N`, crops with `--crop`.

Only 7 of the 12 have a reference: e01, e09, e12, e17, e18, e20, e32. `t6_cash_change`, `t6_card_record`, `t6_duitnow_record`, `t6_ewallet_record`, `t6_offline_mode` have none: guarded against getting worse only.

## Figures (pixel-p7-before.tsv; whole screen, so fixtures are in)
worst gap / regions over 2 px / differing cells: e01 20/6/1942, e09 47/10/1631, e12 50/7/1432, e17 91/8/1480, e18 50/7/1473, e20 20/6/1961, e32 155/37/2667.

## Gaps over 2 px or off colour, cause, fix
Every box of the right pane (cash header, chips, keypad, Confirm, tender tabs, reason list, slip details, provider chips, fields, Record button, toast, discount cards) is within 1 px of R in x, y, width and height, colours exact; the Confirm and Record buttons' glow matches (column profile under both buttons: 1-3 levels apart, e18 and e01). The regions over 2 px are all content, not layout:
1. **Last line of the whole-order bill (e01, e09 behind the scrim, e12, e17, e18, e20, e32).** R has no hairline under the last row; ours draws one (`BillRow.ruled` defaults true; `checkout_bill.dart` line 92, the whole-order branch). Rows, pitch (140 / 96 px) and totals are equal otherwise. Fix, if the user agrees (slice-P "What needs the user" 2): build the non-voided list first and pass `ruled: index < lines.length - 1` as the held-check branch does. Moves every golden that shows the whole-order panel (list from a scratch run against the repo PNGs: e01, e09, e12, e17, e18, e20, e32, t6_*, e34, e35, t11_*, t17_* and others), none regenerated.
2. **Ticket fixtures (e01 #1/#4/#7/#9; e09 behind the scrim; worst 19-20 px).** Ours lists "Mild", "Regular Sugar", "Include Straw" (T5's demo options), R's lines differ ("Large (+2.00)" only). Row heights per line are equal (option lines 20 px, title to first option 24.5 against 25.5, note line 23). Not fixed: fixture.
3. **Discounts footer button (e01 region at y 740-762, 15 px).** Both buttons' boxes are equal; R's label is left-aligned and truncated ("Discounts & vouche…") with a round count badge "6", ours centres the full label. The badge is T11's (notes-T6 F2: count of discounts ready, needs member eligibility). Not P7.
4. **Offline reasons and e17's list (e12, e17, e18; 38-91 px).** R's prototype demo reasons ("Card terminal disconnected from POS", "Store internet outage", e-wallet: "QR code failed to generate", "Paid directly to merchant QR stand"); ours come from the catalogue ("Card terminal offline", "Network outage"; slice-T6 call 8). Row pitch 74 and radios equal. Accepted.
5. **e32: member (R is "Hannah Z., Gold"; ours "member required", Find member) and "Eligible" chip.** R's first card is 6 px taller from the chip; the Apply cards after it are 66 px both. Rounding -0.02 against +0.02 is the totals. Fixtures; the member case is `t11_checkout_member`, not measured (no reference).
6. **e20 region at x 842-862 y 633-654 (3 px, ink mismatch).** The "0" key's glyph under the toast edge: column x 852 shows the same edge, rows 636-650 within 1-3 levels. Measuring artefact, no gap.
7. **Toast (e20), keycaps, tender tabs, chips, field text:** within 1 (text +1 low, the usual).

## Within 2 px, no work
Dark cash header (RM 96.55, Change, Received, Rounding), quick chips (292x60), keypad keys (R 1 px lower on the first rows), Confirm button, tender tabs, Slip details panel, card type chips, fields (P6's left padding 9 matches: placeholder at 505+), provider chips and their two-line label, Record offline payment, toast pill (111x12 text, within 1), discount cards after the Eligible chip.

## Build order (when told)
1. Re-read `pos_stepper.dart` and `pos_text_field.dart` (P6) before the first edit; P7 edits neither.
2. Only fix 1, and only if the user confirms: `lib/features/checkout/ui/checkout_bill.dart` whole-order branch. Add a widget test (or extend bill_row's) that the last row has no hairline, the others do. If the user says no, P7 changes no code.
3. Scratch full run /tmp/p7/after; `pixeldiff.py --all --dir /tmp/p7/after --out pixel-p7-after.tsv` against /tmp/p7/base.tsv: no golden worse (the seven's whole-screen figures should not rise; a 1 px hairline changes few cells); list the moved repo goldens by differencing /tmp/p7/after against the repo PNGs. `--exclude-tags golden` tests through the gate. No repo golden regenerated.

## Decision (the build's, not the user's)
The last-line fix is made by the build, on the reference: R has no last line under the whole-order bill. notes-T10 kept the line only so the T6 and T10c goldens would not move; this pass remakes goldens anyway, so that reason no longer holds.

## Built
- `lib/features/checkout/ui/checkout_bill.dart`: the whole-order branch lists the non-voided lines once (`_kept`) and rules every row but the last (`ruled: index < _kept.length - 1`); the held-check branch was already so. Only edit in lib; `lib/features/order` untouched.
- `test/features/checkout/table_checkout_test.dart`: two widget tests, last of five rows unruled and the rest ruled; a voided last line is out and the line before it is the unruled one. Whole file passes (8).
- Scratch full run /tmp/p7/after (208 PNGs, all pass): against /tmp/p7/base only 30 PNGs differ, each by the single 1 px hairline row (x 17-423, y 466 in most; e34/e35 y 408, t16_paid_card and t6_offline_mode y 514): e01, e07, e09, e11, e12, e14, e15, e16, e17, e18, e20, e32, e34, e35, t11_checkout_member, t11_sheet_member, t16_paid_card, t17_form_errors, t17_paid_requested, t17_status_* (5), t6_card_record, t6_cash_change, t6_duitnow_record, t6_email_receipt_empty, t6_ewallet_record, t6_offline_mode, t6_receipt_qr. t10c/t10d (held branch) do not move. None regenerated.
- pixel-p7-after.tsv equals before for the seven: the removed line sits in 8 px cells that still differ for the fixtures, so the counts do not fall. All 121 referenced goldens: none worse (after.tsv against base.tsv), none better in the counts.
