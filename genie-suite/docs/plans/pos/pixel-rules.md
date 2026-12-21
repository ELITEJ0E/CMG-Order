# Pixel rules for the app's screens

*Standing rules for every UI slice (T…): its builder and its verifier are briefed with this file. They come from the verifier's rounds on T5 ([verify-T5.md](./verify-T5.md), three rounds) and T6 ([verify-T6.md](./verify-T6.md), two), where nearly every gap was one of the causes below, 2–10 px at a time, found by eye across 825 image reads. Add a rule when a verifier finds a cause that repeats.*

## Until T17 is done: the loosened bar

*From 17 December 2026, by the user's choice: finish the screens first, then match pixels once. While this section stands it replaces "Measure, don't look" below and the measuring and golden-comparing steps in the slice maps. Everything else here still holds: build from the map's sizes, colours and words, and avoid the causes that repeated.*

- **The builder looks once.** It compares each new screen with its reference, side by side, by eye. No measuring scripts. The verifier doesn't measure either; it looks once at each new screen for what blocks.
- **Blocks a commit:** something missing, cut off, overlapping or unreadable; wrong words; the wrong state. Wrong behaviour, money or data loss block as always.
- **Listed in the slice's notes, not fixed:** any other visible difference (spacing, size, weight, shade, icon). Position or size gaps under about 8 px aren't reported.
- **Goldens:** save them for new screens only (`--update-goldens` on the new test file alone). Never regenerate an existing one. Run the app's tests with `fvm flutter test --exclude-tags golden`, so that a red test is always a real one; every golden test file carries `@Tags(['golden'])`.
- **After T17,** one pass over every screen at the 2 px bar below, shared widgets first, starting from the notes' lists. The changed goldens go to the user together. Then delete this section.

## Measure, don't look

- Fix from numbers, not by looking. T5 compared goldens with references by eye across 825 image reads, each one re-read on every later turn. Measure instead: each box's and each line of text's edges, and the solid colours, golden against reference.
- Write your own tool when it would help, as it usually does across a slice's goldens: say, a script that finds where a golden differs from its reference and prints the edges and colours of each region. Keep it in your scratchpad, or beside the plan if the next slice could use it, and name it in your notes.
- Open an image only to settle what the numbers leave open, and then a crop, never a whole screen.
- Save the final measurements to the file your notes name, for the verifier, who measures the same way and opens crops only to confirm a finding.
- **What passes:** each box and line of text within 2 px of R in x, y, width and height, and solid colours exact (the same commonest ink). Anti-aliasing is not a gap: Flutter and Chrome tint glyph edges differently, so every line of text shows some differing pixels even when its box and colour match.
- **A shared widget changed** (a button, a dialog, the shell): measure every golden again and compare with the measurements before the change. No other golden may get worse; T6's round 2 checked this by hand.

## Settle behaviour from the prototype's code, then match pixels

The prototype page (`prototype/v0.8/<group>.md`; for slices mapped before 16 December, the map) says what a screen shows and by which rule; builders don't open the prototype's HTML. A golden must show R's state, so that what remains is layout and not data:
- which overlay is open. One at a time: a sheet closes before an approval opens (T6 F1).
- what sits behind a scrim (T6 F9).
- a badge's rule (T6 F2).
- the copy for that state.
- the fixture: held orders, sold-out items, the offline time, the number of orders waiting to sync (T5's c09 and c11, T6 F3).

## The causes that repeated

1. **Line height.** Text with no line height of its own sits on the body's 1.45 with `TextLeadingDistribution.even`. A rule's own line height (1.2 titles, 1.15 card titles) replaces it. Headings 5–11 px off (T5 c03–c06) and keypad digits 2–3 px high (T6 F11) were this.
2. **Font size a pixel small.** Text 5–10 % narrower in G than R ("Tap an item to add it." 134 against 152; "0 items" 45 against 50) means the size is wrong, not the font. Take it from the CSS rule.
3. **The latest CSS layer wins.** The prototype stacks v0.1–v0.8 layers; where two values exist, the later one counts.
4. **Muted ink is `#4B5565` (75,85,101)**, not slate-700 (51,65,85) (T5 G5).
5. **Sizes come from content, not minimums.** Menu cards size to their text (one line 91–92 px, two lines 103, with a sub-line 125); a fixed 100 px minimum broke every grid (T5).
6. **Flex and grid share only the space left after padding and border.** A 540 / 280 split is content width inside the card's padding.
7. **Hairlines are 1 px.** Divider (228,233,242) (T6 F10); a panel's edge is 1 px (226,227,229) plus a soft shadow over about 10 px, not a hard edge (T5 G8, T6 F5).
8. **Fades and glows are real.** The ticket list fades its last row into the footer (T5 G1); an enabled primary button has a primary-tinted glow (T6 F7).
9. **A keycap's lip counts against the bottom padding** and hangs into the shadow's room; it doesn't grow the row.
10. **Dots are 8×8**, not 6×6 (T5 G6, G7). Chips take their state's fill (the Required chip (254,243,199), T5 e13).
11. **A button's width is its padding plus its label**, not a fixed width: footer buttons pad about 26 px a side (T6 F8, T5 e13's "Keep order").
12. **The toast** is 447×64 with a 40 px Undo pill; its position is the shared ToastHost's, an accepted difference (T5 c07).

Accepted differences belong in each slice map's "Expected differences from the references", with the reason.
