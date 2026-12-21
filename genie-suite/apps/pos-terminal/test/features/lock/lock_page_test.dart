import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/cash_setup/data/end_of_day_repository.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_setup_page.dart';
import 'package:pos_terminal/features/cash_setup/ui/end_of_day_section.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';

import '../../helpers/cash_fixtures.dart';
import '../../helpers/cash_setup_screen.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/queue_orders.dart';
import '../../helpers/staff_fixtures.dart';

void main() {
  testWidgets('shows the counter, the outlet, the day and the first staff', (
    tester,
  ) async {
    await pumpPosApp(tester, signedIn: null);
    expect(find.byType(LockPage), findsOneWidget);
    expect(find.text('Counter 1'), findsOneWidget);
    expect(find.text('Mid Valley Megamall'), findsOneWidget);
    expect(find.text('Business day open'), findsOneWidget);
    expect(find.text('Thursday, 10 December 2026'), findsOneWidget);
    expect(find.text('Aisyah R.'), findsOneWidget);
  });

  testWidgets('a right PIN signs in and opens the shell', (tester) async {
    final container = await pumpPosApp(tester, signedIn: null);
    await enterPin(tester, aisyahPin);
    expect(container.read(signedInStaffProvider), aisyah);
    expect(find.byType(TablesPage), findsOneWidget);
  });

  testWidgets('a wrong PIN says the tries left; three lock the pad', (
    tester,
  ) async {
    final container = await pumpPosApp(tester, signedIn: null);
    await enterPin(tester, '000000');
    expect(find.text('Wrong PIN, 2 tries left'), findsOneWidget);
    await enterPin(tester, '000000');
    expect(find.text('Wrong PIN, 1 try left'), findsOneWidget);
    await enterPin(tester, '000000');
    expect(
      find.text('Too many tries. Ask a manager to sign you in.'),
      findsOneWidget,
    );

    // The pad takes no more digits, the right PIN included.
    await enterPin(tester, aisyahPin);
    expect(container.read(signedInStaffProvider), isNull);
    expect(find.byType(LockPage), findsOneWidget);
  });

  testWidgets('switching picks another person, who signs in with their PIN', (
    tester,
  ) async {
    final container = await pumpPosApp(tester, signedIn: null);
    await tester.tap(find.text('Switch'));
    await tester.pumpAndSettle();
    for (final member in testStaff) {
      expect(find.text(member.shortName), findsOneWidget);
    }
    await tester.tap(find.text('Priya S.'));
    await tester.pumpAndSettle();

    await enterPin(tester, aisyahPin);
    expect(container.read(signedInStaffProvider), isNull);
    await enterPin(tester, priyaPin);
    expect(container.read(signedInStaffProvider), priya);
  });

  testWidgets('a locked pad opens again for someone else', (tester) async {
    final container = await pumpPosApp(tester, signedIn: null);
    for (var i = 0; i < 3; i++) {
      await enterPin(tester, '000000');
    }
    await tester.tap(find.text('Switch'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Faizal R.'));
    await tester.pumpAndSettle();
    await enterPin(tester, faizalPin);
    expect(container.read(signedInStaffProvider), faizal);
  });

  testWidgets('the last one signed in is offered first after Lock', (
    tester,
  ) async {
    final container = await pumpPosApp(tester, signedIn: null);
    await tester.tap(find.text('Switch'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Priya S.'));
    await tester.pumpAndSettle();
    await enterPin(tester, priyaPin);

    container.read(signedInStaffProvider.notifier).lock();
    await tester.pumpAndSettle();
    expect(find.byType(LockPage), findsOneWidget);
    expect(find.text('Priya S.'), findsOneWidget);
  });

  testWidgets('no staff yet says so', (tester) async {
    await pumpPosApp(tester, signedIn: null, staff: const []);
    expect(
      find.text(
        'No staff on this tablet yet. The staff list loads once the tablet '
        'is online.',
      ),
      findsOneWidget,
    );
  });

  testWidgets(
    'a day left open: a manager closes it, signed in, at End of day',
    (tester) async {
      final container = await pumpPosApp(
        tester,
        signedIn: null,
        businessDay: PreviousDayOpen(DateTime(2026, 12, 9)),
      );
      expect(find.text('Wednesday is still open'), findsOneWidget);
      expect(find.text('Switch'), findsNothing);

      await tester.tap(find.text('Close Wednesday'));
      await tester.pumpAndSettle();
      expect(find.byType(ManagerApprovalDialog), findsOneWidget);
      await enterPin(
        tester,
        faizalPin,
        within: find.byType(ManagerApprovalDialog),
      );
      await tester.tap(find.text('Approve end of day'));
      await tester.pumpAndSettle();

      expect(container.read(signedInStaffProvider), faizal);
      expect(find.byType(CashSetupPage), findsOneWidget);
      expect(find.byType(EndOfDaySection), findsOneWidget);
    },
  );
  testWidgets("Sunday left open: closing it closes Sunday's date", (
    tester,
  ) async {
    final repository = FakeEndOfDayRepository()
      ..answers['2026-12-06'] = hubAnswer(clearChecksJson(), date: '2026-12-06')
      ..closeAnswer = ZReport.fromJson(zReportJson(businessDate: '2026-12-06'));
    await pumpPosApp(
      tester,
      signedIn: null,
      businessDay: PreviousDayOpen(DateTime(2026, 12, 6)),
      overrides: [endOfDayRepositoryProvider.overrideWithValue(repository)],
    );
    expect(find.text('Sunday is still open'), findsOneWidget);

    await tester.tap(find.text('Close Sunday'));
    await tester.pumpAndSettle();
    await enterPin(
      tester,
      faizalPin,
      within: find.byType(ManagerApprovalDialog),
    );
    await tester.tap(find.text('Approve end of day'));
    await tester.pumpAndSettle();

    // End of day opens for Sunday, and closing there closes Sunday.
    expect(find.byType(EndOfDaySection), findsOneWidget);
    expect(repository.reads, contains('2026-12-06'));
    expect(find.text('Sun 6 Dec 2026, all counters'), findsOneWidget);
    await tester.tap(find.text('Close day'));
    await tester.pumpAndSettle();
    await enterPin(
      tester,
      faizalPin,
      within: find.byType(ManagerApprovalDialog),
    );
    await tester.tap(find.text('Approve end of day'));
    await tester.pumpAndSettle();
    expect(repository.closes.single.date, '2026-12-06');
    expect(repository.closes.single.approverId, faizal.id);
  });

  group('Staff on shift', () {
    ClockEntryDocument entry(String id, String staffId) =>
        RecordDocument.fromJson(
          RecordType.clockEntry,
          clockEntryJson(
            id: id,
            staffId: staffId,
            clockedInAt: DateTime.utc(2026, 12, 10, 6),
          ),
        ) as ClockEntryDocument;

    Finder tile(String value) => find.ancestor(
      of: find.text('Staff on shift'),
      matching: find.byWidgetPredicate(
        (w) =>
            w is Column && w.children.any((c) => c is Text && c.data == value),
      ),
    );

    testWidgets('counts the people clocked in, each once', (tester) async {
      await pumpPosApp(
        tester,
        signedIn: null,
        overrides: [
          openClockEntriesProvider.overrideWith(
            (ref) => Stream.value([
              entry('c1', aisyah.id),
              entry('c2', priya.id),
              entry('c3', priya.id),
            ]),
          ),
        ],
      );
      expect(tile('2'), findsOneWidget);
    });

    testWidgets('reads 0 when no one is clocked in', (tester) async {
      await pumpPosApp(
        tester,
        signedIn: null,
        overrides: [
          openClockEntriesProvider.overrideWith((ref) => Stream.value([])),
        ],
      );
      expect(tile('0'), findsOneWidget);
    });
  });

  group('Occupied tables', () {
    Finder tile(String value) => find.ancestor(
      of: find.text('Occupied tables'),
      matching: find.byWidgetPredicate(
        (w) =>
            w is Column && w.children.any((c) => c is Text && c.data == value),
      ),
    );

    testWidgets("counts the floor's seated tables of all its tables", (
      tester,
    ) async {
      await pumpFloor(tester, signedOut: true);
      expect(tile('7 / 18'), findsOneWidget);
    });

    testWidgets('reads – with no catalogue stored', (tester) async {
      await pumpPosApp(tester, signedIn: null);
      expect(tile('–'), findsOneWidget);
    });
  });

  group('In kitchen queue', () {
    Finder tile(String value) => find.ancestor(
      of: find.text('In kitchen queue'),
      matching: find.byWidgetPredicate(
        (w) =>
            w is Column && w.children.any((c) => c is Text && c.data == value),
      ),
    );

    testWidgets('counts the New and Preparing cards, not the Ready ones', (
      tester,
    ) async {
      final container = await pumpQueue(tester, f03Orders());
      container.read(signedInStaffProvider.notifier).lock();
      await tester.pumpAndSettle();
      expect(find.byType(LockPage), findsOneWidget);
      expect(tile('3'), findsOneWidget);
    });

    testWidgets('reads 0 with nothing sent', (tester) async {
      await pumpFloor(tester, b01: false, signedOut: true);
      expect(tile('0'), findsOneWidget);
    });

    testWidgets('reads – with no catalogue stored', (tester) async {
      await pumpPosApp(tester, signedIn: null);
      expect(tile('–'), findsOneWidget);
    });
  });
}
