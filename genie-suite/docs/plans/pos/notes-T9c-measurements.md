# T9c: measurements against the prototype

Goldens at 1280×800 (`apps/pos-terminal/test/goldens/`) against `reference/screens/`, taken 2026-12-15 by T9c's builder under [pixel-rules.md](./pixel-rules.md). Expected differences are [slice-T9c.md](./slice-T9c.md)'s.

| Reference | Golden | Worst gap | Notes |
|---|---|---|---|
| b01 | `b01_tables_floor` | 1 px (text) | the header title's top edge is 1 px higher (anti-aliasing) |
| b21 | `b21_banquet_hall` | 1 px | tiles, zoom pill and area switch |
| b23 | `b23_tables_key` | as b01 | the "2 QR" legend item is missing, as expected (C5) |
| b24 | `b24_banquet_far` | 1 px | tiles, zoom pill and area switch; names only, at 35 % |
| b28 | `b28_sign_in_tables` | byte-equal to b01's golden | |
| b36 | `b36_tables_more` | 0 px | |
| a01 (the tables figure) | `t9c_lock_occupied` | 1 px | "7 / 18" |

No reference: `t9c_display_guests`, `t9c_more_offline`, `t9c_outdoor`.

The T9 verifier measures these again.
