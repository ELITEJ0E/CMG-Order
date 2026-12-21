// Sync's states drawn at the prototype's 1280×800, to compare with its
// screens: `h02` (training and offline, 3 orders waiting, over the Order
// screen with c02's ticket) and `h03` (back online). The toast after a
// reconnect and the blocked banner are ours.
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';

import '../helpers/catalog_fixtures.dart';
import '../helpers/fakes.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';
import '../helpers/pump_app.dart';
import '../helpers/training.dart';

final _offlineSince = DateTime(2026, 12, 10, 14, 28);

void main() {
  golden('h02 training and offline, 3 waiting, over the Order screen', (
    tester,
  ) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(
      tester,
      catalog: catalog,
      connection: ConnectionOffline(since: _offlineSince),
      pendingSync: 3,
    );
    await startTraining(tester, container);
    await settleTicket(tester, container);
    await fillDemoTicket(tester, container, catalog);
    await matchesApp('h02_training_offline');
  });

  // The prototype's h03 has the menu and c02's ticket behind the bar.
  golden('h03 back online', (tester) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(
      tester,
      catalog: catalog,
      connection: ConnectionOffline(since: _offlineSince),
      pendingSync: 3,
    );
    await fillDemoTicket(tester, container, catalog);
    (container.read(connectionMonitorProvider.notifier)
            as FakeConnectionMonitor)
        .set(ConnectionOnline(lastSeen: DateTime(2026, 12, 10, 14, 31)));
    await tester.pumpAndSettle();
    await matchesApp('h03_back_online');
  });

  golden('h03 back online, with the toast for the orders sent', (tester) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await fillDemoTicket(tester, container, catalog);
    (container.read(syncEngineProvider.notifier) as FakeSyncEngine).status =
        const SyncStatus(backOnline: BackOnline(orders: 3, serial: 1));
    // The toast's entrance, not its stay.
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    await matchesApp('h03_back_online_toast');
    await tester.pumpAndSettle(const Duration(seconds: 10));
  });

  golden('blocked outbox banner', (tester) async {
    await pumpPosApp(
      tester,
      sync: const SyncStatus(blockedCode: 'invalid_batch'),
    );
    await matchesApp('banner_sync_blocked');
  });
}
