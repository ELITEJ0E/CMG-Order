import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';
import 'package:pos_terminal/features/cash_setup/ui/count_drawer_dialog.dart';
import 'package:pos_terminal/features/cash_setup/ui/summary_report_dialog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';
import 'package:pos_terminal/features/orders/domain/orders_part.dart';
import 'package:pos_terminal/features/orders/ui/queue_board.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';

import '../../helpers/cash_fixtures.dart';
import '../../helpers/cash_setup_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

/// End of day, the Day closed card and the summary report (T7d): the rows
/// and summary from End of day's answer, the actions, closing through the
/// manager's approval (call 12), and the card after.

String _path(ProviderContainer container) =>
    container.read(routerProvider).routerDelegate.currentConfiguration.uri.path;

/// A repository answering g01's checks, with [closeAnswer] for the close.
FakeEndOfDayRepository _repository({Object? closeAnswer}) =>
    FakeEndOfDayRepository()
      ..answers[hubDate] = hubAnswer(openChecksJson())
      ..closeAnswer = closeAnswer;

/// End of day's view of [checks] on the hub's day.
EndOfDayView _view(List<Map<String, Object?>> checks) => EndOfDayView.of(
  businessDate: hubDate,
  checks: [for (final json in checks) EndOfDayCheck.fromJson(json)],
  summary: DaySummary.fromJson(hubSummaryJson()),
);

/// Close with manager PIN, [reason], then Faizal's PIN and the approve
/// button.
Future<void> _closeWithPin(
  WidgetTester tester, {
  required String reason,
}) async {
  await tester.tap(find.text('Close with manager PIN'));
  await tester.pumpAndSettle();
  expect(find.byType(ManagerApprovalDialog), findsOneWidget);
  expect(find.text('Close Mon 30 Nov with open checks'), findsOneWidget);
  await tester.tap(find.text(reason));
  await tester.pump();
  await _approve(tester);
}

/// Faizal's PIN and the approve button of the open approval.
Future<void> _approve(WidgetTester tester) async {
  await enterPin(tester, faizalPin, within: find.byType(ManagerApprovalDialog));
  await tester.tap(find.widgetWithText(PosButton, 'Approve end of day'));
  await tester.pumpAndSettle();
}

/// A repository whose close also runs [onClosed].
class _ClosingRepository extends FakeEndOfDayRepository {
  new(this.onClosed);

  final void Function() onClosed;

  @override
  Future<ZReport> close(
    String date, {
    required String staffId,
    required String approverId,
    required String? reason,
    required String idempotencyKey,
  }) async {
    final report = await super.close(
      date,
      staffId: staffId,
      approverId: approverId,
      reason: reason,
      idempotencyKey: idempotencyKey,
    );
    onClosed();
    return report;
  }
}

