# POS sync: commands, the records and shared cases

How a till's changes reach the server and come back to the outlet's other tills (ADR-050). A device applies each
change to its own copy of a record with that record's reducer, keeps the command in its outbox, and sends it to
`POST /api/terminal/v1/sync/commands`; the server applies the same command with the same rules and puts the record it
answers on the outlet's change feed, `GET /api/terminal/v1/sync/changes`. The records are orders
(`App\Domain\Order\OrderReducer`), business days (`App\Domain\BusinessDay\BusinessDayReducer`), drawer sessions
(`App\Domain\Drawer\DrawerReducer`), clock entries (`App\Domain\Clock\ClockReducer`) and training sessions
(`App\Domain\Training\TrainingReducer`); the feed names each change's record `type`: `order`, `business_day`,
`drawer_session`, `clock_entry`, `training_session`, and `tax_invoice` (the server's alone: see Tax invoices). The
cases here hold both copies of the reducers to the same answers: the PHP runs every case (`tests/Unit/Domain/Sync/ReducerCasesTest.php`), and the Android
app's `pos_rules` runs its copy against the same files.

**Amounts are integer sen** and **rates basis points**; there are no floats. IDs a device makes (orders, lines,
commands, payments, drawer sessions, clock entries, training sessions, tax invoices) are **UUIDv7** in lowercase; IDs of the server's records (items,
options, staff, outlets) are UUIDs. A business day's ID is the **UUIDv5** of its date (`YYYY-MM-DD`) in the outlet's ID
as namespace, so every device names it alike.

## Business days

