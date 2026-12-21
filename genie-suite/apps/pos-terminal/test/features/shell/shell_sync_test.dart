import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/pending_sync.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fakes.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/till.dart';

/// Sync now's catalogue check, with no store behind it.
class _FakeCatalogs implements CatalogRepository {
  int refreshes = 0;

  @override
  Future<StoredCatalog?> stored() async => null;

  @override
  Future<bool> refresh() async {
    refreshes++;
    return false;
  }

  @override
  Object? noSuchMethod(Invocation invocation) =>
      throw UnimplementedError('${invocation.memberName}');
}

FakeSyncEngine _engine(ProviderContainer container) =>
    container.read(syncEngineProvider.notifier) as FakeSyncEngine;

/// Cash & Setup's Counter & modes, where Menu sync is.
Future<void> _openCashSetup(WidgetTester tester) async {
  await tester.tap(
    find.descendant(
      of: find.byType(TopBar),
      matching: find.text('Cash & Setup'),
    ),
  );
  await tester.pumpAndSettle();
  await tester.tap(find.text('Counter & modes'));
  await tester.pumpAndSettle();
}

void main() {
  test('the pending count is the orders the unsent commands change', () async {
    final till = Till();
    await till.pairAndSync();
    final counts = <int>[];
    till.container.listen(
      pendingSyncCountProvider,
      (_, next) => counts.add(next),
      fireImmediately: true,
    );

    final order = await till.openOrder();
    await till.openOrder();
    await till.outbox.submit([OrderHeld(orderId: order)], staffId: cashierId);
    // Not an order.
    await till.outbox.submit(
      [const BusinessDayOpened(businessDate: '2026-12-11')],
      staffId: managerId,
      approval: const CommandApproval(managerId, Permission.openBusinessDay),
    );
    await pumpEventQueue();
    expect(till.container.read(pendingSyncCountProvider), 2);

    await till.sync();
    await pumpEventQueue();
    expect(till.container.read(pendingSyncCountProvider), 0);
    expect(counts.first, 0);
  });

  testWidgets('back online: a toast for the orders sent', (tester) async {
    final container = await pumpPosApp(tester);

    _engine(container).status = const SyncStatus(
      backOnline: BackOnline(orders: 3, serial: 1),
    );
    await tester.pump();
    expect(find.text('Back online, 3 orders synced'), findsOneWidget);
    await tester.pumpAndSettle(const Duration(seconds: 10));
  });

  testWidgets('back online with nothing sent: no toast', (tester) async {
    final container = await pumpPosApp(tester);

    _engine(container).status = const SyncStatus(
      backOnline: BackOnline(orders: 0, serial: 1),
    );
    await tester.pump();
    expect(find.textContaining('Back online'), findsNothing);
  });

  testWidgets('a blocked outbox shows the banner, offline or not', (
    tester,
  ) async {
    final container = await pumpPosApp(
      tester,
      sync: const SyncStatus(blockedCode: 'invalid_batch'),
    );
    const text = "Orders aren't syncing. A manager can check Devices.";
    expect(find.text(text), findsOneWidget);

    (container.read(connectionMonitorProvider.notifier)
            as FakeConnectionMonitor)
        .set(ConnectionOffline(since: DateTime(2026, 12, 10, 14, 28)));
    await tester.pump();
    expect(find.text(text), findsOneWidget);
    expect(find.text('Offline'), findsOneWidget);
  });

  group('Menu sync', () {
    testWidgets('says when the menu was checked', (tester) async {
      await pumpPosApp(tester, catalog: testCatalog());
      await _openCashSetup(tester);
      expect(find.text('Menu sync'), findsOneWidget);
      expect(find.text('Synced 2:10 pm'), findsOneWidget);
    });

    testWidgets('before the first fetch', (tester) async {
      await pumpPosApp(tester);
      await _openCashSetup(tester);
      expect(find.text('Not synced yet'), findsOneWidget);
    });

    testWidgets('Sync now syncs and checks the menu', (tester) async {
      final catalogs = _FakeCatalogs();
      final container = await pumpPosApp(
        tester,
        catalog: testCatalog(),
        overrides: [catalogRepositoryProvider.overrideWithValue(catalogs)],
      );
      await _openCashSetup(tester);

      await tester.tap(find.text('Sync now'));
      await tester.pump();

      expect(_engine(container).syncs, hasLength(1));
      expect(catalogs.refreshes, 1);
      expect(find.text('Menu is up to date'), findsOneWidget);
      await tester.pumpAndSettle(const Duration(seconds: 10));
    });

    testWidgets('Sync now offline says it needs a connection', (tester) async {
      final catalogs = _FakeCatalogs();
      final container = await pumpPosApp(
        tester,
        connection: ConnectionOffline(since: DateTime(2026, 12, 10, 14, 28)),
        overrides: [catalogRepositoryProvider.overrideWithValue(catalogs)],
      );
      await _openCashSetup(tester);

      await tester.tap(find.text('Sync now'));
      await tester.pump();

      expect(_engine(container).syncs, isEmpty);
      expect(catalogs.refreshes, 0);
      expect(
        find.text('Sync needs a connection. Try again once online.'),
        findsOneWidget,
      );
      await tester.pumpAndSettle(const Duration(seconds: 10));
    });
  });
}
