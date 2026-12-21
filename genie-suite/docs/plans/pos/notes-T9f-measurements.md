# T9f: measurements against the prototype

Goldens at 1280×800 (`apps/pos-terminal/test/goldens/`) against `reference/screens/`, taken 2026-12-16 by T9f's builder under [pixel-rules.md](./pixel-rules.md). Boxes and lines of text by their ink's edges, rings by scan lines through the tiles' centres, then the mean colour of 8 px blocks over the whole screen, less what b01 already shows. Expected differences are [slice-T9f.md](./slice-T9f.md)'s.

| Reference | Golden | Worst gap | Notes |
|---|---|---|---|
| b03 | `b03_move_pick_first` | 1 px | T4 and T9 have a ring where R fades them (not QR tables: expected) |
| b04 | `b04_move_pick_second` | 1 px | |
| b05 | `b05_move_ready` | 1 px | |
| b06 | `b06_move_done` | 1 px | the toast's box is equal: x 550–729, y 662–709 |
| b07 | `b07_move_from_ticket` | 1 px | pixel-equal to our b04 |
| b08 | `b08_merge_pick_first` | 1 px | T4 and T9, as b03 |
| b09 | `b09_merge_pick_second` | 1 px | T4 and T9, as b03 |
| b10 | `b10_merge_ready` | 1 px | T4 and T9, as b03 |
| b11 | `b11_merge_done` | 1 px | T8 RM 175.37, 56m; Main Hall 6; the toast x 540–739 |

The 1 px gaps are glyph and icon edges (antialiasing): the title's top at y 99 for R's 100, the step line's first glyph at x 101 for 102, the mode icon's edges, the disabled "Merge tables" 1 px wider each side.

In numbers (b05, G = R unless given):
- Icon tile x 41–88, y 97–144. Chips x 767–840 and 876–950, the arrow 851–864 (R 852–864), Cancel 966–1050, Confirm 1063–1238; y 101–140.
- Confirm's label x 1100–1201. At 800 it was 1099–1202, so a small primary button is now 700.
- Rings: pick (197,203,255), 2 px; picked (58,49,216), 3 px, then (238,240,255), 5 px more; the same at T3, T5 and T8. One antialiased pixel where T3's own edge meets its dining ring differs by 33 in summed RGB.
- Step line (51,65,85). Chip fill (238,240,255). Disabled Confirm (165,161,237) for R's (166,162,237): 0.45 rounded.

`t9f_merge_discount_refused` has no reference; a crop was looked at: the header back, T3 RM 118.37 and T8 RM 37.27 (each with its discount), the toast above the area switch with the amber dot.

T9c's goldens, b01 among them, pass unchanged.
