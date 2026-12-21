// Training mode's screens (slice T16b) at 1280×800. The prototype draws the
// Paid card's tag only (HTML 7588); the others are the app's own parts.
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/orders/domain/orders_part.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';

import '../helpers/cash_setup_screen.dart';
import '../helpers/catalog_fixtures.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';
import '../helpers/pump_app.dart';
import '../helpers/training.dart';

/// The demo ticket in training, on the Order tab.
Future<ProviderContainer> _practiceTicket(
  WidgetTester tester, {
  NavLayout layout = NavLayout.topBar,
}) async {
  final catalog = hungryHouseCatalog();
  final container = await pumpOrderScreen(
    tester,
    catalog: catalog,
    layout: layout,
  );
  await startTraining(tester, container);
  await fillDemoTicket(tester, container, catalog);
  return container;
}

/// The demo ticket paid in cash, up to the Paid card.
Future<ProviderContainer> _practicePaid(WidgetTester tester) async {
  final container = await _practiceTicket(tester);
  await tester.tap(find.textContaining('Pay RM'));
  await tester.pumpAndSettle();
  await tester.tap(
    find.descendant(of: find.byType(CashStage), matching: find.text('RM 120')),
  );
  await tester.pumpAndSettle();
  await tester.tap(find.text('Confirm cash payment'));
  await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
  return container;
}

/// One open practice order kept from a session that has ended.
Future<void> _leftOpen(WidgetTester tester, ProviderContainer container) async {
  await startTraining(tester, container);
  await tester.runAsync(
    () => container.read(practiceStoreProvider).submit(trainingSession, [
      OrderOpened(
        orderId: newId(),
        orderType: OrderType.takeaway,
        number: 1,
        businessDate: '2026-12-10',
        trainingSessionId: trainingSession,
      ),
    ], staffId: container.read(signedInStaffProvider)!.id),
  );
  await storeTrainingEnded(container.read(appDatabaseProvider));
  await tester.pumpAndSettle();
}

void main() {
  golden('g14 Counter & modes in training', (tester) async {
    final container = await pumpCashSetup(
      tester,
      section: CashSetupSection.counter,
    );
    await startTraining(tester, container);
    await matchesApp('g14_training_on');
  });

  golden('the order ticket in training: its TR- number', (tester) async {
    await _practiceTicket(tester);
    await matchesApp('t16_order_training');
  });

  golden('the order ticket in training, side rail', (tester) async {
    await _practiceTicket(tester, layout: NavLayout.sideRail);
    await matchesApp('t16_order_training_rail');
  });

  golden("a practice order's Paid card: the tag, receipts off", (tester) async {
    await _practicePaid(tester);
    await matchesApp('t16_paid_card');
  });

  golden('Order history in training: the practice orders', (tester) async {
    final container = await _practicePaid(tester);
    await tester.tap(find.text('No receipt'));
    await tester.pumpAndSettle();
    container.read(routerProvider).go(ShellTab.orders.path);
    container.read(shownOrdersPartProvider.notifier).show(OrdersPart.history);
    await tester.pumpAndSettle();
    await matchesApp('t16_history');
  });

  golden('the dialog when training ends without End here', (tester) async {
    final container = await pumpPosApp(tester, catalog: hungryHouseCatalog());
    await _leftOpen(tester, container);
    await matchesApp('t16_ended_dialog');
  });

  golden('Counter & modes: the clearing row', (tester) async {
    final container = await pumpCashSetup(
      tester,
      section: CashSetupSection.counter,
    );
    await _leftOpen(tester, container);
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    container.read(routerProvider).go(CashSetupSection.counter.path);
    await tester.pumpAndSettle();
    await matchesApp('t16_clear_row');
  });

  golden('the lock screen in training', (tester) async {
    final container = await pumpPosApp(tester, signedIn: null);
    await startTraining(tester, container);
    await matchesApp('t16_lock_training');
  });
}