Every sale, payment and drawer is filed under the outlet's **business day**: the date the device has open
(`business_date`, `YYYY-MM-DD`), which may differ from the calendar date of its time (a day trading past midnight). A
device opens the day offline (`BusinessDayOpened`); the server closes it (`POST /api/terminal/v1/business-days/{date}/close`,
which needs the network, as only the server has every counter's records) and issues its Z-report
(resources/contracts/reports). The dated commands, `OrderOpened`, `OrderCompleted`, `OrderCancelled`, `OrderVoided`,
`PaymentTaken`, `OrderRefunded`, `PaymentRefunded`, `DrawerOpened` and `StaffClockedIn`, carry the day: one that names a day the outlet never opened opens it on the server, flagged
`day_opened_by_record`; one that names a day already closed is applied and flagged `after_day_close`, and the server
counts it in a supplementary Z-report of that day (`Z-20261210-02`, …). An issued Z-report never changes.

Order numbers are per counter **per business day**: they start at 1 each day (`GET /device` gives the counter's last
number on the current day).

## Schemas

| File | What |
|---|---|
| `envelope.schema.json` | A command as a device sends it: `command_id`, `sequence`, `type`, `occurred_at`, `staff_id`, `approval`, `payload`. |
| `commands/<type>.schema.json` | Each command type's payload. |
| `order.schema.json` | An order as the reducer answers it and the change feed carries it. |
| `business-day.schema.json` | A business day, likewise. |
| `drawer-session.schema.json` | A drawer session with its movements, likewise. |
| `clock-entry.schema.json` | A clock entry, likewise. |
| `training-session.schema.json` | A device's training session, likewise (B15). |
| `tax-invoice.schema.json` | A tax invoice or refund note as the change feed carries it (B14a): the server's record, which no reducer answers. |
| `definitions.schema.json` | What they share: IDs, sen, times, a business date, the bill, an option as sold, a payment, a refund, a receipt token, a member, a tax invoice request, a flag, a reason. |

The server checks what the schemas cannot say: each line of a `LinesAdded` has its own `line_id`; a cash
`PaymentTaken`'s `received` covers its `amount` and `rounding`; an `OrderRefunded` names each line and each payment
once, and its parts' amounts add up to its `bill.total`; a refund part by a tender other than cash is not rounded; a
`SplitSet` names each part once and a line once within a part, and a check's `bill.total` is its `amount`.

## Command types

| Type | Payload | What it does |
|---|---|---|
| `OrderOpened` | `order_id`, `type` (`takeaway`, `dine_in`), `number`, `business_date`, `table_id`, `guests`, `training_session_id` | Opens an order numbered from the device's counter for the business day, shown as `{prefix}{counter}-{number:04}` (`T1-0421`). Sent with the order's first line. A dine-in order is seated at a table of the outlet (`table_id`) with its `guests` (1-99; the device sends the table's seats); a takeaway names neither. `training_session_id` is the tablet's, for its practice orders (absent or null for a real order): the server refuses any `OrderOpened` naming a session, and a real one from a device in training (`training_mode`). See Training. |
| `LinesAdded` | `order_id`, `lines`, `bill` | Adds lines, as sold (item code, name, category, item price, options with their names, prices and quantities, note, takeaway). Each merges into the first like unsent line. |
| `LineChanged` | `order_id`, `line_id`, `quantity`, `options`, `note`, `takeaway`, `bill` | Replaces an unsent line's quantity, options, note and takeaway flag. The item and its price stay. |
| `LinesRemoved` | `order_id`, `line_ids`, `bill` | Removes unsent lines, all or none. |
| `OrderNoteSet` | `order_id`, `note` | Sets the order note; `""` removes it. |
| `OrderHeld` | `order_id` | Holds an open order; a table's order is not held. |
| `OrderResumed` | `order_id` | Resumes a held order. |
| `OrderCancelled` | `order_id`, `reason`, `business_date` | Cancels an open or held order with a reason's text; refused once a payment is taken (refund it). Lines the kitchen has are flagged `sent_lines_cancelled`. |
| `DiscountApplied` | `order_id`, `discount_id`, `code`, `name`, `level` (`bill`, `item`), `percent_bp` or `amount`, `cap`, `category_id`, `line_id`, `bill` | Applies a catalogue discount as the device's catalogue had it. An item discount comes off one unit of the line it names, or (`line_id` null) of the first line of its category no other item discount has; one bill discount per order. |
| `DiscountRemoved` | `order_id`, `discount_id`, `bill` | Takes a discount off, and frees its line. |
| `PaymentTaken` | `order_id`, `payment_id`, `tender` (`cash`, `card`, `duitnow`, `ewallet`), `amount`, `rounding`, `received`, `offline`, `reason`, `provider`, `provider_name`, `approval_code`, `trace_number`, `reference`, `business_date`, `part_id`, `receipt_token` | A payment on an open order, at the device's counter (`counter_id`). Cash goes in the counter's open drawer session (`drawer_session_id`; with none open it is flagged `cash_without_drawer`). `amount` is the sen of the bill it settles; each cash payment is rounded on its own to 5 sen (`rounding`, -2 to 2; 0 where the outlet does not round, and for other tenders), and its change is `received - amount - rounding`. An offline card or e-wallet payment gives its `reason`; the slip details are optional. A card or e-wallet payment's `provider` is a tender option's code (the catalogue's `tender_options`), with `provider_name` its name as the till showed it, kept as sold; both null, or neither. A provider the catalogue does not offer is flagged, never refused. Declined card attempts are not sent. While the order holds a payment, the lines, discounts and split are fixed. On a split bill it names the part it pays (`part_id`; null for none) and carries its own e-receipt token (`receipt_token`; null when unused). See Split bills. |
| `OrderCompleted` | `order_id`, `bill`, `receipt_token`, `business_date` | Completes an open order with the device's final bill and the e-receipt token the device made (32 lowercase hex, 128 random bits), so the QR prints offline. |
| `ReceiptRequested` | `order_id`, `kind` (`print`, `email`, `qr`), `email`, `payment_id` | Records a receipt asked for: the order's own on a paid order, or with `payment_id` one payment's (a split part's), at any time. An email's address goes to the mail only: it is never on the order, the change feed or the stored command. |
| `OrderVoided` | `order_id`, `reason`, `business_date` | Voids an unpaid open order the kitchen has (`void_unpaid_order`), with a void reason's text: counted as a void, not a cancellation. A held order is cancelled instead; a paid one is refunded. |
| `OrderRefunded` | `order_id`, `refund_id`, `lines` [`line_id`, `quantity`], `bill`, `payments` [`payment_id`, `tender`, `amount`, `rounding`], `reason`, `business_date` | Refunds units of a paid order's lines (`refund`): every unit left for a whole refund. `bill` is the refund's figures as the device worked them; `payments` are its parts, each paid back against one of the order's payments, by that payment's tender or in cash. See Refunds. |
| `PaymentRefunded` | `order_id`, `refund_id`, `payment_id`, `tender`, `amount`, `rounding`, `reason`, `business_date` | Pays back one payment, with no lines (`refund`): a payment of an open order at the checkout (a split part paid back, and the guest pays again), or of a closed order it did not need, such as a payment taken after another device completed or cancelled it. The order's state is unchanged. |
| `OrderSeated` | `order_id`, `table_id`, `guests`, `bill` | Seats an open takeaway ticket at a table (p80-pickt): it becomes dine-in in place, keeping its ID, number and lines, and the service charge now applies. |
| `RoundSent` | `order_id`, `round_id`, `line_ids` | Sends an order's unsent lines to the kitchen as one round, named by the device (`rounds`: `id`, `sent_at`, `sent_by`, `device_id`, `status` `new`, `status_at`; each line's `round_id`): a table's at Send, a takeaway's with its payment, before `OrderCompleted`. Rounds only append: a line like a sent one is a new line. The bill is unchanged. See The kitchen. |
| `LineVoided` | `order_id`, `line_id`, `reason`, `bill` | Voids a sent or served line (`void_sent_line`) with a void reason's text (`void_reason`): it stays on the ticket, off the bill, and an item discount pinned to it comes off. An unsent line is removed instead. |
| `LinesTakeawaySet` | `order_id`, `line_ids`, `takeaway`, `bill` | Sets a table's lines, sent or not, to takeaway (p80-tk, p80-alltk: no service charge on them) or back. Lines never merge on it. |
| `BillPrinted` | `order_id` | The table's bill printed (`bill_printed_at`, `bill_printed_by`): the table shows Bill until its bill next changes. A reprint is allowed. |
| `OrderMoved` | `order_id`, `table_id` | Moves a table's order to another table (go30): its guests, seating time, rounds and Bill state go with it. |
| `OrdersMerged` | `order_id`, `source_order_id`, `bill` | Merges two tables' open orders, neither paid: the source's lines, rounds and discounts go to the target (`order_id`, the second table picked), rounds in the order sent; guests are summed, the earlier seating kept, the notes joined one per line; the target's Bill state and any split are cleared. The source is closed `merged` (`merged_into`), with nothing on it. `bill` is the target's after. |
| `RoundStatusSet` | `order_id`, `round_id`, `status` (`preparing`, `ready`, `collected`) | Moves a round on the Queue (Start, Ready, Collected) from any device at the outlet, and stamps `status_at`. Forward only: a status at or behind the round's is accepted and changes nothing. Ready (or Collected straight from New or Preparing) serves the round's sent lines. On an open, held or sold order. See The kitchen. |
| `RoundUncollected` | `order_id`, `round_id` | The Undo after Collected: the round back to `ready`, its lines still served. A round at `ready` is unchanged; one before it is `illegal_transition`. |
| `SplitSet` | `order_id`, `split_id`, `mode` (`equal`, `item`, `amount`), `parts` [`part_id`, `amount`, `lines` [`line_id`, `weight`, `gross`, `discount`, `net`], `bill`] | Splits the bill at Continue to pay, replacing any split (Change split sends a new `split_id`): equal parts, checks by item, or by amount (`parts: []`). Each part's amount is fixed now. See Split bills. |
| `SplitCleared` | `order_id`, `split_id` | Drops the order's split (Back to full bill, Discard these checks): the one it names. |
| `MemberLinked` | `order_id`, `member_id` | Links a member the CDP found by mobile number or signed up at the till (`member`: `member_id`, `captured: false`, `command_id`, `linked_at`, `linked_by`), replacing any member or capture. See Members. |
| `MemberCaptured` | `order_id`, `phone` (E.164), `first_name`, `email`, `consent` {`sms`, `email`, `whatsapp`} | Takes a customer's number and consent with no CDP to hand (`member`: `member_id: null`, `captured: true`, ...), replacing any member or capture: the CDP finds or signs up the member from the completed order. The phone, name and email are never on the order, the change feed or the stored command. |
| `MemberUnlinked` | `order_id` | Takes the order's member or capture off it. |
| `TaxInvoiceRequested` | `order_id`, `tax_invoice_id`, `buyer` {`name`, `tin`, `id_type`, `id_value`, `sst_no`, `email`, `phone`, `address` {`line1`, `line2`, `line3`, `postcode`, `city`, `state_code`, `country_code`}} | Asks for a full tax invoice for a business buyer (`issue_tax_invoice`; `tax_invoice`: `id`, `requested_at`, `requested_by`, `approved_by`). The buyer is never on the order, the change feed or the stored command. See Tax invoices. |
| `BusinessDayOpened` | `business_date` | Opens the outlet's business day (`open_business_day`). A date open already is a no-op. |
| `DrawerOpened` | `drawer_session_id`, `business_date`, `opening_float` | Opens the counter's cash drawer with its float (`add_float`); one open drawer per counter. |
| `FloatAdded` | `drawer_session_id`, `amount`, `reason` | Cash put in the drawer (`add_float`). |
| `CashPickedUp` | `drawer_session_id`, `amount`, `reason` | Cash taken out to the safe (`cash_pickup`). |
| `DrawerOpenedWithoutSale` | `drawer_session_id`, `reason` | The drawer opened with no sale (`open_drawer`); no cash moves. |
| `DrawerCounted` | `drawer_session_id`, `counted`, `reason` | Counts and closes the drawer (`close_drawer`): `variance` is `counted - expected`, where expected is the opening float + floats added + cash payments (amount + rounding) - pickups - cash refunds. `reason` explains a variance. |
| `StaffClockedIn` | `clock_entry_id`, `business_date` | The envelope's staff member clocks in at the device's counter. |
| `StaffClockedOut` | `clock_entry_id` | Ends a clock entry: its staff member, or anyone signed in at the outlet. |
| `TrainingStarted` | `training_session_id` | The device enters training mode (`start_training_mode`): a session it names, at its counter. See Training. |
| `TrainingEnded` | `training_session_id` | The device leaves training mode: anyone signed in ends its session. A session ended already is a no-op. |

A drawer, void or refund command's permission (in brackets) is the manager's: a cashier sends the command with a manager's
`approval` for it. Without one it is applied and flagged `approval_missing`, as the till already did it. A reason is
the text the device showed from the outlet's reasons.

`bill` is what the device showed after the command: `gross`, `discount`, `net`, `service_charge`, `tax`, `total`. The
order keeps it; the server works its own (`server_bill`) and flags a difference.

## Tables

A dine-in order is at a table of the outlet (`table_id`; the catalogue's floor, `GET /catalog`'s `areas`). A table's
state is not stored: it is **free** with no open dine-in order on it, **billed** when every open order on it has its
bill printed (`bill_printed_at`), and **seated** otherwise. A change to the bill (lines, voids, takeaway, discounts, a
seating or a merge) clears the Bill state. Two devices can seat one table offline: both orders are kept, and the later
is flagged `table_occupied`. A device about to seat a table online takes its **lease** first
(`PUT /api/terminal/v1/tables/{table}/lease`), so a second device sees it taken; the lease is a courtesy, never a
refusal of a command. A table's order is never held: it stays open at its table until paid, cancelled or merged.

## The kitchen

Every order the kitchen makes reaches the Queue as its rounds (B12a): a table's, sent at Send, and a takeaway's, sent
with its payment (`PaymentTaken`, `RoundSent`, `OrderCompleted` in one batch; an outlet may send it earlier). A round
is one card on the Queue and one kitchen ticket, which the sending device prints by each line's item's `station` in its
own catalogue: the server keeps no print jobs.

- **Four statuses**, on the round (`status`, and `status_at` when it reached it): `new`, `preparing`, `ready`,
  `collected`. Collected takes it off the board; for a table, the runner took it out.
- **Forward only.** `RoundStatusSet` moves the round to a later status, a skip included (`new` to `ready`). A status at
  or behind the round's (two devices pressing Ready, or a device that was away sending Start for a round since made) is
  accepted and changes nothing: the round is past it already.
- **Ready serves.** Reaching `ready` or `collected` from `new` or `preparing` marks the round's `sent` lines `served`;
  a voided line stays voided. A served line can still be voided (`LineVoided`).
- **The Undo** after Collected is its own command, `RoundUncollected`: back to `ready`, the lines still served. It is
  the one way back, so a stale forward move never undoes anything.
- **On a sold order too.** A takeaway is paid before it is made, so the kitchen's commands apply to an open, held,
  completed, partially refunded or refunded order. A cancelled, voided or merged order's rounds are off the board
  (`order_closed`); a merge carries the source's rounds, with their statuses, to the target.
- **Nothing else changes**: no money moves and no permission is needed, so nothing is flagged; the bill, the split, the
  Bill state and the order's `status` stay as they are.
- **The snapshot** holds every order still in the kitchen (a round not collected, on an order not cancelled, voided
  or merged) besides the open and held ones, so a paid takeaway being made reaches a device that starts afresh. The
  business day closes only with the kitchen cleared (`kitchen_cleared`), unless a manager closes it with a reason.

## Refunds

A refund is final once made, kept on the order (`refunds`), and filed under the business day it is made on, at the
device's counter: that day's reports count it, whatever the sale's day. Its cash comes out of the counter's open drawer
session (`drawer_session_id`; with none open it is flagged `cash_without_drawer`).

- **Its share of the bill.** The server works a refund's figures as B2's split by item
  (`App\Domain\Refund\RefundCalculator::sale`): the order's bill split into a check of the units refunded so far,
  this refund's included, and a check of the units kept, each line weighted by its units; the refund is that
  refunded check less the one of the units refunded before it. With every unit refunded the refunded check is the
  order's `bill` itself. So a refund carries its lines' discounts, and its share of the service charge and SST by
  largest remainder, and an order's refunds add up to its bill exactly. The device's figures stand; a difference is
  flagged `refund_differs`.
- **The tenders.** The refund's total goes back to the cash payments first, then to the others, each group in the
  order taken, each payment at most what it has not yet paid back (`RefundCalculator::tenders`): a whole refund gives
  each payment back what it paid; a part refund goes back in cash where it can. The device's parts stand; parts other
  than the rule's are flagged `refund_tenders_differ`. A part goes back by its payment's tender, or in cash for any
  (cash for a card sale, with the manager's `refund`).
- **Cash rounding.** Each cash part is rounded on its own to 5 sen, the mirror of a cash payment (25.02 goes back as
  25.00; 0 where the outlet does not round); other tenders are not rounded. A whole cash refund so pays back exactly
  what was collected.
- **The order's state.** `refunded` once every unit of every charged line is refunded, `partially_refunded` before;
  a `PaymentRefunded` leaves it as it is.

## Split bills

An open order's bill can be split before it is paid (`SplitSet`), and the order keeps one split (`split`: `id`,
`mode`, `parts`, `set_at`, `set_by`).

- **The modes.** `equal`: 2 to 6 parts of the bill's total, the last taking the sen left (B2's
  `SplitCalculator::equally`: 191.34 in 3 is 63.78, 63.78, 63.78; in 4, 47.83, 47.83, 47.83, 47.85). `item`: 2 checks or more, each
  holding its share of the lines on it, by weight (a line on one check whole is weight 1; units shared are counted),
  with the line's gross, discount and net, and the check's own `bill`: B2's `byItem` (each line by largest remainder,
  the bill discount, service charge and SST shared across the checks), whose totals add up to the bill. `amount`: no
  parts set ahead (`parts: []`): each payment is its own part, typed as it is paid.
- **The parts are fixed when set** (C8). An equal part is never re-split after a payment. The device's parts stand;
  parts other than the server's working (the equal amounts by position; a check's amount, bill or line figures, the
  server working its own bill with the device's weights) are applied and flagged `split_differs`. The parts must each
  be above zero and add up to the order's bill (`split_amount_not_positive`, `split_amounts_mismatch`); B2's rules
  refuse the rest (`split_parts_out_of_range`, `line_not_on_a_check`, `empty_check`).
- **The lock.** The split changes (`SplitSet` again, `SplitCleared`) until the order **holds a payment**: some payment
  not paid back in whole. Then it is fixed, as the lines and discounts are (`order_has_payment`). A payment paid back
  at the checkout (`PaymentRefunded` of an open order) frees the lock once the order holds no money.
- **A change to the bill drops the split** (lines, voids, takeaway, discounts, a seating or a merge): its parts
  point at the bill as it was. Sending a round, printing the bill, moving, the note and holding keep it. Lines don't
  merge into a like line while a split is set.
- **A payment names its part** (`part_id`): an equal part or a check; null with no split, in a split by amount, and
  for the rest paid as one. It is never refused for its part: one the split does not have is flagged
  `split_part_unknown`, and one over what its part has left (its amount less its payments, each less what it paid
  back) `split_part_overpaid`.
- **Payment receipts.** A split payment carries its own e-receipt token (`receipt_token`), so its part's receipt
  prints with its QR offline; `ReceiptRequested` with its `payment_id` records that receipt (resources/contracts/receipts).
- **Completing.** The order completes once its payments, less what was paid back, settle the bill (`underpaid` and
  `overpaid` count that). A completed order keeps its split, for its parts' receipts.

## Members

A Tenant with the CDP (`cdp`) links members to orders (B11): the device finds one by mobile number or signs one up
through the terminal API, then sends `MemberLinked`; with no CDP to hand it sends `MemberCaptured` instead, and the CDP
creates the member from the completed order.

- **No personal data in the document.** `member` holds the CDP's member ID, or the fact of a capture; never a phone, a
  name or an email. The server keeps a capture's apart, encrypted, until the CDP has the order.
- **One member per order**, whatever it is split into: a link or a capture replaces the last.
- **The window.** On an open or held order, and on a sold one (completed, partially refunded, refunded) until its
  closing business day (`closed_business_date`) is closed: then `member_window_closed`. A cancelled, voided or merged
  order is `order_closed`. The bill is unchanged; nothing is flagged.
- **A merge** keeps the target's member, else takes the source's (a capture moves with it); the source has none after.
- **A Tenant without the CDP** has its member commands refused (`members_not_offered`): no member can reach the CDP.

## Refused, or applied and flagged

A command is **refused** only when it cannot be applied; it then changes nothing (the device takes the record's state
from the change feed):

| Code | When |
|---|---|
| `invalid_command` | Not as its schemas say; `problems` maps each JSON path (`payload.lines.0.quantity`) to what is wrong. |
| `unknown_command_type` | A type this server does not know. |
| `staff_not_found` | `staff_id` is no one the Tenant has. |
| `order_not_found` | No such order at the device's outlet (another outlet's answers the same). |
| `order_exists` | `OrderOpened` for an order that exists. |
| `order_closed` | The order is completed, cancelled, voided, refunded or merged (`ReceiptRequested`, a `PaymentRefunded`, and a sold order's member and kitchen commands aside). |
| `order_not_open` | A line, note, discount or completion for a held order: resume it first. |
| `illegal_transition` | A move the order's state machine does not allow: holding a held order, resuming an open one; or `RoundUncollected` of a round at `new` or `preparing`. |
| `line_not_found` | The order has no such line. |
| `line_exists` | The order already has a line with that ID. |
| `line_already_sent` | Changing or removing a line sent to the kitchen, or sending it in another round: void it instead. |
| `line_not_sent` | `LineVoided` of a line the kitchen does not have: remove it instead. |
| `line_voided` | A discount on, or takeaway for, a voided line. |
| `table_not_found` | No such table at the device's outlet, active or not. |
| `order_not_dine_in` | A table command (`LinesTakeawaySet`, `BillPrinted`, `OrderMoved`, `OrdersMerged`) on a takeaway order. |
| `order_at_table` | `OrderSeated` of an order already at a table (move it), or `OrderHeld` of a table's order. |
| `round_exists` | The order has a round with that `round_id`: sent twice. |
| `round_not_found` | `RoundStatusSet` or `RoundUncollected` of a round the order does not have. |
| `merge_same_order` | `OrdersMerged` of an order into itself. |
| `split_not_found` | `SplitCleared` of a split the order does not have (none, or another one). |
| `members_not_offered` | A member command from a Tenant without the CDP (checked before the order). |
| `member_window_closed` | A member command on a sold order whose closing business day is closed. |
| `member_not_linked` | `MemberUnlinked` of an order with no member. |
| `tax_invoices_not_offered` | `TaxInvoiceRequested` at an outlet with no supplier issuing e-invoices (checked before the order). |
| `tax_invoice_exists` | `TaxInvoiceRequested` on an order that has one requested, or naming an invoice ID another invoice has (the server's check: not in the cases); `OrdersMerged` of a source with one requested. |
| `split_parts_out_of_range` | An equal split of other than 2 to 6 parts, or a split by item of fewer than 2 checks. |
| `split_amount_not_positive` | A part of an equal or by-item split of no amount. |
| `split_amounts_mismatch` | Parts that do not add up to the order's bill. |
| `line_not_on_a_check` | A split by item that leaves a line of the bill on no check. |
| `empty_check` | A split by item with a check holding no line. |
| `item_not_found` | No such item in the Tenant's catalogue, active or not. |
| `discount_not_found` | No such discount in the Tenant's catalogue, active or not. |
| `discount_applied_twice` | The order has the discount already. |
| `one_bill_discount_per_order` | A second bill discount: remove the first. |
| `discount_not_eligible` | An item discount on a line of another category. |
| `line_has_discount` | An item discount on a line another item discount has. |
| `discount_not_applied` | `DiscountRemoved` of a discount the order does not have. |
| `order_has_payment` | Changing the lines, discounts or split, cancelling or voiding, voiding a line or merging (either order), while the order holds a payment (one not paid back in whole). |
| `payment_exists` | The order has a payment with that `payment_id`: sent twice. Otherwise a payment is never refused, whatever the order's state (money has moved): on a completed or cancelled order it is kept and flagged. |
| `order_not_completed` | The order's own receipt, or a refund of its lines, for an order not paid and completed. |
| `payment_not_found` | A refund part, or a payment's receipt, names a payment the order does not have. |
| `refund_exists` | The order has a refund with that `refund_id`: sent twice. |
| `refund_exceeds_paid` | More units of a line than are left to refund, or more from a payment than it has left to pay back. |
| `refund_tender_invalid` | A refund part by a tender other than its payment's or cash. |
| `drawer_not_found` | No such drawer session at the device's outlet. |
| `drawer_exists` | `DrawerOpened` for a drawer session that exists. |
| `drawer_already_open` | `DrawerOpened` while the counter has a drawer session open: count it first. |
| `drawer_closed` | A movement or count on a drawer session already counted: its figures are final. |
| `clock_entry_not_found` | `StaffClockedOut` of no clock entry at the device's outlet. |
| `clock_entry_exists` | `StaffClockedIn` for a clock entry that exists. |
| `training_session_exists` | `TrainingStarted` for a training session that exists. |
| `training_in_progress` | `TrainingStarted` while the device has a training session open: end it first. |
| `training_session_not_found` | `TrainingEnded` of no training session of the device. |
| `training_mode` | A command the device's mode does not allow (B15): a real order's command, a real `OrderOpened`, a drawer command or `BusinessDayOpened` from a device in training; any `OrderOpened` naming a training session (practice orders stay on the tablet, B15r). See Training. |

Anything else the till did is **applied and flagged** on the record (`flags`: `code`, `detail`, `command_id`) for the
Back Office to review:

| Flag | Detail | When |
|---|---|---|
| `price_differs` | `line_id`, `item_id`, `option_id` (null for the item), `sold`, `catalog` | An item or option sold at another price than the catalogue's now. |
| `options_invalid` | `line_id`, `item_id`, `violations` [`code`, `group_id`, `option_id`] | The options break the item's modifier rules now (`rules/modifiers.json`'s codes). |
| `item_unavailable` | `line_id`, `item_id` | The item is off the POS at the outlet. |
| `item_inactive` | `line_id`, `item_id` | The item was taken off the menu. |
| `bill_differs` | `sold`, `calculated` | The device's bill is not the server's working of the lines. |
| `staff_inactive` | `staff_id` | The staff member was deactivated. |
| `staff_not_at_outlet` | `staff_id` | The staff member does not work at the outlet. |
| `approval_not_permitted` | `staff_id`, `permission`, `reason` (`unknown_staff`, `staff_inactive`, `role_lacks_permission`) | The approver may not approve it. |
| `number_duplicate` | `number`, `order_id` | Another order of the counter has the number on the same business day. |
| `discount_differs` | `discount_id`, `sold`, `catalog` (each `level`, `percent_bp`, `amount`, `cap`, `category_id`) | A discount sold on other terms than the catalogue's now; the bill uses the sold terms. |
| `discount_inactive` | `discount_id` | The discount was deactivated. |
| `discount_not_offered` | `discount_id`, `day` (ISO 1-7, the outlet's time), `days` | Applied on a day its schedule does not offer it. |
| `approval_missing` | `permission` | A discount, drawer command, day opening, void, refund or training session that needs a permission, done by a staff member without it and no approval for it. |
| `rounding_differs` | `payment_id` (and `refund_id` for a refund part), `sold`, `calculated` | A cash payment or cash refund part rounded otherwise than the outlet's rule. |
| `underpaid` | `total`, `settled`, `short` | Completed with payments short of the final bill's total. |
| `overpaid` | `total`, `settled`, `over` | Completed with payments over the total. |
| `receipt_token_taken` | `receipt_token`, `payment_id` (a payment's) | Another order or payment has the token; the order or payment keeps none. |
| `payment_after_completion` | `payment_id`, `status`, `total`, `settled` | A payment on an order another device had completed (or since refunded): kept, the order's state unchanged. |
| `payment_on_cancelled_order` | `payment_id`, `status`, `total`, `settled` | A payment on an order another device had cancelled, voided or merged away: kept, to be refunded. |
| `after_day_close` | `business_date`, `payment_id` (a payment's), `refund_id` (a refund's) | Filed under a business day already closed: an order opened, completed, cancelled or voided, a payment, a refund, a drawer command, a clock-in, or the day opened again (on the day). Counted in a supplementary Z-report. |
| `previous_day_open` | `business_date` | A business day opened while an earlier one (the latest named) is still open. |
| `day_opened_by_record` | `command_type` | On a business day the server opened for a sale or drawer command that named a day the outlet never opened. |
| `cash_without_drawer` | `payment_id` or `refund_id`, `counter_id` | A cash payment or cash refund at a counter with no drawer session open. |
| `variance_unexplained` | `expected`, `counted`, `variance` | A drawer counted off with no reason. |
| `already_clocked_in` | `clock_entry_id` | Clocked in while an earlier entry of the staff member at the outlet is open. |
| `refund_differs` | `refund_id`, `sold`, `calculated` | A refund's figures are not the server's working of its lines' share of the bill. |
| `refund_tenders_differ` | `refund_id`, `sold`, `calculated` (each [`payment_id`, `amount`]) | A refund's parts go back to the payments otherwise than the rule's (cash first). |
| `table_occupied` | `table_id`, `order_id` | Seated at, or moved to, a table another open order is on (seated by another device offline): both are kept. |
| `table_inactive` | `table_id` | Seated at, or moved to, a table taken off the floor. |
| `sent_lines_cancelled` | `line_ids` | A cancel of an order whose lines the kitchen has (sent or served). |
| `refund_beyond_excess` | `refund_id`, `payment_id`, `amount`, `excess` | A `PaymentRefunded` of a closed order pays back more than the order holds beyond its sale (its payments, less what was paid back, less the sale still owed: none on a cancelled or voided order). Not on an open order, which has settled nothing yet. |
| `split_differs` | `split_id`, `sold`, `calculated` (each the parts as the order keeps them) | A split's parts are not the server's working: the equal amounts, or a check's amount, bill or line figures. |
| `split_part_unknown` | `payment_id`, `part_id` | A payment names a part the order's split does not have (no split, another split, or a split by amount): kept as sent. |
| `split_part_overpaid` | `payment_id`, `part_id`, `amount`, `left` | A payment over what its part has left to pay. |
| `provider_unknown` | `payment_id`, `tender`, `provider` | A payment names a provider no tender option has, or one of another tender (a card type on an e-wallet payment, any provider on DuitNow QR): kept as sold. |
| `provider_inactive` | `payment_id`, `provider` | A payment names a tender option since deactivated (an older catalogue). |
| `provider_not_offered` | `payment_id`, `provider` | A payment names a tender option switched off at the device's outlet. |

## Tax invoices

A business buyer asks for a **full tax invoice** (B14a, LHDN e-invoicing) at an outlet whose supplier (the legal
entity selling: the Back Office's `admin/suppliers`, one per outlet) has e-invoicing on; the device knows from
`GET /device`'s `tax_invoices`, and the cases from the context's `tax_invoices` (false when absent). Elsewhere the
command is `tax_invoices_not_offered`, checked before the order.

- **The request on the order, never the buyer.** `TaxInvoiceRequested` names the invoice (`tax_invoice_id`, a UUIDv7
  the device makes) and carries the buyer's details as LHDN asks for them: the order's `tax_invoice` keeps only the ID,
  when, who asked and who approved. The server keeps the buyer encrypted in the invoice alone, stores the command
  without it (`buyer: null`), and never puts it on the change feed, in the CDP's events or the data pipeline.
- **When.** On an open, held, completed or partly refunded order, whatever its business day (an invoice is not a sale:
  never `after_day_close`). A cancelled, voided, merged or wholly refunded order is `order_closed`. One per order from
  the till: a second is `tax_invoice_exists`.
- **Who.** `issue_tax_invoice`: a manager, or a cashier with a manager's `approval` for it (`approved_by`); without one
  it is applied and flagged `approval_missing`.
- **A merge** keeps the target's request; a source with one is refused (`tax_invoice_exists`): its invoice would have
  no order.
- **The server's record.** The server numbers the invoice when the order is sold (at once on a completed order, else at
  its `OrderCompleted`): `INV-2026-00001`, the supplier's own series per calendar year in Malaysia, never reused; it
  submits it to LHDN and follows its status. A refund of an invoiced order is a refund note (`RN-…`) of its own. Each
  change reaches every device of the outlet as a `tax_invoice` record (`tax-invoice.schema.json`: number, status,
  total, the validation link, never the buyer); no reducer answers it, and the device never makes one. An order
  cancelled or voided before it was sold withdraws its request.
- **Declined (B14c).** A sale nobody asked an invoice for goes into the outlet's consolidated e-invoice for the month
  (built in the first days of the next), or, above RM 10,000, into an invoice of its own to General Public once its
  business day closes (or 24 hours after the sale). A request that comes after is still accepted (the device cannot
  know the server's books), and its record comes back `declined`, never numbered, its `problem.code`
  `already_consolidated`, `general_public_invoice_issued` or `invoice_exists`: the till shows "Not issued" and why.
- **Corrections (B14c).** The Back Office cancels a valid invoice within 72 hours of validation (`cancelled`), or
  raises a credit note after (`credit_note`, `CN-…`, against it: the invoice is credited), then may re-issue the
  order's invoice: a new `invoice` record with a server-made ID under the same `order_id`, with refund notes for the
  order's earlier refunds. A device keys an order's invoices by `order_id` and shows the newest that is neither
  cancelled nor credited.
- **The supplier's books.** General-public and consolidated e-invoices, and their notes, are never on the feed or in a
  snapshot: no order on a device asked for them.

## Training

A device practises in **training mode** (B15), offline as online. Its mode is its training session: `TrainingStarted`
opens one (`start_training_mode`: a cashier sends a manager's `approval`; without one it is applied and flagged
`approval_missing`), `TrainingEnded` ends it. One session open per device (`training_in_progress`); a device ends only
its own (`training_session_not_found`). The server keeps the device's open session on the device, and every reducer
reads it (`terminal.training_session_id` in the cases).

- **Practice orders never reach the server** (B15r). The tablet applies them with its own copy of the reducer, and
  keeps and clears them itself: their rules (their own `TR-T1-0001` series, no drawer, day or table flags, no member,
  e-receipt or tax invoice) and cases are the tablet's, in `apps/pos-terminal/packages/pos_rules/test/practice/`. The
  server refuses any `OrderOpened` naming a session (`training_mode`); a later command on a practice order names an
  order it never stored (`order_not_found`).
- **A device in training touches nothing real.** A real order's command (in a merge too), a real `OrderOpened`, the
  drawer commands and `BusinessDayOpened` are `training_mode` from a device in training; a clock-in is real and
  accepted.

A training session's changes go on the outlet's feed for every device, as any other record's, and a snapshot holds the
outlet's open sessions: a device in training reads its own mode from it. Nothing of practice reaches reports, the
Z-report, end of day, the order history, the CDP, the data pipeline, e-receipts or tax invoices.

## Shared cases

Each file in `cases/` is `{ "description", "record"?, "context", "cases" }`. `record` is what its cases apply commands
to: `order` (when absent), `order_merge`, `business_day`, `drawer_session`, `clock_entry` or `training_session`. An `order_merge` case's
`state` and `expected` are `{ "into", "from" }`, the target and the source of its `OrdersMerged`, each an order (or
null for an order not found). A case is `{ "name", "context"?, "state",
"commands", "expected" }` or, in place of `expected`, `"error"` (the code the **last** command is refused with; the
earlier ones are applied) and, for `invalid_command`, `"problems"` (the JSON paths). `state` is the record before the
commands (its schema) or null; `expected` is the record after them. A case's `context` replaces the file's keys it
names. In a drawer file a `PaymentTaken` is the drawer's side of a cash payment the order filed to it: its amount and
rounding go in `cash_sales`; another tender leaves the drawer as it is. Likewise an `OrderRefunded` or
`PaymentRefunded` is the drawer's side of a refund: its cash parts' amounts and rounding go in `cash_refunds`.

The `context` is what the reducers read besides the record:

- `terminal`: `device_id`, `outlet_id`, `counter_id`, `counter_number`, `training_session_id` (null when absent: not in
  training mode): the device sending the commands;
- `settings`: `service_charge_bp`, `service_charge_on_takeaway`, `tax_bp`, `tax_on_takeaway`, `order_number_prefix`,
  `cash_rounding` (whether cash rounds to 5 sen), `timezone` (the outlet's);
- `items`: `id`, `price`, `active`, `available` (on the POS at the outlet), `modifier_groups` [`modifier_group_id`,
  `required`]: the server's catalogue now;
- `modifier_groups`: `id`, `min`, `max`, `options` [`id`, `price`, `takes_quantity`]: active options only;
- `discounts`: `id`, `code`, `name`, `level`, `percent_bp`, `amount`, `cap`, `category_id`, `requires_permission`, `days`
  (ISO days offered; empty for every day), `active`: the server's catalogue now;
- `tender_options`: `code`, `tender` (`card`, `ewallet`), `name`, `active`, `offered` (at the device's outlet; true when
  absent): the Tenant's tender options, active or not (`[]` when absent);
- `staff`: `id`, `role`, `active`, `works_at_outlet`;
- `orders`: `id`, `counter_id`, `business_date`, `number`, `receipt_token`?, `payment_receipt_tokens`? (`[]` when
  absent), `table_id`?, `status`? (`open` when absent): the numbers the counter's other orders have on each business
  day, the receipt tokens other orders and their payments have, and the tables the outlet's open orders are on;
- `tables`: `id`, `name`, `seats`, `active`: the outlet's floor, active or not;
- `business_days`: `business_date`, `status` (`open`, `closed`): the outlet's days; a date not listed was never opened;
- `drawers`: `id`, `counter_id`, `status` (`open`, `counted`): the outlet's drawer sessions, for a counter's open one;
- `clock_entries`: `id`, `staff_id`, `clocked_out`: the outlet's clock entries, for a staff member's open one;
- `cdp`: whether the Tenant has the CDP (false when absent): member commands are refused without it;
- `tax_invoices`: whether the outlet's supplier issues e-invoices (false when absent): `TaxInvoiceRequested` is refused
  without it.

Two documents are equal when their JSON is, whatever the order of an object's keys. Times in documents are UTC with
milliseconds.

| File | Covers |
|---|---|
| `cases/open.json` | Opening an order: the number and its display form, a duplicate number, who opened it. |
| `cases/lines.json` | Adding lines (and merging), changing and removing unsent lines, the order note, what a held order refuses. |
| `cases/status.json` | Holding, resuming, cancelling and voiding, and what a closed or unknown order refuses. |
| `cases/flags.json` | Stale prices, invalid options, unavailable or inactive items, a bill that differs, staff and approval flags. |
| `cases/envelope.json` | The envelope: what makes a command malformed before its payload is read. |
| `cases/discounts.json` | Bill and item discounts applied and removed, what is refused, and the terms, day and approval flags. |
| `cases/payments.json` | Cash rounding and change, card, DuitNow QR, e-wallet, offline payments, mixed tenders, what a payment fixes. |
| `cases/complete.json` | Completing (the prototype's T3 sale, short or over payments, the receipt token) and receipts asked for. |
| `cases/refunds.json` | Whole and line refunds of the T3 sale paid in cash, by card and mixed: the shares of the bill, cash first, cash rounding, cash for a card sale, the drawer and the day, what is refused; a payment paid back on its own, at the checkout too. |
| `cases/tables.json` | Dine-in at a table: opening at a table and seating a takeaway ticket, a table another device seated or taken off the floor, moving, printing the bill, what a table's order refuses. |
| `cases/rounds.json` | Kitchen rounds, sent lines fixed, voids of sent lines and their approval, lines set to takeaway (e21's RM188.72), a cancel with sent lines. |
| `cases/kitchen.json` | The kitchen: a takeaway's round sent with its payment, Start, Ready serving the lines, Collected and its Undo, a skip, a stale move and the same move twice, moves on a completed order, and what is refused. |
| `cases/merge.json` | Two tables merged: lines, rounds, discounts, guests, notes and the source closed as merged; a split dropped; the member; a tax invoice's request; what a merge refuses; a training with a real order. |
| `cases/split.json` | Split bills: equal parts, checks by item with shared lines, by amount; set, changed and cleared; the lock and what frees it; payments naming their parts, their receipt tokens; paid back at the checkout; completing; payment receipts asked for. |
| `cases/members.json` | Members: linked, captured, replaced and unlinked, on an open order and on a sold one the same day; the window, a Tenant without the CDP, a bad phone (a merge's member is in `cases/merge.json`). |
| `cases/day.json` | Opening a business day: who may, a second opening, an earlier day still open, a day already closed, a device in training mode. |
| `cases/drawer.json` | A drawer's float, floats added, pickups, no-sale openings, cash payments (mixed and late), cash refunds, the count and its variance, approvals, what is refused, a device in training mode. |
| `cases/clock.json` | Clocking in and out: clocked in twice, a closed day, clocking someone else out, what is refused; a clock-in in training mode. |
| `cases/training.json` | Training sessions: started by a manager, with and without an approval, by the wrong approver; started twice, a second one open; ended, twice, another device's; an unknown staff member. |
| `cases/tax-invoices.json` | Tax invoices asked for: on an open, held, completed and partly refunded order, by whom and with what approval, after the day closed, what is refused, a buyer's required fields (a merge's request is in `cases/merge.json`). |
| `cases/tender-options.json` | A payment's provider against the catalogue's tender options: a known card type and e-wallet, online and offline; an unknown code, one of another tender, a provider on DuitNow QR; a deactivated option, one switched off at the outlet; a name that differs; a null provider; a provider without its name and a name without a provider. |
| `cases/training-mode.json` | What a device in training may do to orders: no real order opened or touched, and any `OrderOpened` naming a training session refused, from a device in training or not (B15r). |
