# POS reports: the day summary, the Z-report and their shared cases

What a business day adds up to (B7). `App\Domain\Report\DaySummary::of()` is a pure function of the records it is
given, so the same records always make the same summary; the server chooses the records:

- the end of day (`GET /api/terminal/v1/business-days/{date}/end-of-day`) and the summary report
  (`GET /api/terminal/v1/reports/summary?date=&counter=`): every record of the day, or one counter's;
- a Z-report: the records that became final within its range of the outlet's change feed.

| File | What |
|---|---|
| `summary.schema.json` | The day summary. |
| `z-report.schema.json` | A Z-report as issued: its number, who closed the day and with what approval and reason, the end-of-day checks at the close, and its summary. |
| `cases/summary.json` | Records and the summary they make. |

## What counts

**A business day's records** are the orders completed, cancelled or voided under it (`closed_business_date`), the
payments taken and the refunds made under it (`business_date`, at the counter of the device that took or made them),
and its drawer sessions. By counter, an order is its counter's, a payment or refund the counter that took or made it,
a drawer its counter's. A sale stands on the day it was made; a refund counts on the day it was made, whatever the
sale's day, so an issued Z-report never changes.

- `sales` adds up the bills of the orders sold (completed, and refunded since in part or whole), as the devices sold
  them; `orders` counts them (`completed`), the `cancelled` and the `voided`, and how many orders the day's sale
  refunds were of (`refunded`).
- `refunds` adds up the day's refunds (B8): `amount` + cash `rounding` = `total`, what was paid back; `sales`, the
  sale refunds' figures as the devices showed them (a payment refund, of money the order did not need, has none); and
  `tenders`, what went back by each tender (every tender, as `tenders`). Net sales are `sales` - `refunds.sales`.
- `payments` and `tenders` add up the payments: `collected` is amount + cash rounding; each tender's `online` and
  `offline` add up to its `collected`. Every tender is listed, in the order cash, card, duitnow, ewallet.
- `drawers` lists each session by counter number, then ID, with `expected` = opening float + floats added + cash
  sales - pickups - cash refunds; a counted one with `counted` and `variance` = counted - expected. `cash` adds them
  up: `expected` over every session, `counted` and `variance` over the counted ones, and how many are `uncounted`.
- `flagged_orders` lists the orders with flags, by ID, each with its flags' codes once.

## Z-reports

`POST /api/terminal/v1/business-days/{date}/close` closes the day and issues `Z-YYYYMMDD-01`. It needs a manager
(`close_business_day`, their own or as an approval), and a `reason` when a **blocking** end-of-day check fails:

| Check | Blocking | Fails when |
|---|---|---|
| `orders_cleared` | yes | An order of the day is open or held (`items`: each, `total`: their totals). |
| `kitchen_cleared` | yes | A kitchen round of the day's orders is not collected (`items`: each round, `order_id`, `display_number`, `round_id`, `status`), a paid takeaway's included; a cancelled, voided or merged order's rounds don't count. |
| `drawers_counted` | yes | A drawer session of the day is not counted (`total`: their expected cash). |
| `staff_clocked_out` | yes | A clock entry of the day is not ended. |
| `cash_pickups` | no | Never: how many pickups, and their total. |
| `card_settlement` | no | Never: the card terminal settles its own batch (a note). |

A Z-report is never changed. Each counts the records that became final (an order completed, cancelled or voided, a payment
taken, a refund made, a drawer counted) within its range of the outlet's change feed: the first, everything through the close; each
supplementary one (`-02`, `-03`, …, naming the first in `supplementary_of`), what reached the day since the one
before. A refund is a record of its own day: it leaves its order in the Z-report the order closed in. So every record is in exactly one of the day's Z-reports, and they add up to the day. A drawer still open at
the close is in none until it is counted. Records reach a closed day from tills that were offline: they are applied
and flagged `after_day_close` (resources/contracts/sync), and the server issues the supplementary Z-report once the
batch that brought them is taken.

## Shared cases

`cases/summary.json` is `{ "description", "cases" }`; a case is `{ "name", "input", "expected" }`. The `input`:

- `business_date`, and `counter` (`id`, `number`, `name`) or null for the whole outlet;
- `orders`: `id`, `display_number`, `counter_id`, `status`, `bill` (`gross`, `discount`, `net`, `service_charge`,
  `tax`, `total`), `flags` (codes);
- `payments`: `tender`, `amount`, `rounding`, `offline`, `counter_id`;
- `refunds`: `order_id`, `kind` (`sale`, `payment`), `bill` (null for a payment refund), `payments` (its parts:
  `payment_id`, `tender`, `amount`, `rounding`), `counter_id`;
- `drawers`: `id`, `counter`, `status`, `opening_float`, `floats_added`, `cash_sales`, `cash_refunds`, `pickups`,
  `counted`, `variance_reason`.

`expected` is the summary (`summary.schema.json`). Amounts are integer sen; two documents are equal when their JSON
is, whatever the order of an object's keys.
