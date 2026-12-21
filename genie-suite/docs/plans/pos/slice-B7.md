# Slice B7: the business day, the cash drawer, clock-in and the Z-report

*The map for B7's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Plan: [plan.md](./plan.md), the B7 row. Read first:*
- *`docs/adr/050-*.md`;*
- *`notes-B5.md` ("How a later slice adds a command");*
- *`notes-B6.md` (what the drawer counts, the late-payment flags);*
- *`notes-B2.md` (`BusinessDayStatus`, `Money::sum`);*
- *`notes-B3b.md` (`Permission`, `Role::can()`, staff).*

*Keep notes in `notes-B7.md`.*

## Goal

An outlet opens its business day, each counter runs a cash drawer through the day, staff clock in and out, and a manager closes the day with the end-of-day checks and a Z-report.

The prototype:
- inventory §4.1 (steps 2, 3, 5), §4.13, §4.14, §3 `approve`;
- screens `a02`, `a05`, `a08`, `f06`–`f08`, `g01`–`g03`, `g07`–`g13`, `g16`–`g19` in `reference/screens/`. Look at them for the fields and figures each report shows.

## Decisions already made (record them in ADR-050 where they touch the protocol)

1. **The business day is per outlet, keyed by its business date** (the outlet's time zone; the date it was opened, so a day can run past midnight).
   - **Opening is a command** (`BusinessDayOpened`, offline-capable: a till must be able to start trading without the network).
   - Two devices opening the same outlet and date are one day: the second is accepted as a no-op.
   - Commands that make sales carry the device's `business_date`, and the server files orders and payments under that outlet's day. B5/B6 commands gain the field: `OrderOpened` at least; decide where else, and record it.
   - Opening while the previous day is still open is applied and flagged (ADR-050). The device's own rule (the prototype's `a02`: close the previous day first, with a manager PIN) keeps it rare.
2. **Closing the day needs the network.** It is an API request, not a sync command: `POST /api/terminal/v1/business-days/{date}/close`. The Z-report must cover every counter's records, which only the server has.
   - The device sends it after its own outbox is empty.
   - The server runs the end-of-day checks:
     - open or held orders;
     - drawers not closed;
     - staff still clocked in.
   - Blocking checks refuse the close unless a manager closes with a reason (the prototype's open-check reasons, B4's `close_business_day` reasons), with an approval verified server-side by `Role::can()`.
   - The answer is the Z-report.
   - `GET .../end-of-day` answers the checks and the day summary for the `g01`/`g07` screen before closing.
3. **Commands that arrive for a closed day are applied and flagged** `after_day_close`. Their figures go in a supplementary Z-report for that day (`Z-YYYYMMDD-02`, …), never by changing the issued one. **An issued Z-report is immutable.** That's what the `-nn` suffix is for: record it.
4. **The drawer is per counter, a session from opening to count and close.** These are commands, all offline-capable since the drawer is at the till:
   - `DrawerOpened` (with the opening float);
   - `FloatAdded`;
   - `CashPickedUp`;
   - `DrawerOpenedWithoutSale` (with a reason);
   - `DrawerCounted` (counted amount, the variance reason when it differs).
   
   Each carries the B4 reason and the envelope's `approval`. A manager approval that's missing or not permitted is **flagged**, not refused.
   - The drawer's **expected cash** = float + floats added + cash payments (`amount + rounding`, notes-B6) − pickups − cash refunds (B8 adds them). Late payments flagged in B6 count until B8 refunds them.
   - The variance = counted − expected, stored at count.
5. **Clock in and out** (`StaffClockedIn`, `StaffClockedOut`, the prototype's `a05`) are commands. The end-of-day check "Staff clocked out" reads them.
6. **Order numbers restart each business day, per counter** (staff call them aloud, so they stay short). The device restarts its counter's sequence when it opens or joins a day.
   - Uniqueness is per (counter, business day). Change B5's duplicate-number flag accordingly.
   - `GET device` gives the counter's last number **for the current day**.
   - Record the change in ADR-050.

## Build

- **Commands, as the B5 recipe:** reducers for the business day, the drawer and clock-ins (their own record types in the change feed: the device needs the day's status and its drawer's state); JSON Schemas; cases.
- **Tables:** `business_days`, `drawer_sessions`, `drawer_movements`, `clock_entries`, `z_reports` (the issued document as jsonb, its number, the day, `supplementary_of`).
- **Reports:**
  - **The day summary and Z-report as a pure function** in `App\Domain\Report` from the day's records. It contains:
    - gross sales, discounts, net sales, service charge, SST, rounding;
    - each tender's total, online and offline;
    - orders completed and cancelled (refunds and voids from B8, zero now);
    - each drawer's expected, counted and variance;
    - flagged orders.
    
    With cases, since T12 prints it.
  - **The summary report by counter and date** (`g03`): `GET /api/terminal/v1/reports/summary?date=&counter=`.
- **Admin API (read):** the outlet's business days, a day's Z-reports, and drawer sessions with their movements, for the Back Office.
- **Problems:** `day_not_open`, `day_already_closed`, `end_of_day_blocked` (with the failing checks), each with its problem type.

## Tests

- **Reducer cases:** each drawer command; the expected-cash arithmetic with mixed and late payments; a variance with and without a reason; a missing approval flagged; the day opened twice; opened while the previous day is open (flagged).
- **Endpoint tests:**
  - a full day with two counters (open the day, open drawers, sell, pick up, count, close), checking the Z-report figures by hand;
  - a close blocked by an open order, then closed with a manager's reason;
  - a close refused without a manager;
  - a late sale producing `-02` and leaving `-01` unchanged;
  - order numbers restarting the next day;
  - Tenant and outlet isolation.

## Checks before handing back

- `composer test` passes; `vendor/bin/pint --test` is clean.
- The OpenAPI exports are refreshed.
- `git status` lists only `apps/pos/**`, `docs/plans/pos/notes-B7.md`, and `docs/adr/050-*.md`.
- Another worker is building the Flutter app in `apps/pos-terminal`: don't touch it, or `docs/plans/pos/plan.md`.

## Not in B7

- refunds and voids (B8);
- training mode (B15);
- printing (T12);
- card terminal settlement (the prototype's "Auto": recorded as a check that always passes, with a note).
