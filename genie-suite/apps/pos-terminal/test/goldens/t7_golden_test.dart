// Cash & Setup drawn at the prototype's 1280×800, to compare with its
// screens: `f06` (= `g11`), `f07`, `f08`, `g12`, `g13`, `g18`, `g01`,
// `g07`, `g08`, `g16`, `g02`, `g10`, `g03`, `g06`, `g04` (= `g14`), `g09`,
// `a05`, `g19`; `t7_*` are ours. The
// business day is Mon 30 Nov 2026 as the screenshots have it, with f06's
// drawer (RM 200.00 float, RM 2,115.25 cash sales, RM 27.80 refunds,
// RM 800.00 picked up).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/data/end_of_day_repository.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';
import 'package:pos_terminal/features/cash_setup/ui/summary_report_dialog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';

import '../helpers/cash_fixtures.dart';
import '../helpers/cash_setup_screen.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';
import '../helpers/pump_app.dart';
import '../helpers/staff_fixtures.dart';

void main() {
  golden('f06 Current drawer, open (g11 is the same screen)', (tester) async {
    await pumpCashSetup(tester);
    await matchesApp('f06_current_drawer');
  });

  golden('g13 Drawer history, three movements', (tester) async {
    await pumpCashSetup(tester, section: CashSetupSection.history);
    await matchesApp('g13_drawer_history');
  });

  golden('Current drawer, counted: Drawer closed', (tester) async {
    await pumpCashSetup(tester, sessions: [hubSessionJson(counted: 148745)]);
    await matchesApp('t7_drawer_closed');
  });

  golden('the side rail layout: the dual rail on Current drawer', (
    tester,
  ) async {
    await pumpCashSetup(tester, layout: NavLayout.sideRail);
    await matchesApp('t7_side_rail_cash_setup');
  });

  golden('f07 Cash pickup, RM 800.00 typed, no reason yet', (tester) async {
    await pumpCashSetup(tester);
    await startDrawerButton(tester, 'Cash pickup');
    await typeMoney(tester, ['8', '00', '00']);
    await matchesApp('f07_cash_pickup');
  });

  golden('f08 Open drawer, no reason yet', (tester) async {
    await pumpCashSetup(tester);
    await startDrawerButton(tester, 'Open drawer');
    await matchesApp('f08_open_drawer');
  });

  golden('g12 Count & close, RM 1,290.00 counted: the calm difference', (
    tester,
  ) async {
    await pumpCashSetup(tester);
    await startDrawerButton(tester, 'Count & close drawer');
    await typeMoney(tester, ['1', '2', '9', '0', '00']);
    await matchesApp('g12_count_close_drawer');
  });

  golden('g18 Add float RM 100.00: the approval, no reason step', (
    tester,
  ) async {
    await pumpCashSetup(tester);
    await startDrawerButton(tester, 'Add float');
    await typeMoney(tester, ['1', '00', '00']);
    await tester.tap(find.text('Top up change'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Add float RM 100.00'));
    await tester.pumpAndSettle();
    await matchesApp('g18_add_float_approval');
  });

  golden('Add float with no drawer open: Opening float, RM 200.00', (
    tester,
  ) async {
    await pumpCashSetup(tester, sessions: [hubSessionJson(counted: 148745)]);
    await startDrawerButton(tester, 'Add float');
    await tester.tap(find.text('Opening float').last);
    await tester.pump();
    await typeMoney(tester, ['2', '00', '00']);
    await matchesApp('t7_add_float');
  });

  golden('Count & close after Close with a difference: the reasons', (
    tester,
  ) async {
    await pumpCashSetup(tester);
    await startDrawerButton(tester, 'Count & close drawer');
    await typeMoney(tester, ['1', '2', '9', '0', '00']);
    await tester.tap(find.text('Close drawer'));
    await tester.pumpAndSettle();
    await matchesApp('t7_count_variance_reason');
  });

  golden('g01 End of day, three checks open', (tester) async {
    await pumpCashSetup(tester, section: CashSetupSection.endOfDay);
    await matchesApp('g01_eod_open_checks');
  });

  golden('g07 End of day, ready to close', (tester) async {
    await pumpCashSetup(
      tester,
      section: CashSetupSection.endOfDay,
      endOfDay: clearChecksView(),
    );
    await matchesApp('g07_eod_ready');
  });

  golden('g08 End of day of the day before, still open', (tester) async {
    await pumpCashSetup(
      tester,
      section: CashSetupSection.endOfDay,
      businessDay: PreviousDayOpen(_sunday),
      sessions: [hubSessionJson(businessDate: _sundayDate)],
      endOfDay: openChecksView(date: _sundayDate),
    );
    await matchesApp('g08_eod_previous_day');
  });

  golden('End of day offline: the last answer, "Offline"', (tester) async {
    await pumpCashSetup(
      tester,
      section: CashSetupSection.endOfDay,
      endOfDayProblem: EndOfDayProblem.offline,
    );
    await matchesApp('t7_eod_offline');
  });

  golden('End of day with the drawer not counted', (tester) async {
    await pumpCashSetup(
      tester,
      section: CashSetupSection.endOfDay,
      endOfDay: EndOfDayView.of(
        businessDate: hubDate,
        checks: [
          for (final json in openChecksJson(
            drawersCounted: false,
            counterId: testDevice().counterId,
          ))
            EndOfDayCheck.fromJson(json),
        ],
        summary: DaySummary.fromJson(hubSummaryJson()),
      ),
    );
    await matchesApp('t7_eod_drawer_open');
  });

  golden('g16 Close with manager PIN: the approval with three reasons', (
    tester,
  ) async {
    await pumpCashSetup(tester, section: CashSetupSection.endOfDay);
    await tester.tap(find.text('Close with manager PIN'));
    await tester.pumpAndSettle();
    await matchesApp('g16_close_day_approval');
  });

  golden('g02 Day closed, Z-20261130-01', (tester) async {
    await pumpCashSetup(
      tester,
      section: CashSetupSection.endOfDay,
      businessDay: BusinessDayClosed(closed: hubDay, next: _tuesday),
      repository: FakeEndOfDayRepository()
        ..zReportsByDate[hubDate] = [hubZReport()],
    );
    await matchesApp('g02_day_closed');
  });

  golden('g10 Day closed, the day before: Z-20261129-01', (tester) async {
    await pumpCashSetup(
      tester,
      section: CashSetupSection.endOfDay,
      businessDay: BusinessDayClosed(closed: _sunday, next: hubDay),
      sessions: [hubSessionJson(businessDate: _sundayDate)],
      repository: FakeEndOfDayRepository()
        ..zReportsByDate[_sundayDate] = [hubZReport(date: _sundayDate)],
    );
    await matchesApp('g10_day_closed_previous_day');
  });

  golden('g03 the summary report over the lock', (tester) async {
    await pumpPosApp(
      tester,
      signedIn: null,
      businessDay: BusinessDayClosed(closed: hubDay, next: _tuesday),
      overrides: [
        endOfDayRepositoryProvider.overrideWithValue(
          FakeEndOfDayRepository()
            ..summaries[hubDate] = DaySummary.fromJson(reportSummaryJson()),
        ),
      ],
    );
    unawaited(showSummaryReport(tester.element(find.byType(LockPage))));
    await tester.pumpAndSettle();
    await matchesApp('g03_summary_report');
  });

  golden('g06 Devices: the barcode scanner not connected', (tester) async {
    await pumpCashSetup(
      tester,
      section: CashSetupSection.devices,
      devices: g06Devices,
    );
    await matchesApp('g06_devices');
  });

  golden('g04 Counter & modes (g14 is the same screen)', (tester) async {
    await pumpCashSetup(tester, section: CashSetupSection.counter);
    await matchesApp('g04_counter_modes');
  });

  golden('g05 Change PIN over Counter & modes', (tester) async {
    await pumpCashSetup(tester, section: CashSetupSection.counter);
    await tester.tap(find.text('Aisyah R.'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Change my PIN'));
    await tester.pumpAndSettle();
    await matchesApp('g05_change_pin');
  });

  golden('g09 Clock out staff over End of day', (tester) async {
    final container = await pumpCashSetup(
      tester,
      section: CashSetupSection.endOfDay,
    );
    await seedClockEntries(tester, container, hubClockEntries());
    await tester.tap(find.widgetWithText(PosButton, 'Clock out'));
    await tester.pumpAndSettle();
    await matchesApp('g09_clock_out_staff');
  });

  golden('a05 Clock in / out from the staff menu, clocked in 9:56 am', (
    tester,
  ) async {
    final container = await pumpOrderScreen(tester);
    await seedClockEntries(tester, container, hubClockEntries());
    await tester.tap(find.text('Aisyah R.'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Clock in / out'));
    await tester.pumpAndSettle();
    await matchesApp('a05_clock_dialog');
  });

  golden("the lock's Clock in / out: who, and the PIN", (tester) async {
    await pumpPosApp(tester, signedIn: null);
    await tester.tap(find.text('Clock in / out'));
    await tester.pumpAndSettle();
    await matchesApp('t7_clock_who');
  });

  golden('g19 Day closed on Tables: the approval to open Tue 1 Dec', (
    tester,
  ) async {
    await pumpPosApp(
      tester,
      businessDay: BusinessDayClosed(closed: hubDay, next: _tuesday),
    );
    await tester.tap(find.text('Open business day (Tue 1 Dec)'));
    await tester.pumpAndSettle();
    await matchesApp('g19_open_day_approval');
  });
}

/// g08 and g10's day before, Sun 29 Nov; g02's next day, Tue 1 Dec.
final _sunday = DateTime(2026, 11, 29);
const _sundayDate = '2026-11-29';
final _tuesday = DateTime(2026, 12);
