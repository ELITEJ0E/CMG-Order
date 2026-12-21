# P10 notes (split by item): plan, nothing built

Tools: scratch run on the current tree (P8's uncommitted edits to `paid_parts.dart`, `email_receipt_dialog.dart`, `tax_invoice_dialog.dart` in; `pos_dialog.dart` already committed): `GOLDEN_OUT=/tmp/p10/run slot test -- fvm flutter test --tags golden test/goldens/t10d_golden_test.dart` (7 PNGs, all pass); `pixeldiff.py --all --only e27,e28,e29,e30,e31 --dir /tmp/p10/run --out pixel-p10-before.tsv`; regions from `pixeldiff.py <golden> <ref> --max 300`, crops with `--crop`. At build: full run to /tmp/p10/base, `--all --dir /tmp/p10/base --out /tmp/p10/base.tsv`.

Five have a reference: e27, e28, e29, e30, e31. No reference: `t10d_share_dialog`, `t10d_four_checks`.

## Figures (pixel-p10-before.tsv; whole screen)
worst gap / regions over 2 px / differing cells: e27 3/2/1093, e28 3/1/1002, e29 15/2/1570, e30 15/2/1587, e31 15/8/1481.

## Gaps over 2 px or off colour, cause, fix
The layout (mode switch, check board, columns, item rows, share/move buttons, footer buttons, tiles, Paid card parts, glows) is within 1 to 2 px of R, colours exact. Every flagged region is a fixture or another slice's:
1. **Header subtitle (all five; x 94-239 y 54-72, 3 px).** R "4 guests, Farah Z. (Gold)" (a member on the order), ours "4 guests". Fixture (`t11_checkout_member`). No fix.
2. **Discounts footer button (e29, e30, e31; x 44-247 y 740-762, 15 px).** R left-aligned, truncated, round badge "7"; ours centres the full label. T11's, as P7 gap 3 and P9 gap 3. Not P10.
3. **e31 order line (x 501-621, 117 against 112).** `T1-0421` against `T-0421`: the demo id (notes-T5). Fixture.
4. **e31 left ticket rows (x 71-175 y 302-341, 3 px up).** Ours lists T5's demo option lines ("Mild" etc.); R's rows differ. Fixture, as P9 gap 1.
5. **e31 tile corner (x 661-687) and 1 px edges (x 1060-1067), e27 to e31 "Ink" flags.** Region splitting by background (a tile's edge, a rounded corner), or glyph anti-aliasing: same ink colour, different pixel counts; boxes within 1. e27's scrim greys (#787B82 against #ABADB1 commonest) are the same text with a different count. No colour mismatch found.
6. **e29/e30 hairline (x 469-1235 y 364).** 1 px higher, 2 px narrower than R: within 2.

## No reference
- `t10d_four_checks`: differs from the repo PNG in 458-1230 x 41-549 (11645 px): Check 3 now shows a round × button and no "RM 0.00", option lines wrap ("Iced Lemon / Tea"), where the repo shows the small ×, RM 0.00 and ellipsis. T10's explained looks (notes-T10 "Goldens left out of date"). No prototype value cited, so no layout change.
- `t10d_share_dialog`: 1004-1242 x 41-199, the same ×. Same.
- e27 to e31's repo PNGs also differ (top right 1004-1230 x 41-141; ticket and footer in e29 to e31): earlier slices' shared changes (P2 to P8), as P9.

## Fix list
None in lib. None touches `pos_dialog.dart`, `paid_parts.dart`, `email_receipt_dialog.dart` or `tax_invoice_status.dart`.

## Not a call for the user
Fixtures and the Discounts badge: notes-T5, T6, T11, P7; the wrap and × are T10's recorded decisions. No ADR or deviation puts any of it to the user.

## Build order (when told)
1. Full scratch run /tmp/p10/base, `--all` to /tmp/p10/base.tsv; re-read files changed since (git status).
2. Nothing to edit unless the rebuilt baseline shows a gap P8's final edits introduce in e31 (Paid card part). Then only a test if one fits.
3. Scratch run /tmp/p10/after; `--all` against base.tsv: none worse; list the 7 PNGs that differ from the repo's; pixel-p10-after.tsv; `--exclude-tags golden` once through the gate. No repo golden regenerated.
