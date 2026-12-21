// What doesn't work in training (slice T16b section 2, "In training"): each
// block on every way in, what the user taps, the words, and that nothing is
// sent. The Paid card's receipts are checkout_screen_test's and
// split_screen_test's; the drawer's and closing the day's hidden actions are
// cash_setup_page_test's and end_of_day_screen_test's; history's
// practice_history_test's.
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/availability/ui/availability_dialog.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_bill.dart';
import 'package:pos_terminal/features/checkout/ui/discounts_sheet.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/members/ui/find_member_dialog.dart';
import 'package:pos_terminal/features/members/ui/member_row.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';

import '../../helpers/availability_screen.dart';
import '../../helpers/cash_setup_screen.dart';
import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_members.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/member_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/training.dart';

const _endFirst = 'End training first.';

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

String? _toast(ProviderContainer container) =>
    container.read(toastsProvider)?.text;

String _path(ProviderContainer container) =>
    container.read(routerProvider).routerDelegate.currentConfiguration.uri.path;

/// Nothing waits in the outbox: no real command went out of training.
Future<void> _nothingSent(
  WidgetTester tester,
  ProviderContainer container,
) async {
  final rows = (await tester.runAsync(
    () => container.read(outboxStoreProvider).pending(limit: 1000),
  ))!;
  expect([for (final row in rows) row.type], isEmpty);
}

/// A table's ticket in training: T3, its first item a practice order.
Future<(ProviderContainer, TableTicket)> _practiceTable(
  WidgetTester tester, {
  List<Override> overrides = const [],
  bool withItem = true,
}) async {
  final catalog = floorCatalog();
  final db = await floorDatabase(catalog, b01: false);
  final container = await pumpStore(
    tester,
    db,
    catalog: catalog,
    overrides: overrides,
  );
  await startTraining(tester, container);
  await openTable(tester, container, 'T3');
  final source = TableTicket(tableIdOf('T3'));
  if (withItem) {
    await pumpUntilDone(
      tester,
      container
          .read(ticketControllerProvider(source).notifier)
          .quickAdd(itemByCode(catalog, 'DES-003')),
    );
    final ticket = container.read(ticketControllerProvider(source));
    expect((ticket as OrderTicket).order.displayNumber, 'TR-T1-0001');
  }
  return (container, source);
}

void main() {
  group('Member on an order', () {
    late FakeMembers members;
    setUp(() => members = FakeMembers());

    /// Taps the ticket's member row: the toast, no Find member, nothing
    /// asked of the server or sent.
    Future<void> blockedAtRow(
      WidgetTester tester,
      ProviderContainer container,
    ) async {
      await _tap(tester, find.byType(MemberRow));
      expect(find.byType(FindMemberDialog), findsNothing);
      expect(_toast(container), _endFirst);
      expect(members.lookups, isEmpty);
      await _nothingSent(tester, container);
    }

    testWidgets("the takeaway ticket's member row", (tester) async {
      final container = await pumpMemberOrder(tester, members, filled: false);
      await startTraining(tester, container);
      await fillDemoTicket(tester, container, hungryHouseCatalog());
      await blockedAtRow(tester, container);
    });

    testWidgets("a table's ticket's member row", (tester) async {
      final (container, _) = await _practiceTable(
        tester,
        overrides: [members.asServer],
      );
      await blockedAtRow(tester, container);
    });

    testWidgets("Checkout's Discounts & vouchers, Find member: the sheet "
        'stays', (tester) async {
      final container = await pumpMemberOrder(tester, members, filled: false);
      await startTraining(tester, container);
      await fillDemoTicket(tester, container, hungryHouseCatalog());
      await _tap(tester, find.text('Pay RM 107.27'));
      await _tap(
        tester,
        find.descendant(
          of: find.byType(CheckoutBill),
          matching: find.text('Discounts & vouchers'),
        ),
      );
      await _tap(
        tester,
        find.descendant(
          of: find.byType(DiscountsSheet),
          matching: find.text('Find member'),
        ),
      );
      expect(find.byType(FindMemberDialog), findsNothing);
      expect(find.byType(DiscountsSheet), findsOne);
      expect(_toast(container), _endFirst);
      expect(members.lookups, isEmpty);
      await _nothingSent(tester, container);
    });
  });

  group('The 86 dialog', () {
    late AvailabilityServer server;
    setUp(() => server = AvailabilityServer());

    testWidgets("the pencil on the takeaway's menu", (tester) async {
      final container = await pumpAvailability(tester, server, open: false);
      await startTraining(tester, container);
      await openAvailability(tester);
      expect(find.byType(AvailabilityDialog), findsNothing);
      expect(_toast(container), _endFirst);
      expect(server.sync.availabilityAsked, isEmpty);
      await _nothingSent(tester, container);
    });

    testWidgets("the pencil on a table's menu", (tester) async {
      final (container, _) = await _practiceTable(tester, withItem: false);
      await openAvailability(tester);
      expect(find.byType(AvailabilityDialog), findsNothing);
      expect(_toast(container), _endFirst);
      await _nothingSent(tester, container);
    });
  });

  testWidgets("The floor plan editor: the floor's ⋯, Edit floor plan", (
    tester,
  ) async {
    final container = await pumpFloor(tester);
    await startTraining(tester, container);
    await _tap(tester, find.bySemanticsLabel('Table options'));
    await _tap(tester, find.text('Edit floor plan'));
    // The menu's row and the toast.
    expect(find.text(_endFirst), findsNWidgets(2));
    expect(find.byType(ManagerApprovalDialog), findsNothing);
    expect(_path(container), Routes.home);
    await _nothingSent(tester, container);
  });

  group("Day closed's Open", () {
    final closed = BusinessDayClosed(
      closed: DateTime(2026, 11, 30),
      next: DateTime(2026, 12),
    );

    for (final (name, path) in [
      ('on Tables', Routes.home),
      ('on Takeaway', '/takeaway'),
    ]) {
      testWidgets(name, (tester) async {
        final container = await pumpPosApp(tester, businessDay: closed);
        await startTraining(tester, container);
        container.read(routerProvider).go(path);
        await tester.pumpAndSettle();
        await _tap(tester, find.text('Open business day (Tue 1 Dec)'));
        expect(find.byType(ManagerApprovalDialog), findsNothing);
        expect(_toast(container), _endFirst);
        expect(container.read(businessDayProvider), closed);
        expect(container.read(trainingModeProvider), isTrue);
        await _nothingSent(tester, container);
      });
    }
  });

  testWidgets("End of day's View orders, on the kitchen's row and the "
      "orders': shown outside training, hidden in it", (tester) async {
    final container = await pumpCashSetup(
      tester,
      section: CashSetupSection.endOfDay,
    );
    expect(find.text('View orders'), findsNWidgets(2));
    await startTraining(tester, container);
    expect(find.text('Pre-close checks'), findsOne);
    expect(find.text('View orders'), findsNothing);
    expect(
      await tester.runAsync(
        () => container
            .read(appDatabaseProvider)
            .select(container.read(appDatabaseProvider).outbox)
            .get(),
      ),
      isEmpty,
    );
  });
}
