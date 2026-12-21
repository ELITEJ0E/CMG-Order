# T5 goldens against the prototype: verifier round 1 (FAIL)

G = golden, R = reference (docs/plans/pos/reference/screens/), px, measured with PIL. Crops and scripts:
/private/tmp/claude-502/s/120749934390/scratchpad/t5-verify/. Frame, top tabs, rail and ticket outlines, dialog frames,
Pay/Hold, totals and all figures match; no calculation errors.

## Coordinator's rulings

- **Accepted, no change:** G9 (the real catalogue has "Add-ons" and "Merchandise" as two categories, so the rail has
  10 rows, not "Add-ons & Merch 11"; h02's rail pitch follows from it). e13's backdrop (R is over Checkout, which is
  T6). c07's figures (fixture: 107.27 + 25.80 × 1.06 = 134.62). j01's "Add order note" row.
- **Fix the fixture state to match R:** c09: "Chicken Sausage Muffin" shows "Sold out" in G and "Breakfast, 7–11 am" in
  R. c11/c12: the Orders badge is 3 in G and 2 in R, and c11's menu has an extra "Held orders (1)" row. Check in the
  prototype when that row shows; if it shows only with held orders, set the fixture as R's state (no held order),
  else the row is wrong. c07's toast "(RM 25.80)" against R's "(RM 26.80)": check whether the item price or the toast's
  figure is wrong.
- **Everything else below is a fix.**

## Global (every screen showing the element)

- **G1 Ticket list bottom fade missing.** R fades the last visible row into the footer: at x=938, y=620/628/636, R
  (97,89,224), (140,135,232), (184,181,241); G solid (58,49,216). c02, c07, c11, c12, h02, j01.
- **G2 Footer.** "0 items" 45 wide in G and 50 in R (font ~1px small). SST chip x 918–1018 (101 wide) in G and 926–1032
  (107) in R; c10 chip 908–1008 against ~915–1022.
- **G3 Empty ticket** (c01, c08, c09). "Tap an item to add it." 134 wide in G and 152 in R (font small). "Ticket is
  empty" y 462–480 in G and 458–476 in R (+4).
- **G4 "Takeaway" order-type button.** Fill white in G and (244,246,250) in R; border (197,205,223) against
  (213,220,235); 146×41 at x 1054–1199 against 142×40 at 1057–1198.
- **G5 Muted text colour.** G (51,65,85), R (75,85,101), exact solid pixels. Ticket modifier lines, dialog product
  descriptions, "Included", "Held 2:31 pm", "Try another name…", "Tap an item…".
- **G6 Category rail.** Unselected label (226,232,240) in G and (203,213,225) in R. "Core menu" / "Drinks & extras"
  63 wide in G and 68 in R, colour (148,163,184) against (130,144,173). Dots 6×6 in G and 8×8 in R, R's starting ~3px
  further left. Unselected count colour slightly off.
- **G7 Ticket section band** ("New, not sent" / "N items"). Dot 6×6 in G and 8×8 in R; text 78 wide in G and 84 in R;
  "5 items" 42 against 45.
- **G8 Ticket panel's edge.** R has a 1px (226,227,229) edge and a soft shadow over ~10px (bg − 8 levels at x=840); G a
  hard edge at 848.
- **Card heights (from j01, also c01, c09, h02).** G gives menu cards a fixed 100px minimum; R sizes them to content
  (one-line names 91–92px, pitch 104; two-line 103, pitch 115; with a sub-line 125). j01 card tops G 121/233/345/457,
  R 121/225/329/433.

## Per screen

- **c01:** search placeholder x 587 in G and 582 in R (+5); search icon 2–3px left in R; selected count digits 1–2px.
- **c02:** G1, G2, G4, G5, G7, G8 only.
- **c03 (options dialog):** "Side" heading y 286 in G and 279 in R (+7); "Drink" 579 against 573 (+6). Spice cards
  start y 100 in G and 103–104 in R (−4); heading-to-card gap ~5px small. Header divider 205 against 199 (+6); footer
  divider 605 against 611 (−6). Right panel lower in G: "Item note" label 235 against 226, note input 252–295 against
  244–291, "Selected options" 346 against 335, "Mild" row 378 against 365, "Iced Lemon Tea" row 438 against 427.
  Quantity row −3. Note placeholder 152 wide in G and ~172 in R (font small). Product title 5–6px wide (120 against
  114). Two-line option cards ~3px short.
- **c04:** "Straw" heading y 440–452 in G and 429–442 in R (+11); its card 476–535 against 470–530 (+6). "Sugar"
  heading +4. "Size" cards 100–159 against 103/104–164/165. Divider 184 against 189; header divider 144 against 140.
  Right panel: note label +7, "Selected options" +9, first row +11. "Large +RM 2.00" sub-line 7px high (card text
  116–144 against 119–151). Title 91 against 86 wide.
- **c05:** "Sauces" heading 355 against 345; "Packaging" 645 against 635. Sauce cards 391–448 against 385–445;
  packaging cards 682–739 against 676–731. "Choose 1 doneness" and right-panel labels +6 to +13. Title 155 against
  147. Required/Optional pills ~5px narrow.
- **c06:** two-line option cards 58 tall in G and 61 in R (G 172–229, 323–380, 393–450, 463–520; R 177–237, 326–386,
  399–459, 471–531). Dividers 254 against 261/262 and 545 against 556. Packaging cards 614 against 621. Right panel
  +7 to +12 (note label 188 against 180, "Classic Crust" row 330 against 318). Title 135 against 129.
- **c07 toast:** G 418×48 at x 431–848, y 728–775; R 447×64 at x 326–772, y 712–775 (16px short, 29px narrow). Undo
  pill ~36 tall in G and 40 in R. Text width matches (292). (Position is the known shared-ToastHost difference.)
- **c08 focused search:** G field from x 539, R ~553 with a focus ring from ~551 (~14px wide on the left). Search icon
  purple in R at x ~570–585, grey in G at 552–567. Text starts x 586 in G and 596 in R. Clear-X centre 757 against
  753. "0 found" pill 454–524 against 454–528. "No items match" and "Clear search" 4px low.
- **c09:** card heights 100/116/100 in G and 103/125/103 in R; third row 12px high. Sub-line y 166–181 against
  171–183; price 192–204 against 199–211. Dimmed colours darker in G: name (105,111,124) against (122,128,141),
  sub-line (141,148,159) against (152,159,171), price (127,136,150) against (140,149,163).
- **c10:** global items only (dialog and toast within 2–3px).
- **c11:** the extra row (see rulings); rows 48 tall with an 8px gap on both.
- **c12:** dialog y 141–363 in G and 144–368 in R; row boxes 239–284 and 295–340 against 244–290 and 300–346. Row
  border (238,241,247) in G and (220,226,238) in R. Selected "Takeaway" label (58,49,216) in G and (38,31,168) in R.
- **e13 (dialog only):** "Keep order" x 569–688 (120 wide) in G and 532–671 (140) in R; "Cancel order" from ~699 against
  ~681, both end 835. "Required" chip x 498–572 fill (255,251,235) in G; 504–583 fill (254,243,199) in R (c05's chip
  is right). "Reason" label 44 wide against 50. Reason row pitch 49 in G and 48 in R; radio and label 2px left.
- **j01:** card heights (above); ticket card bottom 783/784 against 787/788; footer "5 items" 678 against 683,
  Hold/Pay 710–770 against 715–775; "Order" title y 41–54 against 43–56.
- **h02 (below the banner):** G1, G2, G4, G5, G6, G7, card heights.

# Round 2 (FAIL): what remains

Fixed in round 2: footer, fade, panel edge, rail, muted text, Takeaway pill, band, empty state, card heights (j01,
c09), c04–c06 headings and cards, c05 pills, c08 search field, c11/c12 dialogs, e13's chip and list, the fixture states.

## To fix

- **Regression, every Order screen: Hold/Pay split.** Hold G x 864–1017, R 865–1027 (10px short); Pay fill starts
  x 1026 in G and 1036 in R; right edges match. In round 1 they matched (Pay from 1034). Restore R's split.
- **T1 ticket rows (c02, c07, h02, j01).** c02 row 1 196 tall in G and 181 in R; "Mild" should add one 20px line, so G
  is 5px short; row 2 114 in G, 118 in R (118 in round 1); third row title y 595 in G, 587 in R. Within a row the first
  modifier line starts 3px high (title-to-line 23 in G, 26 in R), the stepper 2px high.
- **T2 c07 toast.** 436 wide in G, 447 in R; text-to-Undo gap 13 in G, 19 in R; left padding 4px less.
- **D1 options dialog "Selected options" block (c03–c06).** 5px low in all four: c03 label y 334 in G, 329 in R; rows
  +4/+5/+7 (third row 428 against 421); note box +2/+3. c04 label +5, first row +5; c05 label +5, "Choose 1
  doneness" +5; c06 label +4, "Classic Crust" +5.
- **c08:** "No items match" and "Clear search" text 4px low.
- **e13:** "Keep order" x 537–672 in G, 532–671 in R; dialog top 173 against 171.
- **g16–g18 approval modal (from T3):** 8px taller in G (top 144 against 148, bottom 656 against 652; g18 108–691
  against 112–688), content above the footer 4–5px high. Fix if the cause is a shared padding; it isn't new.
- **h03:** the golden's Takeaway behind the bar is the "menu hasn't loaded" state with an empty ticket. R shows the
  menu and an order ("Order T-0422", "⋯", "+SST 6%"). Give the h03 goldens the catalogue fixture and an order.

## Accepted

- c01 cards 104 against 102 (+2). c07's tint colour (230,228,250 against 232,231,250). c08's bolder "sushi".
- g15's "Clock in / out" greyed with "Not available yet": clocking in is T7. Fixture names (Mei Ling W.).
