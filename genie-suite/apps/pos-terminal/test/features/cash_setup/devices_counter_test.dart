import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_switch.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';

import '../../helpers/cash_setup_screen.dart';

/// Devices (g06) and Counter & modes (g04 = g14), T7e. Sync now is in
/// test/features/shell/shell_sync_test.dart.

void main() {
  group('Devices', () {
    testWidgets('g06: the device needing attention first, with Reconnect; '
        'the ready ones with Test', (tester) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.devices,
        devices: g06Devices,
      );
      expect(find.text('Barcode scanner'), findsOneWidget);
      expect(find.text('Not connected'), findsOneWidget);
      expect(find.text('Reconnect'), findsOneWidget);
      expect(find.text('Ready'), findsNWidgets(g06Devices.length - 1));
      expect(find.text('Test'), findsNWidgets(g06Devices.length - 1));
      expect(
        tester.getTopLeft(find.text('Barcode scanner')).dy,
        lessThan(tester.getTopLeft(find.text('Receipt printer')).dy),
      );
    });

    testWidgets('Reconnect and Test say so', (tester) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.devices,
        devices: g06Devices,
      );
      await tester.tap(find.text('Reconnect'));
      await tester.pump();
      expect(find.text('Looking for barcode scanner'), findsOneWidget);
      await tester.pumpAndSettle(const Duration(seconds: 10));

      await tester.tap(find.widgetWithText(PosButton, 'Test').first);
      await tester.pump();
      expect(find.text('Test page sent to receipt printer'), findsOneWidget);
      await tester.pumpAndSettle(const Duration(seconds: 10));
    });

    testWidgets('no devices says so', (tester) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.devices,
        devices: const [],
      );
      expect(
        find.text('No devices set up on this counter yet.'),
        findsOneWidget,
      );
    });
  });

  group('Counter & modes', () {
    testWidgets('g04: the rows; Training off and on offer (T16b), Offline '
        'test drawn off and not yet available', (tester) async {
      await pumpCashSetup(tester, section: CashSetupSection.counter);
      for (final title in [
        'Training mode',
        'Offline mode test',
        'Menu sync',
        'Counter assignment',
        'Language',
        'Layout',
      ]) {
        expect(find.text(title), findsOneWidget);
      }
      expect(find.text('Not available yet'), findsOneWidget);
      final switches = tester.widgetList<PosSwitch>(find.byType(PosSwitch));
      expect(switches.map((s) => (s.value, s.onChanged != null)), [
        (false, true),
        (false, false),
      ]);
      // No practice order kept: no clearing row.
      expect(find.text('Practice orders'), findsNothing);
      expect(find.text('Counter 1'), findsWidgets);
    });

    testWidgets('Language switches the app and keeps the choice', (
      tester,
    ) async {
      final container = await pumpCashSetup(
        tester,
        section: CashSetupSection.counter,
      );
      await tester.tap(find.text('BM'));
      await tester.pumpAndSettle();
      expect(
        container.read(deviceSettingsControllerProvider).language,
        AppLanguage.ms,
      );
      expect(find.text('Bahasa'), findsOneWidget);
    });
  });
}
