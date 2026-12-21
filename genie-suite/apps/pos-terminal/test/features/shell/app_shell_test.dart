import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_setup_page.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';
import 'package:pos_terminal/features/order/ui/takeaway_page.dart';
import 'package:pos_terminal/features/orders/ui/orders_page.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/shell/ui/mode_banner.dart';
import 'package:pos_terminal/features/shell/ui/side_rail.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';

import '../../helpers/fakes.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/training.dart';

void main() {
  testWidgets('opens on Tables, with the top bar', (tester) async {
    await pumpPosApp(tester);
    expect(find.byType(TopBar), findsOneWidget);
    expect(find.byType(SideRail), findsNothing);
    expect(find.byType(TablesPage), findsOneWidget);
    expect(find.text('2:31 pm'), findsOneWidget);
    expect(find.text('Aisyah R.'), findsOneWidget);
    expect(find.text('3'), findsOneWidget);
  });

  testWidgets('the tabs open their pages', (tester) async {
    await pumpPosApp(tester);
    await tester.tap(find.text('Takeaway'));
    await tester.pumpAndSettle();
    expect(find.byType(TakeawayPage), findsOneWidget);

    await tester.tap(find.text('Orders'));
    await tester.pumpAndSettle();
    expect(find.byType(OrdersPage), findsOneWidget);

    await tester.tap(find.text('Cash & Setup'));
    await tester.pumpAndSettle();
    expect(find.byType(CashSetupPage), findsOneWidget);
  });

  testWidgets('Lock signs out and leaves the shell, nav and all', (
    tester,
  ) async {
    final container = await pumpPosApp(tester);
    await tester.tap(find.text('Lock'));
    await tester.pumpAndSettle();
    expect(find.byType(LockPage), findsOneWidget);
    expect(find.byType(TopBar), findsNothing);
    expect(container.read(signedInStaffProvider), isNull);

    for (final digit in aisyahPin.split('')) {
      await tester.tap(find.text(digit));
      await tester.pump();
    }
    await tester.pumpAndSettle();
    expect(find.byType(TablesPage), findsOneWidget);
    expect(container.read(signedInStaffProvider), aisyah);
  });

  testWidgets('nobody signed in is the lock screen', (tester) async {
    await pumpPosApp(tester, signedIn: null, ordersBadge: 0);
    expect(find.byType(LockPage), findsOneWidget);
    expect(find.byType(TopBar), findsNothing);
  });

  testWidgets('the layout setting switches to the side rail, and is kept', (
    tester,
  ) async {
    final container = await pumpPosApp(tester);
    await tester.tap(find.text('Cash & Setup'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Counter & modes'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Side rail'));
    await tester.pumpAndSettle();

    expect(find.byType(SideRail), findsOneWidget);
    expect(find.byType(TopBar), findsNothing);
    expect(find.text('Setup'), findsOneWidget);
    expect(find.byType(CashSetupPage), findsOneWidget);
    expect(
      container.read(deviceSettingsStoreProvider).read().layout,
      NavLayout.sideRail,
    );
  });

  testWidgets("the language setting changes the app's language", (
    tester,
  ) async {
    await pumpPosApp(tester);
    await tester.tap(find.text('Cash & Setup'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Counter & modes'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('中文'));
    await tester.pumpAndSettle();

    expect(find.text('Tables'), findsNothing);
    expect(find.text('餐桌'), findsOneWidget);
  });

  testWidgets('the status follows the connection', (tester) async {
    final container = await pumpPosApp(tester, pendingSync: 3);
    expect(find.text('Online'), findsOneWidget);
    expect(find.byType(ModeBanner), findsOneWidget);
    expect(find.textContaining('Offline since'), findsNothing);

    (container.read(connectionMonitorProvider.notifier)
            as FakeConnectionMonitor)
        .set(ConnectionOffline(since: DateTime(2026, 12, 10, 14, 28)));
    await tester.pump();
    expect(find.text('Offline (3)'), findsOneWidget);
    expect(
      find.text(
        'Offline since 2:28 pm. Cash and kitchen printing still work, '
        'and 3 orders are waiting to sync.',
      ),
      findsOneWidget,
    );
  });

  testWidgets('End training ends it', (tester) async {
    final container = await pumpPosApp(tester);
    await startTraining(tester, container);
    expect(find.textContaining('Training mode'), findsOneWidget);

    await tester.tap(find.text('End training'));
    await tester.pumpAndSettle();
    expect(container.read(trainingModeProvider), isFalse);
    // The banner goes; the toast says so (T16b).
    expect(find.byType(ModeBanner), findsOneWidget);
    expect(find.textContaining('practice orders'), findsNothing);
    expect(find.text('Training mode off'), findsOneWidget);
  });
}
