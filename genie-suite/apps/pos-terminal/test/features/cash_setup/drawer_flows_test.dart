import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/keypad_card.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer_history.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_amount_dialog.dart';
import 'package:pos_terminal/features/cash_setup/ui/count_drawer_dialog.dart';
import 'package:pos_terminal/features/cash_setup/ui/open_drawer_dialog.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';

import '../../helpers/cash_setup_screen.dart';
import '../../helpers/catalog_fixtures.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

/// The flows from Current drawer's four buttons (T7c): each dialog, then
/// the manager's approval once it has closed (call 5), then the command
/// and its toast. The drawer is f06's: RM 1,487.45 expected.

PosButton _button(WidgetTester tester, String label) =>
    tester.widget<PosButton>(find.widgetWithText(PosButton, label).last);

/// Faizal approves; pumps until [toast] shows (the store's writes need the
/// clock to move).
Future<void> _approve(WidgetTester tester, {required String toast}) async {
  await enterPin(tester, faizalPin, within: find.byType(ManagerApprovalDialog));
  await tester.tap(find.widgetWithText(PosButton, 'Approve'));
  await pumpUntil(tester, () => find.text(toast).evaluate().isNotEmpty);
}

/// The drawer's figures as the store now has them.
CounterDrawer _drawer(ProviderContainer container) =>
    container.read(currentDrawerProvider)!;

