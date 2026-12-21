# B7 notes: the business day, the cash drawer, clock-in and the Z-report

*The worker's notes for slice B7 ([slice-B7.md](./slice-B7.md)). After a compaction, read these notes and the map before any code.*

Baseline before B7: 931 tests passing.

## Decisions (with why)

### Flags are shared by every record
- `App\Domain\Order\FlagCode` and `OrderFlag` moved to `App\Domain\Sync\FlagCode` and `App\Domain\Sync\Flag`.
  - Why: the day, the drawer and clock entries are flagged too, with the same shape (`{code, detail, command_id}`).
- New codes:
  - `after_day_close`: the record names a business day already closed.
  - `previous_day_open`: a day was opened while an earlier one was still open.
  - `day_opened_by_record`: a day opened by a sale or drawer command, without its own `BusinessDayOpened`.
  - `cash_without_drawer`: a cash payment with no open drawer at its counter.
  - `variance_unexplained`: a counted drawer differs from expected with no reason.
  - `already_clocked_in`: a clock-in for staff who already have an open clock entry at the outlet.

### Where the business date goes
Commands that make sales carry the device's `business_date` (`YYYY-MM-DD`, read by `PayloadReader::date`).

| Command | What the date sets | Why |
|---|---|---|
| `OrderOpened` | `order.business_date` | numbers the order within its day; fixed once set |
| `OrderCompleted`, `OrderCancelled` | `order.closed_business_date` | a Z counts an order's sales on the day it was completed |
| `PaymentTaken` | `payment.business_date` | a Z counts the money on the day it was taken |
| `DrawerOpened` | the drawer session's day | |
| `StaffClockedIn` | the clock entry's day | carries the date but is not a `DatedCommand`: a clock-in neither locks nor opens a day (staff clock in before the day is opened); it is flagged `after_day_close` when its day is closed |

