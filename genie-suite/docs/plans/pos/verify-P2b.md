# Verify P2b (uncommitted `git diff -- apps/pos-terminal/lib`)

Result: PASS, with two non-blocking notes (g05's X has no test; its ink is 4 levels darker than R).

## Scratch golden run against pixel-p2-after.tsv
208 golden tests pass; 121 goldens measured with `pixeldiff.py --all --dir <scratch>`. Compared field by field with pixel-p2-after.tsv:
only two rows change, both better. No golden is worse.
- f14_item_availability: differing cells -18, ink mismatches -2, one-sided regions -8 (worst gap and regions over 2 px unchanged).
- g05_change_pin: differing cells -2, one-sided regions -1.
All 119 others have identical figures, so banner_training, banner_training_offline, h02_training_offline and toast (c07) are unchanged. Their End training and Undo buttons pass `colors:` (mode_banner.dart:104, toasts.dart:271), so they keep 14 px padding; widths cannot get worse.

## f14 (by region, own numpy measures)
- "Mark sold out" button border box: G x 998-1135 (138 wide), R x 998-1135. G y 303-342, R y 304-343: a 1 px row offset. Label ink box 70x12 in both, x 1012-1082.
- Table foot: both start the grey ramp at y 582 and match at 584-598 (254, 252, 250 ... 238 at x 1128). The row divider at y 580 sits 1 px apart (G 255, R 237 at that row), the same 1 px row offset. Colours match.
- Remaining f14 gaps over 2 px are item-name text widths (data/font) and the switches' hairlines. They are the same as before the change.

## g05 close X (crop /tmp/p2b_c/g05.png, numbers)
- Circle: x 964-1003 in both (40 wide). Top y 178 in both. Fill (236,239,246) in both. Bottom 217 in G, 216 in R (1 px).
- X glyph box: G x 978-989, y 192-203; R x 978-989, y 192-202. Within 1 px.
- X ink: G (51,65,85), R (55,69,88). That is 4 levels darker, probably antialiasing. It is not the "exact" bar, but it is the shared DialogCloseButton's ink.
- Pane top edge: G y 162, R y 161 (1 px).
- Behaviour from code: change_pin_dialog.dart:300-310 wraps DialogCloseButton in `IgnorePointer(ignoring: _saving)` with `Navigator.pop()`, the same pop as Cancel (line 337, which is null while saving). Correct.
- Test gap: test/features/staff/change_pin_dialog_test.dart has no match for close/DialogCloseButton, and the diff adds no test. "Closes like Cancel" and "does nothing while saving" are unverified by a test. Not blocking visually, but a requirement no test reaches.

## "No gap found" sample
- e13 ReasonList (crop): rows, radios, "Required" chip and footer buttons within 1 px of R (the whole dialog sits 1 px lower). Claim holds.
- g04 PosSegmented: EN/BM pills match in size. The third pill is 中文 as tofu, an accepted difference (+15 px gaps). The "Top bar/Side rail" row is not in R's crop (R shows a different state). The claim holds only for the pills that exist in both.
- e22 PosChoice: "Discounts & vouchers" pill is 22 px wider than R. R ellipsises the label and shows a count badge "7"; G shows the full label and no badge. It is a content/fixture difference, not padding, but the pill's width cannot be confirmed as correct. Suspected fixture, not confirmed.
- PosTextField: not sampled (no sampled golden draws one); not checked.

## Gate
`--exclude-tags golden`: +1707 ~1, All tests passed.

## Not checked
PosSwitch, PosStepper, pill menu, c11/c12, f05, f13, a05 individually (only through the whole-run comparison, which shows no change in them). Repo goldens differ from the scratch run for about 40 files, because they were not regenerated; I left them alone and did not compare against them.
