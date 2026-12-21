import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/domain/device_status.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_setup_rail.dart';
import 'package:pos_terminal/features/cash_setup/ui/counter_modes_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/current_drawer_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/drawer_history_section.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/shell/ui/side_rail.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';

import '../../helpers/cash_setup_screen.dart';

String _location(ProviderContainer container) =>
    container.read(routerProvider).state.uri.path;

Future<void> _tap(WidgetTester tester, String text) async {
  await tester.tap(find.text(text));
  await tester.pumpAndSettle();
}

VoidCallback? _action(WidgetTester tester, String label) =>
    tester.widget<PosButton>(find.widgetWithText(PosButton, label)).onPressed;

void main() {
  group('the hub', () {
    testWidgets('the rail switches sections, each its own route', (
      tester,
    ) async {
      final container = await pumpCashSetup(tester);
      expect(find.byType(CurrentDrawerSection), findsOne);
      expect(_location(container), '/cash-setup');

      await _tap(tester, 'Drawer history');
      expect(find.byType(DrawerHistorySection), findsOne);
      expect(_location(container), '/cash-setup/history');

      await _tap(tester, 'End of day');
      expect(_location(container), '/cash-setup/end-of-day');

      await _tap(tester, 'Devices');
      expect(_location(container), '/cash-setup/devices');

      await _tap(tester, 'Counter & modes');
      expect(find.byType(CounterModesSection), findsOne);
      expect(_location(container), '/cash-setup/counter');

      await _tap(tester, 'Current drawer');
      expect(find.byType(CurrentDrawerSection), findsOne);
      expect(_location(container), '/cash-setup');
    });

    testWidgets('tapping the tab again goes back to Current drawer', (
      tester,
    ) async {
      final container = await pumpCashSetup(
        tester,
        section: CashSetupSection.history,
      );
      await tester.tap(
        find.descendant(
          of: find.byType(TopBar),
          matching: find.text('Cash & Setup'),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.byType(CurrentDrawerSection), findsOne);
      expect(_location(container), '/cash-setup');
    });

    testWidgets("the badges: history rows, End of day's open checks, issues", (
      tester,
    ) async {
      await pumpCashSetup(tester);
      expect(
        find.descendant(
          of: find.byType(CashSetupRail),
          matching: find.text('3'),
        ),
        findsOne,
      );
      expect(find.text('3 open'), findsOne);
      expect(find.text('1 issue'), findsOne);
    });

    testWidgets('the issues badge is plural with two devices down', (
      tester,
    ) async {
      await pumpCashSetup(
        tester,
        devices: const [
          DeviceStatus(name: 'Receipt printer', ready: false),
          DeviceStatus(name: 'Barcode scanner', ready: false),
        ],
      );
      expect(find.text('2 issues'), findsOne);
      expect(find.text('1 issue'), findsNothing);
    });

    testWidgets('no badges before an answer, with no rows and no issues', (
      tester,
    ) async {
      await pumpCashSetup(
        tester,
        sessions: const [],
        noEndOfDay: true,
        devices: const [],
      );
      expect(find.text('0'), findsNothing);
      expect(find.textContaining(' open'), findsNothing);
      expect(find.textContaining('issue'), findsNothing);
    });

    testWidgets('End of day reads "Closed" while the day is closed', (
      tester,
    ) async {
      await pumpCashSetup(
        tester,
        businessDay: BusinessDayClosed(
          next: DateTime(2026, 12),
          closed: hubDay,
        ),
      );
      expect(find.text('Closed'), findsOne);
      expect(find.text('3 open'), findsNothing);
    });

    testWidgets('the side rail layout docks the sub-rail beside the rail', (
      tester,
    ) async {
      await pumpCashSetup(tester, layout: NavLayout.sideRail);
      expect(find.byType(SideRail), findsOne);
      expect(find.byType(TopBar), findsNothing);
      expect(find.byType(CashSetupRail), findsOne);
      expect(
        tester.widget<CashSetupRail>(find.byType(CashSetupRail)).docked,
        isTrue,
      );
      expect(find.byType(CurrentDrawerSection), findsOne);

      await _tap(tester, 'Drawer history');
      expect(find.byType(DrawerHistorySection), findsOne);
      expect(
        tester.widget<CashSetupRail>(find.byType(CashSetupRail)).current,
        CashSetupSection.history,
      );

      // Elsewhere the side rail stands alone.
      await _tap(tester, 'Tables');
      expect(find.byType(CashSetupRail), findsNothing);
    });

    testWidgets('with the top bar the hub draws its own rail', (tester) async {
      await pumpCashSetup(tester);
      expect(find.byType(CashSetupRail), findsOne);
      expect(
        tester.widget<CashSetupRail>(find.byType(CashSetupRail)).docked,
        isFalse,
      );
    });
  });

  group('Current drawer', () {
    testWidgets("f06: the open drawer's figures and every action", (
      tester,
    ) async {
      await pumpCashSetup(tester);
      expect(find.text('Drawer open'), findsOne);
      expect(find.text('Counter 1, opened 10:02 am by Aisyah R.'), findsOne);
      expect(find.text('RM 200.00'), findsOne);
      expect(find.text('RM 2,115.25'), findsOne);
      expect(find.text('−RM 27.80'), findsOne);
      expect(find.text('Cash pickups (1:15 pm, Faizal R.)'), findsOne);
      expect(find.text('−RM 800.00'), findsOne);
      expect(find.text('RM 1,487.45'), findsOne);
      for (final label in [
        'Add float',
        'Cash pickup',
        'Open drawer',
        'Count & close drawer',
      ]) {
        expect(_action(tester, label), isNotNull, reason: label);
      }
    });

    testWidgets('no session yet: zeros, Drawer closed, only Add float', (
      tester,
    ) async {
      await pumpCashSetup(tester, sessions: const []);
      expect(find.text('Drawer closed'), findsOne);
      expect(find.text('Counter 1'), findsOne);
      expect(find.text('RM 0.00'), findsNWidgets(5));
      expect(find.text('Cash pickups'), findsOne);
      expect(_action(tester, 'Add float'), isNotNull);
      expect(_action(tester, 'Cash pickup'), isNull);
      expect(_action(tester, 'Open drawer'), isNull);
      expect(_action(tester, 'Count & close drawer'), isNull);
    });

    testWidgets('counted: Drawer closed, its figures, Count & close off', (
      tester,
    ) async {
      await pumpCashSetup(tester, sessions: [hubSessionJson(counted: 148745)]);
      expect(find.text('Drawer closed'), findsOne);
      expect(find.text('RM 1,487.45'), findsOne);
      expect(_action(tester, 'Count & close drawer'), isNull);
      expect(_action(tester, 'Add float'), isNotNull);
    });

    testWidgets('the day closed: every action off, and the subtitle says why', (
      tester,
    ) async {
      await pumpCashSetup(
        tester,
        businessDay: BusinessDayClosed(
          next: DateTime(2026, 12),
          closed: hubDay,
        ),
      );
      expect(find.text('Counter 1, business day closed'), findsOne);
      expect(_action(tester, 'Add float'), isNull);
      expect(_action(tester, 'Count & close drawer'), isNull);
    });

    testWidgets('training hides the actions; the figures stay', (tester) async {
      await pumpCashSetup(tester, training: true);
      expect(find.text('RM 1,487.45'), findsOne);
      expect(find.text('Add float'), findsNothing);
      expect(find.text('Count & close drawer'), findsNothing);
    });
  });

  group('Drawer history', () {
    testWidgets("g13: the day's movements, newest first", (tester) async {
      await pumpCashSetup(tester, section: CashSetupSection.history);
      expect(find.text('Counter 1, Mon 30 Nov'), findsOne);
      final titles = [
        for (final title in ['Cash pickup', 'Drawer opened', 'Opening float'])
          tester.getTopLeft(find.text(title)).dy,
      ];
      expect(titles, orderedEquals([...titles]..sort()));
      expect(find.text('1:15 pm, Faizal R.'), findsOne);
      expect(find.text('11:40 am, Faizal R. (Change money)'), findsOne);
      expect(find.text('10:02 am, Aisyah R.'), findsOne);
      expect(find.text('−RM 800.00'), findsOne);
      expect(find.text('No change'), findsOne);
      expect(find.text('+RM 200.00'), findsOne);
    });

    testWidgets('a count that matched says so', (tester) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.history,
        sessions: [hubSessionJson(counted: 148745)],
      );
      expect(find.text('Drawer closed'), findsOne);
      expect(find.textContaining('(Counted, exact)'), findsOne);
    });

    testWidgets('nothing yet', (tester) async {
      await pumpCashSetup(
        tester,
        section: CashSetupSection.history,
        sessions: const [],
      );
      expect(find.text('No drawer movements yet.'), findsOne);
    });
  });
}
