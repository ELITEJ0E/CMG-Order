# P15 notes (Members): plan, nothing built

Tools: scratch run on the current tree (pnpm-lock.yaml modified; P13's `pos_dialog.dart` edit in, `DialogCloseButton` fill now the tonal token): `GOLDEN_OUT=/tmp/p15/run slot test -- fvm flutter test --tags golden test/goldens/t11_golden_test.dart` (10 PNGs, all pass); `pixeldiff.py --all --only d01,d02,d03 --dir /tmp/p15/run --out pixel-p15-before.tsv`; the sheet measured by hand against b27 and d06 (two rows appended to the tsv); regions from `pixeldiff.py <golden> <ref> --max 140`, side-by-side crops with `--crop`; `--region` with `--ref-region` to take out a known shift. At build: full run to /tmp/p15/base, `--all --dir /tmp/p15/base --out /tmp/p15/base.tsv`.

Three have a reference under their own name: d01, d02, d03. `t11_sheet_member` is b27's head, and its Discounts tab has a better reference: d06 (`d06-member-benefits-discounts.png`). No reference: `t11_member_found`, `t11_sign_up`, `t11_unavailable`, `t11_on_order`, `t11_number_saved`, `t11_checkout_member`.

## Figures (pixel-p15-before.tsv; whole screen)
worst gap / regions over 2 px / differing cells: d01 79/18/2022, d02 79/20/2834, d03 89/31/3832, sheet against b27 190/24/5983, against d06 143/32/5561.

## Gaps over 2 px or off colour, cause, fix
Every flagged region is a recorded departure, a fixture, or the finder's background flip. No layout gap of our own.

**d01, d02 (the Find member dialog).** Frame 760x477 at the same x, y as R; title, subtitle line, "Mobile number", the number field, all keypad keys, Clear, the two footer buttons and the close circle (fill (236,239,246), exact against R) within 0 to 1 px. Flagged:
1. Status slot 112 px higher (d02 x 281-639 y 266-347 against R y 290-344 on a different background; the notice itself is 352x71 in both, text within 1 px): no scan card. notes-T11, slice-T11 line 130. Kept.
2. Subtitle width (255 against 298, 12 px high): "Enter the customer's mobile number" against "Scan member QR or enter mobile number". Copy that follows the missing card. Kept.
3. No "Demo: member found / Demo: staff ID" links (R x 1572-1825 in the crop): prototype demo switches. Kept.
4. The number typed (`17 111 2222` against `19 000 0000`): fixture.
5. Backdrop: the rail lists "Combo Meals" first, R "Popular" selected and 11 categories ("Add-ons & Merch"), no Popular row: notes-T5 "Expected differences". Rail pitch is 52 in both. Title "Combo Meals" against "Popular", `T1-0421` against `T-0421`, the ticket rows' prices and the Hold / Pay button (1 px): fixtures and T5's.
6. Ink flags (76 / 71): same boxes within 1, glyph anti-aliasing and the scrim's tint flip.

**d03 (member linked, no scrim).** The member row (icon, "Farah Z.", Gold, points) within 1 px; "Add order note", the "New, not sent" band, the first row's name and price, the steppers' and trash boxes (40x40) equal in x and size. Flagged:
1. "2,480 pts, 5 vouchers" (R x 866-1056) against "2,480 pts": no vouchers. Kept.
2. Rows 3 to 20 px lower than R from "Spicy Chicken Combo"'s options down (trash button y 530 against 511, 19 px): ours lists T5's "Mild" option line, R's row has none: fixture (notes-T5).
3. Menu column, rail rows (Popular row missing): as d01.
4. `T1-0421`, `Hold` (1 px).

**t11_sheet_member against b27 (the head)** and **d06**. The sheet is 640 wide at x 320-960, y 24-704 in all three: same frame. Head (avatar, name, Gold chip, "2,480 pts", Switch, close circle, tab tray): within 2 px of both, 0 regions over 2 px. With R's +6 taken out below row 1 (`--region 330,286,620,334 --ref-region 330,292,620,334`): every row, icon, Apply button, "Item discounts" and the Locked row within 1 px, 0 over. Left, all recorded:
1. R's "Eligible" chip on the first bill discount makes that row 6 px taller, so everything below sits 6 px lower in R. Eligibility is not built (slice-T11 line 19, "Eligible tags, the Discounts badge"). Kept.
2. "(= RM 24.80)", the Vouchers & Points tab and the counts, the footer line "Ask the member to confirm vouchers and points in their app": no vouchers or points value (slice-T11 line 17, notes-T11). Kept. The Discounts tab sits 94 px further left than R's because of the missing tab.
3. b27's backdrop is the table T3's order, ours is Checkout over a takeaway order (notes-T11 "drawn over Checkout"). d06's backdrop is also Checkout, so d06 is the closer reference.

**No reference (six).** `t11_member_found` ... `t11_checkout_member`: no layout change (no prototype value to cite). `t11_checkout_member` header `Takeaway, Farah Z. (Gold)` against R's `4 guests, Farah Z. (Gold)`: fixture (P10 gap 1); the Discounts button's left-aligned truncated label with a round count badge is the missing badge (needs member eligibility; slice-T11 line 19; P7 gap 3, P9 gap 3, P10 gap 2). Not built.

## Against the repo's PNGs
All ten scratch PNGs differ from `test/goldens/`: dialog goldens (d01, d02, t11_member_found, t11_on_order, t11_unavailable) 5796 px in x 279-1248 y 149-647; t11_sign_up 3597; d03 and t11_number_saved 60712 (x 264-1248); t11_checkout_member 3683; t11_sheet_member 3382. Earlier slices' shared changes (P2 buttons and dialogs, P4 keypad, P13's close circle). Not regenerated.

## Fix list
None in lib or test.

## Files a build touches
None. None would touch `pos_dialog.dart`. P13's close-circle change does not move a figure here: the circle is (236,239,246) in G and R both in d01 and the sheet. `discounts_sheet.dart` passes `DialogCloseButton(background: Color(0xFFECEFF6))`; P13 keeps that parameter (now nullable), so it still compiles, but check if P13 removes it before the build.

## Not a call for the user
The scan card, demo links, vouchers, "(= RM 24.80)", Vouchers & Points tab, Eligible chips and the Discounts badge are recorded in slice-T11 (lines 17, 19, 130) and notes-T11 "Visible differences"; the Popular row, `T1-0421` and the "Mild" line in notes-T5. No ADR or deviation puts them to the user; each needs data or a contract the app does not have (vouchers, eligibility), not a layout choice.

## Build order (when told)
1. Full scratch run /tmp/p15/base, `--all` to /tmp/p15/base.tsv; re-read `git status` files, `pos_dialog.dart` and `discounts_sheet.dart`.
2. Nothing to edit unless the rebuilt baseline shows a new gap (P13's finished close button).
3. Scratch run /tmp/p15/after; `--all` against base.tsv: none of the 121 worse; list the PNGs that differ from the repo's; pixel-p15-after.tsv; `--exclude-tags golden` once through the gate. No repo golden regenerated.
