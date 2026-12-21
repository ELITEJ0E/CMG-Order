# T7 check on the emulator, against the real backend (2026-12-15)

The debug app (`app.genie.pos.terminal.dev`, HEAD a0edd8af plus the working tree) upgraded in place on `pos_tablet`
(emulator-5554) with `fvm flutter run --flavor dev --dart-define-from-file=config/dev.json`; the POS server on :8004
as already running, `genie_pos`, business day 2026-12-15 open. Real dev PINs (Aisyah 142142, Faizal 098098, Mei Ling
103103, Hafiz 120120, Priya 161161). Screens in `screens-T7/` (2560×1600, named `<step>-<what>.png`). Every row below
was read with SELECT only. Every command the app sent was accepted (`commands.status`, sequences 8 to 27, none refused).

## Steps

| # | Step | Result | Server |
|---|---|---|---|
| 1 | Sign in as cashier (Aisyah) and manager (Faizal) | pass (`1-*.png`) | none needed |
| 2 | Add float RM 200.00, Faizal approves; Cash pickup RM 60.00 (Scheduled pickup), Mei Ling approves; Open drawer (Change money), Faizal approves; Drawer history lists all three | pass, with **bug 1** (`2-*.png`) | `drawer_sessions` open, float 20000; `drawer_movements` 0 opening_float 20000 (approved Faizal), 1 cash_pickup 6000 "Scheduled pickup" (Mei Ling), 2 no_sale 0 "Change money" (Faizal); commands DrawerOpened / CashPickedUp / DrawerOpenedWithoutSale with their approval permissions |
| 3 | Takeaway T1-0002, Classic Burger Combo, cash RM 40 for RM 26.20 (rounded), change RM 13.80 | pass: Cash sales RM 0.00 → RM 26.20, Expected RM 166.20 (`3-*.png`) | payment cash 2618, rounding 2, `drawer_session_id` set; session cash_sales 2620, expected 16620 |
| 4 | Takeaway T1-0003, card | pass, with **bug 3**: card types Visa, Mastercard, MyDebit, Amex (the catalogue's `tender_options`); Paid card "Card · Mastercard" (`4-*.png`) | payment card 2735, `provider` mastercard, `provider_name` Mastercard, approval 482913, trace 000117 |
| 5 | Clock in / out: Aisyah from the staff menu; Hafiz in and out, Priya in, from the lock footer; Priya out from End of day's Clock out staff | pass, with **bug 2** (`5-*.png`) | `clock_entries`: Aisyah in 06:26:07 out 06:26:19 by Aisyah; Hafiz in 06:26:48 out 06:26:56 by Hafiz; Priya in 06:27:11 out 06:27:58 by Aisyah; none flagged |
| 6 | Count & close: counted RM 160.00 of RM 166.20; Close shows "Short by RM 6.20." and the variance reasons; "Change given wrongly"; Faizal approves | pass (`6-*.png`) | session `counted`, counted 16000, variance -620, variance_reason "Change given wrongly"; movement 3 count 16000; DrawerCounted accepted |
| 7 | End of day and the summary report | pass (`7-*.png`) | see below |
| 8 | Counter & modes, 中文 width | pass, matches (`8-counter-modes.png`) | none |
| 9 | Devices | pass as built: "No devices set up on this counter yet." (`deviceStatusListProvider` is `[]` until T12) (`9-devices.png`) | none |

### Step 7, End of day as the server answers

Final state (`7-end-of-day-final-manager.png`, Faizal signed in): "1 needs attention".

- Kitchen & pickup orders cleared: **"3 orders still waiting for pickup"**, View orders. The server agrees: T1-0001, T1-0002 and
  T1-0003 are completed with `in_kitchen = true` and their one round each at `new` (`EndOfDayChecks` lists rounds not
  `collected`). View orders opens the Orders tab, which is still an empty placeholder (`7-view-orders.png`), so nothing in
  the app can mark these rounds collected yet.
- All tables & bills paid: Done. Drawers counted: Done (after step 6; before it, "Counter 1 not counted", Count drawer).
  Staff clocked out: Done (before step 5's last part, "1 still clocked in: Priya S.", Clock out). Cash pickups
  reconciled: Done, "1 pickup, RM 60.00". Card terminal settlement: Auto.
- Day summary: Gross sales RM 112.70 (the three orders' `gross` 6220 + 2470 + 2580; the prototype's label), Cash
  expected RM 166.20 (the drawer's expected), Card & e-wallet RM 27.35, Orders completed 3.
- Summary report (from End of day's Print summary and from the lock footer, `7-summary-report*.png`): Net sales RM 112.70,
  Bills 3, Cash RM 92.15 (6593 + 2618 + 2 + 2 rounding), Cards and e-wallets RM 27.35, Discounts RM 0.00, Voids and
  refunds 0 orders.

**Not closed, as told.** Close day is not offered; the button is "Close with manager PIN". To close, either:
1. clear the kitchen check: the three rounds set to `collected` (`RoundStatusSet`), which no screen can send yet (the
   Orders tab and the queue are later slices), then Close day; or
2. Close with manager PIN: a manager's approval and a `close_business_day` reason (the catalogue has 3), closing with the
   open check (the day would be flagged).

Either way the server then closes 2026-12-15 (`business_days.status` closed, a Z report); `z_reports` is empty now.

### Step 8, 中文

On the emulator (Android's CJK font) the language segments measure, at 1280×800 on row y 436 to 454: ours 702–749,
757–808, 817–875; the prototype's g04 703–749, 757–808, 817–875. The 中文 segment is 59 wide in both, edge for edge: the
16 px in the goldens was the test font only. The lock screen's buttons read EN 48, BM 48, 中文 52 (uiautomator).

## Bugs

### Bug 1: drawer reasons empty until the Order screen has been opened

Steps: start the app (fresh `flutter run`), sign in, Cash & Setup → Current drawer → Add float. The reason list reads
"No reasons set up in Back Office." and the Reason is Required, so Add float cannot go on (`2-add-float-sheet.png`).
Cancel and reopen: still empty. Open the Takeaway tab, come back, Add float: "Opening float" and "Top up change" show
(`2-add-float-reasons-after-order.png`).

Server and device: `reasons` has 2 `add_float`, 2 `cash_pickup`, 4 `open_drawer`, 3 `variance`, 3
`close_business_day`; the device's cached catalogue (`catalog.document` in `pos.sqlite`) has them all too. So the
lookup, not the data: `drawer_action_flows.dart` `startDrawerAction` reads `ref.read(catalogProvider).value`, which is
null while nothing watches the catalogue stream (the Order screen does). The same pattern is in
`end_of_day_flows.dart:51` (close_business_day reasons) and `cancel_order_dialog.dart:22`. Blocks every drawer action
(and probably Close with manager PIN) on a counter whose first stop after start is Cash & Setup.

### Bug 2: the lock screen's "Staff on shift" still reads "–"

Steps: clock Priya in from the lock footer; Done. The lock screen's KPI "Staff on shift" shows "–"
(`5-lock-after-clockins.png`). Server: Priya's `clock_entries` row open (clocked_in_at 06:27:11, no clock out). notes-T3
line 60 gives this figure to T7; `lock_page.dart` `_Kpis` still draws `lockKpiNone` for all four, its doc comment
saying "staff on shift (T7)".

### Bug 3 (minor): the card form's keyboard hides Record card payment

Steps: Card, Mastercard, type an approval code and a trace number. The keyboard covers the bottom of the pay panel,
Record card payment included (`4-card-not-recording.png`); tapping where the button was does nothing, and the
keyboard's ✓ does not close it. Only Android's Back hides it, then Record works (`4-card-ready.png`). Server: nothing
sent until then (the payment above landed after Back).

## Notes (not bugs)

- The opening float's reason ("Opening float") is shown in the approval but not kept: `DrawerOpened`'s payload has no
  `reason` (the contract), so movement 0's `reason` is null, unlike the pickup and open-drawer rows.
- A cashier clocked Priya out from End of day without an approval (`StaffClockedOut` with `approval` null,
  `clocked_out_by` Aisyah). The server accepts it; whether the prototype wants a manager here is a product question.
- Clock in / out after a clock-out reads "Not clocked in —" rather than the time out.
- T1-0001 (RM 65.93 cash, taken at 12:17 by an earlier session, before any drawer) has no `drawer_session_id`, so no
  drawer's Cash expected counts it, while the summary report's Cash RM 92.15 does. By design (notes-T7: "the cash
  payment with and without a drawer"), but worth knowing when the day is reconciled.

## Rows this check created on genie_pos

drawer_sessions 1, drawer_movements 4, clock_entries 3, orders 2, order_lines 2, payments 2, commands 20 (sequences 8
to 27). Business day and Z reports untouched.
