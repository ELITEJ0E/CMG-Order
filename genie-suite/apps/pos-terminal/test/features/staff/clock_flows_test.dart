import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/clock_out_staff_dialog.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/clock_dialog.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import '../../helpers/cash_fixtures.dart';
import '../../helpers/cash_setup_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

/// Clocking in and out on screen (T7e, call 10): the staff menu's Clock in
/// / out, the lock's (who, then their PIN, nobody signed in), and End of
/// day's Clock out staff (g09).

Future<ClockEntryDocument?> _openEntry(
  ProviderContainer container,
  StaffMember staff,
) => container.read(recordStoreProvider).watchOpenClockEntry(staff.id).first;

bool _shows(Finder finder) => finder.evaluate().isNotEmpty;

void main() {
  group("the staff menu's Clock in / out", () {
    testWidgets('clocks the signed-in person in, then out, with the toasts', (
      tester,
    ) async {
      final container = await pumpPosApp(tester);
      await tester.tap(find.text('Aisyah R.'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Clock in / out'));
      await tester.pumpAndSettle();

      expect(find.byType(ClockDialog), findsOneWidget);
      expect(find.text('Aisyah Rahman, Cashier'), findsOneWidget);
      expect(find.text('Not clocked in'), findsOneWidget);
      expect(find.text('Switch staff'), findsOneWidget);

      await tester.tap(find.widgetWithText(PosButton, 'Clock in'));
      await pumpUntil(tester, () => _shows(find.text('Clocked in')));
      expect(find.textContaining('Clocked in at '), findsOneWidget);
      final entry = await tester.runAsync(() => _openEntry(container, aisyah));
      expect(entry?.staffId, aisyah.id);
      expect(entry?.counterId, testDevice().counterId);
      expect(find.text('Counter 1'), findsWidgets);

      await tester.tap(find.widgetWithText(PosButton, 'Clock out'));
      await pumpUntil(tester, () => _shows(find.text('Not clocked in')));
      expect(find.textContaining('Clocked out at '), findsOneWidget);
      expect(
        await tester.runAsync(() => _openEntry(container, aisyah)),
        isNull,
      );
    });

    testWidgets('Switch staff locks', (tester) async {
      final container = await pumpPosApp(tester);
      await tester.tap(find.text('Aisyah R.'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Clock in / out'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Switch staff'));
      await tester.pumpAndSettle();
      expect(container.read(signedInStaffProvider), isNull);
      expect(find.byType(LockPage), findsOneWidget);
    });
  });

  group("the lock's Clock in / out", () {
    testWidgets('who and their PIN, then the clock dialog; nobody signs in', (
      tester,
    ) async {
      final container = await pumpPosApp(tester, signedIn: null);
      await tester.tap(find.text('Clock in / out'));
      await tester.pumpAndSettle();

      final who = find.byType(ManagerApprovalDialog);
      expect(who, findsOneWidget);
      expect(find.text('Pick yourself and enter your PIN.'), findsOneWidget);
      expect(find.text('Your PIN'), findsOneWidget);
      // Everyone on the staff list, not only the managers.
      expect(
        find.descendant(of: who, matching: find.text('Priya S.')),
        findsOneWidget,
      );

      await tester.tap(
        find.descendant(of: who, matching: find.text('Priya S.')),
      );
      await tester.pumpAndSettle();
      await enterPin(tester, priyaPin, within: who);
      await tester.tap(find.widgetWithText(PosButton, 'Continue'));
      await tester.pumpAndSettle();

      expect(find.byType(ClockDialog), findsOneWidget);
      expect(find.text('Priya Selvam, Cashier'), findsOneWidget);
      // From the lock: no Switch staff.
      expect(find.text('Switch staff'), findsNothing);

      await tester.tap(find.widgetWithText(PosButton, 'Clock in'));
      await pumpUntil(tester, () => _shows(find.text('Clocked in')));
      final entry = await tester.runAsync(() => _openEntry(container, priya));
      expect(entry?.staffId, priya.id);
      expect(container.read(signedInStaffProvider), isNull);
      expect(find.byType(LockPage), findsOneWidget);
    });

    testWidgets('a wrong PIN opens nothing', (tester) async {
      await pumpPosApp(tester, signedIn: null);
      await tester.tap(find.text('Clock in / out'));
      await tester.pumpAndSettle();
      final who = find.byType(ManagerApprovalDialog);
      await enterPin(tester, '000000', within: who);
      await tester.tap(find.widgetWithText(PosButton, 'Continue'));
      await tester.pumpAndSettle();
      expect(find.text('Wrong PIN, 2 tries left'), findsOneWidget);
      expect(find.byType(ClockDialog), findsNothing);
    });
  });

  group('Clock out staff (g09)', () {
    testWidgets("End of day's Clock out: the row turns \"Out at\" in place, "
        'and End of day reads the day again after Done', (tester) async {
      final repository = FakeEndOfDayRepository()
        ..answers[hubDate] = hubAnswer(openChecksJson());
      final container = await pumpCashSetup(
        tester,
        section: CashSetupSection.endOfDay,
        repository: repository,
      );
      await seedClockEntries(tester, container, hubClockEntries());
      final reads = repository.reads;

      await tester.tap(find.widgetWithText(PosButton, 'Clock out'));
      await tester.pumpAndSettle();
      final dialog = find.byType(ClockOutStaffDialog);
      expect(dialog, findsOneWidget);
      expect(find.text('You'), findsOneWidget);
      expect(find.text('In since 9:56 am'), findsOneWidget);
      expect(find.text('In since 11:30 am'), findsOneWidget);
      final priyaRow = tester.getTopLeft(
        find.descendant(of: dialog, matching: find.text('Priya S.')),
      );

      await tester.tap(
        find
            .descendant(
              of: dialog,
              matching: find.widgetWithText(PosButton, 'Clock out'),
            )
            .last,
      );
      await pumpUntil(tester, () => _shows(find.textContaining('Out at ')));
      expect(find.textContaining('Out at '), findsOneWidget);
      // Nothing moved: Priya S. is still there, where she was.
      expect(
        tester.getTopLeft(
          find.descendant(of: dialog, matching: find.text('Priya S.')),
        ),
        priyaRow,
      );
      expect(await tester.runAsync(() => _openEntry(container, priya)), isNull);

      final before = reads.length;
      await tester.tap(find.widgetWithText(PosButton, 'Done'));
      await tester.pumpAndSettle();
      expect(dialog, findsNothing);
      expect(reads.length, greaterThan(before));
    });

    testWidgets('with nobody clocked in: "Everyone clocked out"', (
      tester,
    ) async {
      await pumpCashSetup(tester, section: CashSetupSection.endOfDay);
      await tester.tap(find.widgetWithText(PosButton, 'Clock out'));
      await tester.pumpAndSettle();
      expect(find.text('Everyone clocked out'), findsOneWidget);
    });
  });
}
