# T9e: measurements against the prototype

Goldens at 1280×800 (`apps/pos-terminal/test/goldens/`) against `reference/screens/`, taken 2026-12-16 by T9e's builder under [pixel-rules.md](./pixel-rules.md). Ink bands compared per line of text and box, then 16 px blocks over the areas left. Expected differences are [slice-T9e.md](./slice-T9e.md)'s.

| Reference | Golden | Worst gap | Notes |
|---|---|---|---|
| b31 | `b31_sent_line_dialog` | 1 px | the dialog. Behind it, the ticket's footer labels are 2 px low, as b02 |
| b35 | `b35_void_line_approval` | 1 px | |
| b37 | `b37_table_order_menu` | 2 px | row labels, in x only (antialiasing); the card and rows 1 px up |
| e34 | `e34_table_checkout` | 3 px | the LCD's "RM 151.60" is 3 px narrower. Bill lines drift up to 2 px high: R's lines are 23.2 tall and add up, Flutter's are 23 (as T5's and T6's do). "Discounts & vouchers" and the confirm label 2 px, T6's |
| e35 | `e35_table_paid` | 4 px | the Tax invoice and No receipt buttons are 4 px narrower, and the amount 3; both T6's. The subtitle is 6 wider, expected: "T1-0420" for R's "T-0420" |
| e21 | `e21_table_checkout_takeaway_line` | 3 px | the fifth line's options are 3 px high, by the same 23.2 px drift; the tagged line's hairline 2 px. Expected: no "Farah Z. (Gold)" (members are T11) |

`t9e_sent_line_takeaway`, `t9e_order_menu_nothing_sent`, `t9e_void_order_approval` and `t9e_bill_printed` have no reference; they were looked at (the first whole, the others cropped).

Solid fills and inks are equal, but for one: the Paid card's row labels ("Payment method", "Received") are #334155 where R has #4B5565. That is T6's and the same in the approved e15, so it is left.
