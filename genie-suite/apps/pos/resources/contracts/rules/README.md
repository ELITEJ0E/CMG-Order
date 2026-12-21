# POS rules: shared cases

The worked cases of the POS's domain rules (`apps/pos/app/Domain`), in language-neutral JSON. The PHP runs every case
(`tests/Unit/Domain/*RulesTest.php`); a client in any language tests its own copy of the rules against the same files,
so the two cannot drift. This is the pattern of `packages/genie-period`'s `compare-cases.json`.

**Amounts are integer sen** (RM 151.58 is `15158`) and **rates are basis points** (10 % is `1000`). There are no
floats anywhere. Each file is `{ "description", "cases" }`; each case is `{ "name", "input", "expected" }`, or
`{ "name", "input", "error" }` where the rule refuses the input with that stable error code. Names are unique within a
file. Cases named with a screen (`e34`, `e21`, …) reproduce a figure of the hi-fi prototype v0.8
(`docs/plans/pos/reference/screens/`).

| File | Covers |
|---|---|
| `rounding.json` | Cash rounding to 5 sen (Bank Negara Malaysia): every remainder 0–9, the prototype's cash totals, refunds. Only cash is rounded. |
| `modifiers.json` | Modifier validation (required group missing, under min, over max, unknown group or option, a quantity on an option that takes none) and the unit price: the item price plus each option's price times its quantity. |
| `merge.json` | When an added line merges into an existing one: unsent lines with the same item, unit price, options and quantities, note (trimmed, the ASCII letters in any case; other letters as typed), takeaway flag and pinned discount. Sent, served and voided lines never merge. |
| `bill.json` | The bill in ADR-041's order: gross, item discounts, the one bill discount (capped percentage or flat amount) shared over the lines, net per line, service charge on table-service lines that are not takeaway, SST on the taxed lines plus the service charge, the total and its cash rounding. The outlet's charges come in each case's input. |
| `split.json` | Split equally (2–6 parts, the last taking the sen left), by amount (the parts must add up to the total), and by item into checks (lines or weighted shares of lines; each check's discount share, service charge and SST; the checks add up to the bill). |
| `transitions.json` | Every pair of states of the order, line, table, business day and card payment machines: allowed, or `illegal_transition`. |
| `permissions.json` | Every role against every permission (the actions the prototype puts behind a manager's PIN): whether the role does it on its own and approves it for others. The managers (`assistant_manager`, `outlet_manager`) can do all of them; `cashier` and `kitchen_crew` none. |
| `pins.json` | PIN rules: exactly 6 ASCII digits, not one digit six times (`000000`), not a straight run up or down (`123456`, `654321`; no wrap past 9). Cases with a `hash` check a PIN against a stored bcrypt hash (cost 10, `$2b$`), as a device does offline. |

## Error codes

| Code | When |
|---|---|
| `invalid_quantity` | A line or option quantity below 1 |
| `invalid_amount` | A negative price, discount amount, cap or total to split |
| `invalid_rate` | A rate outside 0–10000 basis points |
| `invalid_allocation` | Allocating over no weights, a negative weight, or only zero weights |
| `invalid_modifier_group` | A group whose min is above its max, or whose max is below 1 |
| `invalid_modifier_selection` | Pricing a selection that has violations |
| `lines_cannot_merge` | Merging lines that are not the same unsent line |
| `one_bill_discount_per_order` | A second bill discount on one order |
| `discount_applied_twice` | The same discount twice on one order |
| `discount_not_eligible` | An item discount pinned to a line of another category |
| `split_parts_out_of_range` | Equally outside 2–6 parts; by amount or by item in fewer than 2 |
| `split_amount_not_positive` | A part by amount of zero or less |
| `split_amounts_mismatch` | Parts by amount that do not add up to the total |
| `duplicate_check`, `unknown_check`, `unknown_line`, `invalid_share_weight`, `line_not_on_a_check`, `empty_check` | A split by item whose checks and shares do not cover the bill exactly |
| `illegal_transition` | A move a status machine does not allow |
| `pin_not_six_digits` | A PIN that is not exactly 6 digits 0–9 |
| `pin_all_same_digit` | A PIN of one digit six times |
| `pin_sequential` | A PIN that is a straight run of digits, up or down |

## Fields

- A **line** in `bill.json` and `split.json`: `id`, `item`, `category`, `unit_price`, `qty`, `note`, `takeaway`,
  `discount` (the id of an item discount pinned to it, or null) and `status` (`unsent`, `sent`, `served`, `voided`;
  a voided line is not on the bill). `merge.json`'s lines add `options`: `[{ "group", "option", "qty" }]`.
- **Charges**: `service_charge_bp`, `service_charge_on_takeaway`, `tax_bp`, `tax_on_takeaway`. The prototype's are
  1000, false, 600, true.
- **Order type**: the CDP's `OrderCompleted.v1` values. `dine_in` (at a table: the only one with service charge),
  `takeaway` or `delivery` (an online or platform order); in both of the last two every line is takeaway.
- A **discount**: `id`, `level` (`bill` or `item`), then `percent_bp` with an optional `cap`, or `amount`; an item
  discount names its `category`.
- A **role**: `cashier`, `kitchen_crew`, `assistant_manager`, `outlet_manager`. A **permission**:
  `void_sent_line`, `void_unpaid_order`, `refund`, `change_part_paid_order`, `open_drawer`, `cash_pickup`,
  `add_float`, `close_drawer`, `apply_manager_discount`, `staff_meal`, `issue_tax_invoice`, `start_training_mode`,
  `open_counter_settings`, `edit_floor_plan`, `open_business_day`, `close_business_day` (`App\Domain\Staff\Permission`
  says what each covers).
- A **share** in a split by item: `line`, `check` and `weight` (1 when left out). A line's shares divide it by weight:
  of a 2× line, one unit to check A and the other shared by A and B is A 3, B 1.
