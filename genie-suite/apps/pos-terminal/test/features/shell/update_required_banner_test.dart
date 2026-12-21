import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/network/update_required.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';

import '../../helpers/fakes.dart';
import '../../helpers/pump_app.dart';

const _text = 'Update the app. Sales still sync.';

void main() {
  testWidgets('the banner asks for an update, then clears with it', (
    tester,
  ) async {
    final container = await pumpPosApp(tester);
    expect(find.text(_text), findsNothing);

    container.read(appUpdateRequiredProvider.notifier).report('1.2.0');
    await tester.pump();
    expect(find.text(_text), findsOneWidget);

    container.read(appUpdateRequiredProvider.notifier).clear();
    await tester.pump();
    expect(find.text(_text), findsNothing);
  });

  testWidgets('it comes before offline, after training and a blocked outbox', (
    tester,
  ) async {
    final container = await pumpPosApp(tester);
    container.read(appUpdateRequiredProvider.notifier).report('1.2.0');
    (container.read(connectionMonitorProvider.notifier)
            as FakeConnectionMonitor)
        .set(ConnectionOffline(since: DateTime(2026, 12, 10, 14, 28)));
    await tester.pump();
    expect(find.text(_text), findsOneWidget);
    expect(find.textContaining('Offline since'), findsNothing);
  });

  testWidgets('training keeps the line', (tester) async {
    final container = await pumpPosApp(
      tester,
      overrides: [trainingModeProvider.overrideWithBuild((ref, _) => true)],
    );
    container.read(appUpdateRequiredProvider.notifier).report('1.2.0');
    await tester.pump();
    expect(find.text(_text), findsNothing);
  });
  testWidgets('a blocked outbox keeps its own line', (tester) async {
    final container = await pumpPosApp(
      tester,
      sync: const SyncStatus(blockedCode: 'invalid_batch'),
    );
    container.read(appUpdateRequiredProvider.notifier).report(null);
    await tester.pump();
    expect(find.text(_text), findsNothing);
    expect(
      find.text("Orders aren't syncing. A manager can check Devices."),
      findsOneWidget,
    );
  });

  testWidgets('the lock screen shows the line too', (tester) async {
    final container = await pumpPosApp(tester, signedIn: null);
    expect(find.byType(LockPage), findsOneWidget);

    container.read(appUpdateRequiredProvider.notifier).report('1.2.0');
    await tester.pump();
    expect(find.text(_text), findsOneWidget);
  });
}
