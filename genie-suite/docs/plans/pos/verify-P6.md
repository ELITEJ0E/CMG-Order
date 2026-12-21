# Verify P6 (uncommitted: pos_stepper.dart, pos_text_field.dart)

Verdict: FAIL on one point: c06 "Packaging" heading is 3 px low (bar is 2). Everything else passes.

## Blocking
- c06 Packaging heading: G 181-265 x 582-601, R 181-265 x 579-598, gap +3 top and bottom (pixeldiff c06 region #6, GAP>2). Same-run /tmp/v6/run. The builder's notes say "at most 2"; it is 3. Not in slice-P P6's expected differences (photo, stepper, chips, scrim only). c03, c04, c05 section headings are +1 (c04 #8, #9, c05 #7, #8). Confirmed.

## Checks
1. Regions (my scratch run, /tmp/v6/run): stepper box 1005-1139 x 629-680 region shows no gap over 1 (c03 region 1000-1145 x 620-690: worst gap 1; only a 1-px text move on the count). Note field placeholder (c03 region 845-1135 x 560-640): worst gap 1, none over 2. Regions over 2 px now: c03 5, c04 4, c05 2, c06 3; the left-over ones are rail fixture rows (12 px, backdrop), tick circles in c03 (3-4, 28 vs 34 px), ticket rows behind the scrim (19-20, fixture), and c06's heading.
2. Callers of large field/stepper: add_area, tax_invoice, email_receipt, member_sign_up, item_options_sheet (field); item_options_sheet (stepper). None passes icon with large; contentPadding left 9 only applies to large, so no prefix collision. Trailing (suffix) is untouched by left padding. Versus pixel-p5-after.tsv: no golden has more cells, more regions over 2 px or worse worst-gap (script over all 121, no output). e14_tax_invoice 4655 cells (vs 4646 in the builder's P5-tree run: +9, confirmed by the builder's figures and same order in mine); worst gap, regions unchanged. Builder says field text is 10 px from the edge vs R 10.5; not measured by me.
3. Full 121: my mine.tsv is identical to pixel-p6-after.tsv (diff empty, 122 lines each).
4. `--exclude-tags golden`: All tests passed (+1728, ~1 skipped).

## Not checked
e14's text-to-edge distance by pixel profile; t5_item_edit, t5_order_note (no reference); no emulator.
