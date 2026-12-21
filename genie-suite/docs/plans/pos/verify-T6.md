# T6 goldens against the prototype: verifier round 1 (FAIL, 1 of 11 pass)

G = golden, R = reference, px, PIL. Side-by-sides and zooms in
/private/tmp/claude-502/s/120749934390/scratchpad/t6-verify/ (`<golden>_sbs.png`, `btns.png`, `e09_head.png`,
`e32_top.png`, `e32_foot.png`, `e16_dlg.png`). Figures all correct; page, cards, tabs, cash card, chips, offline card,
toast, sheet size, e15 and e11 dialog boxes within 1–2px; flat colours exact.

## Settle from the prototype's code (behaviour, not only pixels), then match

- **F1 e11:** R is a staff-meal approval over the plain checkout ("Staff meal for Ken T. (Combo Meals)", "Approve
  staff meal", "Mei L."); G is a discount approval stacked on the open Discounts sheet, so two scrims stack (corner
  (5,5) R (132,137,148), G (79,85,98)). Check in the prototype whether the sheet closes before the approval opens:
  if it does, our flow must too (behaviour), and the golden then shows one scrim. If staff meal is a discount the
  catalogue has, make the golden R's scenario; else keep ours and say why.
- **F2 Discounts button badge:** R shows none with no member; G shows "4" ("3", "2" with discounts applied); in e01
  both have one but 6 against 3, and R truncates the label "Discounts & vouche…". It moves the footer: Discounts
  34..265 in R, 35..268 in G; Tax invoice 275..405 (131) against 279..405 (127). Find the prototype's badge rule
  and follow it.
- **F4 e09, e32 Partner tab:** R's no-member sheet has "Discounts | Partner" (segment 345..541, G 344..451). Find what
  Partner shows with no member; build it, or a stated placeholder if it needs data we don't have.
- **F6 e32 "Eligible" chip:** R's applied Senior Citizen row has it and is 73 tall (258–331), G 66 (257–323); rows
  below 6–7px high. If the chip isn't member-only, build it.
- **F9 e15, e16 behind the scrim:** R's label "Balance", G's "Cash due (rounded)": check the prototype's copy for
  that state. e16's R behind shows Received 0.00, Change 0.00, Confirm disabled, no chip selected; G shows a cash
  payment entered (120.00, 12.75): match R's state.

## Fix

- **F3 t6_offline_mode:** R "Offline since 2:28 pm. Cash and kitchen printing still work, and 3 orders are waiting
  to sync." (text to x 696); G lacks the clause (pending 0) and reads 2:20: fixture with 3 pending at 2:28.
- **F5 e09 sheet:** footer text y 660–674 in G, 657–671 in R; Done label +2; close button (236,239,246) in G,
  (241,244,249) in R; R's 1px outline (226,227,229) at x=320 and y=703 is missing; shadow at x=319 R (127,131,139),
  G (134,137,144).
- **F7 primary button glow:** R has a primary-tinted glow around an enabled primary button (e18's "Record offline
  payment", e09/e32's Done): at x=900, y 771..779 R (220,219,248) fading to (242,241,252); sides x 454..456
  (244,244,253)→(240,240,252); G pure white. Body and 4px bottom edge match. Take it from the CSS; if it's a shared
  button, check the earlier goldens it moves against their references.
- **F8 e16 buttons:** Cancel 570–677 (107) in R, 605–692 (87) in G; Send receipt 685–836 (151) in R, 701–836 (135) in
  G; padding ~26 in R, ~17 in G. (Send disabled with an empty field is a state difference, fine.)
- **F10 hairlines** in the reasons card (e12, e17, e18, e19): R 1px at y 247 and 295, (228,233,242); G 2px at
  246–247, (248,249,252).
- **F11 keypad digits** 2–3px high (e01, e20, e11): "2" top y 351 in R, 348 in G; key boxes match. Likely leading.

# Round 2: PASS (12 of 12)

All 11 pairs pass under the rulings (e11 a discount approval over plain checkout, one scrim; no badge with no member;
Partner tab with an empty state; e32 without the member-only "Eligible" chip, rows below 6–7px higher; e16 a cash
payment behind and a typed address). New `t6_email_receipt_empty`: frame identical to e16's; its hint wraps to two
lines beside Cancel (cosmetic, no reference). The shared-widget changes (primary-button glow, PosDialog footer,
ReasonList, PinPad digits) moved c02, c03, h03, e13, g16, g18, a01, a04 and a06 closer to their references; none got
worse. Still over 3px and unchanged from before T6: the lock screens' logo, stat tiles, scanner strip, 中文 glyph and
faded footer (a01, a04, a06); the screens behind e13, g16 and g18; demo data and thumbnails in c02, c03 and h03.
Scratch images in /private/tmp/claude-502/s/120749934390/scratchpad/t6-verify/r2/.
