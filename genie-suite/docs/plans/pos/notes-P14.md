# P14 notes (Orders hub: Queue and item availability): plan, nothing built

Tools: scratch run of both files on the current tree (only pnpm-lock.yaml modified): `GOLDEN_OUT=/tmp/p14/run slot test -- fvm flutter test --tags golden test/goldens/t15a_golden_test.dart test/goldens/t15b_golden_test.dart` (7 PNGs, all pass); `pixeldiff.py --all --only f03,f14 --dir /tmp/p14/run --out pixel-p14-before.tsv`; regions from `pixeldiff.py <golden> <ref> --max 210`; crops with `--crop`; text-line bands with /tmp/p14/bands.py and /tmp/p14/col.py (scratch). At build: full run to /tmp/p14/base, `--all --dir /tmp/p14/base --out /tmp/p14/base.tsv`.

Two have a reference: f03 (`f03-pickup-control.png`), f14 (`f14-item-availability-86-dialog.png`). No reference: `t15a_queue_empty`, `t15a_queue_rounds`, `t15b_sold_out`, `t15b_no_match`, `t15b_offline`.

## Figures (pixel-p14-before.tsv; whole screen)
worst gap / regions over 2 px / differing cells / ink flags: f03 45/34/1572/15, f14 50/25/2479/109.

## f03: gaps, cause, fix
Chrome of the screen is within 1 to 2 px: rail, top bar, tabs (Orders 1 px), column heads, card widths and x positions, head row (number, source, wait tag: tag box 233-260 both), tag inks exact, button inks exact.
1. **Card content too high (the real gap; ~34 regions, 2 to 5 px).** Card 1 in New, y of ink bands, G / R: number 239 / 240, item name 274 / 277, options 302 / 304, 321 / 323, note 344 / 345, Ready/Start button top 419 / 422 (R 422, 40 tall as in orders-queue.md "Card"). Every line after the head is 1 to 3 px high and the card ends 3 px short (the notes-T15a "2 to 4 px short"). Card heights, x positions and widths match. Text widths equal. Cause: the item name's box. The spec (orders-queue.md, Card): head 233-261, gap 8, Item 16/700/23.2 at y 270 (our 269), Options 14/600/18 at 300 and 320 (2 apart), Note 342 (14/700/20.3), Button 422. Ours puts the name glyph 2 px higher in its line than Chrome and then the options 1 px low in relation to it.
   Fix, in `features/orders/ui/queue_card.dart` (`_Line`, the line column and `_Note`): add top padding to the item name so the glyph lands at +3 (about `Padding(top: 3)`), first option gap 6 to 5, note gap 4 to 3, then measure the note-to-button distance (R 77 glyph-to-button, ours 75): set `_Note`'s text line to 14/700/20.3 (`lineHeight(20.3 / 14)`) if it is not. Tune with 2 scratch runs on card 1 (bands.py) until name, options, note and button are each within 1 px, then check cards 2 and 3 and the late card (content 1 px further in, border 2: no change expected). Dine-in "Takeaway" detail lines and the order note use the same column: no separate change.
   Moves: `t15a_queue_empty`, `t15a_queue_rounds`, `f03_queue`, and `test/features/orders/queue_screen_test.dart` only if it asserts a size (check). No reference for the two t15a ones, but the change is the prototype's own card box (spec values above), so allowed.
2. **No badge on Orders or Incoming, "Find delivery order" off.** Recorded departure (T15c); Incoming's badge shifts Queue's label and the next tabs 7 to 30 px (regions at x 136-175, 376-507, 542-623, 952-1030). No fix.
3. **Card numbers and sources ours** (`T1-0419` against `T-0419`, `POS` / `Kiosk`, Ready card "Ready 0 min"). Fixture, T15a. No fix.