- Why both an open and a close date: if an order opened on day D is left open at close (a manager's reason) and paid on D+1, then its sales, its money and the drawer that holds the cash all land on D+1. With only the opening date, the sales would go to D's supplementary Z and the money to D+1.
- Other commands (lines, discounts, hold, note, receipt) carry no date. They change an order that is not final, and a Z counts only final records.

### The day
- `business_days`: one per (outlet, business_date). Its id is `Uuid::uuid5(outlet_id, business_date)` (`BusinessDay::idFor`), so every device and the server name the same day alike, offline.
- The document: id, outlet_id, business_date, status (open|closed), opened_by, opened_at, closed_by, closed_at, flags, changed_at, revision.
  - `closing` is never stored: it exists only inside the close's transaction.
- `BusinessDayOpened {business_date}`:
  - approval: `open_business_day`; when missing, the day is flagged `approval_missing`;
  - same date already open: accepted as a no-op, with no change in the feed;
  - same date already closed: accepted and flagged `after_day_close` on the day. Not refused: the till traded all the same, so its sales are flagged too and land in a supplementary Z;
  - an earlier day still open: applied, with the new day flagged `previous_day_open {business_date}` (the latest earlier open day).
- **Days opened by a record.** A dated command (a sale or drawer command) for a date with no day row opens the day implicitly, flagged `day_opened_by_record {command_type}`.
  - Why: every final record must land in some Z. A record filed under a day that does not exist would never be reported.
  - This is rare: a device opens its day before it sells, and its commands arrive in order.

### Locks and why the Z sees every record
- A dated command takes a SHARE lock on its day's row (`BusinessDays::enter`, which creates the row if needed) before it is reduced.
- The close takes the row FOR UPDATE, then reads the outlet's feed head.
- So a command for day D either commits before the close reads, or waits and then sees D closed (and is flagged).
- Lock order is always device → order → day → drawer, so there is no cycle.

### Z-reports
- **Immutable once issued.**
- Each Z covers a range of the outlet's change feed: `(previous Z's through_change, its own through_change]`.
- What makes a record final, and the change that stamps it:
  - an order completed or cancelled: `orders.closed_change`;
  - a payment: `payments.change_number`;
  - a drawer counted: `drawer_sessions.counted_change`.
- So the processor appends to the feed **before** it saves, to know the number.
- Why a watermark and not stamping rows with a Z id: the close would have to update many rows that commands lock in the opposite order, which can deadlock. A watermark writes nothing.
- `Z-YYYYMMDD-01` is issued by the close.
- `-02`, `-03`, … (supplementary) are issued by the server at the end of a command batch, for each closed day that has final records past its last Z.
  - A marker row in `unreported_days` (business_day_id) is inserted (`insertOrIgnore`) by a command that makes a record final under a closed day, in its transaction; `ZReports::issueDue` runs after each batch, issues and deletes it. If the issue fails (reported, never failing the batch), the next batch for the outlet catches it.
  - A supplementary Z has `closed_by` null, `supplementary_of` set to the -01's number, and no checks.
- What a Z counts, for day D within its range:
  - orders whose `closed_business_date` = D: completed ones give the sales; both completed and cancelled are counted;
  - payments whose `business_date` = D: the tenders;
  - drawers of D counted within the range;
  - flagged orders among those orders.
- A drawer still open at close is not in the -01's drawers (it shows only in the failing checks). It is reported in the Z issued after it is counted.
  - Why: each record appears in exactly one Z, so a day's Zs add up.

### The drawer
- `drawer_sessions` holds the document, with its movements projected to `drawer_movements`.
- Any device of the outlet may act on any session of the outlet.
- Commands:

| Command | Payload | Approval | Refused | Flagged |
|---|---|---|---|---|
| `DrawerOpened` | drawer_session_id, business_date, opening_float | `add_float` | drawer_exists, drawer_already_open (the counter has an open session) | after_day_close, approval_* |
| `FloatAdded` | drawer_session_id, amount (>0), reason (text) | `add_float` | drawer_not_found, drawer_closed | after_day_close, approval_* |
| `CashPickedUp` | drawer_session_id, amount (>0), reason (text) | `cash_pickup` | drawer_not_found, drawer_closed | after_day_close, approval_* |
| `DrawerOpenedWithoutSale` | drawer_session_id, reason (text) | `open_drawer` | drawer_not_found, drawer_closed | after_day_close, approval_* |
| `DrawerCounted` | drawer_session_id, counted, reason (text or null) | `close_drawer` | drawer_not_found, drawer_closed | variance_unexplained, after_day_close, approval_* |

- Reasons are kept as the device showed them (text), as for `OrderCancelled` in B5. They are not checked against B4's list.
- `DrawerOpened` has no reason: its movement is the opening float.
- **Expected** = opening_float + floats_added + cash_sales − pickups − cash_refunds (0 until B8).
  - Why a running total in the document: a re-paired device gets the drawer's expected from the snapshot, and it is simple to verify.
- A cash payment is filed to the counter's open drawer (`payment.drawer_session_id`, set by the order reducer from `context->openDrawer(counterId)`).
  - The drawer reducer's `paymentFiled` adds `amount + rounding` to `cash_sales`.
  - The processor saves the drawer and appends its change in the same transaction.
  - Late payments (flagged `payment_after_completion` or `payment_on_cancelled_order`) count like any other cash payment until B8 refunds them.
  - Card, DuitNow and e-wallet payments have no drawer.
- Count is the close: status `counted`, with expected, counted and variance (counted − expected) stored at the count.
  - A variance with no reason is flagged `variance_unexplained`.
  - A movement after the count is refused `drawer_closed`. Why: the count fixed the session's figures, and a counter has one active device, so this happens only across devices. The prototype's "add float reopens the drawer" is a new session (`DrawerOpened`).
- Approval: when the staff member's own role lacks the permission and the envelope's approval is not for it, the record is flagged `approval_missing {permission}`. An approver who is not permitted is flagged `approval_not_permitted`, as for orders.

### Clock entries
- `clock_entries`: id (made by the device), outlet_id, staff_id, business_date, clocked_in_at, clocked_out_at, clocked_out_by, flags.
- `StaffClockedIn {clock_entry_id, business_date}`: the entry is the envelope's staff member's.
  - Refused `clock_entry_exists`.
  - Flagged `already_clocked_in {clock_entry_id}`, `after_day_close`.
- `StaffClockedOut {clock_entry_id}`: anyone at the outlet may clock someone out (g09: the manager does, from end of day). Records `clocked_out_by`.
  - Refused `clock_entry_not_found`.
  - Clocking out an entry already out is accepted as a no-op.
  - Not flagged `after_day_close`: "will clock out after cleaning" is a close reason.

### Order numbers
- Unique per (counter, business_date). The `number_duplicate` flag looks within the order's day.
- `GET device` gives `business_day` (the outlet's latest open day, else its latest day, or null) and `counter.last_order_number` for that day (0 when there is none).

### End of day and close
- `GET /business-days/{date}/end-of-day` → `{business_date, status, checks, summary}`.
  - checks, in order:

| Check | Blocking | Fails when |
|---|---|---|
| `orders_cleared` | yes | orders of the day open or held |
| `drawers_counted` | yes | sessions of the day still open |
| `staff_clocked_out` | yes | entries of the day still in |
| `cash_pickups` | no | never (informational: count and total) |
| `card_settlement` | no | never (the card terminal settles its batch itself, prototype "Auto"; a note) |

  - Each check is `{code, blocking, passed, count, items}`.
  - summary: the day so far (every record of D, drawers open or counted).
- `POST /business-days/{date}/close {staff_id, approval|null, reason|null}`, with an Idempotency-Key.
  - A manager is needed: the staff member's role, or the approval's staff (permission close_business_day), verified by `Role::can`. Both must be active. Otherwise 403 `manager_approval_required`.
  - No day for the date → 404 `day_not_open`. Already closed → 409 `day_already_closed`.
  - Failing blocking checks with no reason → 409 `end_of_day_blocked`, with `checks` (the failing ones).
  - Otherwise 201 with the Z-report.
- `GET /business-days/{date}/z-reports` → `{data: [Z, …]}` in sequence order.
- `GET /reports/summary?date=&counter=` → summary (the g03 screen). `counter` is optional and must be one of the outlet's counters.

## Endpoints

Terminal (`/api/terminal/v1`, the device's token; the date is `YYYY-MM-DD`, an impossible date is 404 `not_found`):

| Method | Path | Answers |
|---|---|---|
| GET | `business-days/{date}/end-of-day` | `{business_date, status, checks, summary}`; 404 `day_not_open` |
| POST | `business-days/{date}/close` | 201 the Z-report; 403 `manager_approval_required`, 404 `day_not_open`, 409 `day_already_closed`, 409 `end_of_day_blocked` (+`checks`), 422; needs `Idempotency-Key` |
| GET | `business-days/{date}/z-reports` | `{data: [Z, …]}` by sequence; 404 `day_not_open` |
| GET | `reports/summary?date=&counter=` | the summary (any date, even one with no day: zeros); `counter` one of the outlet's, else 422 |
| GET | `device` | now with `business_day: {id, business_date, status} \| null`, `counter.last_order_number` of that day |

Admin (`/api/admin/v1`, the Back Office's Tenant):

| Method | Path | Answers |
|---|---|---|
| GET | `outlets/{outlet}/business-days?before=&limit=` | `{data: [day document, …]}` newest first; `before` a date (exclusive), `limit` 1–366, default 31 |
| GET | `outlets/{outlet}/business-days/{date}/z-reports` | `{data: [Z, …]}`; 404 `not_found` with no day |
| GET | `outlets/{outlet}/business-days/{date}/drawer-sessions` | `{data: [drawer document, …]}` by opened_at; 404 `not_found` with no day |

### Report documents (resources/contracts/reports)
- **Summary** (`summary.schema.json`, built by `App\Domain\Report\DaySummary`, cases in `cases/summary.json`):
  `{business_date, counter: {id, number, name}|null, sales: {gross, discount, net, service_charge, tax, total},
  orders: {completed, cancelled, voided, refunded}, payments: {count, amount, rounding, collected},
  tenders: [{tender, count, collected, online, offline}] (cash, card, duitnow, ewallet, always all four),
  refunds: {count, total}, drawers: [{drawer_session_id, counter, status, opening_float, floats_added, cash_sales,
  cash_refunds, pickups, expected, counted, variance, variance_reason}], cash: {expected, counted, variance, uncounted},
  flagged_orders: [{order_id, display_number, status, flags: [code]}]}`.
  - `online`/`offline` split each tender's collected by the payment's own `offline` (sent with `PaymentTaken`, B6).
- **Z-report** (`z-report.schema.json`, `App\Domain\Report\ZReport`): `{id, number (Z-YYYYMMDD-nn), sequence,
  supplementary_of (the -01's number)|null, outlet: {id, name}, business_date, issued_at, closed_by|null,
  approval|null, reason|null, checks: [check] ([] on a supplementary), summary}`. Stored as `json` (not `jsonb`) so the
  issued document keeps its key order byte for byte.
- **Check**: `{code, blocking, passed, count, total|null, items, note|null}`.

## Calls the map didn't make
- The close needs a manager who works at the outlet (the staff member or the approver), active, whose role can `close_business_day`.
- The summary answers any date, with zeros for a date with no day: the g03 screen can be opened before the day is.
- A drawer's cash goes by its session's day, not the payment's: a session is counted once, in one Z.
- Z-01 leaves out drawers still open at the close (they show in its failing check); the Z after their count has them.
- Admin lists serve the same documents as the feed (one shape per record); the days list pages by `before`/`limit`.
- Z documents are `json`, not `jsonb`: an issued document never changes, key order included.
- `OrderReducerTest` became `ReducerCasesTest` (it runs every record's cases); `SyncCases::run` dispatches by `record`.
- Feature-test fixtures `openBusinessDay()` and `openCashDrawer()` (tests/Pest.php) seed through the stores without a feed change, so earlier tests keep their feed expectations but for the day in snapshots.
- Existing sync cases gained `business_date` on dated payloads and a day and drawer in their contexts (migrated by a script; no expected figure changed but the new fields).

## For later slices
- **B8 (refunds and voids):** a refund is a final record: stamp its change on the refund row and add it to `DayRecords`
  (`refunds: {count, total}`, `orders.refunded`/`voided` are 0 now). A cash refund calls a drawer reducer step like
  `cashTaken` to add `cash_refunds` (already in the drawer document and Expected). File a refund under the business day
  it is made on (`business_date` in its payload, a `DatedCommand`), so it lands in that day's Z, or a supplementary one.
- **B13 (Back Office reports):** read the admin endpoints above; the Z documents are final and can be shown as issued.
  Days' history pages by `before`.
- **T8 (Flutter business day, drawer, clock):** dart reducers must pass `cases/day.json`, `drawer.json`, `clock.json`
  (record `business_day`, `drawer_session`, `clock_entry`); the feed's new types; the day id is uuid5(outlet, date);
  the device sends `business_date` on the dated commands; `GET device` gives the current day and the last number on it;
  order numbers restart at 1 per day. End of day: GET end-of-day, POST close (online only), then show the Z.
- **T12 (printing):** print the Z document as stored (`number`, `issued_at`, `checks`, `summary`); `-02` and later say
  "Supplementary to {supplementary_of}". The summary is the X-report (g03) for a counter or the outlet.

## Left
- Card settlement is a check that always passes, with a note (the terminal settles its own batch).
- Training mode (B15) and printing (T12) are not here.

## Log
- Flags moved to `App\Domain\Sync`; business date on dated commands; day, drawer, clock domains, reducers and cases.
- Migration 000008; models; stores; `CommandProcessor` routes by record; change feed types and snapshot.
- Reports: `DayRecords`, `EndOfDayChecks`, `ZReports` (close, supplementary issue after each batch).
- Endpoints (terminal and admin), contracts (sync and reports), OpenAPI exports.
- Tests: reducer cases (day 11, drawer 21, clock 12), summary cases 6, `BusinessDayTest` (11 endpoint tests).
- ADR-050 updated (decision 9, conflicts, consequences).
- Final: `composer test` 1011 passed; pint clean.
