# T9d: measurements against the prototype

Goldens at 1280×800 (`apps/pos-terminal/test/goldens/`) against `reference/screens/`, taken 2026-12-16 by T9d's builder under [pixel-rules.md](./pixel-rules.md). Ink bands compared per line of text and box, then the best shift of each line that differed. Expected differences are [slice-T9d.md](./slice-T9d.md)'s.

| Reference | Golden | Worst gap | Notes |
|---|---|---|---|
| b02 | `b02_table_ticket` | 2 px | the first sent line's options and all of the second line sit 2 px high: R's 16 px lines are 23.2 tall and add up, Flutter lays each out on whole pixels (23), as T5's lines do. Panel content is 1 px wider each side, as c02 |
| b30 | `b30_table_new_items` | 2 px | same cause, down the list; toggle on and off match (box, fill, ink) |
| b32 | `b32_item_options_table` | 5 px, not ours | the Quantity stepper is 5 px narrower than R; T5's, the same in the approved c03–c06. R's commit runs 4 px past the pane (its label overflows its padding); ours stays in the pane with the label at the same x. Serving option row, trash and commit label: 0–1 px |
| b33 | `b33_dining_option_table` | 2 px | the subtitle's second line: `PosMenuCard` sets it at 1.5, R at 1.45; left, since it is shared with the other menus |
| b34 | `b34_table_one_takeaway` | 2 px | the options, as b02; the breakdown rows 0–1 px |
| b29 | `b29_pick_table` | 1 px | |

Solid fills and inks: 33 of 34 sampled are equal (b02, b30, b33, b34, b32, b29). The other is the toggle's 16 px check, whose commonest pixel is anti-aliased; its solid pixels are `#3A31D8` in both.

Not compared: the menu behind the ticket. Ours opens on Combo Meals; the prototype's Popular category is not in the catalogue, as in T5.

No reference: `t9d_table_empty`, `t9d_item_options_takeaway`, `t9d_sent_takeaway`, `t9d_pick_no_free`.

`t5_item_edit` against its recorded golden: only x 824–1158, y 683–768 differs (the commit row).
