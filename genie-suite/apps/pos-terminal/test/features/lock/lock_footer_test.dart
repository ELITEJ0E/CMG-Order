import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/data/end_of_day_repository.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/end_of_day_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/summary_report_dialog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';

import '../../helpers/cash_fixtures.dart';
import '../../helpers/cash_setup_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

/// The lock screen's footer (T7e, call 19): Summary report, and End of day
/// through a manager's approval. Clock in / out is in
/// test/features/staff/clock_flows_test.dart.

/// The lock, nobody signed in, the day open, End of day through
/// [repository].
Future<ProviderContainer> _pumpLock(
  WidgetTester tester,
  FakeEndOfDayRepository repository, {
  BusinessDayState? businessDay,
}) => pumpPosApp(
  tester,
  signedIn: null,
  businessDay: businessDay ?? BusinessDayOpen(hubDay),
  overrides: [endOfDayRepositoryProvider.overrideWithValue(repository)],
);

String _path(ProviderContainer container) =>
    container.read(routerProvider).routerDelegate.currentConfiguration.uri.path;

void main() {
  testWidgets("Summary report: the day's figures, nobody signed in", (
    tester,
  ) async {
    final repository = FakeEndOfDayRepository()
      ..summaries[hubDate] = DaySummary.fromJson(reportSummaryJson());
    final container = await _pumpLock(tester, repository);
    await tester.tap(find.text('Summary report'));
    await tester.pumpAndSettle();
    expect(find.byType(SummaryReportDialog), findsOneWidget);
    expect(find.text('RM 6,214.80'), findsOneWidget);
    expect(repository.summaryReads.last, (date: hubDate, counterId: null));

    await tester.tap(find.widgetWithText(PosButton, 'Done'));
    await tester.pumpAndSettle();
    expect(find.byType(SummaryReportDialog), findsNothing);
    expect(find.byType(LockPage), findsOneWidget);
    expect(container.read(signedInStaffProvider), isNull);
  });

  testWidgets('Summary report offline: the message, and Print is off', (
    tester,
  ) async {
    await _pumpLock(tester, FakeEndOfDayRepository());
    await tester.tap(find.text('Summary report'));
    await tester.pumpAndSettle();
    expect(find.text('The summary needs a connection.'), findsOneWidget);
    expect(
      tester
          .widget<PosButton>(find.widgetWithText(PosButton, 'Print'))
          .onPressed,
      isNull,
    );
  });

  testWidgets('End of day: a manager approves, and lands signed in at End '
      'of day', (tester) async {
    final repository = FakeEndOfDayRepository()
      ..answers[hubDate] = hubAnswer(openChecksJson());
    final container = await _pumpLock(tester, repository);
    await tester.tap(find.text('End of day'));
    await tester.pumpAndSettle();
    final approval = find.byType(ManagerApprovalDialog);
    expect(approval, findsOneWidget);
    // Cashiers can't close the day: only managers are offered.
    expect(
      find.descendant(of: approval, matching: find.text('Priya S.')),
      findsNothing,
    );

    await enterPin(tester, faizalPin, within: approval);
    await tester.tap(find.widgetWithText(PosButton, 'Approve end of day'));
    await tester.pumpAndSettle();

    expect(container.read(signedInStaffProvider), faizal);
    expect(_path(container), CashSetupSection.endOfDay.path);
    expect(find.byType(EndOfDaySection), findsOneWidget);
    expect(repository.reads, contains(hubDate));
  });

  testWidgets('End of day cancelled: still the lock, nobody signed in', (
    tester,
  ) async {
    final container = await _pumpLock(tester, FakeEndOfDayRepository());
    await tester.tap(find.text('End of day'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(PosButton, 'Cancel'));
    await tester.pumpAndSettle();
    expect(find.byType(LockPage), findsOneWidget);
    expect(container.read(signedInStaffProvider), isNull);
  });
}