void main() {
  group('End of day', () {
    testWidgets('g01: the failing rows with their actions, the pill and the '
        'summary; closing asks the manager PIN', (tester) async {
      await pumpCashSetup(tester, section: CashSetupSection.endOfDay);
      expect(find.text('Pre-close checks'), findsOneWidget);
      expect(find.text('Ready & automatic'), findsOneWidget);
      expect(find.text('3 need attention'), findsOneWidget);
      // The kitchen and the orders rows both go to the Orders tab.
      expect(find.text('View orders'), findsNWidgets(2));
      expect(find.text('Clock out'), findsOneWidget);
      expect(find.text('Day summary'), findsOneWidget);
      expect(find.text('RM 4,820.50'), findsOneWidget);
      expect(find.text('Close with manager PIN'), findsOneWidget);
      expect(find.text('Close day'), findsNothing);
    });

    testWidgets('g07: all passed, "Ready to close" and Close day', (
      tester,
    ) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        endOfDay: clearChecksView(),
      );
      expect(find.text('Ready to close'), findsOneWidget);
      expect(find.text('View orders'), findsNothing);
      expect(find.text('Close day'), findsOneWidget);
      expect(find.text('Close with manager PIN'), findsNothing);
    });

    testWidgets('the singular lines, and "None today" for no pickups', (
      tester,
    ) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        endOfDay: _view([
          checkJson(EndOfDayCheckCode.kitchenCleared, passed: false, count: 1),
          checkJson(EndOfDayCheckCode.ordersCleared, passed: false, count: 1),
          checkJson(
            EndOfDayCheckCode.staffClockedOut,
            passed: false,
            count: 1,
            items: [
              {
                'clock_entry_id': '0193a5c0-0000-7000-8000-0000000007e1',
                'staff_id': aisyah.id,
                'name': 'Aisyah R.',
                'clocked_in_at': '2026-12-10T01:56:00Z',
              },
            ],
          ),
          checkJson(EndOfDayCheckCode.cashPickups, passed: true),
        ]),
      );
      expect(find.text('1 order still waiting for pickup'), findsOneWidget);
      expect(find.text('1 order not paid'), findsOneWidget);
      expect(find.text('1 still clocked in: Aisyah R.'), findsOneWidget);
      expect(find.text('3 need attention'), findsOneWidget);
      expect(find.text('None today'), findsOneWidget);
    });

    testWidgets('the plural lines, and the pickups with their total', (
      tester,
    ) async {
      await pumpCashSetup(tester, section: CashSetupSection.endOfDay);
      expect(find.text('4 orders still waiting for pickup'), findsOneWidget);
      expect(find.text('7 orders not paid'), findsOneWidget);
      expect(
        find.text('2 still clocked in: Aisyah R., Priya S.'),
        findsOneWidget,
      );
      expect(find.text('1 pickup, RM 800.00'), findsOneWidget);
      expect(find.text('None today'), findsNothing);
    });

    testWidgets('training hides the close and Count drawer', (tester) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        training: true,
      );
      expect(find.text('Close with manager PIN'), findsNothing);
      expect(find.text('Count drawer'), findsNothing);
    });

    testWidgets('several rounds of one order still waiting are one order', (
      tester,
    ) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        endOfDay: _view([
          checkJson(
            EndOfDayCheckCode.kitchenCleared,
            passed: false,
            count: 8,
            items: [
              for (final (i, order) in [1, 2, 3, 4, 5, 6, 7, 7].indexed)
                {
                  'order_id': 'order-$order',
                  'round_id': 'round-$i',
                  'status': 'new',
                },
            ],
          ),
        ]),
      );
      expect(find.text('7 orders still waiting for pickup'), findsOneWidget);
    });

    testWidgets('View orders goes to the Orders tab: the Queue from the '
        "kitchen's row, Order history from the unpaid orders'", (tester) async {
      final container = await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
      );
      Future<void> viewOrders(String line) async {
        container.read(routerProvider).go(CashSetupSection.endOfDay.path);
        await tester.pumpAndSettle();
        final row = tester.getCenter(find.text(line)).dy;
        final buttons = find.text('View orders');
        // The row's own button: the one level with its line.
        final nearest = [0, 1].reduce(
          (a, b) =>
              (tester.getCenter(buttons.at(a)).dy - row).abs() <=
                  (tester.getCenter(buttons.at(b)).dy - row).abs()
              ? a
              : b,
        );
        await tester.tap(buttons.at(nearest));
        await tester.pumpAndSettle();
        expect(_path(container), ShellTab.orders.path);
      }

      await viewOrders('7 orders not paid');
      expect(container.read(shownOrdersPartProvider), OrdersPart.history);
      expect(find.byType(QueueBoard), findsNothing);
      await viewOrders('4 orders still waiting for pickup');
      expect(container.read(shownOrdersPartProvider), OrdersPart.queue);
      expect(find.byType(QueueBoard), findsOneWidget);
    });

    testWidgets('loads again each time the tab is shown again', (tester) async {
      final repository = _repository();
      final container = await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        repository: repository,
      );
      expect(repository.reads, hasLength(1));
      // The kitchen's last cards are collected on the Queue meanwhile.
      await tester.tap(find.text('View orders').first);
      await tester.pumpAndSettle();
      repository.answers[hubDate] = hubAnswer([
        checkJson(EndOfDayCheckCode.kitchenCleared, passed: true),
      ]);
      expect(repository.reads, hasLength(1));
      container.read(routerProvider).go(CashSetupSection.endOfDay.path);
      await tester.pumpAndSettle();
      expect(repository.reads, hasLength(2));
      expect(find.text('4 orders still waiting for pickup'), findsNothing);
    });

    testWidgets("Count drawer on this counter's open drawer: Current drawer "
        'with the count open', (tester) async {
      final container = await pumpCashSetup(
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
      await tester.tap(find.text('Count drawer'));
      await tester.pumpAndSettle();
      expect(_path(container), CashSetupSection.drawer.path);
      expect(find.byType(CountDrawerDialog), findsOneWidget);
    });

    testWidgets('offline: "Offline" on the summary, and closing says it '
        'needs a connection', (tester) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        endOfDayProblem: EndOfDayProblem.offline,
      );
      expect(find.text('Offline'), findsOneWidget);
      await tester.tap(find.text('Close with manager PIN'));
      await tester.pumpAndSettle();
      expect(find.byType(ManagerApprovalDialog), findsNothing);
      expect(find.text('Closing the day needs a connection.'), findsOneWidget);
    });

    testWidgets('nothing loaded and no connection: the message and Try '
        'again', (tester) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        noEndOfDay: true,
        endOfDayProblem: EndOfDayProblem.offline,
      );
      expect(
        find.text('End of day needs a connection to check the day.'),
        findsOneWidget,
      );
      expect(find.text('Try again'), findsOneWidget);
    });
  });

  group('closing the day (call 12)', () {
    testWidgets('with open checks: a reason, the PIN, then the close with '
        "the reason's label; the Z-report is kept", (tester) async {
      final repository = _repository(closeAnswer: hubZReport());
      final container = await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        repository: repository,
      );
      expect(find.text('3 need attention'), findsOneWidget);
      await _closeWithPin(tester, reason: 'Unpaid order written off');

      final close = repository.closes.single;
      expect(close.date, hubDate);
      expect(close.reason, 'Unpaid order written off');
      expect(close.approverId, faizal.id);
      final kept = container.read(lastZReportProvider).value;
      expect(kept?.number, hubZReport().number);
    });

    for (final (failure, toast) in [
      (const CloseNotAllowed(), "That manager can't close the day."),
      (const CloseOffline(), 'Closing the day needs a connection.'),
      // Hidden in training: the server hasn't had the end (T16b).
      (const CloseInTraining(), 'Training has just ended. Try again.'),
      (const CloseBlocked(), 'Something changed. Check the day again.'),
      (const CloseNotOpen(), 'This day is not open.'),
      (const CloseAlreadyClosed(), 'This day is already closed.'),
      (
        const CloseFailed(
          ApiUnreachable(kind: DioExceptionType.connectionError),
        ),
        "Couldn't close the day. Try again.",
      ),
    ]) {
      testWidgets('${failure.runtimeType}: "$toast"', (tester) async {
        final repository = _repository(closeAnswer: failure);
        await pumpCashSetup(
          tester,
          section: CashSetupSection.endOfDay,
          repository: repository,
        );
        await _closeWithPin(tester, reason: 'Other');
        expect(repository.closes, hasLength(1));
        expect(find.text(toast), findsOneWidget);
      });
    }
  });

  group('closing with every check passed', () {
    testWidgets('no reason, the manager PIN, then the Day closed card with '
        "the Z-report's number", (tester) async {
      late final ProviderContainer container;
      final repository =
          _ClosingRepository(
              // The sync that follows the close brings the closed day.
              () => container.read(businessDayProvider.notifier).state =
                  BusinessDayClosed(closed: hubDay, next: DateTime(2026, 12)),
            )
            ..answers[hubDate] = hubAnswer(clearChecksJson())
            ..closeAnswer = hubZReport();
      container = await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        repository: repository,
      );
      expect(find.text('Ready to close'), findsOneWidget);
      await tester.tap(find.text('Close day'));
      await tester.pumpAndSettle();
      expect(find.byType(ManagerApprovalDialog), findsOneWidget);
      expect(find.text('Close Mon 30 Nov'), findsOneWidget);
      await _approve(tester);

      final close = repository.closes.single;
      expect(close.date, hubDate);
      expect(close.reason, isNull);
      expect(close.approverId, faizal.id);
      expect(find.text('Business day closed'), findsOneWidget);
      expect(find.text(hubZReport().number), findsOneWidget);
      expect(find.text('Close day'), findsNothing);
    });
  });

  group('the Day closed card', () {
    testWidgets('after a restart, online: the last Z-report of the closed '
        'day is read from the server (the highest sequence)', (tester) async {
      final repository = FakeEndOfDayRepository()
        ..zReportsByDate[hubDate] = [
          ZReport.fromJson(
            zReportJson(
              businessDate: hubDate,
              summary: hubSummaryJson(),
              sequence: 2,
            ),
          ),
          hubZReport(),
        ];
      final container = await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        businessDay: BusinessDayClosed(
          closed: hubDay,
          next: DateTime(2026, 12),
        ),
        repository: repository,
      );
      final last = await container.read(lastZReportProvider.future);
      expect(last?.sequence, 2);
      expect(find.text(last!.number), findsOneWidget);
      expect(repository.closes, isEmpty);
    });

    testWidgets('g02: the Z-report figures; Lock POS for night locks with '
        'its toast', (tester) async {
      final container = await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        businessDay: BusinessDayClosed(
          closed: hubDay,
          next: DateTime(2026, 12),
        ),
        repository: FakeEndOfDayRepository()
          ..zReportsByDate[hubDate] = [hubZReport()],
      );
      expect(find.text('Business day closed'), findsOneWidget);
      expect(find.text(hubZReport().number), findsOneWidget);
      await tester.tap(find.text('Lock POS for night'));
      await tester.pumpAndSettle();

      expect(find.byType(LockPage), findsOneWidget);
      expect(
        find.text('POS locked. The business day stays closed.'),
        findsOneWidget,
      );
      expect(container.read(lastZReportProvider).value, isNotNull);
    });

    testWidgets('no Z-report yet: the line says so and Print is off', (
      tester,
    ) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        businessDay: BusinessDayClosed(
          closed: hubDay,
          next: DateTime(2026, 12),
        ),
        repository: FakeEndOfDayRepository(),
      );
      expect(find.text('The Z-report shows when back online.'), findsOneWidget);
      expect(
        tester
            .widget<PosButton>(find.widgetWithText(PosButton, 'Print Z-report'))
            .onPressed,
        isNull,
      );
    });
  });

  group('the summary report', () {
    testWidgets("Print summary: the day's figures for all counters, then "
        "one counter's", (tester) async {
      final repository = _repository()
        ..summaries[hubDate] = DaySummary.fromJson(reportSummaryJson())
        ..summaries['$hubDate/${testDevice().counterId}'] = DaySummary.fromJson(
          hubSummaryJson(),
        );
      await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        repository: repository,
      );
      await tester.tap(find.text('Print summary'));
      await tester.pumpAndSettle();
      expect(find.byType(SummaryReportDialog), findsOneWidget);
      expect(find.text('All counters'), findsOneWidget);
      expect(find.text('RM 6,214.80'), findsOneWidget);
      expect(find.text('331'), findsOneWidget);
      expect(repository.summaryReads.last, (date: hubDate, counterId: null));

      await tester.tap(find.text('All counters'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Counter 1').last);
      await tester.pumpAndSettle();
      expect(repository.summaryReads.last, (
        date: hubDate,
        counterId: testDevice().counterId,
      ));
      expect(find.text('RM 6,214.80'), findsNothing);

      await tester.tap(find.widgetWithText(PosButton, 'Done'));
      await tester.pumpAndSettle();
      expect(find.byType(SummaryReportDialog), findsNothing);
    });

    testWidgets('no connection: the message, and Print is off', (tester) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        repository: _repository(),
      );
      await tester.tap(find.text('Print summary'));
      await tester.pumpAndSettle();
      expect(find.text('The summary needs a connection.'), findsOneWidget);
      expect(
        tester
            .widget<PosButton>(find.widgetWithText(PosButton, 'Print'))
            .onPressed,
        isNull,
      );
    });
  });
}