## f14: gaps, cause, fix
The dialog frame, title row, pills, table rows (pitch 57 both), toggles' columns, "Mark sold out" buttons (124 wide, P2b), the foot fade (column at x 600, y 582-596 identical to 1 level; P2b's work holds) and the footer buttons are within 1 to 2 px. Flagged regions otherwise:
1. **Search field's magnifier colour (x 850-868 y 209-227, INK).** G `#334155`, R `#4B5565` (availability-86.md: icon 18x18 `#4B5565`). Placeholder is right. Cause: `PosTextField` icon uses `c.inkMuted`. Fix: a param on `PosTextField` (`iconColor`, default as now) in `core/widgets/pos_text_field.dart`, passed `c.inkSubtle` from `features/availability/ui/availability_dialog.dart`, so the Order screen's menu search (c01 ...) does not move; check c01 on `--all`.
2. **Row names, categories and photos** (x 210-390, 445-505, 154-204; widths 10 to 50 px): our catalogue's combos against the prototype's burgers (notes-T15b point 9, kept). Fixture. The 36x27 against 44x24 / 38x28 switch-column boxes at x 154-204 are the photos (P2b).
3. **Backdrop** (title region x 262-441, "Find", the Takeaway pill at x 1155-1213, tab text): behind the scrim; the box finder flips on the scrim's tint. Fixture/artifact.
4. **Rows cut at the foot (y 591-609, 8 regions INK):** the half-visible last row's toggles read as blue-on-white against white-on-blue (finder's background flip); same boxes within 1. Artifact.
5. "Mark sold out" and category cells: left edge of the button column within 1.
6. The row text (names) 1 px high, glyph tint: not a gap.
Refresh menu 4 px narrow (notes-T15b): P2b found no open-menu image in R; stays "no reference". Foot fade: done in P2b.

## No reference and the repo's PNGs
All seven scratch PNGs differ from the repo's (stale, earlier slices): f03, t15a_queue_empty, t15a_queue_rounds 728 px each (x 1047-1226 y 99-139, the "Find delivery order" pill), f14 / t15b_offline about 21 000 px (x 145-1135 y 303-680: P2b's button width and foot), t15b_sold_out 3486, t15b_no_match 1267. Not regenerated (rule: never in a worker). The five without a reference get no layout change except the shared card in item 1 of f03.

## Not a call for the user
The missing badges and Find delivery order (T15c), the burgers against combos (notes-T15b point 9), the card numbers (T15a) are recorded in notes and slice-P; no ADR or deviation puts them to the user. The card spacing and the icon colour are measured against R and the prototype page: no choice.

## Files a build would touch
`apps/pos-terminal/lib/features/orders/ui/queue_card.dart`; `lib/core/widgets/pos_text_field.dart`; `lib/features/availability/ui/availability_dialog.dart`; possibly `test/features/orders/queue_screen_test.dart`.

## Build order (when told)
1. Full scratch run /tmp/p14/base, `--all` to /tmp/p14/base.tsv; re-read the files above (git status).
2. Card spacing in `queue_card.dart`, iterate with scratch runs of t15a_golden_test only; then the icon colour.
3. Full scratch run /tmp/p14/after; `--all` against base.tsv: none of the 121 worse; f03 expected from 34 regions down to the badge, tab and number ones; pixel-p14-after.tsv; list moved PNGs; `--exclude-tags golden` once through the gate. No repo golden regenerated.

## Built
- `queue_card.dart` `_Line`: item name top padding 3, first option gap 5, note gap 3. Card 1 band tops now equal R (name 277, options 304 / 323, note 345, button 422 to 461). f03 regions over 2 px 34 to 12, cells 1572 to 1195; what is left is the badges and Find delivery order (T15c), card numbers/names (fixture), the amber tag's flip.
- Search magnifier: measured R's Order search (c01, empty field) icon `#334155`, so the shared default stays; `PosTextField.iconColor` (default `inkMuted`), passed `c.inkSubtle` by `availability_dialog.dart`: f14's icon ink now `#4B5565`. The icon box 18x18 against R 15x16 is stroke weight (44 against 19 exact-ink pixels, also on c01): no change.
- Full scratch run /tmp/p14/after against /tmp/p14/base.tsv: none of 121 worse; moved PNGs: f03_queue, f14_item_availability, t15a_queue_rounds, t15b_no_match, t15b_offline, t15b_sold_out (t15a_queue_empty unchanged). pixel-p14-after.tsv. No repo golden regenerated.