void main() {
  group('Add float and Cash pickup', () {
    testWidgets('a cold start straight into Cash & Setup: the catalogue is '
        'still loading, and Add float waits for it and lists the reasons', (
      tester,
    ) async {
      // Nothing watches the catalogue (the Order screen does, later), and
      // its first value comes after the tap.
      final loading = StreamController<Catalog?>();
      addTearDown(loading.close);
      await pumpCashSetup(
        tester,
        overrides: [catalogProvider.overrideWith((ref) => loading.stream)],
      );
      await tester.tap(find.widgetWithText(PosButton, 'Add float'));
      await tester.pump();
      expect(find.byType(CashAmountDialog), findsNothing);

      loading.add(hungryHouseCatalog());
      await pumpUntil(
        tester,
        () => find.byType(CashAmountDialog).evaluate().isNotEmpty,
      );
      expect(find.byType(CashAmountDialog), findsOneWidget);
      expect(find.text('Top up change'), findsOneWidget);
      expect(find.text('No reasons set up in Back Office.'), findsNothing);
    });

    testWidgets('Add float: reason and amount, then the approval, then the '
        'toast and the figures', (tester) async {
      final container = await pumpCashSetup(tester);
      await startDrawerButton(tester, 'Add float');
      expect(find.byType(CashAmountDialog), findsOneWidget);
      expect(find.text('Counter 1, RM 1,487.45 in drawer'), findsOneWidget);
      expect(_button(tester, 'Add float').onPressed, isNull);

      await typeMoney(tester, ['1', '00', '00']);
      expect(find.text('Leaves RM 1,587.45 in the drawer.'), findsOneWidget);
      expect(
        _button(tester, 'Add float RM 100.00').onPressed,
        isNull,
        reason: 'no reason yet',
      );
      await tester.tap(find.text('Top up change'));
      await tester.pump();
      await tester.tap(find.text('Add float RM 100.00'));
      await tester.pumpAndSettle();

      // One overlay at a time: the dialog is gone, the PIN pad alone.
      expect(find.byType(CashAmountDialog), findsNothing);
      expect(find.byType(ManagerApprovalDialog), findsOneWidget);
      expect(find.text('Add float RM 100.00 (Top up change)'), findsOneWidget);
      await _approve(tester, toast: 'Float added');

      expect(find.text('Float added'), findsOneWidget);
      expect(find.text('RM 1,587.45'), findsOneWidget);
      final drawer = _drawer(container);
      expect(drawer.figures.expected, const Money.sen(158745));
      final row = container.read(drawerHistoryRowsProvider).first;
      expect(row.kind, MovementKind.floatAdded);
      expect(row.reason, 'Top up change');
    });

    testWidgets('Add float with no drawer open opens one: "no drawer open", '
        'and the float is the drawer', (tester) async {
      final container = await pumpCashSetup(
        tester,
        sessions: [hubSessionJson(counted: 148745)],
      );
      await startDrawerButton(tester, 'Add float');
      expect(find.text('Counter 1, no drawer open'), findsOneWidget);
      await tester.tap(find.text('Opening float').last);
      await typeMoney(tester, ['2', '00', '00']);
      expect(find.text('Leaves RM 200.00 in the drawer.'), findsOneWidget);
      await tester.tap(find.text('Add float RM 200.00'));
      await tester.pumpAndSettle();
      expect(find.text('Add float RM 200.00 (Opening float)'), findsOneWidget);
      await _approve(tester, toast: 'Float added');

      expect(find.text('Float added'), findsOneWidget);
      final drawer = _drawer(container);
      expect(drawer.isOpen, isTrue);
      expect(drawer.figures.openingFloat, const Money.sen(20000));
    });

    testWidgets('a pickup over the drawer: the hint, no foot, commit off', (
      tester,
    ) async {
      await pumpCashSetup(tester);
      await startDrawerButton(tester, 'Cash pickup');
      await tester.tap(find.text('Scheduled pickup'));
      await typeMoney(tester, ['1', '5', '0', '0', '00']);
      expect(
        find.text('More than the RM 1,487.45 in the drawer'),
        findsOneWidget,
      );
      expect(find.textContaining('Leaves'), findsNothing);
      expect(_button(tester, 'Record pickup RM 1,500.00').onPressed, isNull);

      // Back within the drawer: the foot returns and it can commit.
      await typeMoney(tester, ['⌫', '⌫']);
      expect(find.text('Leaves RM 1,472.45 in the drawer.'), findsOneWidget);
      expect(_button(tester, 'Record pickup RM 15.00').onPressed, isNotNull);
    });

    testWidgets('Cash pickup records with its toast; RM 0.00 does not '
        'commit', (tester) async {
      final container = await pumpCashSetup(tester);
      await startDrawerButton(tester, 'Cash pickup');
      await tester.tap(find.text('Scheduled pickup'));
      await typeMoney(tester, ['0']);
      expect(_button(tester, 'Record pickup RM 0.00').onPressed, isNull);
      await typeMoney(tester, ['8', '00', '00']);
      await tester.tap(find.text('Record pickup RM 800.00'));
      await tester.pumpAndSettle();
      expect(
        find.text('Cash pickup RM 800.00 (Scheduled pickup)'),
        findsOneWidget,
      );
      await _approve(tester, toast: 'Cash pickup recorded');

      expect(find.text('Cash pickup recorded'), findsOneWidget);
      final drawer = _drawer(container);
      expect(drawer.figures.pickups, const Money.sen(160000));
      expect(drawer.figures.expected, const Money.sen(68745));
    });

    testWidgets('Cancel on the approval records nothing and does not reopen '
        'the dialog', (tester) async {
      final container = await pumpCashSetup(tester);
      final before = container.read(drawerHistoryRowsProvider).length;
      await startDrawerButton(tester, 'Cash pickup');
      await tester.tap(find.text('Scheduled pickup'));
      await typeMoney(tester, ['5', '00']);
      await tester.tap(find.text('Record pickup RM 5.00'));
      await tester.pumpAndSettle();
      await tester.tap(
        find.descendant(
          of: find.byType(ManagerApprovalDialog),
          matching: find.text('Cancel'),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.byType(ManagerApprovalDialog), findsNothing);
      expect(find.byType(CashAmountDialog), findsNothing);
      expect(container.read(drawerHistoryRowsProvider).length, before);
      expect(find.text('RM 1,487.45'), findsOneWidget);
    });

    testWidgets('the × and Cancel close the dialog with nothing recorded', (
      tester,
    ) async {
      await pumpCashSetup(tester);
      await startDrawerButton(tester, 'Add float');
      await tester.tap(find.bySemanticsLabel('Close'));
      await tester.pumpAndSettle();
      expect(find.byType(KeypadCard), findsNothing);
      expect(find.byType(ManagerApprovalDialog), findsNothing);

      await startDrawerButton(tester, 'Add float');
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();
      expect(find.byType(KeypadCard), findsNothing);
      expect(find.byType(ManagerApprovalDialog), findsNothing);
    });
  });

  group('Open drawer', () {
    testWidgets('waits for a reason, then the approval, then the toast', (
      tester,
    ) async {
      final container = await pumpCashSetup(tester);
      await startDrawerButton(tester, 'Open drawer');
      expect(find.byType(OpenDrawerDialog), findsOneWidget);
      expect(_button(tester, 'Open drawer').onPressed, isNull);
      await tester.tap(find.text('Change money'));
      await tester.pump();
      expect(_button(tester, 'Open drawer').onPressed, isNotNull);
      await tester.tap(find.widgetWithText(PosButton, 'Open drawer').last);
      await tester.pumpAndSettle();

      expect(find.byType(OpenDrawerDialog), findsNothing);
      expect(find.text('Open cash drawer (Change money)'), findsOneWidget);
      await _approve(tester, toast: 'Cash drawer opened');
      expect(find.text('Cash drawer opened'), findsOneWidget);
      final row = container.read(drawerHistoryRowsProvider).first;
      expect(row.kind, MovementKind.noSale);
      expect(row.reason, 'Change money');
    });
  });

  group('Count & close drawer', () {
    testWidgets('the calm line, then Close: the red line and the reasons; a '
        'reason, the approval, "Drawer closed, short by RM 197.45"', (
      tester,
    ) async {
      final container = await pumpCashSetup(tester);
      await startDrawerButton(tester, 'Count & close drawer');
      expect(find.byType(CountDrawerDialog), findsOneWidget);
      expect(_button(tester, 'Close drawer').onPressed, isNull);
      final size = tester.getSize(find.byType(KeypadCard));
      // The reasons' room is kept, but they are not shown or tappable.
      expect(find.text('Change given wrongly').hitTestable(), findsNothing);

      await typeMoney(tester, ['1', '2', '9', '0', '00']);
      expect(find.text('Difference: RM 197.45 short'), findsOneWidget);
      await tester.tap(find.text('Close drawer'));
      await tester.pumpAndSettle();

      expect(find.text('Short by RM 197.45.'), findsOneWidget);
      expect(find.text('Change given wrongly').hitTestable(), findsOneWidget);
      expect(_button(tester, 'Close drawer').onPressed, isNull);
      expect(tester.getSize(find.byType(KeypadCard)), size);
      expect(find.byType(ManagerApprovalDialog), findsNothing);

      await tester.tap(find.text('Change given wrongly'));
      await tester.pump();
      expect(find.text('Difference: RM 197.45 short'), findsOneWidget);
      await tester.tap(find.text('Close drawer'));
      await tester.pumpAndSettle();
      expect(
        find.text(
          'Close drawer, counted RM 1,290.00 (short RM 197.45, '
          'change given wrongly)',
        ),
        findsOneWidget,
      );
      await _approve(tester, toast: 'Drawer closed, short by RM 197.45');

      expect(find.text('Drawer closed, short by RM 197.45'), findsOneWidget);
      expect(find.text('Drawer closed'), findsWidgets);
      final drawer = _drawer(container);
      expect(drawer.isOpen, isFalse);
      final row = container.read(drawerHistoryRowsProvider).first;
      expect(row.kind, MovementKind.count);
      expect(row.reason, 'Change given wrongly');
    });

    testWidgets('a matching count goes straight to the approval', (
      tester,
    ) async {
      await pumpCashSetup(tester);
      await startDrawerButton(tester, 'Count & close drawer');
      await typeMoney(tester, ['1', '4', '8', '7', '4', '5']);
      expect(find.text('Counted cash matches.'), findsOneWidget);
      await tester.tap(find.text('Close drawer'));
      await tester.pumpAndSettle();
      expect(find.text('Close drawer, counted RM 1,487.45'), findsOneWidget);
      await _approve(tester, toast: 'Drawer counted and closed');
      expect(find.text('Drawer counted and closed'), findsOneWidget);
    });

    testWidgets('over: "Difference: … over", then "Over by …"', (tester) async {
      await pumpCashSetup(tester);
      await startDrawerButton(tester, 'Count & close drawer');
      await typeMoney(tester, ['1', '4', '9', '9', '7', '5']);
      expect(find.text('Difference: RM 12.30 over'), findsOneWidget);
      await tester.tap(find.text('Close drawer'));
      await tester.pumpAndSettle();
      expect(find.text('Over by RM 12.30.'), findsOneWidget);
    });

    testWidgets('an empty drawer is a count: 0 enters RM 0.00 and Close '
        'turns on', (tester) async {
      await pumpCashSetup(tester);
      await startDrawerButton(tester, 'Count & close drawer');
      expect(_button(tester, 'Close drawer').onPressed, isNull);
      await typeMoney(tester, ['0']);
      expect(find.text('Difference: RM 1,487.45 short'), findsOneWidget);
      expect(_button(tester, 'Close drawer').onPressed, isNotNull);
      await typeMoney(tester, ['⌫']);
      expect(_button(tester, 'Close drawer').onPressed, isNull);
    });
  });
}
