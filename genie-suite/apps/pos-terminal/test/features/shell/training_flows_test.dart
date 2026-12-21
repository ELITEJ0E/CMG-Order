import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_switch.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';

import '../../helpers/cash_setup_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/training.dart' as training;

/// Starting and ending training, the notice of an end nobody here asked
/// for, the clearing row and what is blocked (slice T16b calls 1 to 5, 13).
String _path(ProviderContainer container) =>
    container.read(routerProvider).routerDelegate.currentConfiguration.uri.path;

/// The commands waiting in the outbox, oldest first.
Future<List<OutboxCommand>> _pending(
  WidgetTester tester,
  ProviderContainer container,
) async => (await tester.runAsync(
  () => container.read(outboxStoreProvider).pending(),
))!;

void main() {
  Future<void> approve(WidgetTester tester, String label) async {
    await enterPin(
      tester,
      faizalPin,
      within: find.byType(ManagerApprovalDialog),
    );
    await tester.tap(find.widgetWithText(PosButton, label));
    await tester.pumpAndSettle();
  }

  testWidgets("Counter & modes' switch starts training with a manager's "
      'approval, and ends it', (tester) async {
    final container = await pumpCashSetup(
      tester,
      section: CashSetupSection.counter,
    );
    await tester.tap(find.byType(PosSwitch).first);
    await tester.pumpAndSettle();
    expect(find.text('Start training mode on Counter 1.'), findsOneWidget);
    await approve(tester, 'Approve training mode');
    expect(container.read(trainingModeProvider), isTrue);
    expect(find.text('Training mode on'), findsOneWidget);
    expect(find.textContaining("practice orders won't count"), findsOneWidget);

    await tester.tap(find.byType(PosSwitch).first);
    await tester.pumpAndSettle();
    expect(container.read(trainingModeProvider), isFalse);
    expect(find.text('Training mode off'), findsOneWidget);
    expect(find.text('Training mode has ended'), findsNothing);
  });

  testWidgets("with the day not open: \"Open today's business day first.\"", (
    tester,
  ) async {
    final container = await pumpCashSetup(
      tester,
      section: CashSetupSection.counter,
      businessDay: BusinessDayClosed(
        closed: DateTime(2026, 11, 30),
        next: DateTime(2026, 12),
      ),
    );
    await tester.tap(find.byType(PosSwitch).first);
    await tester.pumpAndSettle();
    expect(find.byType(ManagerApprovalDialog), findsNothing);
    expect(find.text("Open today's business day first."), findsOneWidget);
    expect(container.read(trainingModeProvider), isFalse);
  });

  testWidgets('End on the banner ends it, with a toast', (tester) async {
    final container = await pumpPosApp(tester);
    container.read(routerProvider).go(CashSetupSection.counter.path);
    await tester.pumpAndSettle();
    await training.startTraining(tester, container);
    await tester.tap(find.widgetWithText(PosButton, 'End training'));
    await tester.pumpAndSettle();
    expect(container.read(trainingModeProvider), isFalse);
    expect(find.text('Training mode off'), findsOneWidget);
    // Away from Checkout the screen stays.
    expect(
      container
          .read(routerProvider)
          .routerDelegate
          .currentConfiguration
          .uri
          .path,
      CashSetupSection.counter.path,
    );
  });

  testWidgets('on the lock, End asks who and for their PIN, ends in their '
      'name, and signs nobody in', (tester) async {
    final container = await pumpPosApp(tester, signedIn: null);
    await training.startTraining(tester, container);
    expect(_path(container), Routes.lock);
    final who = find.byType(ManagerApprovalDialog);

    // Cancelled: still in training, nothing sent.
    await tester.tap(find.widgetWithText(PosButton, 'End training'));
    await tester.pumpAndSettle();
    expect(find.text('Who is ending training on Counter 1?'), findsOneWidget);
    await tester.tap(find.descendant(of: who, matching: find.text('Cancel')));
    await tester.pumpAndSettle();
    expect(container.read(trainingModeProvider), isTrue);
    expect(await _pending(tester, container), isEmpty);

    await tester.tap(find.widgetWithText(PosButton, 'End training'));
    await tester.pumpAndSettle();
    expect(find.text('Your PIN'), findsOneWidget);
    // Anyone on the staff list, not only a manager.
    await tester.tap(find.descendant(of: who, matching: find.text('Priya S.')));
    await tester.pumpAndSettle();
    await enterPin(tester, priyaPin, within: who);
    await tester.tap(
      find.descendant(
        of: who,
        matching: find.widgetWithText(PosButton, 'End training'),
      ),
    );
    await tester.pumpAndSettle();
    expect(container.read(trainingModeProvider), isFalse);
    expect(container.read(signedInStaffProvider), isNull);
    expect(_path(container), Routes.lock);
    expect(find.text('Training mode off'), findsOneWidget);
    expect(find.text('Training mode has ended'), findsNothing);
    final [ended] = await _pending(tester, container);
    expect(ended.type, 'TrainingEnded');
    expect(
      (jsonDecode(ended.envelope) as Map<String, Object?>)['staff_id'],
      priya.id,
    );
  });

  testWidgets('offline, the switch starts training and End ends it: both '
      'wait in the outbox', (tester) async {
    final container = await pumpPosApp(
      tester,
      connection: ConnectionOffline(since: testNow),
    );
    container.read(routerProvider).go(CashSetupSection.counter.path);
    await tester.pumpAndSettle();
    await tester.tap(find.byType(PosSwitch).first);
    await tester.pumpAndSettle();
    await approve(tester, 'Approve training mode');
    expect(container.read(trainingModeProvider), isTrue);
    expect(find.text('Training mode on'), findsOneWidget);

    await tester.tap(find.widgetWithText(PosButton, 'End training'));
    await tester.pumpAndSettle();
    expect(container.read(trainingModeProvider), isFalse);
    expect(find.text('Training mode off'), findsOneWidget);
    expect(
      [for (final row in await _pending(tester, container)) row.type],
      ['TrainingStarted', 'TrainingEnded'],
    );
  });

  testWidgets("Clear asks a manager's approval: cancelled, or a cashier, and "
      'nothing is cleared', (tester) async {
    final container = await pumpCashSetup(
      tester,
      section: CashSetupSection.counter,
    );
    await training.startTraining(tester, container);
    await tester.runAsync(
      () => container.read(practiceStoreProvider).submit(
        training.trainingSession,
        [
          OrderOpened(
            orderId: newId(),
            orderType: OrderType.takeaway,
            number: 1,
            businessDate: '2026-12-10',
            trainingSessionId: training.trainingSession,
          ),
        ],
        staffId: container.read(signedInStaffProvider)!.id,
      ),
    );
    await tester.tap(find.widgetWithText(PosButton, 'End training'));
    await tester.pumpAndSettle();
    expect(find.text('1 on this counter, kept 30 days'), findsOneWidget);

    await tester.tap(find.widgetWithText(PosButton, 'Clear'));
    await tester.pumpAndSettle();
    final dialog = find.byType(ManagerApprovalDialog);
    expect(dialog, findsOneWidget);
    expect(find.text('Clear 1 practice order on Counter 1.'), findsOneWidget);
    // The signed-in cashier holds no such permission: not offered.
    expect(
      find.descendant(of: dialog, matching: find.text('Aisyah R.')),
      findsNothing,
    );
    await tester.tap(
      find.descendant(of: dialog, matching: find.text('Cancel')),
    );
    await tester.pumpAndSettle();
    expect(find.text('Practice orders cleared'), findsNothing);
    expect(find.text('1 on this counter, kept 30 days'), findsOneWidget);
    expect(
      await tester.runAsync(
        () => container.read(practiceStoreProvider).count(),
      ),
      1,
    );
  });

  testWidgets('an end nobody here asked for: the dialog, home; then the '
      'clearing row clears the practice orders', (tester) async {
    final container = await pumpCashSetup(
      tester,
      section: CashSetupSection.counter,
    );
    await training.startTraining(tester, container);
    await tester.runAsync(
      () => container.read(practiceStoreProvider).submit(
        training.trainingSession,
        [
          OrderOpened(
            orderId: newId(),
            orderType: OrderType.takeaway,
            number: 1,
            businessDate: '2026-12-10',
            trainingSessionId: training.trainingSession,
          ),
        ],
        staffId: container.read(signedInStaffProvider)!.id,
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Practice orders'), findsNothing, reason: 'in training');

    await training.storeTrainingEnded(container.read(appDatabaseProvider));
    await tester.pumpAndSettle();
    expect(find.text('Training mode has ended'), findsOneWidget);
    expect(find.text('Orders from now on are real sales.'), findsOneWidget);
    await tester.tap(find.widgetWithText(PosButton, 'OK'));
    await tester.pumpAndSettle();
    expect(find.text('Training mode has ended'), findsNothing);

    container.read(routerProvider).go(CashSetupSection.counter.path);
    await tester.pumpAndSettle();
    expect(find.text('Practice orders'), findsOneWidget);
    expect(find.text('1 on this counter, kept 30 days'), findsOneWidget);
    await tester.tap(find.widgetWithText(PosButton, 'Clear'));
    await tester.pumpAndSettle();
    expect(find.text('Clear 1 practice order on Counter 1.'), findsOneWidget);
    await approve(tester, 'Approve clearing');
    expect(find.text('Practice orders cleared'), findsOneWidget);
    expect(find.text('Practice orders'), findsNothing);
  });

  testWidgets("in training Day closed's Open says to end it first", (
    tester,
  ) async {
    final container = await pumpPosApp(
      tester,
      businessDay: BusinessDayClosed(
        closed: DateTime(2026, 11, 30),
        next: DateTime(2026, 12),
      ),
    );
    await training.startTraining(tester, container);
    await tester.tap(find.text('Open business day (Tue 1 Dec)'));
    await tester.pumpAndSettle();
    expect(find.byType(ManagerApprovalDialog), findsNothing);
    expect(find.text('End training first.'), findsOneWidget);
  });

  testWidgets('in training End of day offers no View orders', (tester) async {
    await pumpCashSetup(
      tester,
      section: CashSetupSection.endOfDay,
      training: true,
    );
    expect(find.text('Pre-close checks'), findsOneWidget);
    expect(find.text('View orders'), findsNothing);
  });
}
